<?php

namespace Vendor\Cms\Controllers\Web;

use App\Http\Controllers\Controller;
use Vendor\Cms\Models\Theme;
use Vendor\Cms\Models\Page;
use Vendor\Cms\Models\Setting;
use Vendor\Cms\Models\Media;
use Vendor\Cms\Models\BlogPost;
use Vendor\Cms\Models\CmsSlideshow;
use Vendor\Cms\Models\EtablissementTemplate;
use Vendor\Cms\Support\GabaritInterne;
use Vendor\Cms\Support\LanguesSite;
use App\Models\Etablissement;
use App\Models\Activity;
use App\Models\Plan;
use App\Models\Slider;
use App\Models\MapPoint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class WebThemeController extends Controller
{
    protected $etablissement;
    protected $previewMode = false;

    /**
     * Constructeur - Récupère l'établissement depuis l'URL
     */
    public function __construct(Request $request, $etablissementId = null)
    {
        // Récupérer l'établissement uniquement depuis l'URL
        if ($etablissementId) {
            $this->etablissement = Etablissement::findOrFail($etablissementId);
        }
        
        // Vérifier le mode prévisualisation
        $this->checkPreviewMode($request);
    }

    /**
     * Affiche la page d'accueil avec le thème actif
     * Gère le paramètre GET preview_theme
     */
    public function home(Request $request, $etablissementId)
    {
        // Déjà DANS l'iframe du shell (lien du menu du template suivi sans le
        // pont) : on rend le site brut, sinon le shell s'imbriquerait dans
        // lui-même (double header GoExploria).
        if ($this->requeteDansIframe($request)) {
            return $this->embed($request, $etablissementId);
        }

        // TOUS les sites d'établissement s'affichent DANS le shell GoExploria
        // Business (header + footer globaux). Le site réel est rendu isolé dans
        // une iframe same-origin (route cms.company.embed → renderSite()).
        return $this->platformSite($request, $etablissementId);
    }

    /**
     * La requête charge-t-elle le document d'une iframe ? `Sec-Fetch-Dest`
     * est posé par le navigateur lui-même (non falsifiable par une page).
     * Navigateur trop ancien pour l'envoyer : le pont enfant (child-bridge)
     * redirige de toute façon les liens du site vers la page entière.
     */
    protected function requeteDansIframe(Request $request): bool
    {
        return strtolower((string) $request->header('Sec-Fetch-Dest')) === 'iframe';
    }

    /**
     * Rendu BRUT du site de l'établissement (thème actif ou landing de repli).
     * = ancien corps de home(). Sert de CONTENU d'iframe via embed(), et n'est
     * jamais servi seul avec le chrome plateforme (fourni par le shell parent).
     */
    protected function renderSite(Request $request, $etablissementId)
    {
        // Récupérer l'établissement
        $etablissement = Etablissement::findOrFail($etablissementId);
        $this->etablissement = $etablissement;

        /* ── GABARIT INTERNE ──────────────────────────────────────────────
           Les établissements repris d'annuaires n'ont NI thème NI copie de
           gabarit : leur site est rendu à la volée depuis leurs données, par
           un fichier de vue unique partagé par tous ([[GabaritInterne]]).
           C'est ce qui évite de recopier un demi-mégaoctet de HTML par
           établissement dans `etablissement_templates` et `cms_pages`.

           Le test passe AVANT la résolution du thème, et avant la
           prévisualisation : il n'y a rien à prévisualiser sur un site qui
           n'a pas de contenu enregistré. Dès qu'un vrai gabarit est installé
           — l'établissement devient client — `site_interne` repasse à 0 et
           le site reprend le chemin normal, sans rien perdre. */
        if (GabaritInterne::actif($etablissement)) {
            return $this->renderGabaritInterne();
        }

        // Vérifier le paramètre preview_theme dans l'URL (GET)
        $previewThemeSlug = $request->query('preview_theme');
        
        if ($previewThemeSlug) {
            // Chercher le thème par slug (sans condition d'établissement)
            $previewTheme = Theme::where('slug', $previewThemeSlug)->first();
            
            if ($previewTheme) {
                $this->previewMode = true;
                // Stocker en session pour les pages suivantes
                session([
                    'theme_preview_mode' => true,
                    'preview_theme_id' => $previewTheme->id,
                    'preview_theme_slug' => $previewTheme->slug
                ]);
                $theme = $previewTheme;
            } else {
                $theme = $this->getThemeToUse();
            }
        } 
        // Vérifier la session
        elseif (session()->has('theme_preview_mode') && session('theme_preview_mode') === true) {
            $this->previewMode = true;
            $previewThemeId = session('preview_theme_id');
            if ($previewThemeId) {
                $previewTheme = Theme::find($previewThemeId);
                if ($previewTheme) {
                    $theme = $previewTheme;
                } else {
                    $this->previewMode = false;
                    session()->forget(['theme_preview_mode', 'preview_theme_id', 'preview_theme_slug']);
                    $theme = $this->getThemeToUse();
                }
            } else {
                $theme = $this->getThemeToUse();
            }
        } 
        else {
            $theme = $this->getThemeToUse();
        }
        
        if (!$theme) {
            return $this->renderNoThemeLanding('Aucun thème actif ou installé pour cet établissement.');
        }
        
        // Récupérer la page d'accueil
        $page = $this->getHomePage();
        
        if (!$page) {
            $page = $this->createDefaultHomePage();
        }
        
        return $this->renderTheme($theme, $page, $this->previewMode);
    }

    /**
     * Nettoyer le mode prévisualisation
     */
    public function clearPreview(Request $request, $etablissementId)
    {
        $etablissement = Etablissement::findOrFail($etablissementId);

        // Nettoyer la session
        session()->forget(['theme_preview_mode', 'preview_theme_id', 'preview_theme_slug', 'preview_page_id', 'quick_preview']);

        // Rediriger vers la page d'accueil sans paramètre
        return redirect()->route('cms.company.home', ['etablissementId' => $etablissement->id]);
    }

    /**
     * SHELL PLATEFORME — affiche le site de l'établissement DANS GoExploria
     * Business : Header GoExploria + iframe (site isolé) + Footer GoExploria.
     *
     * Le site de l'établissement est chargé dans une iframe same-origin
     * (route `cms.company.embed`) : isolation totale du CSS/JS/CDN du template
     * vis-à-vis de la plateforme. Hauteur pilotée par postMessage (voir la vue
     * cms::web.embed.platform-shell + le partial child-bridge).
     */
    public function platformSite(Request $request, $etablissementId, ?string $embedSrc = null, ?string $shellTitle = null)
    {
        $etablissement = Etablissement::findOrFail($etablissementId);

        // Sites multilingues : l'iframe charge le site dans la langue de
        // l'adresse (/company/{id}/en/... → /company/{id}/en/embed).
        $langues = LanguesSite::pour($etablissement->id);
        $gxLangue = $this->langueCourante($request, $langues);
        $embedSrc = $this->urlEnLangue(
            $embedSrc ?? route('cms.company.embed', ['etablissementId' => $etablissement->id]),
            $gxLangue,
            $langues
        );
        $gxAlternates = $this->alternatesLangues($request, $langues);

        // Sélecteur de langue de l'en-tête GoExploria (composant Header) : il
        // suit les langues PUBLIÉES par l'établissement et mène à l'adresse du
        // site dans chacune. Une seule langue publiée (ou sélecteur décoché
        // dans la Configuration) : pas de sélecteur du tout.
        $gxLanguesHeader = ['urls' => [], 'courante' => $gxLangue];
        if ($langues['selecteur'] && count($gxAlternates) > 2) {
            foreach ($langues['visibles'] as $code) {
                $gxLanguesHeader['urls'][$code] = $gxAlternates[$code];
            }
        }

        return view('cms::web.embed.platform-shell', compact(
            'etablissement', 'embedSrc', 'shellTitle', 'gxLangue', 'gxAlternates', 'gxLanguesHeader'
        ));
    }

    /* ─────────────────────────────────────────────────────────────────────
       SITES MULTILINGUES — étape 1 (adresses par langue, hreflang, sélecteur)
       Réglage : LanguesSite (cms_settings, groupe « langues »), présent en
       double admin/front. Le segment /{langue} est validé par le middleware
       LangueSite, qui pose l'attribut `gx_langue` ; sans lui, c'est la langue
       principale. Les textes ne sont pas encore traduits (étape 2).
       ───────────────────────────────────────────────────────────────────── */

    /** Langue de la requête : segment d'adresse, sinon langue principale. */
    protected function langueCourante(Request $request, array $langues): string
    {
        $langue = (string) $request->attributes->get('gx_langue', '');

        return LanguesSite::estVisible($langues, $langue) ? $langue : $langues['principale'];
    }

    /** Ajoute (ou retire) le préfixe de langue au chemin d'une URL du site. */
    protected function urlEnLangue(string $url, string $langue, array $langues): string
    {
        $parties = parse_url($url);
        if ($parties === false || ! isset($parties['path'])) {
            return $url;
        }

        $chemin = LanguesSite::prefixer($parties['path'], $langue, $langues);
        if ($chemin === $parties['path']) {
            return $url;
        }

        $debut = isset($parties['host'])
            ? ($parties['scheme'] ?? 'https') . '://' . $parties['host'] . (isset($parties['port']) ? ':' . $parties['port'] : '')
            : '';

        return $debut . $chemin
            . (isset($parties['query']) ? '?' . $parties['query'] : '')
            . (isset($parties['fragment']) ? '#' . $parties['fragment'] : '');
    }

    /**
     * Versions de la page courante dans chaque langue publiée (hreflang),
     * plus x-default (langue principale). Adresse PUBLIQUE : un chemin
     * d'iframe (/embed) est ramené à la page qu'il sert. Vide pour un site
     * à une seule langue.
     */
    protected function alternatesLangues(Request $request, array $langues): array
    {
        if (! LanguesSite::estMultilingue($langues)) {
            return [];
        }

        $chemin = LanguesSite::sansLangue('/' . ltrim($request->path(), '/'));
        $chemin = (string) preg_replace('#/embed/?$#', '', $chemin);
        if (! preg_match('#^/company/(\d+)#', $chemin, $m)) {
            return [];
        }

        // Adresse CANONIQUE, avec le slug de l'entreprise : celle que le
        // visiteur voit (/company/2/bouchard → /company/2/en/bouchard). Le
        // contenu de l'iframe (/embed) n'a pas de slug : on le reconstitue.
        try {
            $etablissement = ($this->etablissement && (int) $this->etablissement->id === (int) $m[1])
                ? $this->etablissement
                : Etablissement::find((int) $m[1]);
            if ($etablissement) {
                if (preg_match('#^/company/\d+/?$#', $chemin)) {
                    $chemin = '/company/' . $etablissement->id . '/' . \Vendor\Cms\Support\SiteSlug::pourEtablissement($etablissement);
                } elseif (preg_match('#^/company/\d+/page/([^/]+)/?$#', $chemin, $p)) {
                    $chemin = \Vendor\Cms\Support\SiteSlug::cheminPage($etablissement, $p[1]);
                }
            }
        } catch (\Throwable $e) {
            // adresse gardée telle quelle
        }

        $liens = [];
        foreach ($langues['visibles'] as $code) {
            $liens[$code] = url(LanguesSite::prefixer($chemin, $code, $langues));
        }
        $liens['x-default'] = $liens[$langues['principale']];

        return $liens;
    }

    /**
     * Étape 2 : remplace les textes étiquetés (data-gx-t / data-gx-ta) par
     * leur traduction dans la langue de l'adresse, ainsi que le titre et la
     * description de la page. Une seule requête ; un texte sans traduction
     * garde la langue principale. Langue principale : rien n'est fait.
     *
     * @return array{0: mixed, 1: array}
     */
    protected function appliquerTraductions($html, array $seoContext): array
    {
        if (! is_string($html) || $html === '' || ! $this->etablissement) {
            return [$html, $seoContext];
        }

        try {
            $id = (int) $this->etablissement->id;
            $langues = LanguesSite::pour($id);
            $langue = $this->langueCourante(request(), $langues);

            if ($langue === $langues['principale'] || ! \Vendor\Cms\Models\Traduction::disponible()) {
                return [$html, $seoContext];
            }

            $cles = [];
            foreach (\Vendor\Cms\Support\Traductions\TextesHtml::cles($html) as $cle) {
                $cles[] = $cle;
                foreach (\Vendor\Cms\Support\Traductions\TextesHtml::ATTRIBUTS as $attribut) {
                    $cles[] = $cle . '@' . $attribut;
                }
            }
            $pageId = (int) ($seoContext['page_id'] ?? 0);
            if ($pageId) {
                foreach (['title', 'seo_title', 'seo_description'] as $champ) {
                    $cles[] = 'p' . $pageId . '@' . $champ;
                }
            }
            if (! $cles) {
                return [$html, $seoContext];
            }

            $traductions = [];
            foreach (array_chunk($cles, 500) as $lot) {
                $traductions += \Vendor\Cms\Models\Traduction::where('etablissement_id', $id)
                    ->where('langue', $langue)
                    ->whereIn('cle', $lot)
                    ->pluck('texte', 'cle')
                    ->all();
            }
            if (! $traductions) {
                return [$html, $seoContext];
            }

            $html = \Vendor\Cms\Support\Traductions\TextesHtml::appliquer($html, $traductions);

            // Titre et description de la page.
            if ($pageId) {
                $titreSeo = trim((string) ($traductions['p' . $pageId . '@seo_title'] ?? ''));
                $titre = trim((string) ($traductions['p' . $pageId . '@title'] ?? ''));
                $description = trim((string) ($traductions['p' . $pageId . '@seo_description'] ?? ''));
                $siteName = (string) ($seoContext['site_name'] ?? '');

                $nouveauTitre = $titreSeo !== '' ? $titreSeo
                    : (($titre !== '' && empty($seoContext['is_home'])) ? trim($siteName . ' | ' . $titre, ' |') : '');

                foreach (['title' => $nouveauTitre, 'description' => $description] as $champ => $valeur) {
                    if ($valeur === '') {
                        continue;
                    }
                    // Les données de partage suivent, sauf si elles avaient
                    // été saisies à part.
                    $og = 'og_' . $champ;
                    if (! isset($seoContext[$og]) || $seoContext[$og] === ($seoContext[$champ] ?? null)) {
                        $seoContext[$og] = $valeur;
                    }
                    $seoContext[$champ] = $valeur;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Traductions du site : ' . $e->getMessage());
        }

        return [$html, $seoContext];
    }

    /**
     * Applique la langue au HTML d'une page d'établissement : attribut `lang`,
     * balises hreflang, liens internes préfixés, sélecteur de langue.
     */
    protected function appliquerLangue($html)
    {
        if (! is_string($html) || $html === '' || ! $this->etablissement) {
            return $html;
        }

        try {
            $request = request();
            $langues = LanguesSite::pour($this->etablissement->id);
            $langue = $this->langueCourante($request, $langues);
            $id = (int) $this->etablissement->id;

            // 1) <html lang="…">
            if (preg_match('/<html\b[^>]*>/i', $html, $m)) {
                $balise = preg_match('/\slang\s*=/i', $m[0])
                    ? preg_replace('/\slang\s*=\s*(["\'])[^"\']*\1/i', ' lang="' . $langue . '"', $m[0])
                    : substr($m[0], 0, -1) . ' lang="' . $langue . '">';
                $html = substr_replace($html, $balise, strpos($html, $m[0]), strlen($m[0]));
            }

            if (! LanguesSite::estMultilingue($langues)) {
                return $html;
            }

            // 2) Liens vers les pages du site : préfixés dans la langue
            //    courante (accueil, /site, /embed, /page/…). Les autres routes
            //    (boutique, contact…) n'existent pas par langue.
            //    ⚠ AVANT hreflang et sélecteur, dont les liens visent
            //    volontairement les autres langues.
            if ($langue !== $langues['principale']) {
                $motifLangues = LanguesSite::motif();
                // Accueil (avec ou sans slug d'entreprise), /site, /embed,
                // /page/… ; jamais les segments réservés (produits, contact…).
                $internes = LanguesSite::ROUTES_INTERNES;
                $html = preg_replace_callback(
                    '#(href\s*=\s*["\'])((?:https?://[^/"\']+)?/company/' . $id . ')(?!/(?:' . $motifLangues . ')(?=[/"\'?\#]))((?:/(?:page/[^"\'?\#]*|site|embed|(?!(?:' . $internes . ')(?=[/"\'?\#]))[A-Za-z0-9\-]+))?/?)(?=["\'?\#])#i',
                    static fn ($m) => $m[1] . $m[2] . '/' . $langue . $m[3],
                    $html
                );
            }

            // 3) hreflang
            $alternates = $this->alternatesLangues($request, $langues);
            if ($alternates && stripos($html, 'hreflang=') === false && ($pos = stripos($html, '</head>')) !== false) {
                $bloc = '';
                foreach ($alternates as $code => $url) {
                    $bloc .= '<link rel="alternate" hreflang="' . e($code) . '" href="' . e($url) . '">' . "\n";
                }
                $html = substr($html, 0, $pos) . $bloc . substr($html, $pos);
            }

            // 4) Sélecteur de langue
            if ($langues['selecteur']) {
                $html = $this->injecterSelecteurLangues($html, $langues, $langue, $alternates);
            }
        } catch (\Throwable $e) {
            Log::warning('Langues du site : ' . $e->getMessage());
        }

        return $html;
    }

    /**
     * Sélecteur de langue : remplit un élément `data-gx-langues` placé dans
     * le gabarit, sinon s'affiche en bas à gauche. Les liens ouvrent la page
     * ENTIÈRE (target _top) : le shell GoExploria reprend la langue.
     */
    protected function injecterSelecteurLangues(string $html, array $langues, string $langue, array $alternates): string
    {
        if (! $alternates) {
            return $html;
        }

        $liens = '';
        foreach ($langues['visibles'] as $code) {
            $actif = $code === $langue;
            $liens .= '<a href="' . e($alternates[$code]) . '" target="_top" hreflang="' . $code . '" lang="' . $code . '"'
                . ' title="' . e(LanguesSite::LANGUES[$code]) . '"'
                . ($actif ? ' aria-current="true" class="is-active"' : '') . '>'
                . e(LanguesSite::DRAPEAUX[$code]) . '</a>';
        }

        $style = '<style id="gx-langues-style">'
            . '.gx-langues{display:inline-flex;gap:2px;align-items:center;font:600 12px/1 system-ui,sans-serif;}'
            . '.gx-langues a{padding:6px 8px;border-radius:6px;color:inherit;text-decoration:none;opacity:.75;}'
            . '.gx-langues a:hover{opacity:1;}'
            . '.gx-langues a.is-active{opacity:1;background:rgba(0,0,0,.08);}'
            . '.gx-langues--flottant{position:fixed;left:16px;bottom:16px;z-index:9990;background:#fff;color:#1e293b;'
            . 'padding:4px;border-radius:10px;box-shadow:0 4px 18px rgba(0,0,0,.18);}'
            . '</style>';

        // Emplacement prévu par le gabarit : son contenu est remplacé.
        $place = false;
        $html = preg_replace_callback(
            '#(<([a-z][a-z0-9]*)\b[^>]*\bdata-gx-langues\b[^>]*>)(.*?)(</\2>)#is',
            static function ($m) use ($liens, &$place) {
                $place = true;
                $ouvrante = preg_match('/\bclass\s*=\s*"/i', $m[1])
                    ? preg_replace('/\bclass\s*=\s*"/i', 'class="gx-langues ', $m[1], 1)
                    : substr($m[1], 0, -1) . ' class="gx-langues">';

                return $ouvrante . $liens . $m[4];
            },
            $html,
            1
        );

        // Sans emplacement prévu : pastille flottante, SAUF dans l'iframe du
        // shell GoExploria, qui affiche déjà le sélecteur dans la page parente
        // (un élément fixe dans l'iframe resterait au bas du document).
        $dansShell = $this->requeteDansIframe(request()) || preg_match('#/embed/?$#', request()->path());
        if (! $place && $dansShell) {
            return $this->insererAvantFinBody($html, $style);
        }

        $bloc = $style . ($place ? '' : '<nav class="gx-langues gx-langues--flottant" aria-label="Langue du site">' . $liens . '</nav>');

        return $this->insererAvantFinBody($html, $bloc);
    }

    /**
     * CONTENU DE L'IFRAME — rend le site de l'établissement en mode
     * « embarqué » : identique à la page d'accueil publique, mais
     *   1) sans le chrome plateforme (Header/menu GoExploria), fourni par le
     *      shell parent — piloté par la variable partagée `embedInPlatform` ;
     *   2) avec le pont de hauteur (child-bridge) injecté avant </body>.
     */
    public function embed(Request $request, $etablissementId)
    {
        // Signale à toutes les vues incluses de masquer le chrome plateforme.
        View::share('embedInPlatform', true);

        // Rendu BRUT du site (thème actif ou landing de repli). On appelle
        // renderSite() et NON home() : home() rend désormais le shell, ce qui
        // provoquerait une récursion shell → iframe → shell.
        $response = $this->renderSite($request, $etablissementId);

        // Injecte le pont de hauteur côté enfant juste avant </body>.
        try {
            $content = method_exists($response, 'getContent') ? $response->getContent() : null;

            // buildResponse() pose désormais le pont sur TOUTE page
            // d'établissement. Ce filet ne sert plus que pour un chemin de
            // rendu qui ne passerait pas par lui ; il ne doit surtout pas en
            // poser un second, deux ponts se disputant la hauteur annoncée.
            if (is_string($content) && $content !== ''
                && strpos($content, "CHANNEL = 'gx-embed'") === false) {
                $pos = strripos($content, '</body>');
                if ($pos !== false) {
                    $bridge = view('cms::web.embed.partials.child-bridge')->render();
                    $content = substr($content, 0, $pos) . $bridge . substr($content, $pos);
                    $response->setContent($content);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Embed height-bridge injection failed: ' . $e->getMessage());
        }

        return $response;
    }

    /**
     * Affiche une page avec le thème
     */
    public function showPage(Request $request, $etablissementId, $slug, $siteSlug = null)
    {
        // Déjà dans l'iframe du shell : contenu brut (pas de shell imbriqué).
        if ($this->requeteDansIframe($request)) {
            return $this->embedPage($request, $etablissementId, $slug);
        }

        $etablissement = Etablissement::findOrFail($etablissementId);

        $page = Page::where('etablissement_id', $etablissement->id)
            ->where('slug', $slug)
            ->where('status', 'published')
            ->first();

        if (!$page) {
            abort(404, 'Page non trouvée');
        }

        // Adresse canonique : /company/{id}/page/{page}/{slug-entreprise}.
        // L'ancienne forme (sans slug) ou un ancien slug redirige (301) vers
        // elle, en gardant la query string (preview_theme…).
        $slugEntreprise = \Vendor\Cms\Support\SiteSlug::pourEtablissement($etablissement);
        if ($siteSlug !== $slugEntreprise) {
            $langues = LanguesSite::pour($etablissement->id);
            $cible = LanguesSite::prefixer(
                \Vendor\Cms\Support\SiteSlug::cheminPage($etablissement, $slug),
                $this->langueCourante($request, $langues),
                $langues
            );
            $query = $request->getQueryString();

            return redirect()->to($cible . ($query ? '?' . $query : ''), 301);
        }

        // Comme l'accueil : header + barre latérale + footer GoExploria
        // globaux, la page personnalisée étant rendue isolée dans l'iframe.
        $siteName = function_exists('get_site_name') ? get_site_name($etablissement->id) : $etablissement->name;

        return $this->platformSite(
            $request,
            $etablissementId,
            route('cms.company.page.embed', ['etablissementId' => $etablissement->id, 'slug' => $slug]),
            trim(($page->title ?? '') . ' | ' . $siteName, ' |')
        );
    }

    /**
     * CONTENU DE L'IFRAME d'une page personnalisée : même rendu que la page
     * publique, sans le chrome plateforme (fourni par le shell parent).
     */
    public function embedPage(Request $request, $etablissementId, $slug)
    {
        View::share('embedInPlatform', true);

        return $this->renderPage($etablissementId, $slug);
    }

    /**
     * Rendu BRUT d'une page personnalisée (thème classique ou page CMS).
     */
    protected function renderPage($etablissementId, $slug)
    {
        $etablissement = Etablissement::findOrFail($etablissementId);
        $this->etablissement = $etablissement;

        $page = Page::where('etablissement_id', $this->etablissement->id)
            ->where('slug', $slug)
            ->where('status', 'published')
            ->first();

        if (!$page) {
            /* Gabarit interne : l'établissement n'a AUCUNE page enregistrée —
               c'est le principe même. Une adresse de page venue d'un vieux
               lien ou d'un index de moteur ne doit pas finir en 404 : tout le
               site tient sur une seule page, on y renvoie. */
            if (GabaritInterne::actif($etablissement)) {
                return redirect()->route('cms.company.home', [
                    'etablissementId' => $etablissement->id,
                ], 301);
            }

            abort(404, 'Page non trouvée');
        }

        $theme = $this->getThemeToUse();

        // Établissement sur thème classique (cms_themes) : rendu via le thème disque.
        if ($theme) {
            return $this->renderTheme($theme, $page);
        }

        // Établissement sur templates CMS (pas de cms_theme, ex. éditeur GrapesJS/VvvebJS) :
        // afficher le contenu enregistré de la page, enveloppé du header/footer du template.
        return $this->renderCmsPageFallback($page);
    }

    /**
     * Rendu de repli d'une page CMS pour les établissements qui utilisent les
     * templates (aucun cms_theme actif) : affiche le contenu éditeur ($page->content)
     * entouré des régions header/footer configurées (cms_header_footers).
     */
    protected function renderCmsPageFallback(Page $page)
    {
        $content = (string) ($page->content ?? '');
        if (method_exists($this, 'injectDynamicContent')) {
            $content = $this->injectDynamicContent($content);
        }

        // Même traitement que sur la page d'accueil : une page intérieure peut
        // elle aussi porter une grille produits ou rayons.
        $etablissementId = $this->etablissement->id ?? null;
        $content = \Vendor\Cms\Support\TemplateProducts::hydrate($content, $etablissementId);
        $content = \Vendor\Cms\Support\TemplateCategories::hydrate($content, $etablissementId);
        // Chiffres de la boutique (`data-gx-stat`) : produits, rayons, commandes, clients.
        $content = \Vendor\Cms\Support\TemplateStats::hydrate($content, $etablissementId);
        $content = \Vendor\Cms\Support\TemplateActivities::hydrate($content, $etablissementId);
        // Articles de l'onglet Blog (`data-gx-posts`).
        $content = \Vendor\Cms\Support\TemplatePosts::hydrate($content, $etablissementId);
        // Forfaits de l'onglet Immobilier (`data-gx-forfaits`).
        $content = \Vendor\Cms\Support\TemplateForfaits::hydrate($content, $etablissementId);
        // Lieux de la carte GoExploria autour de l'établissement (`data-gx-nearby`).
        $content = \Vendor\Cms\Support\TemplateNearby::hydrate($content, $etablissementId);

        // EN DERNIER : retire les parties qui n'ont rien à montrer
        // (`data-gx-requiert="produits|blog"`). Après les grilles, pour que
        // leurs cartes de démonstration ne survivent pas à un catalogue vide ;
        // uniquement ici, au rendu public — dans l'éditeur, ces sections
        // doivent rester visibles et modifiables.
        $content = \Vendor\Cms\Support\TemplateConditions::appliquer($content, $etablissementId);

        $html = view('cms::web.fallback.cms-page', [
            'etablissement' => $this->etablissement,
            'page' => $page,
            'content' => $content,
            'brandLogoUrl' => function_exists('get_logo_url') ? get_logo_url($this->etablissement->id) : null,
        ])->render();

        // Passe par buildResponse() — et non plus par un view() direct — pour
        // que ces pages reçoivent, comme la page d'accueil, le tiroir panier et
        // les balises SEO. Sans cela, un « Ajouter au panier » posé sur une page
        // intérieure n'avait aucun panier pour l'accueillir.
        return $this->buildResponse($html, $this->buildSeoContext($page));
    }

    /**
     * Affiche le detail public d'un article de blog d'etablissement.
     */
    public function showBlogPost(Request $request, $etablissementId, $slug)
    {
        $etablissement = Etablissement::findOrFail($etablissementId);
        $this->etablissement = $etablissement;

        if (function_exists('is_blog_enabled') && !is_blog_enabled($etablissement->id)) {
            abort(404, 'Blog non disponible');
        }

        $post = BlogPost::query()
            ->where('etablissement_id', $etablissement->id)
            ->where('slug', $slug)
            ->published()
            ->firstOrFail();

        $relatedPosts = BlogPost::query()
            ->where('etablissement_id', $etablissement->id)
            ->where('id', '!=', $post->id)
            ->published()
            ->orderByDesc('is_featured')
            ->orderByDesc('published_at')
            ->orderByDesc('created_at')
            ->limit(3)
            ->get()
            ->map(function (BlogPost $related) {
                $image = $this->resolveLandingAssetUrl($related->featured_image ?: $related->og_image_url);

                return [
                    'title' => $related->display_title,
                    'excerpt' => trim((string) ($related->excerpt ?: Str::limit(strip_tags((string) $related->content), 120))),
                    'image' => $image,
                    'date' => optional($related->published_at ?: $related->created_at)->translatedFormat('j M Y'),
                    'url' => $this->resolveLandingBlogUrl($related),
                ];
            })
            ->values();

        return view('cms::web.fallback.blog-detail', [
            'etablissement' => $etablissement,
            'post' => $post,
            'relatedPosts' => $relatedPosts,
            'featuredImageUrl' => $this->resolveLandingAssetUrl($post->featured_image ?: $post->og_image_url),
            'brandLogoUrl' => function_exists('get_logo_url') ? get_logo_url($etablissement->id) : null,
            'backUrl' => route('cms.company.home', ['etablissementId' => $etablissement->id]) . '#blog',
        ]);
    }

    /**
     * Prévisualisation publique d'un thème (sans authentification)
     */
    public function publicPreview(Request $request, $etablissementId, $id)
    {
        $etablissement = Etablissement::findOrFail($etablissementId);
        $this->etablissement = $etablissement;
        
        $theme = Theme::findOrFail($id);
        
        // Stocker en session pour la prévisualisation
        session([
            'theme_preview_mode' => true,
            'preview_theme_id' => $theme->id,
            'preview_theme_slug' => $theme->slug
        ]);
        
        // Récupérer la page d'accueil
        $page = $this->getHomePage();
        
        if (!$page) {
            $page = $this->createDefaultHomePage();
        }
        
        return $this->renderTheme($theme, $page, true);
    }

    /**
     * Prévisualisation d'une page avec un thème spécifique
     */
    public function previewPage(Request $request, $etablissementId, $themeId, $pageId)
    {
        $etablissement = Etablissement::findOrFail($etablissementId);
        $this->etablissement = $etablissement;
        
        $theme = Theme::findOrFail($themeId);
        $page = Page::findOrFail($pageId);
        
        return $this->renderTheme($theme, $page, true);
    }

    /**
     * Liste des thèmes disponibles pour l'établissement
     */
    public function index(Request $request, $etablissementId)
    {
        $etablissement = Etablissement::findOrFail($etablissementId);
        $this->etablissement = $etablissement;
        
        // Récupérer les thèmes liés à l'établissement
        $themes = $etablissement->themes()
            ->orderByPivot('is_active', 'desc')
            ->orderBy('created_at', 'desc')
            ->get();
        
        $activeTheme = $etablissement->themes()
            ->wherePivot('is_active', true)
            ->first();
        
        return view('cms::web.themes.index', compact('themes', 'activeTheme', 'etablissement'));
    }

    /**
     * Détails d'un thème
     */
    public function show(Request $request, $etablissementId, $id)
    {
        $etablissement = Etablissement::findOrFail($etablissementId);
        $this->etablissement = $etablissement;
        
        $theme = Theme::findOrFail($id);
        
        $screenshots = $this->getThemeScreenshots($theme);
        $config = $this->getThemeConfig($theme);
        
        return view('cms::web.themes.show', compact('theme', 'screenshots', 'config', 'etablissement'));
    }

    /**
     * Aperçu rapide d'un thème
     */
    public function quickPreview(Request $request, $etablissementId, $id)
    {
        $etablissement = Etablissement::findOrFail($etablissementId);
        $this->etablissement = $etablissement;
        
        $theme = Theme::findOrFail($id);
        
        // Récupérer le contenu de démonstration
        $demoContent = $this->getDemoContent($theme);
        
        return $this->renderTheme($theme, null, true, $demoContent);
    }

    // App\Http\Controllers\PageWithIframeController.php
    public function preview($etablissementId)
    {
        $etablissement = Etablissement::findOrFail($etablissementId);
        return view('cms::page-with-iframe', compact('etablissement'));
    }

    /**
     * Fichier d'un dossier d'assets, ou null.
     *
     * L'adresse demandée est résolue sur le disque PUIS comparée au dossier :
     * « ../ » (même encodé) permettait de lire n'importe quel fichier du serveur.
     */
    private function fichierDansDossier(string $dossier, string $chemin): ?string
    {
        if (str_contains($chemin, "\0")) {
            return null;
        }

        $dossier = realpath($dossier);
        $fichier = $dossier ? realpath($dossier . DIRECTORY_SEPARATOR . $chemin) : false;

        return $fichier && is_file($fichier) && str_starts_with($fichier, $dossier . DIRECTORY_SEPARATOR)
            ? $fichier
            : null;
    }

    /**
 * Assets du thème (CSS, JS, images)
 */
public function asset($etablissementId, $themeId, $path)
{
    try {
        $theme = Theme::findOrFail($themeId);

        $fullPath = null;
        if (ctype_digit((string) $etablissementId)) {
            $fullPath = $this->fichierDansDossier(storage_path("app/public/cms/themes/{$etablissementId}/{$theme->slug}/assets"), $path);
        }
        $fullPath ??= $this->fichierDansDossier(storage_path("app/public/cms/themes/{$theme->slug}/assets"), $path);

        if (!$fullPath) {
            abort(404);
        }
        
        $file = File::get($fullPath);
        $mimeType = \App\Support\TypeFichier::pour($fullPath);
        $cacheControl = 'public, max-age=31536000, immutable';
        
        return response($file, 200, [
            'Content-Type' => $mimeType,
            'Content-Length' => File::size($fullPath),
            'Cache-Control' => $cacheControl,
        ]);
        
    } catch (\Exception $e) {
        Log::error('Theme asset error: ' . $e->getMessage());
        abort(404);
    }
}
    /**
     * Téléchargement d'un thème
     */
    public function download(Request $request, $etablissementId, $id)
    {
        $etablissement = Etablissement::findOrFail($etablissementId);
        $this->etablissement = $etablissement;
        
        $theme = Theme::findOrFail($id);
        
        $themePath = $this->getThemePath($theme);
        
        if (!File::exists($themePath)) {
            abort(404, 'Dossier du thème introuvable');
        }
        
        $zipFile = tempnam(sys_get_temp_dir(), 'theme_') . '.zip';
        $zip = new \ZipArchive();
        
        if ($zip->open($zipFile, \ZipArchive::CREATE) !== true) {
            abort(500, 'Impossible de créer l\'archive');
        }
        
        $this->addDirectoryToZip($zip, $themePath, '');
        $zip->close();
        
        return response()->download($zipFile, $theme->slug . '.zip')->deleteFileAfterSend(true);
    }

    /**
     * Sitemap XML
     */
    public function sitemap(Request $request, $etablissementId)
    {
        $etablissement = Etablissement::findOrFail($etablissementId);
        $this->etablissement = $etablissement;
        
        $pages = Page::where('etablissement_id', $this->etablissement->id)
            ->where('status', 'published')
            ->where('visibility', 'public')
            ->orderBy('updated_at', 'desc')
            ->get();
        
        $sitemap = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $sitemap .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        
        // Page d'accueil
        $sitemap .= '  <url>' . "\n";
        $sitemap .= '    <loc>' . e(url('/company/' . $etablissement->id)) . '</loc>' . "\n";
        $sitemap .= '    <priority>1.0</priority>' . "\n";
        $sitemap .= '  </url>' . "\n";
        
        foreach ($pages as $page) {
            $sitemap .= '  <url>' . "\n";
            $sitemap .= '    <loc>' . e(url(\Vendor\Cms\Support\SiteSlug::cheminPage($etablissement, $page->slug))) . '</loc>' . "\n";
            $sitemap .= '    <lastmod>' . $page->updated_at->format('Y-m-d') . '</lastmod>' . "\n";
            $sitemap .= '    <priority>0.8</priority>' . "\n";
            $sitemap .= '  </url>' . "\n";
        }
        
        $sitemap .= '</urlset>';
        
        return response($sitemap, 200, [
            'Content-Type' => 'application/xml',
            'Cache-Control' => 'public, max-age=3600'
        ]);
    }

    /**
     * Robots.txt
     */
    public function robots(Request $request, $etablissementId)
    {
        $etablissement = Etablissement::findOrFail($etablissementId);
        $this->etablissement = $etablissement;
        
        $content = "User-agent: *\n";
        $content .= "Allow: /\n";
        $content .= "Sitemap: " . url('/company/' . $etablissement->id . '/sitemap.xml') . "\n";
        
        // Disallow admin paths
        $content .= "Disallow: /admin/\n";
        $content .= "Disallow: /login\n";
        
        return response($content, 200, [
            'Content-Type' => 'text/plain',
            'Cache-Control' => 'public, max-age=86400'
        ]);
    }

    // ============================================
    // MÉTHODES PRIVÉES
    // ============================================

    /**
 * Rendu du thème
 */
protected function renderTheme($theme, $page = null, $preview = false, $demoContent = null)
{
    $cacheKey = $this->getCacheKey($theme, $page);
    
    if (!$preview && config('cms.cache_pages', false) && Cache::has($cacheKey)) {
        $html = Cache::get($cacheKey);
        return $this->buildResponse($html, $this->buildSeoContext($page, $preview));
    }
    
    // Récupérer le chemin du thème avec l'ID de l'établissement
    $themePath = $this->getThemePath($theme);
    
    if (!$themePath || !File::exists($themePath)) {
        return $this->renderFallback("Le thème '{$theme->name}' est introuvable. Chemin: {$themePath}");
    }
    
    $layoutFile = $themePath . '/layout.blade.php';
    
    if (!File::exists($layoutFile)) {
        return $this->renderFallback("Le fichier layout.blade.php est manquant.");
    }
    
    try {
        // Enregistrer le namespace avec le chemin complet
        View::addNamespace('theme', $themePath);
        View::addNamespace('theme_' . $theme->slug, $themePath);
        
        // Supporte aussi les themes qui utilisent @include('partials.header') sans namespace.
        $finder = View::getFinder();
        if (method_exists($finder, 'prependLocation')) {
            $finder->prependLocation($themePath);
        } else {
            $finder->addLocation($themePath);
        }
        
        $viewData = $this->prepareViewData($theme, $page, $preview, $demoContent);
        
        // 🔥 CORRECTION ICI 🔥
        // Déterminer quelle vue utiliser en fonction de la page
        // if ($page && $page->slug === 'home') {
            // Page d'accueil : utiliser home.blade.php
        //     $view = 'theme::pages.home';
        // } 
        if ($page) {
            // Autres pages : utiliser page.blade.php
            $view = 'theme::pages.page';
        } else {
            // Fallback : utiliser layout directement
            $view = 'theme::layout';
        }
        
        // Vérifier si la vue existe, sinon fallback
        if (!View::exists($view)) {
            \Log::warning('View not found: ' . $view . ', using layout fallback');
            $view = 'theme::layout';
        }
        
        $html = view($view, $viewData)->render();
        
        if (!$preview && config('cms.cache_pages', false)) {
            Cache::put($cacheKey, $html, now()->addMinutes(config('cms.page_cache_lifetime', 60)));
        }
        
        return $this->buildResponse($html, $this->buildSeoContext($page, $preview));
        
    } catch (\Exception $e) {
        Log::error('Theme rendering error: ' . $e->getMessage(), [
            'theme' => $theme->name,
            'path' => $themePath,
            'exception' => $e
        ]);
        
        return $this->renderFallback("Erreur de rendu: " . $e->getMessage());
    }
}

    /**
     * Enregistre le namespace du thème
     */
    protected function registerThemeNamespace($theme, $themePath)
    {
        View::addNamespace('theme', $themePath);
        View::addNamespace('theme_' . $theme->slug, $themePath);
    }

    /**
     * Prépare les données pour la vue - CORRIGÉ
     */
    protected function prepareViewData($theme, $page, $preview = false, $demoContent = null)
    {
        // Récupérer tous les paramètres de l'établissement
        $settings = [];
        $allSettings = Setting::where('etablissement_id', $this->etablissement->id)->get();
        
        foreach ($allSettings as $setting) {
            $settings[$setting->key] = $setting->value;
        }
        
        return [
            'theme' => $theme,
            'page' => $page,
            'content' => $demoContent ?? ($page ? $page->content : ''),
            'etablissement' => $this->etablissement,
            'settings' => $settings,
            'menu' => $this->getMenu(),
            'sliderMedia' => $this->getSliderMedia(),
            'previewMode' => $preview,
            'assetBase' => url("/themes/{$theme->id}/assets"),
            'isPreview' => $preview,
        ];
    }

    /**
     * Récupère les médias slider (images + vidéos) d'un établissement.
     */
    protected function getSliderMedia()
    {
        if (!$this->etablissement) {
            return collect();
        }

        try {
            return get_slider_media($this->etablissement->id);
        } catch (\Throwable $e) {
            Log::warning('Unable to load cms slider media: ' . $e->getMessage(), [
                'etablissement_id' => $this->etablissement->id,
            ]);

            return collect();
        }
    }

    /**
     * Rendu de la vue
     */
    protected function renderView($viewData)
    {
        if (View::exists('theme::layout')) {
            return view('theme::layout', $viewData)->render();
        }
        
        if (isset($viewData['theme']) && View::exists('theme_' . $viewData['theme']->slug . '::layout')) {
            return view('theme_' . $viewData['theme']->slug . '::layout', $viewData)->render();
        }
        
        throw new \Exception('Layout not found');
    }

    /**
     * Rendu fallback
     */
    protected function renderFallback($errorMessage = null)
    {
        $html = $this->getFallbackHtml($errorMessage);
        return $this->buildResponse($html, $this->buildSeoContext(null, false));
    }

    /**
     * GABARIT INTERNE — le site d'un établissement importé, sans aucune copie.
     *
     * Les données de présentation sont celles de la landing (médias, horaires,
     * réseaux, diaporama, coordonnées) : elles existent déjà et sont lues de
     * la même façon partout. [[GabaritInterne]] y ajoute les modules de
     * l'espace entreprise — catalogue, rayons, biens, activités, articles,
     * lieux voisins — par les MÊMES requêtes que les grilles de template.
     *
     * Le reste — métadonnées, panier, fiche produit, formulaire de demande
     * d'un bien, pont du formulaire de contact, carte Maps Vidéos, pont
     * d'embarquement — est greffé par buildResponse(), exactement comme pour
     * un gabarit installé.
     */
    protected function renderGabaritInterne()
    {
        $source = GabaritInterne::source();

        /* Fichier absent ou illisible — déploiement incomplet. On ne rend pas
           une page blanche : la landing commerciale reste une page valable, et
           le message part dans le journal ([[GabaritInterne::source]]). */
        if (trim($source) === '') {
            return $this->renderNoThemeLanding(null);
        }

        $html = view('cms::web.interne.gabarit', [
            'etablissement' => $this->etablissement,
            'contenu' => $this->hydraterContenuTemplate($source),
        ])->render();

        return $this->buildResponse($html, $this->buildSeoContext(null, false));
    }

    /**
     * Render a commercial landing page when no active theme is available.
     */
    protected function renderNoThemeLanding(?string $message = null)
    {
        $data = $this->prepareNoThemeLandingData($message);
        $view = $this->resolveTemplateLandingView($data['selectedEtablissementTemplate'] ?? null);
        $html = view($view, $data)->render();

        return $this->buildResponse($html, $this->buildSeoContext(null, false));
    }

    public function videoChannel(Request $request, $etablissementId)
    {
        return redirect()->route('cms.videos.channel');
    }

    /**
     * Adresse du logo « Go Exploria My Tube », marquée par la date du
     * fichier.
     *
     * Le logo est remplacé en gardant le même nom. Sans ce marqueur,
     * les navigateurs et les relais qui tiennent déjà l'ancien
     * continueraient de le servir, et le changement passerait
     * inaperçu — y compris chez qui vient de le remplacer.
     */
    protected function urlLogoMyTube(string $fichier = 'go-exploria-my-tube-banniere.webp'): string
    {
        $chemin = public_path($fichier);
        $version = is_file($chemin) ? @filemtime($chemin) : null;

        return asset($fichier) . ($version ? ('?v=' . $version) : '');
    }

    public function globalVideoChannel(Request $request)
    {
        $videos = $this->getGlobalVideoChannelItems();
        $html = view('cms::web.fallback.landing-chaine-videos', [
            'siteName' => 'Go Exploria My Tube',
            'siteDescription' => 'Toutes les videos publiees par les etablissements GoExploria (sliders, sliders CMS, medias videos) et par les destinations (points video de leur espace Geo Maps Videos).',
            'videoChannelVideos' => $videos,
            'exploration' => $this->reperesChaineVideos(),
            'videoSearchUrl' => route('cms.videos.search'),
            /* Base des pages de vidéo : la page y ajoute l'identifiant.
               La route est /go-my-tube/{video}, donc la chaîne suivie de
               l'identifiant donne exactement l'adresse attendue. */
            'videoPageBase' => rtrim(route('cms.videos.channel'), '/'),
            'banniereMyTube' => $this->urlLogoMyTube('go-exploria-my-tube-banniere-large.webp'),
            'banniereMyTubeMobile' => $this->urlLogoMyTube('go-exploria-my-tube-banniere-mobile.webp'),
        ])->render();

        return $this->buildResponse($html, [
            'title' => 'Go Exploria My Tube',
            'description' => 'Toutes les videos publiees par les etablissements GoExploria et par les destinations.',
            'canonical' => route('cms.videos.channel'),
            'site_name' => 'GoExploria',
            'robots' => 'index, follow',
            /* Le logo sert d'image de partage : sans elle, un lien
               vers la chaine s'affiche nu sur les reseaux. */
            'image' => $this->urlLogoMyTube(),
        ]);
    }

    /**
     * Page d'une vidéo — « Go Exploria My Tube », lecture pleine page.
     *
     * L'adresse porte le `slug` de la vidéo, tiré de son titre (voir
     * poserSlugsVideos). L'ancien identifiant (`destination-point-12`,
     * `cms-media-5`…) et le rang (`global-video-3`) restent acceptés : ils
     * redirigent vers la nouvelle adresse.
     */
    public function globalVideoShow(Request $request, string $video)
    {
        $toutes = $this->getGlobalVideoChannelItems();

        $courante = $toutes->firstWhere('slug', $video)
            ?: ($toutes->firstWhere('id', $video) ?: $toutes->firstWhere('display_id', $video))
            ?: $this->videoReunie($toutes, $video);
        if (!$courante) {
            abort(404);
        }

        if ($courante['slug'] !== $video) {
            /* Le rang bouge à chaque ajout : sa redirection est provisoire. */
            return redirect()->route(
                'cms.videos.show',
                ['video' => $courante['slug']],
                $courante['display_id'] === $video ? 302 : 301
            );
        }

        /* À suivre : la même chaîne, puis la même catégorie, puis le reste. */
        $proximite = function ($v) use ($courante) {
            if (($v['channel'] ?? '') === ($courante['channel'] ?? '')) {
                return 0;
            }

            return array_intersect($v['categories'] ?? [], $courante['categories'] ?? []) !== [] ? 1 : 2;
        };
        $aSuivre = $toutes
            ->filter(fn ($v) => ($v['id'] ?? '') !== ($courante['id'] ?? ''))
            ->values()
            ->sortBy($proximite)
            ->take(12)
            ->values();

        $titre = trim((string) ($courante['title'] ?? 'Video')) ?: 'Video';
        $chaine = trim((string) ($courante['channel'] ?? '')) ?: 'Go Exploria My Tube';

        $html = view('cms::web.fallback.landing-video', [
            'siteName' => 'Go Exploria My Tube',
            'video' => $courante,
            'exploration' => $this->reperesChaineVideos(),
            'videoAutoplayUrl' => $this->videoChannelAutoplayUrl($courante),
            'videosASuivre' => $aSuivre,
            'videoChannelUrl' => route('cms.videos.channel'),
        ])->render();

        return $this->buildResponse($html, [
            'title' => $titre . ' - ' . $chaine . ' | Go Exploria My Tube',
            'description' => trim((string) ($courante['description'] ?? '')) ?: ('Video publiee par ' . $chaine . ' sur Go Exploria My Tube.'),
            'canonical' => route('cms.videos.show', ['video' => $courante['slug']]),
            'site_name' => 'Go Exploria',
            'image' => $courante['thumbnail'] ?? null,
            'og_type' => 'video.other',
            'robots' => 'index, follow',
        ]);
    }

    /**
     * Ancienne adresse d'une vidéo désormais réunie avec ses doublons : la
     * carte qui la représente. `destination-point-5100` portait la vidéo par
     * défaut de sa ville ; on lit l'adresse du point pour la retrouver.
     */
    protected function videoReunie(Collection $toutes, string $id): ?array
    {
        $reunie = $toutes->first(fn ($v) => in_array($id, $v['autres_ids'] ?? [], true));
        if ($reunie || !preg_match('/^destination-(point|video)-(\d+)$/', $id, $m)) {
            return $reunie;
        }

        try {
            $ligne = $m[1] === 'point'
                ? MapPoint::query()->active()->whereNull('etablissement_id')->find((int) $m[2])
                : \App\Models\MapPointVideo::query()->find((int) $m[2]);
        } catch (\Throwable $e) {
            return null;
        }

        if (!$ligne || trim((string) $ligne->youtube_url) === '') {
            return null;
        }

        $cle = \Vendor\Cms\Support\ExplorationVideos::cleVideo($this->makeVideoChannelItem(['url' => $ligne->youtube_url]));

        return $toutes->first(fn ($v) => \Vendor\Cms\Support\ExplorationVideos::cleVideo($v) === $cle);
    }

    /**
     * Adresse de lecture avec démarrage automatique.
     *
     * Le son est COUPÉ au départ : tous les navigateurs refusent de lancer
     * seuls une vidéo sonore, et le refus porte sur la lecture entière — sans
     * `mute`, rien ne démarre du tout. La page offre un bouton pour le rendre.
     *
     * `enablejsapi` (YouTube) permet à ce bouton de parler au lecteur par
     * postMessage ; sans lui, le son ne se rétablit que dans le lecteur.
     *
     * Un fichier local n'a pas de paramètres : c'est la balise <video> qui
     * porte `autoplay`, `muted` et `playsinline`.
     */
    protected function videoChannelAutoplayUrl(array $video): ?string
    {
        $url = trim((string) ($video['play_url'] ?? ''));
        if ($url === '') {
            return null;
        }

        $parametres = match ($video['source'] ?? 'local') {
            'youtube' => ['autoplay' => 1, 'mute' => 1, 'playsinline' => 1, 'rel' => 0, 'modestbranding' => 1, 'enablejsapi' => 1],
            'vimeo' => ['autoplay' => 1, 'muted' => 1, 'playsinline' => 1],
            'dailymotion' => ['autoplay' => 1, 'mute' => 1],
            default => [],
        };

        if ($parametres === []) {
            return $url;
        }

        return $url . (str_contains($url, '?') ? '&' : '?') . http_build_query($parametres);
    }

    /** Texte cherchable d'une vidéo : [ce qui la nomme, ce qui l'entoure]. */
    protected function textesVideo(array $video): array
    {
        $normaliser = [\App\Support\RechercheIntelligente::class, 'normaliser'];
        $reperes = $this->reperesChaineVideos();
        $categories = array_column($reperes['categories'], 'nom', 'slug');

        $autour = [
            $video['description'] ?? '', $video['source_label'] ?? '', $video['origin_label'] ?? '',
            $video['destination_name'] ?? '', $video['destination_level_label'] ?? '',
        ];
        foreach ($video['categories'] ?? [] as $slug) {
            $autour[] = $categories[$slug] ?? '';
        }
        $activites = array_column($reperes['activites'], 'nom', 'slug');
        foreach ($video['activites'] ?? [] as $slug) {
            $autour[] = $activites[$slug] ?? '';
        }
        foreach ($video['lieux'] ?? [] as $cle) {
            for ($n = 0; $cle && $n < 9; $n++) {
                $autour[] = $reperes['noeuds'][$cle]['nom'] ?? '';
                $cle = $reperes['noeuds'][$cle]['parent'] ?? null;
            }
        }

        return [
            '| ' . implode(' | ', array_map($normaliser, [$video['title'] ?? '', $video['channel'] ?? '', $video['establishment_name'] ?? ''])) . ' |',
            ' ' . $normaliser(implode(' ', $autour)) . ' ',
        ];
    }

    /** Les vidéos qui répondent à la recherche, les plus proches d'abord. */
    protected function videosTrouvees(Collection $videos, \App\Support\RechercheIntelligente $recherche): Collection
    {
        return $videos
            ->map(function ($video) use ($recherche) {
                $video['pertinence'] = round($recherche->noter(...$this->textesVideo($video)), 1);

                return $video;
            })
            ->filter(fn ($video) => $video['pertinence'] > 0)
            ->sortByDesc('pertinence')
            ->values();
    }

    protected function vocabulaireVideos(Collection $videos): array
    {
        $texte = $videos->map(fn ($video) => implode(' ', $this->textesVideo($video)))->implode(' ');

        return array_count_values(preg_split('/[\s|]+/', $texte, -1, PREG_SPLIT_NO_EMPTY));
    }

    public function globalVideoSearch(Request $request)
    {
        $query = mb_substr(trim((string) $request->query('q', '')), 0, 200);
        $channel = trim((string) $request->query('channel', 'all'));
        /* Nature du propriétaire : all | etablissement | destination. */
        $kind = trim((string) $request->query('kind', 'all'));
        $limit = max(1, min((int) $request->query('limit', 36), 90));

        $allVideos = $this->getGlobalVideoChannelItems();
        $videos = $allVideos;

        if ($kind !== '' && $kind !== 'all') {
            $videos = $videos->filter(fn ($video) => ($video['owner_kind'] ?? 'etablissement') === $kind);
        }

        /* Les pastilles se calculent AVANT le filtre par chaîne. Sinon choisir
           une chaîne renvoie une liste qui ne contient qu'elle, toutes les
           autres pastilles disparaissent, et on ne peut plus changer de chaîne
           sans repasser par « Toutes ». */
        $pourPastilles = $videos;

        if ($channel !== '' && $channel !== 'all') {
            $videos = $videos->filter(fn ($video) => strcasecmp((string) ($video['channel'] ?? ''), $channel) === 0);
        }

        /* Même lecture de la frappe que la barre de recherche du site. */
        $recherche = new \App\Support\RechercheIntelligente($query);
        $correction = null;
        if ($query !== '') {
            $candidates = $videos;
            $videos = $this->videosTrouvees($candidates, $recherche);

            /* Aucune vidéo pour tout le catalogue : peut-être un mot mal tapé. */
            if ($videos->isEmpty()) {
                $correction = $recherche->corriger($this->vocabulaireVideos($allVideos));
                if ($correction !== null) {
                    $corrigee = new \App\Support\RechercheIntelligente($correction);
                    $videos = $this->videosTrouvees($candidates, $corrigee);
                    if ($videos->isEmpty()) {
                        $correction = null;
                    } else {
                        $recherche = $corrigee;
                    }
                }
            }
        }

        $videos = $videos->values();

        return response()->json([
            'videos' => $videos->take($limit)->values(),
            'total' => $videos->count(),
            'correction' => $correction,
            'suggestions' => $this->buildGlobalVideoSuggestions($allVideos, $correction ?? $query),
            'video_suggestions' => $videos->take(6)->values(),
            'channels' => $pourPastilles
                ->groupBy('channel')
                ->map(fn ($items, $name) => [
                    'name' => $name,
                    'count' => $items->count(),
                    'kind' => $items->first()['owner_kind'] ?? 'etablissement',
                ])
                ->values(),
            'kinds' => [
                'all' => $allVideos->count(),
                'etablissement' => $allVideos->filter(fn ($v) => ($v['owner_kind'] ?? 'etablissement') === 'etablissement')->count(),
                'destination' => $allVideos->filter(fn ($v) => ($v['owner_kind'] ?? '') === 'destination')->count(),
            ],
        ]);
    }

    protected function prepareNoThemeLandingData(?string $message = null): array
    {
        $activities = $this->getEtablissementActivities();
        $activeEtablissementTemplates = $this->getActiveEtablissementTemplates();
        $selectedEtablissementTemplate = $this->selectLandingEtablissementTemplate($activeEtablissementTemplates);
        $selectedCmsTemplate = $selectedEtablissementTemplate?->template;

        $plans = Plan::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'name', 'slug', 'description', 'icon', 'price', 'currency']);

        $sliders = $this->getLandingCmsSliders();
        $defaultSliders = Slider::query()
            ->where('is_active', true)
            ->where(function ($query) {
                $query->whereNull('settings->cms_etablissement_id')
                    ->orWhere('settings->cms_etablissement_id', $this->etablissement->id);
            })
            ->orderBy('order')
            ->get();

        $ads = Media::query()
            ->where('etablissement_id', $this->etablissement->id)
            ->where('is_public', true)
            ->images()
            ->ordered()
            ->limit(10)
            ->get()
            ->map(function ($media) {
                return [
                    'id' => $media->id,
                    'name' => $media->title ?: $media->name,
                    'url' => $media->url,
                    'button_url' => $media->button_url ?: route('devis'),
                ];
            })
            ->filter(fn ($item) => !empty($item['url']))
            ->values();

        if ($sliders->isEmpty() && $defaultSliders->isNotEmpty()) {
            $sliders = $defaultSliders->values();
        }

        if ($sliders->isEmpty() && $ads->isNotEmpty()) {
            $sliders = $ads->take(5)->values()->map(function ($ad, $index) {
                $slider = new Slider();
                $slider->name = $ad['name'] ?: 'GoExploria';
                $slider->type = 'image';
                $slider->image_path = $ad['url'];
                $slider->order = $index + 1;
                $slider->button_text = 'Découvrir';
                $slider->button_url = $ad['button_url'];
                return $slider;
            });
        }

        $landingMedia = $this->getLandingMediaGroups();
        $galleryMedia = $landingMedia['main']->isNotEmpty() ? $landingMedia['main'] : $landingMedia['all'];
        $slideshowMediaGroups = $this->getLandingCmsSlideshowGroups();
        if ($slideshowMediaGroups->isEmpty()) {
            $slideshowMediaGroups = $this->buildLandingSlideshowGroups($landingMedia['all']);
        }
        $blogPosts = $this->getLandingBlogPosts();
        $cmsPageSections = $this->getActiveTemplatePageSections($activeEtablissementTemplates);
        $videoChannelVideos = $this->getLandingVideoChannelItems();

        $activitySections = $this->buildActivitySections($activities);
        $hasRestaurantActivity = $this->hasActivityKeyword($activities, [
            'restaurant', 'restaurants', 'restauration', 'alimentation', 'food', 'cuisine', 'terroir'
        ]);
        $coordinates = $this->resolveEtablissementCoordinates();

        $restaurantSection = [
            'name' => 'Restaurant',
            'headline' => 'Expériences culinaires et terroir en vedette',
            'items' => [
                'Menus vedettes, ambiance et storytelling de marque.',
                'Promotions ciblées et mise en avant de vos spécialités.',
                'Parcours client orienté réservation et demande de devis.',
            ],
            'cta' => route('devis'),
        ];

        $workingHoursFallback = [
            ['day' => 'Lundi', 'hours' => '08:30 - 18:00'],
            ['day' => 'Mardi', 'hours' => '08:30 - 18:00'],
            ['day' => 'Mercredi', 'hours' => '08:30 - 18:00'],
            ['day' => 'Jeudi', 'hours' => '08:30 - 20:00'],
            ['day' => 'Vendredi', 'hours' => '08:30 - 20:00'],
            ['day' => 'Samedi', 'hours' => '09:30 - 17:00'],
            ['day' => 'Dimanche', 'hours' => 'Sur rendez-vous'],
        ];
        $workingHours = get_establishment_opening_hours($this->etablissement, $workingHoursFallback);

        $commercialBlocks = [
            [
                'title' => 'Activez votre espace destination maintenant',
                'text' => 'Augmentez votre visibilité locale et internationale avec une présence géociblée sur la plateforme Go Exploria.',
                'cta' => route('devis'),
                'icon' => 'fas fa-map-marked-alt',
            ],
            [
                'title' => 'Activez votre espace entreprise',
                'text' => 'Présentez vos offres, services et médias en une seule vitrine professionnelle orientée conversion.',
                'cta' => route('devis'),
                'icon' => 'fas fa-building',
            ],
            [
                'title' => 'Activez votre espace personnel',
                'text' => 'Centralisez votre profil, vos favoris et vos interactions clients dans un espace moderne prêt à performer.',
                'cta' => route('devis'),
                'icon' => 'fas fa-user-circle',
            ],
        ];

        $reviews = [
            [
                'author' => 'Marie D.',
                'role' => 'Direction Marketing',
                'text' => 'La nouvelle visibilité de notre établissement a généré plus de demandes qualifiées en quelques semaines.',
            ],
            [
                'author' => 'Simon L.',
                'role' => 'Gestionnaire Opérations',
                'text' => 'Une présentation moderne, claire et orientée résultats. L’équipe a gagné du temps et de nouveaux clients.',
            ],
            [
                'author' => 'Nadia R.',
                'role' => 'Responsable Commerciale',
                'text' => 'Excellent levier pour combiner image de marque, contenu vidéo et formulaires de contact performants.',
            ],
        ];

        return [
            'etablissement' => $this->etablissement,
            'sliders' => $sliders,
            'galleryMedia' => $galleryMedia,
            'allGalleryMedia' => $landingMedia['all'],
            'mainGalleryMedia' => $landingMedia['main'],
            'facebookGalleryMedia' => $landingMedia['facebook'],
            'instagramGalleryMedia' => $landingMedia['instagram'],
            'pinterestGalleryMedia' => $landingMedia['pinterest'],
            'slideshowMediaGroups' => $slideshowMediaGroups,
            'brandLogoUrl' => get_logo_url($this->etablissement->id),
            'plans' => $plans,
            'ads' => $ads,
            'activities' => $activities,
            'activitySections' => $activitySections,
            'hasRestaurantActivity' => $hasRestaurantActivity,
            'restaurantSection' => $restaurantSection,
            'mapLatitude' => $coordinates['lat'],
            'mapLongitude' => $coordinates['lng'],
            'workingHours' => $workingHours,
            'commercialBlocks' => $commercialBlocks,
            'reviews' => $reviews,
            'socialLinks' => get_establishment_social_links($this->etablissement),
            'blogPosts' => $blogPosts,
            'cmsPageSections' => $cmsPageSections,
            'videoChannelVideos' => $videoChannelVideos,
            'activeEtablissementTemplates' => $activeEtablissementTemplates,
            'selectedEtablissementTemplate' => $selectedEtablissementTemplate,
            'selectedCmsTemplate' => $selectedCmsTemplate,
            'selectedTemplateCategory' => $selectedCmsTemplate?->category,
            'devisUrl' => route('devis'),
            'message' => $message,
        ];
    }

    /**
     * Get slider data for landing from cms_media with fallback-ready format for Hero component.
     */
    protected function getLandingCmsSliders(): Collection
    {
        try {
            // Priority: CMS sliders stored in settings (group=slider, value JSON)
            // Example payload:
            // {"type":"image","title":"...","subtitle":"...","button_text":"...","button_link":"...","is_active":true,"url":"..."}
            // {"type":"video","title":"...","subtitle":"...","button_text":"...","button_link":"...","is_active":true,"url":"...mp4"}
            $settingsItems = collect(get_slider_items($this->etablissement->id));
            if ($settingsItems->isNotEmpty()) {
                return $settingsItems
                    ->filter(fn ($item) => (bool) ($item->is_active ?? true))
                    ->map(function ($item, $index) {
                        $row = (array) $item;
                        $type = strtolower((string) ($row['type'] ?? 'image')) === 'video' ? 'video' : 'image';
                        $rawUrl = trim((string) ($row['url'] ?? ''));
                        $iframeSrc = $this->extractIframeSrc($rawUrl);
                        $mediaUrl = $iframeSrc ?: $rawUrl;

                        $youtubeId = $this->extractYoutubeId($mediaUrl);
                        $vimeoId = $this->extractVimeoId($mediaUrl);
                        $videoType = null;
                        $videoEmbed = null;

                        if ($type === 'video') {
                            if ($iframeSrc) {
                                $videoType = 'iframe';
                                $videoEmbed = $mediaUrl;
                            } elseif ($youtubeId) {
                                $videoType = 'youtube';
                                $videoEmbed = 'https://www.youtube.com/embed/' . $youtubeId;
                            } elseif ($vimeoId) {
                                $videoType = 'vimeo';
                                $videoEmbed = 'https://player.vimeo.com/video/' . $vimeoId;
                            } else {
                                $videoType = 'upload';
                                $videoEmbed = $mediaUrl !== '' ? $mediaUrl : null;
                            }
                        }

                        $thumbnail = null;
                        if ($type === 'video' && $youtubeId) {
                            $thumbnail = 'https://i.ytimg.com/vi/' . $youtubeId . '/hqdefault.jpg';
                        } elseif ($mediaUrl !== '') {
                            $thumbnail = $mediaUrl;
                        }

                        return (object) [
                            'id' => (int) ($row['id'] ?? 0),
                            'name' => (string) ($row['title'] ?? ('Slide ' . ($index + 1))),
                            'description' => (string) ($row['subtitle'] ?? ''),
                            'type' => $type,
                            'order' => (int) ($row['order'] ?? ($index + 1)),
                            'is_active' => true,
                            'image_url' => $type === 'image' ? ($mediaUrl !== '' ? $mediaUrl : null) : null,
                            'image_path' => $type === 'image' ? ($mediaUrl !== '' ? $mediaUrl : null) : null,
                            'thumbnail_url' => $thumbnail,
                            'thumbnail_path' => $thumbnail,
                            'video_url' => $type === 'video' ? ($mediaUrl !== '' ? $mediaUrl : null) : null,
                            'video_type' => $type === 'video' ? $videoType : null,
                            'video_embed_url' => $type === 'video' ? $videoEmbed : null,
                            'button_text' => $row['button_text'] ?? null,
                            'button_url' => $row['button_link'] ?? null,
                        ];
                    })
                    ->values();
            }

            // Fallback: slider media from cms_media helper
            $items = collect(get_slider_media($this->etablissement->id));
            if ($items->isEmpty()) {
                return collect();
            }

            return $items->map(function ($item, $index) {
                $row = (array) $item;
                $videoRaw = trim((string) ($row['video_url'] ?? ''));
                $imageRaw = trim((string) ($row['image_url'] ?? ''));

                $videoSrc = $this->extractIframeSrc($videoRaw) ?: $videoRaw;
                $youtubeId = $this->extractYoutubeId($videoSrc);
                $vimeoId = $this->extractVimeoId($videoSrc);

                $videoType = 'upload';
                if ($this->extractIframeSrc($videoRaw)) {
                    $videoType = 'iframe';
                } elseif ($youtubeId) {
                    $videoType = 'youtube';
                } elseif ($vimeoId) {
                    $videoType = 'vimeo';
                }

                $videoEmbed = null;
                if ($videoType === 'youtube' && $youtubeId) {
                    $videoEmbed = 'https://www.youtube.com/embed/' . $youtubeId;
                } elseif ($videoType === 'vimeo' && $vimeoId) {
                    $videoEmbed = 'https://player.vimeo.com/video/' . $vimeoId;
                } elseif ($videoType === 'iframe') {
                    $videoEmbed = $videoSrc;
                } elseif ($videoSrc !== '') {
                    $videoEmbed = $videoSrc;
                }

                $type = strtolower((string) ($row['type'] ?? 'image')) === 'image'
                    ? 'image'
                    : 'video';

                if ($videoEmbed && $type !== 'image') {
                    $type = 'video';
                }

                $thumbnail = trim((string) ($row['thumbnail_url'] ?? ''));
                if ($thumbnail === '' && $youtubeId) {
                    $thumbnail = 'https://i.ytimg.com/vi/' . $youtubeId . '/hqdefault.jpg';
                }
                if ($thumbnail === '' && $imageRaw !== '') {
                    $thumbnail = $imageRaw;
                }

                return (object) [
                    'id' => (int) ($row['id'] ?? 0),
                    'name' => (string) ($row['name'] ?? ('Slide ' . ($index + 1))),
                    'description' => $row['description'] ?? null,
                    'type' => $type,
                    'order' => (int) ($row['order'] ?? ($index + 1)),
                    'is_active' => true,
                    'image_url' => $imageRaw !== '' ? $imageRaw : null,
                    'image_path' => $imageRaw !== '' ? $imageRaw : null,
                    'thumbnail_url' => $thumbnail !== '' ? $thumbnail : null,
                    'thumbnail_path' => $thumbnail !== '' ? $thumbnail : null,
                    'video_url' => $videoSrc !== '' ? $videoSrc : null,
                    'video_type' => $type === 'video' ? $videoType : null,
                    'video_embed_url' => $type === 'video' ? $videoEmbed : null,
                    'button_text' => $row['button_text'] ?? null,
                    'button_url' => $row['button_url'] ?? null,
                ];
            })->values();
        } catch (\Throwable $e) {
            Log::warning('Unable to map landing CMS sliders: ' . $e->getMessage(), [
                'etablissement_id' => $this->etablissement->id,
            ]);

            return collect();
        }
    }

    /**
     * Load gallery media from cms_media for current etablissement.
     */
    protected function getLandingGalleryMedia(): Collection
    {
        $groups = $this->getLandingMediaGroups();

        return $groups['main']->isNotEmpty() ? $groups['main'] : $groups['all'];
    }

    /**
     * Load published blog posts for fallback landing pages.
     */
    protected function getLandingBlogPosts(): Collection
    {
        try {
            if (function_exists('is_blog_enabled') && !is_blog_enabled($this->etablissement->id)) {
                return collect();
            }

            return BlogPost::query()
                ->where('etablissement_id', $this->etablissement->id)
                ->published()
                ->orderByDesc('is_featured')
                ->orderByDesc('published_at')
                ->orderByDesc('created_at')
                ->limit(6)
                ->get()
                ->map(function (BlogPost $post) {
                    $tags = collect($post->tags ?? [])
                        ->filter(fn ($tag) => is_string($tag) && trim($tag) !== '')
                        ->values();
                    $image = $post->featured_image ?: $post->og_image_url;
                    $excerpt = trim((string) ($post->excerpt ?: \Illuminate\Support\Str::limit(strip_tags((string) $post->content), 150)));

                    return [
                        'id' => $post->id,
                        'title' => $post->display_title,
                        'excerpt' => $excerpt,
                        'image' => $this->resolveLandingAssetUrl($image),
                        'tag' => $tags->first() ?: 'Blog',
                        'tags' => $tags,
                        'date' => optional($post->published_at ?: $post->created_at)->translatedFormat('j M Y'),
                        'reading_time' => $post->reading_time,
                        'url' => $this->resolveLandingBlogUrl($post),
                        'is_featured' => (bool) $post->is_featured,
                    ];
                })
                ->values();
        } catch (\Throwable $e) {
            Log::warning('Unable to load landing blog posts: ' . $e->getMessage(), [
                'etablissement_id' => $this->etablissement->id ?? null,
            ]);

            return collect();
        }
    }

    protected function resolveLandingAssetUrl($path): ?string
    {
        $path = trim((string) $path);
        if ($path === '') {
            return null;
        }

        if (\Illuminate\Support\Str::startsWith($path, ['http://', 'https://', '//'])) {
            return $path;
        }

        if (\Illuminate\Support\Str::startsWith($path, ['/storage/'])) {
            return asset(ltrim($path, '/'));
        }

        if (\Illuminate\Support\Str::startsWith($path, ['storage/'])) {
            return asset($path);
        }

        if (\Illuminate\Support\Str::startsWith($path, ['/'])) {
            return asset(ltrim($path, '/'));
        }

        return asset('storage/' . ltrim($path, '/'));
    }

    protected function resolveLandingBlogUrl(BlogPost $post): string
    {
        $slug = trim((string) $post->slug);
        if ($slug === '') {
            return '#blog';
        }

        return route('cms.company.blog.show', [
            'etablissementId' => $post->etablissement_id ?: ($this->etablissement->id ?? null),
            'slug' => $slug,
        ]);
    }

    /**
     * Load active templates installed for the current establishment.
     */
    protected function getActiveEtablissementTemplates(): Collection
    {
        try {
            return EtablissementTemplate::query()
                ->with(['template' => function ($query) {
                    $query->select([
                        'id',
                        'name',
                        'slug',
                        'category',
                        'page_content',
                        'status',
                        'is_active',
                    ]);
                }])
                ->where('etablissement_id', $this->etablissement->id)
                ->where('is_active', true)
                ->orderByDesc('activated_at')
                ->orderByDesc('installed_at')
                ->orderByDesc('updated_at')
                ->orderByDesc('id')
                ->get();
        } catch (\Throwable $e) {
            Log::warning('Unable to load active etablissement templates: ' . $e->getMessage(), [
                'etablissement_id' => $this->etablissement->id ?? null,
            ]);

            return collect();
        }
    }

    /**
     * Pick the active template that decides which landing view should be rendered.
     */
    protected function selectLandingEtablissementTemplate(Collection $templates): ?EtablissementTemplate
    {
        // Landing unique : on prend simplement le premier template actif.
        return $templates->first();
    }

    /**
     * Convert active etablissement template content into the same section format used by CMS pages.
     */
    protected function getActiveTemplatePageSections(Collection $templates): Collection
    {
        return $templates
            ->map(function (EtablissementTemplate $etablissementTemplate) {
                $template = $etablissementTemplate->template;
                $content = $this->getEtablissementTemplateContent($etablissementTemplate);

                if ($content === '') {
                    return null;
                }

                return [
                    'id' => 'etablissement-template-' . $etablissementTemplate->id,
                    'title' => $template?->name ?: 'Template',
                    'slug' => $template?->slug ?: 'template-' . $etablissementTemplate->id,
                    'category' => $template?->category,
                    'content' => $content,
                    'source' => 'etablissement_template',
                ];
            })
            ->filter()
            ->values();
    }

    protected function getEtablissementTemplateContent(EtablissementTemplate $template): string
    {
        $content = $template->getAttribute('page_contents');

        if ($content === null || trim((string) $content) === '') {
            $content = $template->getAttribute('page_content');
        }

        if ($content === null || trim((string) $content) === '') {
            $content = data_get($template->config, 'page_contents');
        }

        if ($content === null || trim((string) $content) === '') {
            $content = data_get($template->config, 'page_content');
        }

        return $this->hydraterContenuTemplate(trim((string) $content));
    }

    /**
     * Remplit un contenu de gabarit avec les données de l'établissement.
     *
     * ⚠ UN SEUL CHEMIN pour les deux usages : le gabarit INSTALLÉ (copie en
     * base, ci-dessus) et le gabarit INTERNE (fichier unique lu sur le disque,
     * [[GabaritInterne]]). Dupliquer cette suite aurait garanti qu'elle dérive
     * — un hydrateur ajouté d'un côté, oublié de l'autre, et deux sites
     * identiques n'afficheraient pas la même chose.
     *
     * L'ORDRE COMPTE : les conditions passent en dernier, après les grilles,
     * pour qu'une section vidée de sa démonstration puisse disparaître.
     */
    protected function hydraterContenuTemplate(string $content): string
    {
        if ($content === '') {
            return '';
        }

        // Les templates portent les coordonnées de leur maquette. Les éléments
        // marqués data-gx-bind reçoivent ici celles de l'établissement ; les
        // autres, et ceux dont la donnée manque, gardent leur valeur d'origine.
        // Remplacement au rendu seulement : rien n'est réécrit en base, et
        // corriger la fiche de l'établissement suffit à mettre le site à jour.
        $coordonnees = $this->coordonneesPourTemplate();

        $content = \Vendor\Cms\Support\TemplateDataBinder::bind(
            trim((string) $content),
            $this->etablissement,
            [
                'lat'   => $coordonnees['lat'] ?? null,
                'lng'   => $coordonnees['lng'] ?? null,
                'hours' => $this->horairesPourTemplate(),
            ]
        );

        // Grilles marquées data-gx-products / data-gx-categories : les cartes de
        // démonstration sont remplacées par le vrai catalogue et les vrais
        // rayons de l'établissement (espace entreprise → E-commerce). Sans
        // donnée publiée, la démonstration reste en place.
        $etablissementId = $this->etablissement->id ?? null;

        $content = \Vendor\Cms\Support\TemplateProducts::hydrate($content, $etablissementId);
        $content = \Vendor\Cms\Support\TemplateCategories::hydrate($content, $etablissementId);
        // Chiffres de la boutique (`data-gx-stat`) : produits, rayons, commandes, clients.
        $content = \Vendor\Cms\Support\TemplateStats::hydrate($content, $etablissementId);

        $content = \Vendor\Cms\Support\TemplateActivities::hydrate($content, $etablissementId);

        // Forfaits de l'onglet Immobilier (`data-gx-forfaits`). Grille SERVEUR :
        // elle marche dans tout gabarit, contrairement à `data-im-grid` que
        // seul le script du gabarit sait remplir.
        $content = \Vendor\Cms\Support\TemplateForfaits::hydrate($content, $etablissementId);

        // Articles de l'onglet Blog (`data-gx-posts`).
        $content = \Vendor\Cms\Support\TemplatePosts::hydrate($content, $etablissementId);

        // Lieux de la carte GoExploria autour de l'établissement (`data-gx-nearby`).
        $content = \Vendor\Cms\Support\TemplateNearby::hydrate($content, $etablissementId);

        // EN DERNIER : retire les parties qui n'ont rien à montrer
        // (`data-gx-requiert="produits|blog"`). Après les grilles, pour que
        // leurs cartes de démonstration ne survivent pas à un catalogue vide ;
        // uniquement ici, au rendu public — dans l'éditeur, ces sections
        // doivent rester visibles et modifiables.
        return \Vendor\Cms\Support\TemplateConditions::appliquer($content, $etablissementId);
    }

    /**
     * Coordonnées de l'établissement, mémorisées.
     *
     * Calculées à la demande et non lues depuis la variable de la vue : le
     * contenu des templates est préparé AVANT elle dans buildLandingData().
     */
    private ?array $coordonneesTemplate = null;

    private function coordonneesPourTemplate(): array
    {
        return $this->coordonneesTemplate ??= $this->resolveEtablissementCoordinates();
    }

    /**
     * Horaires réels de l'établissement, sans repli.
     *
     * Le repli générique de la page d'accueil ne convient pas ici : le template
     * porte déjà ses propres horaires, et il vaut mieux les laisser que d'y
     * substituer des horaires inventés. Un tableau vide signifie « ne touche à
     * rien » pour le lieur.
     */
    private ?array $horairesTemplate = null;

    private function horairesPourTemplate(): array
    {
        if ($this->horairesTemplate !== null) {
            return $this->horairesTemplate;
        }

        try {
            $horaires = function_exists('get_establishment_opening_hours')
                ? get_establishment_opening_hours($this->etablissement, [])
                : [];
        } catch (\Throwable $e) {
            $horaires = [];
        }

        return $this->horairesTemplate = is_array($horaires) ? $horaires : [];
    }

    /**
     * Load CMS page content blocks for fallback landing pages.
     */
    protected function getLandingCmsPageSections(): Collection
    {
        try {
            return Page::query()
                ->where('etablissement_id', $this->etablissement->id)
                ->where('status', 'published')
                ->where(function ($query) {
                    $query->whereNull('visibility')
                        ->orWhere('visibility', 'public');
                })
                ->where(function ($query) {
                    $query->whereNull('published_at')
                        ->orWhere('published_at', '<=', now());
                })
                ->whereNotNull('content')
                ->orderByDesc('is_home')
                ->orderBy('id')
                ->get(['id', 'title', 'slug', 'content'])
                ->filter(fn (Page $page) => trim((string) $page->content) !== '')
                ->map(fn (Page $page) => [
                    'id' => $page->id,
                    'title' => $page->title,
                    'slug' => $page->slug,
                    'content' => $page->content,
                ])
                ->values();
        } catch (\Throwable $e) {
            Log::warning('Unable to load landing CMS page sections: ' . $e->getMessage(), [
                'etablissement_id' => $this->etablissement->id ?? null,
            ]);

            return collect();
        }
    }

    /**
     * Load landing media grouped by CMS gallery flags.
     */
    protected function getLandingMediaGroups(): array
    {
        try {
            $mediaItems = Media::query()
                ->where('etablissement_id', $this->etablissement->id)
                ->where('is_public', true)
                ->whereNull('deleted_at')
                ->ordered()
                ->limit(48)
                ->get()
                ->map(function (Media $media) {
                    $videoUrl = trim((string) ($media->video_url ?? ''));
                    $youtubeId = $this->extractYoutubeId($videoUrl);
                    $thumbnail = null;

                    if ($youtubeId) {
                        $thumbnail = 'https://i.ytimg.com/vi/' . $youtubeId . '/hqdefault.jpg';
                    } elseif ($media->isImage()) {
                        $thumbnail = $media->url;
                    } elseif (!empty($media->path) && preg_match('/\.(jpg|jpeg|png|gif|webp|avif|svg)(\?.*)?$/i', (string) $media->path)) {
                        $thumbnail = $media->url;
                    }

                    return [
                        'id' => $media->id,
                        'name' => $media->title ?: $media->name,
                        'title' => $media->title,
                        'description' => $media->description,
                        'thumbnail' => $thumbnail,
                        'url' => $videoUrl ?: $media->url,
                        'type' => $media->type,
                        'is_main_gallery' => (bool) ($media->is_main_gallery ?? false),
                        'is_facebook_gallery' => (bool) ($media->is_facebook_gallery ?? false),
                        'is_instagram_gallery' => (bool) ($media->is_instagram_gallery ?? false),
                        'is_pinterest_gallery' => (bool) ($media->is_pinterest_gallery ?? false),
                    ];
                })
                ->filter(fn ($item) => !empty($item['thumbnail']))
                ->values();

            return [
                'all' => $mediaItems,
                'main' => $mediaItems->where('is_main_gallery', true)->values(),
                'facebook' => $mediaItems->where('is_facebook_gallery', true)->values(),
                'instagram' => $mediaItems->where('is_instagram_gallery', true)->values(),
                'pinterest' => $mediaItems->where('is_pinterest_gallery', true)->values(),
            ];
        } catch (\Throwable $e) {
            Log::warning('Unable to load landing gallery media: ' . $e->getMessage(), [
                'etablissement_id' => $this->etablissement->id,
            ]);

            return [
                'all' => collect(),
                'main' => collect(),
                'facebook' => collect(),
                'instagram' => collect(),
                'pinterest' => collect(),
            ];
        }
    }

    protected function buildLandingSlideshowGroups(Collection $mediaItems): Collection
    {
        $items = $mediaItems
            ->map(function ($item) {
                $url = trim((string) data_get($item, 'url'));
                $thumbnail = trim((string) (data_get($item, 'thumbnail') ?: $url));

                if ($url === '' || $thumbnail === '') {
                    return null;
                }

                $youtubeId = $this->extractYoutubeId($url);
                $type = strtolower((string) data_get($item, 'type'));
                $isVideo = $youtubeId
                    || str_starts_with($type, 'video')
                    || preg_match('/\.(mp4|webm|ogg)(\?.*)?$/i', $url);

                return [
                    'src' => $thumbnail,
                    'video' => $isVideo ? ($youtubeId ?: $url) : null,
                    'title' => data_get($item, 'title') ?: data_get($item, 'name') ?: 'Media',
                    'desc' => data_get($item, 'description') ?: '',
                    'badge' => null,
                ];
            })
            ->filter()
            ->values();

        return $items
            ->chunk(5)
            ->map(function ($chunk) {
                $chunk = $chunk->values();

                return [
                    'main' => $chunk->first(),
                    'grid' => $chunk->slice(1, 4)->values()->all(),
                ];
            })
            ->filter(fn ($group) => !empty($group['main']['src']))
            ->values();
    }

    protected function getLandingCmsSlideshowGroups(): Collection
    {
        try {
            if (!\Illuminate\Support\Facades\Schema::connection('cms')->hasTable('cms_slideshows')) {
                return collect();
            }

            $slideshows = CmsSlideshow::query()
                ->where('etablissement_id', $this->etablissement->id)
                ->active()
                ->orderBy('sort_order')
                ->orderByDesc('id')
                ->limit(50)
                ->get();

            $items = $slideshows
                ->map(fn (CmsSlideshow $slideshow) => $this->normalizeLandingCmsSlideshowItem($slideshow))
                ->filter(fn ($item) => !empty($item['src']))
                ->values();

            return $items
                ->chunk(5)
                ->map(function ($chunk) {
                    $chunk = $chunk->values();

                    return [
                        'main' => $chunk->first(),
                        'grid' => $chunk->slice(1, 4)->values()->all(),
                    ];
                })
                ->filter(fn ($group) => !empty($group['main']['src']))
                ->values();
        } catch (\Throwable $e) {
            Log::warning('Unable to load landing CMS slideshow: ' . $e->getMessage(), [
                'etablissement_id' => $this->etablissement->id ?? null,
            ]);

            return collect();
        }
    }

    protected function normalizeLandingCmsSlideshowItem(CmsSlideshow $slideshow): ?array
    {
        $options = is_array($slideshow->options) ? $slideshow->options : [];
        $source = trim((string) ($slideshow->source ?? ''));
        $sourceAsImage = $this->isLandingCmsSlideshowImagePath($source) ? $source : null;
        $sourceAsVideo = $this->isLandingCmsSlideshowVideoPath($source) ? $source : null;

        $rawVideo = collect([
            $slideshow->video_url,
            $slideshow->video_path,
            data_get($options, 'video_url'),
            data_get($options, 'video_path'),
            data_get($options, 'video'),
            data_get($options, 'embed_url'),
            data_get($options, 'iframe_url'),
            $sourceAsVideo,
        ])->first(fn ($value) => is_string($value) && trim($value) !== '');

        $poster = collect([
            $slideshow->poster_url,
            data_get($options, 'poster_url'),
            data_get($options, 'thumbnail_url'),
            data_get($options, 'thumbnail'),
            data_get($options, 'image_url'),
            data_get($options, 'image'),
            $sourceAsImage,
        ])->first(fn ($value) => is_string($value) && trim($value) !== '');

        $videoUrl = $this->normalizeLandingCmsSlideshowVideoUrl($rawVideo);
        $youtubeId = $this->extractYoutubeId($videoUrl);
        if (!$youtubeId && is_string($videoUrl) && preg_match('/^[A-Za-z0-9_-]{11}$/', $videoUrl)) {
            $youtubeId = $videoUrl;
        }
        $posterUrl = $this->resolveLandingAssetUrl($poster);

        if (!$posterUrl && $youtubeId) {
            $posterUrl = 'https://i.ytimg.com/vi/' . $youtubeId . '/hqdefault.jpg';
        }

        if (!$posterUrl) {
            return null;
        }

        $video = null;
        if ($videoUrl) {
            if ($youtubeId) {
                $video = $youtubeId;
            } elseif (preg_match('/^[A-Za-z0-9_-]{11}$/', $videoUrl)) {
                $video = $videoUrl;
            } elseif (preg_match('/\.(mp4|webm|ogg)(\?.*)?$/i', $videoUrl)) {
                $video = $videoUrl;
            }
        }

        $sourceLabel = $source !== '' && !$sourceAsImage && !$sourceAsVideo ? $source : null;

        return [
            'src' => $posterUrl,
            'video' => $video,
            'title' => trim((string) ($slideshow->title ?: data_get($options, 'title') ?: ($this->etablissement->name ?? 'Media'))),
            'desc' => trim((string) ($slideshow->subtitle ?: data_get($options, 'subtitle') ?: data_get($options, 'description') ?: '')),
            'badge' => data_get($options, 'badge') ?: $sourceLabel,
        ];
    }

    protected function normalizeLandingCmsSlideshowVideoUrl($value): ?string
    {
        $raw = trim((string) $value);
        if ($raw === '') {
            return null;
        }

        $raw = $this->extractIframeSrc($raw) ?: $raw;

        if (preg_match('/^[A-Za-z0-9_-]{11}$/', $raw)) {
            return $raw;
        }

        if (\Illuminate\Support\Str::startsWith($raw, ['http://', 'https://', '//'])) {
            return $raw;
        }

        return $this->resolveLandingAssetUrl($raw);
    }

    protected function isLandingCmsSlideshowImagePath(string $value): bool
    {
        if ($value === '') {
            return false;
        }

        return (bool) preg_match('/\.(jpg|jpeg|png|gif|webp|avif|svg)(\?.*)?$/i', $value);
    }

    protected function isLandingCmsSlideshowVideoPath(string $value): bool
    {
        if ($value === '') {
            return false;
        }

        if ($this->extractIframeSrc($value) || $this->extractYoutubeId($value)) {
            return true;
        }

        if (preg_match('/^[A-Za-z0-9_-]{11}$/', $value)) {
            return true;
        }

        return (bool) preg_match('/\.(mp4|webm|ogg)(\?.*)?$/i', $value);
    }

    protected function extractYoutubeId(?string $url): ?string
    {
        $value = trim((string) $url);
        if ($value === '') {
            return null;
        }

        if (preg_match('/(?:youtube\.com\/(?:watch\?v=|shorts\/|live\/|embed\/)|youtu\.be\/)([A-Za-z0-9_-]{11})/i', $value, $m)) {
            return $m[1];
        }

        return null;
    }

    protected function extractVimeoId(?string $url): ?string
    {
        $value = trim((string) $url);
        if ($value === '') {
            return null;
        }

        if (preg_match('/vimeo\.com\/(?:.*\/)?(\d+)/i', $value, $m)) {
            return $m[1];
        }

        if (preg_match('/player\.vimeo\.com\/video\/(\d+)/i', $value, $m)) {
            return $m[1];
        }

        return null;
    }

    protected function extractIframeSrc(?string $value): ?string
    {
        $raw = trim((string) $value);
        if ($raw === '') {
            return null;
        }

        if (preg_match('/<iframe[^>]+src=["\']([^"\']+)["\']/i', $raw, $m)) {
            return trim((string) $m[1]);
        }

        return null;
    }

    protected function getLandingVideoChannelItems(): Collection
    {
        return collect()
            ->merge($this->getCmsSliderVideoChannelItems())
            ->merge($this->getCmsMediaVideoChannelItems())
            ->merge($this->getGlobalSliderVideoChannelItems())
            ->filter(fn ($video) => !empty($video['play_url']))
            ->unique(fn ($video) => md5(mb_strtolower((string) ($video['play_url'] ?? ''), 'UTF-8') . '|' . mb_strtolower((string) ($video['title'] ?? ''), 'UTF-8')))
            ->sortBy([
                ['order', 'asc'],
                ['id', 'desc'],
            ])
            ->values()
            ->map(function ($video, $index) {
                $video['id'] = $video['id'] ?: ('video-' . ($index + 1));
                $video['display_id'] = 'video-' . ($index + 1);

                return $video;
            });
    }

    /** Clé et durée du cache de la chaîne globale. */
    protected const CACHE_CHAINE_VIDEOS = 'gx.chaine-videos.globale.v4';
    protected const CACHE_CHAINE_VIDEOS_SECONDES = 120;

    /**
     * La chaîne complète, mise en cache.
     *
     * La construire coûte une quinzaine de requêtes (les points de
     * carte et leurs vidéos, les huit niveaux de destination, les
     * sliders, les médias). La barre de recherche du site l'interroge
     * maintenant à chaque frappe, depuis n'importe quelle page : sans
     * cache, chaque visiteur qui tape rejouerait tout cela.
     *
     * Deux minutes seulement, et pas d'invalidation : l'administration
     * est un autre dépôt, ce code ne voit pas ses écritures. Une durée
     * courte borne donc l'attente au lieu de promettre une purge qui
     * n'arriverait jamais — c'est le piège où un cache de 24 h sans
     * invalidation nous avait déjà menés côté destinations.
     */
    protected function getGlobalVideoChannelItems(): Collection
    {
        /* Le cache rend un tableau : on retrouve une collection, et la
           méthode garde la signature que tout le reste attend. */
        return collect($this->chaineVideosGlobale()['videos'] ?? []);
    }

    /** Catégories, arbre des lieux et destinations reliées (voir ExplorationVideos). */
    protected function reperesChaineVideos(): array
    {
        return ($this->chaineVideosGlobale()['reperes'] ?? [])
            + ['categories' => [], 'activites' => [], 'noeuds' => [], 'destinations' => []];
    }

    /** @return array{videos: array, reperes: array} */
    protected function chaineVideosGlobale(): array
    {
        $chaine = Cache::remember(
            self::CACHE_CHAINE_VIDEOS,
            self::CACHE_CHAINE_VIDEOS_SECONDES,
            function () {
                $exploration = new \Vendor\Cms\Support\ExplorationVideos();
                $videos = $this->construireChaineVideosGlobale($exploration);

                return ['videos' => $videos->all(), 'reperes' => $exploration->reperes($videos)];
            }
        );

        return is_array($chaine) ? $chaine : [];
    }

    /** Construction réelle de la chaîne — voir le cache ci-dessus. */
    protected function construireChaineVideosGlobale(\Vendor\Cms\Support\ExplorationVideos $exploration): Collection
    {
        $brutes = collect()
            ->merge($this->getGlobalCmsSliderVideoChannelItems())
            ->merge($this->getGlobalCmsMediaVideoChannelItems())
            ->merge($this->getGlobalSliderVideoChannelItems())
            ->merge($this->getGlobalDestinationVideoChannelItems())
            ->filter(fn ($video) => !empty($video['play_url']))
            ->sortBy([
                /* Les destinations d'abord, puis l'ordre habituel. */
                ['owner_rank', 'asc'],
                ['order', 'asc'],
                ['id', 'desc'],
            ])
            ->values();

        /* Une vidéo = une carte : la première dans l'ordre ci-dessus garde
           sa fiche, les suivantes lui ajoutent leurs lieux et catégories. */
        $videos = $exploration->ranger($brutes)
            ->map(function ($video, $index) {
                $video['id'] = $video['id'] ?: ('global-video-' . ($index + 1));
                $video['display_id'] = 'global-video-' . ($index + 1);
                /* Adresse de lecture immédiate, construite ICI et pas
                   dans la page : « autoplay=1 » seul ne suffit pas —
                   sans « mute=1 » le navigateur refuse de démarrer et
                   l'iframe reste noire. La fenêtre de lecture et la
                   page d'une vidéo partagent donc la même adresse.
                   Chaque hébergeur a ses paramètres, un seul endroit
                   les connaît. */
                $video['autoplay_url'] = $this->videoChannelAutoplayUrl($video);

                return $video;
            });

        return $this->poserSlugsVideos($videos);
    }

    /**
     * Donne à chaque vidéo une adresse tirée de son titre, unique.
     *
     * Titres identiques : la vidéo au plus petit identifiant garde le titre
     * seul, les autres y ajoutent leur numéro. On ne numérote pas selon le
     * rang d'affichage : il change à chaque ajout, et un lien partagé
     * finirait par ouvrir une autre vidéo.
     */
    protected function poserSlugsVideos(Collection $videos): Collection
    {
        /* Déjà pris : la recherche, et les anciens identifiants. */
        $pris = ['search' => true];
        foreach ($videos as $video) {
            $pris[(string) $video['id']] = true;
            $pris[(string) $video['display_id']] = true;
        }

        $slugs = [];
        $ordonnees = $videos->sort(fn ($a, $b) => strnatcmp((string) $a['id'], (string) $b['id']));

        foreach ($ordonnees as $cle => $video) {
            $base = trim(Str::limit(Str::slug((string) ($video['title'] ?? '')), 90, ''), '-') ?: 'video';
            $numero = preg_match('/(\d+)$/', (string) $video['id'], $m) ? $m[1] : '';

            $slug = $base;
            if (isset($pris[$slug]) && $numero !== '') {
                $slug = $base . '-' . $numero;
            }
            if (isset($pris[$slug])) {
                $slug = $base . '-' . Str::slug((string) $video['id']);
            }

            $pris[$slug] = true;
            $slugs[$cle] = $slug;
        }

        return $videos->map(function ($video, $cle) use ($slugs) {
            $video['slug'] = $slugs[$cle];

            return $video;
        });
    }

    /**
     * @param array|null $ids  établissements voulus ; null = les 500 premiers
     *                         par nom (coupure à éviter dès qu'on sait
     *                         lesquels portent des vidéos).
     */
    protected function getGlobalVideoEstablishments(?array $ids = null): Collection
    {
        return Etablissement::query()
            ->where('is_active', true)
            ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))
            ->orderBy('name')
            ->when($ids === null, fn ($q) => $q->limit(500))
            ->get(['id', 'name', 'slug'])
            ->keyBy('id');
    }

    protected function getGlobalCmsSliderVideoChannelItems(): Collection
    {
        if (!function_exists('get_slider_items')) {
            return collect();
        }

        /* Une requête par établissement : on ne visite que ceux qui ont un
           slider, au lieu des 500 premiers par nom. */
        try {
            $ids = \Vendor\Cms\Models\Setting::query()->where('group', 'slider')
                ->whereNotNull('etablissement_id')->distinct()->pluck('etablissement_id')->all();
        } catch (\Throwable $e) {
            return collect();
        }

        return $this->getGlobalVideoEstablishments($ids)
            ->flatMap(function ($etablissement) {
                try {
                    return collect(get_slider_items($etablissement->id))
                        ->filter(function ($item) {
                            $url = trim((string) (data_get($item, 'video_html') ?: data_get($item, 'url') ?: data_get($item, 'video_url')));
                            return $this->isVideoChannelPayload(data_get($item, 'type'), $url);
                        })
                        ->map(function ($item, $index) use ($etablissement) {
                            return $this->makeVideoChannelItem([
                                'id' => 'cms-slider-' . $etablissement->id . '-' . (data_get($item, 'id') ?: $index),
                                'title' => data_get($item, 'title') ?: data_get($item, 'name') ?: 'Video',
                                'description' => data_get($item, 'subtitle') ?: data_get($item, 'description'),
                                'url' => data_get($item, 'video_html') ?: data_get($item, 'url') ?: data_get($item, 'video_url'),
                                'thumbnail' => data_get($item, 'poster_url') ?: data_get($item, 'thumbnail_url') ?: data_get($item, 'image_url'),
                                'channel' => $etablissement->name ?: 'Etablissement',
                                'origin' => 'cms_sliders',
                                'origin_label' => 'CMS sliders',
                                'order' => (int) data_get($item, 'order', $index + 1),
                                'establishment_id' => $etablissement->id,
                                'establishment_name' => $etablissement->name,
                                'establishment_url' => route('cms.company.home', ['etablissementId' => $etablissement->id]),
                            ]);
                        });
                } catch (\Throwable $e) {
                    return collect();
                }
            })
            ->values();
    }

    protected function getGlobalCmsMediaVideoChannelItems(): Collection
    {
        try {
            if (!\Illuminate\Support\Facades\Schema::connection('cms')->hasTable('cms_media')) {
                return collect();
            }

            $hasVideoUrl = \Illuminate\Support\Facades\Schema::connection('cms')->hasColumn('cms_media', 'video_url');
            $query = Media::query()
                ->whereNotNull('etablissement_id')
                ->where(function ($query) use ($hasVideoUrl) {
                    $query->where('type', 'like', 'video%')
                        ->orWhere('mime_type', 'like', 'video/%');

                    if ($hasVideoUrl) {
                        $query->orWhereNotNull('video_url');
                    }
                });

            if (\Illuminate\Support\Facades\Schema::connection('cms')->hasColumn('cms_media', 'is_public')) {
                $query->where('is_public', true);
            }

            if (\Illuminate\Support\Facades\Schema::connection('cms')->hasColumn('cms_media', 'order')) {
                $query->orderBy('order')->orderByDesc('id');
            } else {
                $query->orderByDesc('id');
            }

            $medias = $query->limit(2000)->get();
            $establishments = $this->getGlobalVideoEstablishments($medias->pluck('etablissement_id')->unique()->values()->all());

            return $medias
                ->filter(fn ($media) => $establishments->has($media->etablissement_id))
                ->values()
                ->map(function ($media) use ($establishments) {
                    $etablissement = $establishments->get($media->etablissement_id);
                    $etablissementName = $etablissement?->name ?: 'Etablissement';
                    $videoUrl = trim((string) ($media->video_url ?? ''));

                    return $this->makeVideoChannelItem([
                        'id' => 'cms-media-' . $media->id,
                        'title' => $media->title ?: $media->name ?: $media->original_name ?: 'Video',
                        'description' => $media->description,
                        'url' => $videoUrl ?: $media->url,
                        'thumbnail' => $media->thumbnail_url ?? null,
                        'channel' => $etablissementName,
                        'origin' => 'cms_media',
                        'origin_label' => ($media->folder && $media->folder !== '/' ? trim($media->folder, '/') : 'CMS media'),
                        'order' => (int) ($media->order ?? 1000),
                        'establishment_id' => $media->etablissement_id,
                        'establishment_name' => $etablissementName,
                        'establishment_url' => $etablissement ? route('cms.company.home', ['etablissementId' => $etablissement->id]) : null,
                    ]);
                });
        } catch (\Throwable $e) {
            return collect();
        }
    }

    protected function getCmsSliderVideoChannelItems(): Collection
    {
        try {
            return collect(get_slider_items($this->etablissement->id))
                ->filter(function ($item) {
                    $url = trim((string) (data_get($item, 'video_html') ?: data_get($item, 'url') ?: data_get($item, 'video_url')));
                    return $this->isVideoChannelPayload(data_get($item, 'type'), $url);
                })
                ->map(function ($item, $index) {
                    return $this->makeVideoChannelItem([
                        'id' => 'cms-slider-' . (data_get($item, 'id') ?: $index),
                        'title' => data_get($item, 'title') ?: data_get($item, 'name') ?: 'Video',
                        'description' => data_get($item, 'subtitle') ?: data_get($item, 'description'),
                        'url' => data_get($item, 'video_html') ?: data_get($item, 'url') ?: data_get($item, 'video_url'),
                        'thumbnail' => data_get($item, 'poster_url') ?: data_get($item, 'thumbnail_url') ?: data_get($item, 'image_url'),
                        'channel' => 'CMS sliders',
                        'origin' => 'cms_sliders',
                        'origin_label' => 'CMS sliders',
                        'order' => (int) data_get($item, 'order', $index + 1),
                    ]);
                });
        } catch (\Throwable $e) {
            return collect();
        }
    }

    protected function getCmsMediaVideoChannelItems(): Collection
    {
        try {
            if (!\Illuminate\Support\Facades\Schema::connection('cms')->hasTable('cms_media')) {
                return collect();
            }

            $hasVideoUrl = \Illuminate\Support\Facades\Schema::connection('cms')->hasColumn('cms_media', 'video_url');
            $query = Media::query()
                ->where('etablissement_id', $this->etablissement->id)
                ->where(function ($query) use ($hasVideoUrl) {
                    $query->where('type', 'like', 'video%')
                        ->orWhere('mime_type', 'like', 'video/%');

                    if ($hasVideoUrl) {
                        $query->orWhereNotNull('video_url');
                    }
                });

            if (\Illuminate\Support\Facades\Schema::connection('cms')->hasColumn('cms_media', 'is_public')) {
                $query->where('is_public', true);
            }

            if (\Illuminate\Support\Facades\Schema::connection('cms')->hasColumn('cms_media', 'order')) {
                $query->orderBy('order')->orderByDesc('id');
            } else {
                $query->orderByDesc('id');
            }

            return $query
                ->limit(200)
                ->get()
                ->map(function ($media) {
                    $videoUrl = trim((string) ($media->video_url ?? ''));

                    return $this->makeVideoChannelItem([
                        'id' => 'cms-media-' . $media->id,
                        'title' => $media->title ?: $media->name ?: $media->original_name ?: 'Video',
                        'description' => $media->description,
                        'url' => $videoUrl ?: $media->url,
                        'thumbnail' => $media->thumbnail_url ?? null,
                        'channel' => $media->folder && $media->folder !== '/' ? trim($media->folder, '/') : 'CMS media',
                        'origin' => 'cms_media',
                        'origin_label' => 'CMS media',
                        'order' => (int) ($media->order ?? 1000),
                    ]);
                });
        } catch (\Throwable $e) {
            return collect();
        }
    }

    protected function getGlobalSliderVideoChannelItems(): Collection
    {
        try {
            if (!\Illuminate\Support\Facades\Schema::hasTable('sliders')) {
                return collect();
            }

            return Slider::query()
                ->active()
                ->whereNull('settings->cms_etablissement_id')
                ->videos()
                ->ordered()
                ->limit(100)
                ->get()
                ->map(function ($slider) {
                    return $this->makeVideoChannelItem([
                        'id' => 'slider-' . $slider->id,
                        'title' => $slider->name ?: 'Video',
                        'description' => $slider->description,
                        'url' => $slider->video_embed_url ?: $slider->video_url ?: $slider->video_path,
                        'thumbnail' => $slider->thumbnail_url ?: $slider->image_url,
                        'channel' => 'GoExploria',
                        'origin' => 'sliders',
                        'origin_label' => 'Sliders',
                        'order' => (int) ($slider->order ?? 1000),
                        'establishment_id' => null,
                        'establishment_name' => 'GoExploria',
                        'establishment_url' => url('/'),
                    ]);
                });
        } catch (\Throwable $e) {
            return collect();
        }
    }

    /**
     * Niveaux de destination, du PLUS PRÉCIS au plus large.
     *
     *   jeton de `display_locations` => [modèle, segment d'adresse publique]
     *
     * ⚠ L'ordre fait foi : il décide à quelle destination un point est
     * rattaché quand il en coche plusieurs (voir destinationLaPlusPrecise).
     */
    protected const NIVEAUX_VIDEOS_DESTINATION = [
        'quartier'       => [\App\Models\Quartier::class,       'quartier',       'Quartier'],
        'arrondissement' => [\App\Models\Arrondissement::class, 'arrondissement', 'Arrondissement'],
        'ville'          => [\App\Models\Ville::class,          'city',           'Ville'],
        'secteur'        => [\App\Models\Secteur::class,        'secteur',        'Secteur'],
        'region'         => [\App\Models\Region::class,         'region',         'Région'],
        'province'       => [\App\Models\Province::class,       'province',       'Province'],
        'country'        => [\App\Models\Country::class,        'country',        'Pays'],
        'continent'      => [\App\Models\Continent::class,      'continent',      'Continent'],
    ];

    /**
     * La destination la plus précise cochée par un point de carte.
     *
     * `display_locations` mêle deux sortes de jetons : un NIVEAU entier
     * (`ville` = toutes les pages Ville) et une DESTINATION précise
     * (`ville:12`). Seuls les seconds rattachent le point à une destination
     * nommée ; les premiers ne disent pas LAQUELLE et sont ignorés ici.
     *
     * Un point peut en cocher plusieurs (une ville ET sa province). On garde
     * la plus précise : sans cela la même vidéo apparaîtrait sous deux
     * chaînes et la grille se répéterait.
     *
     * @return array{0:string,1:int}|null  [niveau, identifiant]
     */
    protected function destinationLaPlusPrecise($emplacements): ?array
    {
        $emplacements = (array) ($emplacements ?: []);
        if ($emplacements === []) {
            return null;
        }

        $trouves = [];
        foreach ($emplacements as $jeton) {
            if (!is_string($jeton) || !preg_match('/^([a-z]+):(\d+)$/', trim($jeton), $m)) {
                continue;
            }
            if (array_key_exists($m[1], static::NIVEAUX_VIDEOS_DESTINATION)) {
                $trouves[$m[1]] = (int) $m[2];
            }
        }

        if ($trouves === []) {
            return null;
        }

        // Les clés de la constante sont déjà rangées du plus précis au plus
        // large : le premier niveau présent est le bon.
        foreach (array_keys(static::NIVEAUX_VIDEOS_DESTINATION) as $niveau) {
            if (isset($trouves[$niveau])) {
                return [$niveau, $trouves[$niveau]];
            }
        }

        return null;
    }

    /**
     * Vidéos des DESTINATIONS — onglet « Géo Maps Vidéos » de leur espace.
     *
     * Une destination n'a pas de médiathèque à elle : ses vidéos sont celles
     * de ses points de carte, ceux dont « Destinations précises » porte son
     * jeton `niveau:id`. Même règle que, côté administration,
     * DestinationEspaceController::requetePointsCarte.
     *
     * Deux provenances par point :
     *   · sa vidéo à lui (`youtube_url`, obligatoire à la saisie) ;
     *   · celles de `map_point_videos`, ajoutées dans l'onglet
     *     « Général & médias » de la fenêtre du point.
     *
     * La vignette reste nulle quand on ne la connaît pas : makeVideoChannelItem
     * la déduit alors de l'identifiant YouTube. `$point->thumbnail` ne convient
     * pas, il retombe sur une image par défaut qui masquerait cette déduction.
     */
    protected function getGlobalDestinationVideoChannelItems(): Collection
    {
        try {
            if (!\Illuminate\Support\Facades\Schema::hasTable('map_points')) {
                return collect();
            }

            /* Les colonnes d'espace viennent d'une migration de
               l'administration : si elle n'a pas encore tourné ici, on
               s'en passe au lieu de faire échouer toute la source. */
            $colonnesEspace = array_values(array_filter(
                ['activity_id', 'category_id'],
                fn ($colonne) => \Illuminate\Support\Facades\Schema::hasColumn('map_points', $colonne)
            ));

            /* La vidéo par défaut des destinations importées est posée sur
               des dizaines de milliers de points. On ne charge pas ces
               points : ils passaient devant les autres dans la limite, et
               de vraies vidéos restaient dehors. Elle revient une fois,
               plus bas. Un de ces points qui porte AUSSI une vidéo à lui
               est gardé. */
            $generiques = \Vendor\Cms\Support\ExplorationVideos::adressesGeneriques();
            $adressesGeneriques = array_keys($generiques);

            $points = MapPoint::query()
                ->active()
                ->inDisplayPeriod()
                ->where(fn ($q) => $q->whereNotNull('display_locations')->orWhereNotNull('etablissement_id'))
                ->when($generiques !== [], fn ($q) => $q->where(fn ($r) => $r
                    ->whereNull('youtube_url')
                    ->orWhereNotNull('etablissement_id')
                    ->orWhereNotIn('youtube_url', $adressesGeneriques)
                    ->orWhereHas('videos', fn ($v) => $v->where('youtube_url', '!=', '')->whereNotIn('youtube_url', $adressesGeneriques))))
                ->with('videos')
                ->orderByDesc('is_featured')
                ->orderBy('title')
                ->limit(5000)
                ->get();

            $etablissements = $this->getGlobalVideoEstablishments(
                $points->pluck('etablissement_id')->filter()->unique()->values()->all()
            );

            // 1. Rattacher chaque point à SA destination.
            $parNiveau = [];
            $rattachement = [];

            foreach ($points as $point) {
                $jeton = $this->destinationLaPlusPrecise($point->display_locations);
                if ($jeton === null) {
                    /* Sans destination précise, un point d'établissement
                       garde sa place : le lieu vient de sa fiche. */
                    if ($point->etablissement_id) {
                        $rattachement[$point->id] = null;
                    }
                    continue;
                }
                $rattachement[$point->id] = $jeton;
                $parNiveau[$jeton[0]][] = $jeton[1];
            }

            if ($rattachement === [] && $generiques === []) {
                return collect();
            }

            // 2. Un seul SELECT par niveau présent, jamais un par point.
            $destinations = [];
            foreach ($parNiveau as $niveau => $ids) {
                [$modele] = static::NIVEAUX_VIDEOS_DESTINATION[$niveau];
                try {
                    $destinations[$niveau] = $modele::query()
                        ->whereIn('id', array_values(array_unique($ids)))
                        ->get()
                        ->keyBy('id');
                } catch (\Throwable $e) {
                    $destinations[$niveau] = collect();
                }
            }

            // 3. Une entrée par vidéo.
            return $points
                ->flatMap(function ($point) use ($rattachement, $destinations, $etablissements, $colonnesEspace, $generiques) {
                    if (!array_key_exists($point->id, $rattachement)) {
                        return [];
                    }

                    /* ⚠ Un point n'appartient PAS à la destination sur
                       la carte de laquelle il s'affiche.

                       `display_locations` dit OÙ un point se montre ; la
                       propriété, elle, se lit dans les colonnes d'espace.
                       L'administration l'écrit noir sur blanc quand on
                       crée un point depuis une destination : « il
                       appartient à la DESTINATION, pas à un
                       établissement : etablissement_id reste vide ».

                       Sans cette distinction, la boutique posée sur la
                       carte du Canada devenait une « vidéo de Canada ».

                       Les points d'une activité ou d'une catégorie
                       n'entrent ni dans l'une ni dans l'autre nature de
                       cette chaîne : ils sont écartés plutôt que rangés
                       sous une destination qui n'est pas la leur. */
                    foreach ($colonnesEspace as $colonne) {
                        if (!empty($point->{$colonne})) {
                            return [];
                        }
                    }

                    $etablissement = $point->etablissement_id
                        ? $etablissements->get($point->etablissement_id)
                        : null;

                    /* Point d'un établissement inactif, ou disparu :
                       rien à montrer, et surtout pas sous une
                       destination. */
                    if ($point->etablissement_id && !$etablissement) {
                        return [];
                    }

                    $nom = $etablissement->name ?? 'Destination';
                    if ($rattachement[$point->id] !== null) {
                        [$niveau, $destinationId] = $rattachement[$point->id];
                        $destination = ($destinations[$niveau] ?? collect())->get($destinationId);
                        if (!$destination) {
                            return [];
                        }

                        [, $segment, $libelleNiveau] = static::NIVEAUX_VIDEOS_DESTINATION[$niveau];
                        $nom = trim((string) ($destination->name ?? '')) ?: 'Destination';
                        $adresse = \Vendor\TravelDestination\Support\UrlDestination::pour($segment, $destination);
                    }

                    /* Le point appartient à un établissement : sa vidéo
                       part sous le nom de cet établissement, pas sous
                       celui de la destination. Rien n'est perdu, la
                       vidéo change seulement de chaîne. */
                    if ($etablissement) {
                        $commun = [
                            'channel' => $etablissement->name ?: 'Etablissement',
                            'origin' => 'etablissement_map',
                            'origin_label' => 'Carte etablissement',
                            'owner_kind' => 'etablissement',
                            'establishment_id' => (int) $etablissement->id,
                            'establishment_name' => $etablissement->name ?: 'Etablissement',
                            'establishment_url' => route('cms.company.home', ['etablissementId' => $etablissement->id]),
                        ];
                    } else {
                        $commun = [
                            'channel' => $nom,
                            'origin' => 'destination_medias',
                            'origin_label' => 'Carte de la destination',
                            'owner_kind' => 'destination',
                            'destination_id' => (int) $destination->id,
                            'destination_level' => $niveau,
                            'destination_level_label' => $libelleNiveau,
                            'destination_name' => $nom,
                            'destination_url' => $adresse,
                            'establishment_id' => null,
                            'establishment_name' => $nom,
                            'establishment_url' => $adresse,
                        ];
                    }

                    /* De quoi ranger la vidéo (voir ExplorationVideos::ranger). */
                    $commun['_jetons'] = \Vendor\Cms\Support\ExplorationVideos::jetons($point->display_locations);
                    $commun['_point_id'] = $point->id;
                    $commun['_categorie_id'] = $point->map_category_id;
                    $commun['_categorie'] = $point->category;

                    $estGenerique = fn (string $lien) => !$etablissement && isset($generiques[$lien]);
                    $entrees = [];

                    $sienne = trim((string) ($point->youtube_url ?? ''));
                    if ($sienne !== '' && !$estGenerique($sienne)) {
                        $entrees[] = $this->makeVideoChannelItem(array_merge($commun, [
                            'id' => ($etablissement ? 'point-' : 'destination-point-') . $point->id,
                            'title' => $point->title ?: $nom,
                            'description' => $point->description,
                            'url' => $sienne,
                            'thumbnail' => $point->main_image_url,
                            'order' => $point->is_featured ? 10 : 500,
                        ]));
                    }

                    foreach ($point->videos as $rang => $video) {
                        $lien = trim((string) ($video->youtube_url ?? ''));
                        if ($lien === '' || $estGenerique($lien)) {
                            continue;
                        }

                        $entrees[] = $this->makeVideoChannelItem(array_merge($commun, [
                            'id' => ($etablissement ? 'point-video-' : 'destination-video-') . $video->id,
                            'title' => $video->title ?: ($point->title ?: $nom),
                            'description' => $point->title,
                            'url' => $lien,
                            'thumbnail' => null,
                            'order' => 600 + (int) ($video->sort_order ?? $rang),
                        ]));
                    }

                    return $entrees;
                })
                ->merge($this->videosGeneriques($generiques))
                ->values();
        } catch (\Throwable $e) {
            Log::warning('Chaine videos : videos de destinations indisponibles', [
                'message' => $e->getMessage(),
            ]);

            return collect();
        }
    }

    /**
     * La vidéo commune à des centaines de destinations : une seule carte,
     * placée au lieu qu'elles partagent toutes (l'Ontario, ou le monde).
     *
     * @param array<string, int> $generiques  adresse → nombre de destinations
     */
    protected function videosGeneriques(array $generiques): Collection
    {
        return collect($generiques)->map(function (int $nombre, string $adresse) {
            $point = MapPoint::query()->active()->inDisplayPeriod()
                ->whereNull('etablissement_id')
                ->where('youtube_url', $adresse)
                ->orderBy('id')
                ->first();

            if (!$point) {
                return null;
            }

            $jeton = \Vendor\Cms\Support\ExplorationVideos::lieuCommun($adresse, $nombre, $point->display_locations);
            $destination = null;
            $commun = [];
            if ($jeton !== null) {
                [$niveau, $id] = explode(':', $jeton);
                [$modele, $segment, $libelle] = static::NIVEAUX_VIDEOS_DESTINATION[$niveau];
                if ($destination = $modele::query()->find((int) $id)) {
                    $url = \Vendor\TravelDestination\Support\UrlDestination::pour($segment, $destination);
                    $commun = [
                        'destination_id' => (int) $destination->id,
                        'destination_level' => $niveau,
                        'destination_level_label' => $libelle,
                        'destination_name' => $destination->name,
                        'destination_url' => $url,
                        'establishment_url' => $url,
                    ];
                }
            }

            return $this->makeVideoChannelItem($commun + [
                'id' => 'destination-point-' . $point->id,
                'title' => 'Découvrir ' . ($destination->name ?? 'les destinations Go Exploria'),
                'description' => 'Vidéo de présentation commune à ' . number_format($nombre, 0, ',', ' ') . ' destinations.',
                'url' => $adresse,
                'thumbnail' => null,
                'channel' => $destination->name ?? 'Go Exploria',
                'origin' => 'destination_medias',
                'origin_label' => 'Carte de la destination',
                'owner_kind' => 'destination',
                'establishment_name' => $destination->name ?? 'Go Exploria',
                'order' => 900,
                'generique' => true,
                '_jetons' => $jeton !== null ? [$jeton] : [],
                '_point_id' => $point->id,
                '_categorie_id' => $point->map_category_id,
                '_categorie' => $point->category,
            ]);
        })->filter()->values();
    }

    protected function makeVideoChannelItem(array $data): array
    {
        $rawUrl = trim((string) ($data['url'] ?? ''));
        $iframeSrc = $this->extractIframeSrc($rawUrl) ?: $rawUrl;
        $source = $this->detectVideoChannelSource($iframeSrc);
        $embed = $this->toVideoChannelEmbedUrl($iframeSrc, $source);
        $thumbnail = trim((string) ($data['thumbnail'] ?? ''));
        $proprietaire = $data['owner_kind'] ?? 'etablissement';

        if ($thumbnail === '' && $source['name'] === 'youtube' && $source['id']) {
            $thumbnail = 'https://i.ytimg.com/vi/' . $source['id'] . '/hqdefault.jpg';
        }

        return [
            'id' => $data['id'] ?? null,
            'title' => trim((string) ($data['title'] ?? 'Video')),
            'description' => trim((string) ($data['description'] ?? '')),
            'channel' => trim((string) ($data['channel'] ?? $data['origin_label'] ?? 'Videos')) ?: 'Videos',
            'origin' => $data['origin'] ?? 'videos',
            'origin_label' => $data['origin_label'] ?? 'Videos',
            'source' => $source['name'],
            'source_label' => $source['label'],
            'source_id' => $source['id'],
            'play_url' => $embed ?: $iframeSrc,
            'raw_url' => $iframeSrc,
            'thumbnail' => $thumbnail !== '' ? $thumbnail : null,
            'is_iframe' => $source['name'] !== 'local',
            'order' => (int) ($data['order'] ?? 1000),
            'establishment_id' => $data['establishment_id'] ?? null,
            'establishment_name' => $data['establishment_name'] ?? null,
            'establishment_url' => $data['establishment_url'] ?? null,

            /* Propriétaire de la vidéo : un établissement (le cas
               historique, donc la valeur par défaut) ou une destination.
               Les champs suivants ne sont remplis que dans le second cas :
               la page s'en sert pour son filtre par nature, la recherche
               pour retrouver une vidéo par le nom de sa destination. */
            'owner_kind' => $proprietaire,
            /* Rang de tri : les vidéos de destination passent devant
               celles des établissements, partout où la liste est triée. */
            'owner_rank' => $proprietaire === 'destination' ? 0 : 1,
            'destination_id' => $data['destination_id'] ?? null,
            'destination_level' => $data['destination_level'] ?? null,
            'destination_level_label' => $data['destination_level_label'] ?? null,
            'destination_name' => $data['destination_name'] ?? null,
            'destination_url' => $data['destination_url'] ?? null,
            'generique' => (bool) ($data['generique'] ?? false),
        ] + array_intersect_key($data, ['_jetons' => 1, '_point_id' => 1, '_categorie_id' => 1, '_categorie' => 1]);
    }

    protected function buildGlobalVideoSuggestions(Collection $videos, string $query): array
    {
        $recherche = new \App\Support\RechercheIntelligente($query);

        return $videos
            ->flatMap(fn ($video) => [
                $video['title'] ?? null,
                $video['channel'] ?? null,
                $video['source_label'] ?? null,
                $video['origin_label'] ?? null,
                $video['establishment_name'] ?? null,
                $video['destination_name'] ?? null,
            ])
            ->filter()
            ->unique()
            ->filter(fn ($value) => trim($query) === '' || $recherche->correspond((string) $value))
            ->take(10)
            ->values()
            ->all();
    }

    protected function isVideoChannelPayload($type, ?string $url): bool
    {
        $type = mb_strtolower((string) $type, 'UTF-8');
        $url = trim((string) $url);

        return str_contains($type, 'video')
            || $this->detectVideoChannelSource($url)['name'] !== 'local'
            || (bool) preg_match('/\.(mp4|webm|ogg|mov|m4v)(\?.*)?$/i', $url);
    }

    protected function detectVideoChannelSource(?string $url): array
    {
        $value = trim((string) $url);

        if (preg_match('/(?:youtube\.com\/(?:watch\?v=|shorts\/|live\/|embed\/)|youtu\.be\/)([A-Za-z0-9_-]{11})/i', $value, $m)) {
            return ['name' => 'youtube', 'label' => 'YouTube', 'id' => $m[1]];
        }

        if (preg_match('/(?:vimeo\.com\/(?:.*\/)?|player\.vimeo\.com\/video\/)(\d+)/i', $value, $m)) {
            return ['name' => 'vimeo', 'label' => 'Vimeo', 'id' => $m[1]];
        }

        if (preg_match('/dailymotion\.com\/(?:embed\/)?video\/([A-Za-z0-9]+)/i', $value, $m)) {
            return ['name' => 'dailymotion', 'label' => 'Dailymotion', 'id' => $m[1]];
        }

        return ['name' => 'local', 'label' => 'Video', 'id' => null];
    }

    protected function toVideoChannelEmbedUrl(?string $url, array $source): ?string
    {
        $value = trim((string) $url);
        if ($value === '') {
            return null;
        }

        return match ($source['name']) {
            'youtube' => 'https://www.youtube.com/embed/' . $source['id'],
            'vimeo' => 'https://player.vimeo.com/video/' . $source['id'],
            'dailymotion' => 'https://www.dailymotion.com/embed/video/' . $source['id'],
            default => $value,
        };
    }

    /**
     * Resolve the fallback landing from the active establishment template category.
     */
    protected function resolveTemplateLandingView(?EtablissementTemplate $etablissementTemplate): string
    {
        // Landing UNIQUE : plus de sélection par catégorie de template.
        // Tous les établissements utilisent la même landing générique.
        return 'cms::web.fallback.landing';
    }

    /**
     * Resolve active activities for the current etablissement.
     */
    protected function getEtablissementActivities(): Collection
    {
        $activities = collect();

        try {
            $activities = $this->etablissement->activities()
                ->where('activities.is_active', true)
                ->get(['activities.id', 'activities.name', 'activities.slug', 'activities.description']);
        } catch (\Throwable $e) {
            Log::warning('Unable to load etablissement activities: ' . $e->getMessage(), [
                'etablissement_id' => $this->etablissement->id,
            ]);
        }

        $primaryActivity = $this->etablissement->primaryActivity()
            ->where('is_active', true)
            ->first(['id', 'name', 'slug', 'description']);

        $orderedActivities = collect();

        if (!empty($this->etablissement->other_activity_label)) {
            $fallback = new Activity();
            $fallback->name = (string) $this->etablissement->other_activity_label;
            $fallback->description = 'Activité principale de cet établissement.';
            $orderedActivities->push($fallback);
        }

        if ($primaryActivity) {
            $orderedActivities->push($primaryActivity);
        }

        $activities
            ->reject(fn ($activity) => $primaryActivity && (int) ($activity->id ?? 0) === (int) $primaryActivity->id)
            ->each(fn ($activity) => $orderedActivities->push($activity));

        return $orderedActivities
            ->unique(fn ($activity) => mb_strtolower(\Illuminate\Support\Str::ascii((string) ($activity->name ?? '')), 'UTF-8'))
            ->values();
    }

    /**
     * Build dynamic sections according to activities.
     */
    protected function buildActivitySections(Collection $activities): array
    {
        $sections = [];

        foreach ($activities as $activity) {
            $name = (string) ($activity->name ?? 'Activité');
            $lower = mb_strtolower($name, 'UTF-8');

            $section = [
                'name' => $name,
                'headline' => 'Développez votre présence sur ce marché',
                'icon' => 'fas fa-bullseye',
                'items' => [
                    'Optimisation de votre visibilité locale et internationale.',
                    'Diffusion multi-canaux de vos contenus et offres.',
                    'Acquisition de contacts qualifiés via vos espaces dédiés.',
                ],
                'cta' => route('devis'),
            ];

            if (str_contains($lower, 'restaurant') || str_contains($lower, 'alimentation') || str_contains($lower, 'café') || str_contains($lower, 'bar')) {
                $section['headline'] = 'Expériences culinaires et terroir en vedette';
                $section['icon'] = 'fas fa-utensils';
                $section['items'] = [
                    'Menus vedettes, ambiance et storytelling de marque.',
                    'Promotions ciblées et mise en avant de vos spécialités.',
                    'Parcours client orienté réservation et demande de devis.',
                ];
            } elseif (str_contains($lower, 'hotel') || str_contains($lower, 'hôtel') || str_contains($lower, 'auberge') || str_contains($lower, 'hébergement') || str_contains($lower, 'hebergement')) {
                $section['headline'] = 'Hébergement premium et conversion directe';
                $section['icon'] = 'fas fa-bed';
                $section['items'] = [
                    'Présentation immersive de vos chambres et services.',
                    'Mise en confiance avec avis clients et preuves sociales.',
                    'Tunnel de conversion vers demande d’information rapide.',
                ];
            } elseif (str_contains($lower, 'voyage') || str_contains($lower, 'tourisme') || str_contains($lower, 'destination') || str_contains($lower, 'forfait')) {
                $section['headline'] = 'Destination et forfaits à fort impact commercial';
                $section['icon'] = 'fas fa-plane-departure';
                $section['items'] = [
                    'Séquences visuelles et offres saisonnières engageantes.',
                    'Parcours multilingue pour marchés nationaux et internationaux.',
                    'Liens directs vers devis et activations marketing.',
                ];
            } elseif (str_contains($lower, 'location') || str_contains($lower, 'auto') || str_contains($lower, 'transport') || str_contains($lower, 'véhicule') || str_contains($lower, 'vehicule')) {
                $section['headline'] = 'Mobilité 4 saisons et offres de location';
                $section['icon'] = 'fas fa-car-side';
                $section['items'] = [
                    'Catalogue clair de vos solutions auto, bus et VR.',
                    'Arguments commerciaux prêts à convertir rapidement.',
                    'Intégration de campagnes ponctuelles et promotions.',
                ];
            } elseif (str_contains($lower, 'immobilier') || str_contains($lower, 'chalet') || str_contains($lower, 'maison')) {
                $section['headline'] = 'Immobilier et résidences touristiques';
                $section['icon'] = 'fas fa-home';
                $section['items'] = [
                    'Mise en scène premium de vos biens et projets.',
                    'Fiches détaillées avec médias engageants.',
                    'Contact qualifié orienté vente et investissement.',
                ];
            }

            $sections[] = $section;
        }

        if (empty($sections)) {
            $sections[] = [
                'name' => 'Activités de votre établissement',
                'headline' => 'Construisez une présence digitale moderne et rentable',
                'icon' => 'fas fa-rocket',
                'items' => [
                    'Page professionnelle prête à convertir vos visiteurs.',
                    'Sections commerciales personnalisées selon votre marché.',
                    'Accès direct aux plans pour accélérer votre croissance.',
                ],
                'cta' => route('devis'),
            ];
        }

        return $sections;
    }

    /**
     * Check if activity list contains one of the given keywords.
     */
    protected function hasActivityKeyword(Collection $activities, array $keywords): bool
    {
        foreach ($activities as $activity) {
            $haystack = mb_strtolower((string) ($activity->name ?? ''), 'UTF-8');
            foreach ($keywords as $keyword) {
                if (str_contains($haystack, mb_strtolower($keyword, 'UTF-8'))) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Resolve best coordinates from etablissement geo hierarchy.
     */
    protected function resolveEtablissementCoordinates(): array
    {
        $fallback = ['lat' => 46.8139, 'lng' => -71.2082];

        try {
            $this->etablissement->loadMissing(['villeRelation', 'region', 'province', 'country', 'continent']);
            $sources = [
                $this->etablissement->villeRelation,
                $this->etablissement->region,
                $this->etablissement->province,
                $this->etablissement->country,
                $this->etablissement->continent,
            ];

            foreach ($sources as $source) {
                if (!$source) {
                    continue;
                }

                $lat = isset($source->latitude) ? (float) $source->latitude : null;
                $lng = isset($source->longitude) ? (float) $source->longitude : null;

                if ($lat !== null && $lng !== null && $lat !== 0.0 && $lng !== 0.0) {
                    return ['lat' => $lat, 'lng' => $lng];
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Unable to resolve establishment coordinates: ' . $e->getMessage(), [
                'etablissement_id' => $this->etablissement->id,
            ]);
        }

        return $fallback;
    }

    /**
     * HTML fallback
     */
    protected function getFallbackHtml($errorMessage = null)
    {
        return '<!DOCTYPE html>
        <html lang="fr">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>' . e($this->etablissement->name) . '</title>
            <style>
                * { margin: 0; padding: 0; box-sizing: border-box; }
                body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: #f5f5f5; color: #333; line-height: 1.6; }
                .container { max-width: 1200px; margin: 0 auto; padding: 20px; }
                .header { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 60px 0; text-align: center; margin-bottom: 40px; }
                .header h1 { font-size: 2.5rem; margin-bottom: 10px; }
                .content { background: white; padding: 40px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); text-align: center; }
                .alert { background: #fff3cd; border: 1px solid #ffc107; padding: 15px; border-radius: 8px; margin-bottom: 20px; color: #856404; }
                .footer { text-align: center; padding: 20px; color: #666; border-top: 1px solid #eee; margin-top: 40px; }
            </style>
        </head>
        <body>
            <div class="header">
                <div class="container">
                    <h1>' . e($this->etablissement->name) . '</h1>
                </div>
            </div>
            <div class="container">
                <div class="content">
                    ' . ($errorMessage ? '<div class="alert">⚠️ ' . e($errorMessage) . '</div>' : '') . '
                    <h2>Site en construction</h2>
                    <p>Notre site est actuellement en cours de configuration.</p>
                </div>
            </div>
            <div class="footer">
                <p>&copy; ' . date('Y') . ' ' . e($this->etablissement->name) . '</p>
            </div>
        </body>
        </html>';
    }

    /**
     * Construit la réponse HTTP
     */
    protected function buildResponse($html, array $seoContext = [])
    {
        // Sites multilingues : textes traduits AVANT tout le reste (les blocs
        // injectés ensuite ne portent pas d'étiquettes).
        [$html, $seoContext] = $this->appliquerTraductions($html, $seoContext);
        $html = $this->injectSeoMeta($html, $seoContext);
        $html = $this->injectCartDrawer($html);
        $html = $this->injectProductModal($html);
        $html = $this->injectShopTools($html);
        $html = $this->injectNewsletter($html);
        $html = $this->injectImmoRequestForm($html);
        $html = $this->injectTemplateContactForm($html);
        $html = $this->injectLandingMap($html, $seoContext);
        $html = $this->injectSwiperAssets($html);
        $html = $this->injectEmbedBridge($html);
        $html = $this->appliquerLangue($html);

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=utf-8',
        ]);
    }

    /**
     * Injecte le pont parent-enfant sur TOUTE page d'établissement.
     *
     * ─────────────────────────────────────────────────────────────────────
     * POURQUOI ICI, ET PLUS SEULEMENT DANS embed()
     * ─────────────────────────────────────────────────────────────────────
     * Le pont n'était posé que par `embed()`, qui ne rend que l'ACCUEIL. Or
     * l'iframe du shell ne se referme pas quand le visiteur clique un lien du
     * menu : elle navigue vers `/company/{id}/page/{slug}`, une page rendue
     * sans pont. Conséquences, toutes silencieuses :
     *
     *   • la hauteur n'est plus annoncée — l'iframe garde celle de l'accueil,
     *     et la page intérieure se retrouve tronquée ou suivie d'un grand vide ;
     *   • aucune modale n'est recalée sur la bande visible : dans une iframe
     *     haute comme son contenu, un `position:fixed` se centre sur la PAGE,
     *     donc la fiche s'ouvre tout en bas.
     *
     * Ce défaut est resté invisible tant que les gabarits n'avaient qu'une
     * page. Il est apparu avec les pages secondaires livrées par les
     * templates (voir TemplateInstaller::createSecondaryPages).
     *
     * Poser le pont partout ne coûte rien : sa toute première ligne est
     * `if (window.self === window.top) return;`. Hors iframe, il ne fait
     * strictement rien.
     */
    protected function injectEmbedBridge($html)
    {
        if (! is_string($html) || $html === '') {
            return $html;
        }

        $pos = strripos($html, '</body>');

        if ($pos === false) {
            return $html;
        }

        // Déjà posé : embed() garde son injection, et deux ponts se
        // disputeraient la hauteur annoncée. Le shell parent porte le même
        // marqueur, mais il ne passe jamais par cet entonnoir — platformSite()
        // le rend directement.
        if (strpos($html, "CHANNEL = 'gx-embed'") !== false) {
            return $html;
        }

        try {
            $pont = view('cms::web.embed.partials.child-bridge')->render();
        } catch (\Throwable $e) {
            Log::warning('Embed bridge injection failed: ' . $e->getMessage());

            return $html;
        }

        return substr($html, 0, $pos) . $pont . substr($html, $pos);
    }

    /**
     * Insère un bloc juste avant la DERNIÈRE balise </body> de la page.
     *
     * ⚠ La dernière, jamais la première. Chaque greffe s'ajoute derrière les
     * précédentes ; si l'une d'elles cite la balise fermante du body — dans un
     * commentaire CSS, une chaîne JS —, viser la PREMIÈRE occurrence posait la
     * greffe suivante AU MILIEU de ce bloc. Constaté sur un site Mixte
     * (établissement 10516) : le pont de contact s'est inséré dans un
     * commentaire de la feuille gx-immo-request, sa balise de fin de feuille
     * a refermé celle-ci, et le reste du CSS s'affichait en texte brut en bas
     * du site.
     *
     * substr et non preg_replace : les blocs contiennent des `$` et des `${…}`
     * qu'un remplacement prendrait pour des références de capture.
     */
    protected function insererAvantFinBody(string $html, string $bloc): string
    {
        $pos = strripos($html, '</body>');

        if ($pos === false) {
            return $html;
        }

        return substr($html, 0, $pos) . $bloc . substr($html, $pos);
    }

    /**
     * Charge et initialise Swiper côté front lorsque la page contient du markup
     * Swiper (hero vidéos, galerie). Les templates ne portent aucun <script>.
     */
    protected function injectSwiperAssets($html)
    {
        if (!is_string($html) || $html === '') {
            return $html;
        }
        if (stripos($html, '</body>') === false) {
            return $html;
        }
        // Rien à faire si pas de markup Swiper, ou si déjà initialisé
        if (stripos($html, 'swiper-slide') === false && stripos($html, 'data-swiper') === false) {
            return $html;
        }
        if (stripos($html, 'swiper-bundle') !== false) {
            return $html;
        }

        try {
            $assets = view('cms::web.fallback.partials.swiper-autoinit')->render();
        } catch (\Throwable $e) {
            \Log::warning('Swiper assets injection failed: ' . $e->getMessage());
            return $html;
        }

        return $this->insererAvantFinBody($html, $assets);
    }

    /**
     * Injecte le panier (drawer + icône flottante + logique) sur les sites des
     * établissements. Ne fait rien si le panier est déjà présent (pages landing
     * qui l'incluent déjà) ou si la page n'a pas de balise </body>.
     */
    /**
     * Branche la carte interactive de l'établissement sur un gabarit CMS.
     *
     * La carte et ses points sont saisis dans l'onglet « Carte et vidéos » de
     * l'espace entreprise, mais le partial qui les affiche n'était inclus que
     * dans les vues de repli (`landing.blade.php`) : un site rendu par un
     * gabarit CMS ne la montrait JAMAIS, quoi que le client active côté admin.
     *
     * Le gabarit déclare l'emplacement voulu avec une section porteuse de
     * `data-gx-map` ; ce bloc la remplace par la vraie carte au rendu. Comme
     * les autres greffes, l'injection se fait à l'affichage : elle atteint donc
     * aussi les sites déjà installés, dont la page est une copie figée.
     *
     * ⚠ Le partial est ENTIÈREMENT gardé : sans carte activée ou sans point
     * saisi, il ne rend rien. On retire alors la section d'attente plutôt que
     * de laisser un titre au-dessus du vide.
     */
    protected function injectLandingMap($html, array $seoContext = [])
    {
        if (!is_string($html) || $html === '') {
            return $html;
        }

        // Une section d'attente, jamais imbriquée : le motif s'arrête au
        // premier `</section>`, ce que le gabarit garantit.
        $motif = '#<section[^>]*\bdata-gx-map\b[^>]*>.*?</section>#is';

        if (!preg_match($motif, $html, $attente)) {
            return $html;
        }

        // Un gabarit peut demander le MOTEUR de la carte des activites
        // (`data-gx-map-moteur="activite"`) : Leaflet, cascade de
        // destinations, filtres de categories, grappes et fiche detaillee.
        // Reserve aux gabarits qui le demandent : les sites deja en ligne
        // gardent leur carte Google / points video, inchangee.
        if (preg_match('/\bdata-gx-map-moteur="activite"/i', $attente[0])) {
            return \Vendor\Activities\Support\CarteMonde::injecter(
                $html,
                'etablissement',
                (int) ($this->etablissement->id ?? 0)
            );
        }

        // Le gabarit peut demander la carte à l'identique de celle du site
        // (`data-gx-map-variante="section"`). Par défaut : variante claire.
        $variante = preg_match('/\bdata-gx-map-variante="(section|gabarit)"/i', $attente[0], $v)
            ? strtolower($v[1])
            : 'gabarit';

        try {
            $carte = view('cms::web.fallback.partials.landing-map-video-points', [
                'etablissement'     => $this->etablissement,
                'siteName'          => $this->etablissement->name ?? null,
                // Posée dans un gabarit CMS, sur le fond CLAIR de celui-ci : la
                // partial y retourne ses commandes en thème clair (sélecteur de
                // région et filtres étaient en sable sur blanc, illisibles).
                'landingMapVariant' => $variante,
                'landingMapLocation' => !empty($seoContext['is_home']) ? 'home' : 'etablissement',
                // L'accueil du site est aussi la page publique de l'établissement :
                // accepter les points ciblés sur l'un ou l'autre emplacement.
                'landingMapLocations' => !empty($seoContext['is_home'])
                    ? ['home', 'etablissement']
                    : ['etablissement'],
            ])->render();
        } catch (\Throwable $e) {
            \Log::warning('Landing map injection failed: ' . $e->getMessage());

            return $html;
        }

        // Carte vide (ni point vidéo ni bien) et section marquée
        // `data-gx-map-repli` : on GARDE la section d'attente du gabarit — un
        // bloc « Nous situer » avec sa carte OpenStreetMap, déjà recentrée
        // sur l'établissement par TemplateDataBinder (data-gx-bind="map") —
        // et on complète le bouton d'itinéraire. Une boutique sans point
        // sur la carte a tout de même une adresse à montrer.
        if (trim($carte) === '') {
            return preg_replace_callback($motif, function ($m) {
                if (stripos($m[0], 'data-gx-map-videos') !== false) {
                    $attributs = preg_match('/^<section\b([^>]*)>/i', $m[0], $ouverture)
                        ? $ouverture[1]
                        : '';

                    return '<section' . $attributs . '><div role="status" style="max-width:760px;margin:0 auto;padding:28px 24px;border:1px solid #cbd5e1;border-radius:14px;background:#f8fafc;color:#334155;text-align:center;font:500 15px/1.6 system-ui,sans-serif;">'
                        . '<strong style="display:block;margin-bottom:6px;color:#0f172a;font-size:17px;">Aucun point Maps Vidéos à afficher</strong>'
                        . '<span>Vérifiez qu’au moins un point est activé, qu’il contient une vidéo et que son emplacement correspond à cette page.</span>'
                        . '</div></section>';
                }

                return stripos($m[0], 'data-gx-map-repli') !== false
                    ? $this->completerRepliCarte($m[0])
                    : '';
            }, $html, 1);
        }

        // L'identifiant de la section d'attente est conservé autour de la
        // carte : les ancres du gabarit (« Nous situer » → #mkt-carte…)
        // continuent d'y mener. La carte, elle, porte `#map`.
        if (preg_match('/^<section\b[^>]*\bid="([^"]+)"/i', $attente[0], $id) && $id[1] !== 'map') {
            $carte = '<div id="' . e($id[1]) . '" class="gx-carte-gabarit">' . $carte . '</div>';
        }

        // preg_replace interpréterait les `$` du partial comme des références
        // arrière : on passe par un rappel.
        return preg_replace_callback($motif, function () use ($carte) {
            return $carte;
        }, $html, 1);
    }

    /**
     * Section de repli de la carte : pose l'itinéraire vers l'établissement
     * sur les liens `data-gx-map-itineraire`. L'adresse fait foi quand elle
     * existe (plus précise que les coordonnées de la ville) ; sinon les
     * coordonnées résolues.
     */
    protected function completerRepliCarte(string $section): string
    {
        $adresse = trim(implode(', ', array_filter([
            $this->etablissement->address ?? $this->etablissement->adresse ?? null,
            $this->etablissement->villeRelation->name ?? null,
        ])));

        if ($adresse !== '') {
            $destination = $adresse;
        } else {
            $c = $this->coordonneesPourTemplate();
            $destination = ($c['lat'] ?? '') . ',' . ($c['lng'] ?? '');
        }

        // Itinéraire OpenStreetMap (gratuit) : « to » accepte une adresse ou « lat,lng ».
        $lien = 'https://www.openstreetmap.org/directions?to=' . rawurlencode($destination);

        return preg_replace_callback('/<a\b([^>]*data-gx-map-itineraire[^>]*)>/i', function ($m) use ($lien) {
            $attributs = preg_replace('/\shref="[^"]*"/i', '', $m[1]);

            return '<a href="' . e($lien) . '"' . $attributs . '>';
        }, $section);
    }

    protected function injectCartDrawer($html)
    {
        if (!is_string($html) || $html === '') {
            return $html;
        }
        if (stripos($html, '</body>') === false) {
            return $html;
        }
        if (stripos($html, 'data-cms-cart-drawer') !== false) {
            return $html; // déjà présent
        }

        try {
            $drawer = view('cms::web.fallback.partials.landing-cart-drawer', [
                'etablissement' => $this->etablissement,
            ])->render();
        } catch (\Throwable $e) {
            \Log::warning('Cart drawer injection failed: ' . $e->getMessage());
            return $html;
        }

        return $this->insererAvantFinBody($html, $drawer);
    }

    /**
     * Branche le formulaire de demande de la fiche d'un bien.
     *
     * Le gabarit immobilier affiche un message de succès sans rien envoyer :
     * ce bloc complète le formulaire (dates, voyageurs) et transmet vraiment
     * la demande. Injecté au rendu, il atteint aussi les sites déjà installés,
     * dont la page est une copie figée du gabarit.
     *
     * N'agit que sur les pages qui portent la fiche (`data-im-detail`).
     */
    protected function injectImmoRequestForm($html)
    {
        if (! is_string($html) || $html === '') {
            return $html;
        }
        if (stripos($html, '</body>') === false) {
            return $html;
        }
        if (stripos($html, 'data-im-detail') === false) {
            return $html;   // pas de fiche de bien sur cette page
        }
        if (stripos($html, '__gxImmoRequest') !== false) {
            return $html;   // déjà branché
        }

        try {
            // Le calendrier vient APRÈS le formulaire : il s'installe dans les
            // champs de date que celui-ci pose.
            $bloc = view('cms::web.fallback.partials.gx-immo-request', [
                'etablissement' => $this->etablissement,
            ])->render()
                . view('cms::web.fallback.partials.gx-immo-calendar', [
                    'etablissement' => $this->etablissement,
                ])->render()
                // Media principal de la fiche : photo ou video. Lit GX_IMMO,
                // deja pose par gx-immo-data — aucune requete de plus.
                . view('cms::web.fallback.partials.gx-immo-media')->render();
        } catch (\Throwable $e) {
            \Log::warning('Immo request form injection failed: ' . $e->getMessage());

            return $html;
        }

        return $this->insererAvantFinBody($html, $bloc);
    }

    /**
     * Branche les formulaires de gabarit sur la messagerie de l'établissement.
     *
     * ⚠ POURQUOI UNE INJECTION, ET PAS LE GESTIONNAIRE PARTAGÉ.
     * Le site d'établissement est rendu dans une <iframe> ; landing-contact-ajax
     * vit dans le shell PARENT, son écouteur ne voit donc aucun formulaire du
     * gabarit. Il n'ajoute pas non plus de jeton CSRF, et un gabarit stocké en
     * base ne peut écrire ni @csrf ni route(). Le pont est rendu ICI, dans le
     * document du gabarit, avec l'URL et le jeton calculés par Blade — comme
     * gx-immo-request pour les biens.
     *
     * N'agit que sur les pages qui portent un formulaire `data-gx-contact`.
     * Injecté au rendu, il atteint aussi les sites déjà installés.
     *
     * La garde « déjà branché » vise `data-gx-contact-pont`, que seul le pont
     * émet : un gabarit peut citer `__gxContactPont` dans son propre script
     * (pour savoir si le pont est là) sans empêcher l'injection.
     */
    protected function injectTemplateContactForm($html)
    {
        if (! is_string($html) || $html === '') {
            return $html;
        }
        if (stripos($html, '</body>') === false) {
            return $html;
        }
        if (stripos($html, 'data-gx-contact') === false) {
            return $html;   // aucun formulaire de gabarit sur cette page
        }
        if (stripos($html, 'data-gx-contact-pont') !== false) {
            return $html;   // déjà branché
        }
        if (! $this->etablissement) {
            return $html;   // sans établissement, pas d'adresse d'envoi
        }

        try {
            $bloc = view('cms::web.fallback.partials.gx-contact-form', [
                'etablissement' => $this->etablissement,
            ])->render();
        } catch (\Throwable $e) {
            \Log::warning('Template contact form injection failed: ' . $e->getMessage());

            return $html;
        }

        return $this->insererAvantFinBody($html, $bloc);
    }

    /**
     * Injecte la modale de détail produit sur les pages qui portent des cartes
     * hydratées (`data-gx-modal`). Rien à faire ailleurs : une page sans
     * produit n'a aucune raison d'embarquer ce balisage ni ce script.
     */
    protected function injectProductModal($html)
    {
        if (!is_string($html) || $html === '') {
            return $html;
        }
        if (stripos($html, '</body>') === false) {
            return $html;
        }
        if (stripos($html, 'data-gx-modal') === false) {
            return $html;   // aucune carte produit sur cette page
        }
        if (stripos($html, 'data-gxpm-shell') !== false) {
            return $html;   // déjà présente
        }

        try {
            $modale = view('cms::web.fallback.partials.gx-product-modal')->render();
        } catch (\Throwable $e) {
            \Log::warning('Product modal injection failed: ' . $e->getMessage());

            return $html;
        }

        return $this->insererAvantFinBody($html, $modale);
    }

    /**
     * Outils de boutique des gabarits : recherche avec suggestions, favoris
     * relus en base, badge du panier et liens vers la boutique.
     *
     * Un gabarit stocké en base ne connaît ni l'identifiant de son
     * établissement ni les adresses de la boutique : ce bloc les apporte, au
     * rendu, aux pages qui portent un des repères `data-gx-search`,
     * `data-gx-wish*`, `data-gx-cart-count` ou `data-gx-shop-link`.
     */
    protected function injectShopTools($html)
    {
        if (! is_string($html) || $html === '' || stripos($html, '</body>') === false) {
            return $html;
        }
        if (! preg_match('/data-gx-(search|wish|cart-count|shop-link)\b/i', $html)) {
            return $html;
        }
        if (stripos($html, 'data-gx-wish-shell') !== false) {
            return $html;   // déjà posé
        }
        if (! $this->etablissement) {
            return $html;
        }

        try {
            $bloc = view('cms::web.fallback.partials.gx-shop-tools', [
                'etablissement' => $this->etablissement,
            ])->render();
        } catch (\Throwable $e) {
            \Log::warning('Shop tools injection failed: ' . $e->getMessage());

            return $html;
        }

        return $this->insererAvantFinBody($html, $bloc);
    }

    /**
     * Branche les formulaires d'infolettre des gabarits (`data-gx-newsletter`)
     * sur les abonnés du Mail marketing de l'établissement.
     */
    protected function injectNewsletter($html)
    {
        if (! is_string($html) || $html === '' || stripos($html, '</body>') === false) {
            return $html;
        }
        // Un vrai formulaire, pas une simple mention : le script du gabarit
        // cite le repère en sélecteur, sur toutes ses pages.
        if (! preg_match('/<form\b[^>]*\bdata-gx-newsletter\b/i', $html) || stripos($html, 'data-gx-newsletter-pont') !== false) {
            return $html;
        }
        if (! $this->etablissement) {
            return $html;
        }

        try {
            $bloc = view('cms::web.fallback.partials.gx-newsletter', [
                'etablissement' => $this->etablissement,
            ])->render();
        } catch (\Throwable $e) {
            \Log::warning('Newsletter bridge injection failed: ' . $e->getMessage());

            return $html;
        }

        return $this->insererAvantFinBody($html, $bloc);
    }

    protected function buildSeoContext($page = null, bool $isPreview = false): array
    {
        $siteName = trim((string) get_site_name($this->etablissement->id));
        if ($siteName === '') {
            $siteName = trim((string) ($this->etablissement->name ?? 'GoExploria'));
        }

        $meta = (array) (($page && is_array($page->meta ?? null)) ? $page->meta : []);
        $title = trim((string) ($meta['seo_title'] ?? ''));
        if ($title === '') {
            $title = $this->titreParDefaut($siteName, $page);
        }

        $description = trim((string) ($meta['seo_description'] ?? ''));
        if ($description === '') {
            $description = trim((string) ($this->etablissement->getSetting('site_description', null, 'general') ?? ''));
        }
        if ($description === '') {
            $description = trim((string) get_site_description($this->etablissement->id));
        }
        if ($description === '') {
            $description = $siteName . ' - GoExploria';
        }

        $keywords = trim((string) ($meta['seo_keywords'] ?? ''));
        if ($keywords === '') {
            $keywords = trim((string) ($this->etablissement->getSetting('seo_keywords', null, 'seo') ?? ''));
        }

        $slogan = trim((string) ($this->etablissement->getSetting('slogan', null, 'general') ?? ''));

        $canonical = trim((string) ($meta['canonical_url'] ?? ''));
        if ($canonical === '') {
            $canonical = url()->current();
        }

        $image = trim((string) get_logo_url($this->etablissement->id));
        if ($image === '') {
            $slider = $this->getLandingCmsSliders()->first();
            $image = trim((string) (
                data_get($slider, 'image_url')
                ?: data_get($slider, 'thumbnail_url')
                ?: data_get($slider, 'image_path')
                ?: data_get($slider, 'thumbnail_path')
                ?: ''
            ));
        }

        return array_merge([
            'title' => $title,
            'description' => $description,
            'keywords' => $keywords,
            'slogan' => $slogan,
            'canonical' => $canonical,
            'image' => $image,
            'site_name' => $siteName,
            // getHomePage() peut retomber sur le slug `home` quand aucun
            // is_home n'est défini ; ce cas doit quand même charger les
            // points cochés « Page accueil » dans Maps Vidéos.
            'is_home' => $page
                ? ((bool) ($page->is_home ?? false) || strtolower((string) ($page->slug ?? '')) === 'home')
                : true,
            // Sites multilingues : clés « p{id}@title »… (appliquerTraductions).
            'page_id' => $page ? (int) ($page->id ?? 0) : 0,
        ], $this->seoOptionsPage($meta, $title, $description, $image, $isPreview));
    }

    /**
     * Titre sans « Titre SEO » saisi : nom de l'établissement en tête, le nom
     * seul pour l'accueil (ou sans page).
     * ⚠ Copie de PublicPageController::titreParDefaut : modifier les deux.
     */
    protected function titreParDefaut(string $siteName, $page): string
    {
        $titrePage = trim((string) ($page->title ?? ''));
        $accueil = ! $page || (bool) ($page->is_home ?? false) || strtolower((string) ($page->slug ?? '')) === 'home';

        if ($titrePage === '' || $accueil || mb_strtolower($titrePage) === mb_strtolower($siteName)) {
            return $siteName;
        }

        return $siteName . ' | ' . $titrePage;
    }

    /**
     * Options du bloc SEO de l'admin (« Modifier la page ») : image et textes de
     * partage, indexation, type schema.org. Sans réglage, mêmes valeurs qu'avant
     * (logo, titre, description, « index, follow »).
     * ⚠ Copie de PublicPageController::seoOptionsPage : modifier les deux.
     */
    protected function seoOptionsPage(array $meta, string $title, string $description, string $image, bool $isPreview): array
    {
        $ogImage = trim((string) ($meta['og_image'] ?? ''));
        if ($ogImage !== '' && ! preg_match('#^https?://#i', $ogImage)) {
            $ogImage = url($ogImage);
        }

        $index = ($meta['robots_index'] ?? 'index') === 'noindex' ? 'noindex' : 'index';
        $follow = ($meta['robots_follow'] ?? 'follow') === 'nofollow' ? 'nofollow' : 'follow';

        $types = ['WebPage', 'AboutPage', 'ContactPage', 'CollectionPage', 'FAQPage', 'ItemPage'];
        $schema = in_array($meta['schema_type'] ?? '', $types, true) ? $meta['schema_type'] : 'WebPage';

        return [
            'image' => $ogImage !== '' ? $ogImage : $image,
            'og_title' => trim((string) ($meta['og_title'] ?? '')) ?: $title,
            'og_description' => trim((string) ($meta['og_description'] ?? '')) ?: $description,
            'robots' => $isPreview ? 'noindex, nofollow' : $index . ', ' . $follow,
            'schema_type' => $schema,
            'og_type' => in_array($meta['og_type'] ?? '', ['website', 'article', 'product', 'profile'], true) ? $meta['og_type'] : 'website',
            'og_image_alt' => trim((string) ($meta['og_image_alt'] ?? '')),
            'twitter_card' => ($meta['twitter_card'] ?? '') === 'summary' ? 'summary' : null,
            'twitter_site' => trim((string) ($meta['twitter_site'] ?? '')),
            'author' => trim((string) ($meta['seo_author'] ?? '')),
        ];
    }

    protected function injectSeoMeta(string $html, array $seoContext = []): string
    {
        if (stripos($html, '<head') === false) {
            return $html;
        }

        $title = e((string) ($seoContext['title'] ?? 'GoExploria'));
        $description = e((string) ($seoContext['description'] ?? ''));
        $keywords = e((string) ($seoContext['keywords'] ?? ''));
        $canonical = e((string) ($seoContext['canonical'] ?? url()->current()));
        $image = e((string) ($seoContext['image'] ?? ''));
        $siteName = e((string) ($seoContext['site_name'] ?? 'GoExploria'));
        $robots = e((string) ($seoContext['robots'] ?? 'index, follow'));
        $ogTitle = e((string) ($seoContext['og_title'] ?? ($seoContext['title'] ?? 'GoExploria')));
        $ogDescription = e((string) ($seoContext['og_description'] ?? ($seoContext['description'] ?? '')));
        $ogType = e((string) ($seoContext['og_type'] ?? 'website'));
        $imageAlt = e((string) ($seoContext['og_image_alt'] ?? ''));
        $twitterSite = e((string) ($seoContext['twitter_site'] ?? ''));
        $auteur = e((string) ($seoContext['author'] ?? ''));

        $html = preg_replace('/\s*<!--\s*CMS SEO START\s*-->.*?<!--\s*CMS SEO END\s*-->\s*/is', "\n", $html);
        $html = preg_replace('/<link[^>]*rel=["\']canonical["\'][^>]*>/i', '', $html);

        $seoBlock = [];
        $seoBlock[] = '<!-- CMS SEO START -->';
        $seoBlock[] = '<title>' . $title . '</title>';
        $seoBlock[] = '<link rel="canonical" href="' . $canonical . '">';
        $seoBlock[] = '<meta name="description" content="' . $description . '">';
        if ($keywords !== '') {
            $seoBlock[] = '<meta name="keywords" content="' . $keywords . '">';
        }
        $seoBlock[] = '<meta name="robots" content="' . $robots . '">';
        if ($auteur !== '') {
            $seoBlock[] = '<meta name="author" content="' . $auteur . '">';
        }
        $seoBlock[] = '<meta property="og:type" content="' . $ogType . '">';
        $seoBlock[] = '<meta property="og:site_name" content="' . $siteName . '">';
        $seoBlock[] = '<meta property="og:title" content="' . $ogTitle . '">';
        $seoBlock[] = '<meta property="og:description" content="' . $ogDescription . '">';
        $seoBlock[] = '<meta property="og:url" content="' . $canonical . '">';
        if ($image !== '') {
            $seoBlock[] = '<meta property="og:image" content="' . $image . '">';
            if ($imageAlt !== '') {
                $seoBlock[] = '<meta property="og:image:alt" content="' . $imageAlt . '">';
            }
        }
        $seoBlock[] = '<meta name="twitter:card" content="' . ($seoContext['twitter_card'] ?? ($image !== '' ? 'summary_large_image' : 'summary')) . '">';
        if ($twitterSite !== '') {
            $seoBlock[] = '<meta name="twitter:site" content="' . $twitterSite . '">';
        }
        $seoBlock[] = '<meta name="twitter:title" content="' . $ogTitle . '">';
        $seoBlock[] = '<meta name="twitter:description" content="' . $ogDescription . '">';
        if ($image !== '') {
            $seoBlock[] = '<meta name="twitter:image" content="' . $image . '">';
        }
        $seoBlock[] = $this->seoJsonLd($seoContext);
        $seoBlock[] = '<!-- CMS SEO END -->';

        $seoHtml = implode("\n", $seoBlock) . "\n";

        // Remplacement par fonction : la chaîne peut contenir « $1 » ou des
        // antislashs (JSON-LD, titres) que preg_replace interpréterait.
        if (preg_match('/<\/head>/i', $html)) {
            return preg_replace_callback('/<\/head>/i', fn () => $seoHtml . '</head>', $html, 1);
        }

        return $html;
    }

    /**
     * Données structurées schema.org de la page (type choisi dans l'admin).
     * ⚠ Copie de PublicPageController::seoJsonLd : modifier les deux.
     */
    protected function seoJsonLd(array $seoContext): string
    {
        $donnees = array_filter([
            '@context' => 'https://schema.org',
            '@type' => $seoContext['schema_type'] ?? 'WebPage',
            'name' => (string) ($seoContext['title'] ?? ''),
            'description' => (string) ($seoContext['description'] ?? ''),
            'url' => (string) ($seoContext['canonical'] ?? url()->current()),
            'isPartOf' => ['@type' => 'WebSite', 'name' => (string) ($seoContext['site_name'] ?? '')],
            'primaryImageOfPage' => ($seoContext['image'] ?? '') !== ''
                ? ['@type' => 'ImageObject', 'url' => (string) $seoContext['image']]
                : null,
        ], fn ($v) => $v !== null && $v !== '');

        // JSON_HEX_TAG : un « </script> » dans un titre ne peut pas fermer la balise.
        return '<script type="application/ld+json">'
            . json_encode($donnees, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG)
            . '</script>';
    }

    /**
     * Récupère le thème à utiliser - CORRIGÉ
     */
    protected function getThemeToUse()
    {
        if ($this->previewMode && session()->has('theme_preview')) {
            $previewTheme = Theme::find(session('theme_preview'));
            if ($previewTheme) {
                return $previewTheme;
            }
        }
        
        // Récupérer le thème actif via la relation de l'établissement
        $activeTheme = $this->etablissement->themes()
            ->wherePivot('is_active', true)
            ->where('cms_themes.is_active', true)
            ->first();
        
        return $activeTheme;
    }

    /**
     * Récupère la page d'accueil - CORRIGÉ
     */
    protected function getHomePage()
    {
        $homePage = Page::where('etablissement_id', $this->etablissement->id)
            ->where('is_home', true)
            ->where('status', 'published')
            ->first();
        
        if (!$homePage) {
            $homePage = Page::where('etablissement_id', $this->etablissement->id)
                ->where('slug', 'home')
                ->where('status', 'published')
                ->first();
        }
        
        return $homePage;
    }

    /**
     * Crée une page d'accueil par défaut
     */
    protected function createDefaultHomePage()
    {
        $content = '<section class="hero"><div class="container"><h1>Bienvenue</h1><p>Bienvenue sur notre site.</p></div></section>';
        
        return Page::create([
            'etablissement_id' => $this->etablissement->id,
            'title' => 'Accueil',
            'slug' => 'home',
            'content' => $content,
            'status' => 'published',
            'visibility' => 'public',
            'is_home' => true,
            'published_at' => now(),
        ]);
    }

    /**
 * Récupère le chemin du thème
 */
protected function getThemePath($theme)
{
    $etablissementId = $this->etablissement->id;
    $slug = $theme->slug;

    $paths = [
        storage_path("app/public/cms/themes/{$etablissementId}/{$slug}"),
        storage_path("app/public/cms/themes/{$slug}"),
    ];

    foreach ($paths as $candidate) {
        if (File::exists($candidate)) {
            return rtrim($candidate, '/');
        }
    }

    // Fallback to etablissement-scoped path when theme directory is not created yet.
    return rtrim($paths[0], '/');
}

    /**
     * Récupère les captures d'écran du thème
     */
    protected function getThemeScreenshots($theme)
    {
        $screenshots = [];
        $screenshotDir = $this->getThemePath($theme) . '/assets/screenshots';
        
        if (File::exists($screenshotDir)) {
            $files = File::files($screenshotDir);
            foreach ($files as $file) {
                $screenshots[] = url("/themes/{$theme->id}/assets/screenshots/" . $file->getFilename());
            }
        }
        
        if (empty($screenshots) && $theme->preview_image) {
            $screenshots[] = $theme->getPreviewImageUrl();
        }
        
        return $screenshots;
    }

    /**
     * Récupère la configuration du thème
     */
    protected function getThemeConfig($theme)
    {
        $configFile = $this->getThemePath($theme) . '/theme.json';
        
        if (File::exists($configFile)) {
            return json_decode(File::get($configFile), true);
        }
        
        return [];
    }

    /**
     * Récupère le contenu de démonstration
     */
    protected function getDemoContent($theme)
    {
        $demoFile = $this->getThemePath($theme) . '/demo-content.html';
        
        if (File::exists($demoFile)) {
            return File::get($demoFile);
        }
        
        return '<h1>Contenu de démonstration</h1>
                <p>Ceci est un aperçu du thème avec du contenu de démonstration.</p>
                <p>Le thème n\'est pas encore activé sur votre site.</p>';
    }

    /**
     * Ajoute un dossier à une archive ZIP
     */
    protected function addDirectoryToZip($zip, $dir, $relativePath)
    {
        $files = File::files($dir);
        
        foreach ($files as $file) {
            $zip->addFile($file->getPathname(), $relativePath . $file->getFilename());
        }
        
        $directories = File::directories($dir);
        
        foreach ($directories as $subdir) {
            $subdirName = basename($subdir) . '/';
            $this->addDirectoryToZip($zip, $subdir, $relativePath . $subdirName);
        }
    }

    /**
     * Vérifie le mode prévisualisation
     */
    protected function checkPreviewMode(Request $request)
    {
        if ($request->has('preview_theme')) {
            $this->previewMode = true;
            session(['theme_preview' => $request->preview_theme]);
        }
        
        if (session()->has('theme_preview')) {
            $this->previewMode = true;
        }
    }

    /**
     * Récupère la clé de cache
     */
    protected function getCacheKey($theme, $page)
    {
        $key = "theme_{$this->etablissement->id}_{$theme->id}";
        
        if ($page) {
            $key .= "_page_{$page->id}";
        }
        
        if ($this->previewMode) {
            $key .= '_preview';
        }
        
        return $key;
    }

    /**
     * Récupère tous les paramètres
     */
    protected function getAllSettings()
    {
        return Setting::where('etablissement_id', $this->etablissement->id)
            ->get()
            ->groupBy('group')
            ->map(function ($settings) {
                return $settings->pluck('value', 'key');
            });
    }

    /**
     * Récupère le menu à partir des pages publiées - CORRIGÉ
     */
    protected function getMenu()
    {
        // Vérifier si un menu personnalisé existe dans les settings
        $customMenu = Setting::where('etablissement_id', $this->etablissement->id)
            ->where('group', 'menu')
            ->where('key', 'main_menu')
            ->first();
        
        if ($customMenu && $customMenu->value) {
            return $customMenu->value;
        }
        
        // Récupérer TOUTES les pages publiées
        $pages = Page::where('etablissement_id', $this->etablissement->id)
            ->where('status', 'published')
            ->where('visibility', 'public')
            ->orderBy('created_at', 'asc')
            ->get();
        
        // S'IL Y A DES PAGES, les utiliser comme menu
        if ($pages->isNotEmpty()) {
            $menu = [];
            foreach ($pages as $page) {
                $menu[] = [
                    'id' => $page->id,
                    'label' => $page->title,
                    'url' => \Vendor\Cms\Support\SiteSlug::cheminPage($this->etablissement, $page->slug),
                    'slug' => $page->slug,
                    'active' => request()->route('slug') == $page->slug,
                    'is_home' => $page->is_home,
                    'target' => '_self',
                    'icon' => $page->getMeta('menu_icon'),
                    'children' => [],
                ];
            }
            return $menu;
        }
        
        // SI AUCUNE PAGE, retourner le menu par défaut
        return [
            [
                'label' => 'Accueil',
                'url' => '/company/' . $this->etablissement->id,
                'slug' => 'home',
                'active' => request()->route()->getName() == 'cms.company.home',
                'is_home' => true,
                'target' => '_self',
                'icon' => null,
                'children' => [],
            ],
            [
                'label' => 'À propos',
                'url' => '/company/' . $this->etablissement->id . '/page/about',
                'slug' => 'about',
                'active' => request()->route('slug') == 'about',
                'is_home' => false,
                'target' => '_self',
                'icon' => null,
                'children' => [],
            ],
            [
                'label' => 'Services',
                'url' => '/company/' . $this->etablissement->id . '/page/services',
                'slug' => 'services',
                'active' => request()->route('slug') == 'services',
                'is_home' => false,
                'target' => '_self',
                'icon' => null,
                'children' => [],
            ],
            [
                'label' => 'Contact',
                'url' => '/company/' . $this->etablissement->id . '/page/contact',
                'slug' => 'contact',
                'active' => request()->route('slug') == 'contact',
                'is_home' => false,
                'target' => '_self',
                'icon' => null,
                'children' => [],
            ],
        ];
    }
}
