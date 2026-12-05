<?php

namespace Vendor\Welcome\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\Slider;

/**
 * Contrôleur de la page /welcome.
 *
 * Rend un clone indépendant de la page d'accueil (design identique à « / »).
 * Réutilise uniquement les MODÈLES de l'application (couche données partagée),
 * jamais le code du package Home V2. Les vues clonées vivent sous `welcome-home`.
 */
class WelcomeController extends Controller
{
    /**
     * L'établissement qui porte le contenu du site public.
     *
     * Repli historique, utilisé quand aucun identifiant n'est configuré. Même
     * valeur que `CmsAccueilGoExploriaSeeder::ETABLISSEMENT_SLUG` côté admin :
     * c'est le seul lien entre les deux projets.
     *
     * @see config('welcome.accueil') pour désigner un autre établissement
     */
    public const ACCUEIL_SLUG = 'accueil-goexploria';


    /**
     * Contenu de page du CMS pour l'accueil du site public.
     *
     * Renvoie [null, motif] si l'établissement ou sa page manquent — la vue
     * retombe alors sur le rendu d'origine, en annonçant pourquoi.
     *
     * @return array{0:?string,1:string}
     *
     * @see \Database\Seeders\CmsAccueilGoExploriaSeeder (projet admin)
     */
    protected function contenuAccueilCms(): array
    {
        $motif = 'Contenu CMS indisponible : la base n\'a pas répondu.';

        $contenu = $this->safe(function () use (&$motif) {
            $etablissement = $this->etablissementAccueil();

            if (! $etablissement) {
                $motif = 'Établissement introuvable (' . $this->designationAccueil() . ').';

                return null;
            }

            $page = \Vendor\Cms\Models\Page::where('etablissement_id', $etablissement->id)
                ->where('is_home', true)
                ->first();

            if (! $page) {
                $motif = 'L\'établissement #' . $etablissement->id
                    . ' n\'a pas de page marquée comme accueil (is_home).';

                return null;
            }

            if ($page->status !== 'published') {
                $motif = 'La page d\'accueil de l\'établissement #' . $etablissement->id
                    . ' est en « ' . $page->status . ' » : publiez-la pour la voir ici.';

                return null;
            }

            $brut = trim((string) $page->content);

            if ($brut === '') {
                $motif = 'La page d\'accueil de l\'établissement #' . $etablissement->id
                    . ' est vide : installez-y un template.';

                return null;
            }

            // Le cloisonnement parcourt 400 Ko de CSS : une fois par version de
            // la page, pas à chaque visite. La date de modification suffit comme
            // clé — éditer la page dans VvvebJS la fait changer.
            return \Illuminate\Support\Facades\Cache::remember(
                'welcome:accueil-cms:' . $page->id . ':' . $page->updated_at?->timestamp,
                now()->addDay(),
                fn () => \Vendor\Welcome\Support\ContenuCmsIntegre::preparer($brut)
            );
        }, null);

        return [$contenu, $motif];
    }

    /**
     * L'établissement configuré.
     *
     * L'identifiant l'emporte, et sans repli : si `welcome.accueil
     * .etablissement_id` désigne un établissement qui n'existe pas, mieux vaut
     * l'annoncer que servir le contenu d'un autre — on croirait le bon branché.
     * Le slug ne sert que lorsqu'aucun identifiant n'est configuré.
     */
    protected function etablissementAccueil(): mixed
    {
        $id = config('welcome.accueil.etablissement_id');

        if (filled($id)) {
            return \App\Models\Etablissement::find($id);
        }

        return \App\Models\Etablissement::where('slug', $this->slugAccueil())->first();
    }

    /** Comment l'établissement est désigné, pour les messages de diagnostic. */
    protected function designationAccueil(): string
    {
        $id = config('welcome.accueil.etablissement_id');

        return filled($id)
            ? 'identifiant ' . $id . ', défini par welcome.accueil.etablissement_id'
            : 'slug « ' . $this->slugAccueil() . ' »';
    }

    protected function slugAccueil(): string
    {
        return (string) config('welcome.accueil.etablissement_slug', self::ACCUEIL_SLUG);
    }

    /**
     * Page d'accueil : tout ce qui suit la carte vient du CMS.
     *
     * En-tête, héro et carte restent rendus par le front — ils dépendent de la
     * base (mégamenus, encarts sponsorisés, points d'intérêt) et aucun HTML
     * figé ne peut les remplacer. Le reste est servi par la page d'accueil de
     * l'établissement désigné par `welcome.accueil.etablissement_id`,
     * modifiable dans VvvebJS. Si ce contenu emporte encore l'en-tête ou le
     * pied du gabarit, `ContenuCmsIntegre` les retire : la page garde les siens.
     *
     * Cette méthode était la route d'essai /welcome-test, devenue « / » telle
     * quelle : même logique, bandeau de diagnostic compris.
     */
    public function index()
    {
        $donnees = $this->donneesAccueil();

        [$contenu, $motif] = $this->contenuAccueilCms();

        /* Le CSS du gabarit (460 Ko) partait dans le corps de la page, au
           milieu du contenu : lu après un mégaoctet de HTML, rejoué à chaque
           visite. Servi à part, il est posé dans le <head> — donc appliqué
           avant le premier affichage — et le navigateur le garde en cache.
           L'empreinte dans l'adresse suffit à le renouveler quand la page
           change dans l'éditeur. */
        if ($contenu !== null) {
            [$feuille, $corps] = $this->stylesAccueilCms($contenu);

            if ($feuille !== '' && \Illuminate\Support\Facades\Route::has('welcome.accueil-css')) {
                $donnees['cmsAccueilCss'] = route('welcome.accueil-css', [], false)
                    . '?v=' . substr(md5($feuille), 0, 12);
                $contenu = $corps;
            }
        }

        $donnees['cmsAccueil'] = $contenu;

        if ($contenu === null) {
            // Mieux vaut le dire que d'afficher silencieusement l'ancien rendu :
            // la page paraîtrait normale et la panne passerait pour un choix.
            // Le motif exact évite d'avoir à deviner lequel des quatre écueils
            // (établissement, page, publication, contenu) a été rencontré.
            $donnees['cmsAccueilAbsent'] = $motif;

            // Et au journal, pour le voir sans attendre qu'un visiteur le
            // signale.
            \Illuminate\Support\Facades\Log::warning(
                "Accueil : repli sur le rendu d'origine. " . $motif
            );
        }

        return view('welcome-home.index', $donnees);
    }

    /**
     * Le CSS du contenu CMS, séparé de son HTML.
     *
     * Le découpage parcourt deux mégaoctets : une fois par version de la page,
     * comme la préparation du contenu. La clé porte l'empreinte du contenu —
     * il change, le découpage se refait, et l'adresse du fichier CSS change
     * avec lui.
     *
     * @return array{0:string,1:string} [css, html]
     */
    protected function stylesAccueilCms(string $contenu): array
    {
        return $this->safe(
            fn () => \Illuminate\Support\Facades\Cache::remember(
                'welcome:accueil-cms-styles:' . md5($contenu),
                now()->addDay(),
                fn () => \Vendor\Welcome\Support\ContenuCmsIntegre::separerStyles($contenu)
            ),
            // Cache indisponible : la page garde son CSS en ligne, comme avant.
            ['', $contenu]
        );
    }

    /**
     * Contenu du méga-menu « Activités ».
     *
     * Mille activités rangées par catégorie : 760 Ko de HTML, un tiers de la
     * page d'accueil, pour un menu que la plupart des visiteurs n'ouvrent
     * jamais. Il est donc servi à part et demandé au premier besoin.
     *
     * Mise en cache dix minutes : la liste bouge peu, et la construire
     * suppose de parcourir les catégories et toutes leurs activités.
     */
    public function menuActivites()
    {
        $html = $this->safe(
            fn () => \Illuminate\Support\Facades\Cache::remember(
                'welcome:menu-activites:' . app()->getLocale(),
                600,
                fn () => $this->compacterHtml(
                    \App\Support\HomeV2HtmlTranslator::translate(
                        view('welcome-home.components.ActivitesMegaMenuContent')->render(),
                        app()->getLocale()
                    )
                )
            ),
            '<div class="gxact-empty">Liste indisponible pour le moment.</div>'
        );

        return response($html, 200, [
            'Content-Type'  => 'text/html; charset=UTF-8',
            'Cache-Control' => 'public, max-age=600',
        ]);
    }

    /**
     * Les espaces entre balises ne portent rien ici — que des retours à la
     * ligne d'indentation Blade — et pèsent près d'un tiers de la réponse.
     */
    protected function compacterHtml(string $html): string
    {
        return trim(preg_replace('/>\s+</', '><', $html) ?? $html);
    }

    /**
     * La feuille de style du contenu CMS, servie comme un fichier.
     *
     * L'adresse porte l'empreinte du contenu : une version donnée ne change
     * jamais, d'où le cache d'un an. Un contenu modifié dans l'éditeur donne
     * une autre adresse, demandée à neuf.
     */
    public function cssAccueil(\Illuminate\Http\Request $requete)
    {
        [$contenu] = $this->contenuAccueilCms();
        [$feuille] = $contenu === null ? ['', ''] : $this->stylesAccueilCms($contenu);

        $etiquette = '"' . md5($feuille) . '"';

        // Rien n'a changé depuis la dernière fois : on épargne le transfert.
        if (trim((string) $requete->headers->get('If-None-Match')) === $etiquette) {
            return response('', 304, ['ETag' => $etiquette]);
        }

        return response($feuille, 200, [
            'Content-Type'  => 'text/css; charset=UTF-8',
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'ETag'          => $etiquette,
        ]);
    }

    /**
     * ANCIEN rendu de l'accueil, conservé sous /welcome-test.
     *
     * Ne transmet PAS `$cmsAccueil` : la vue prend alors sa branche d'origine
     * — les sections pilotées depuis le constructeur (welcome_zones /
     * welcome_sections), et à défaut les composants Blade historiques. Elle
     * recharge aussi les quatre scripts que le contenu CMS apporte lui-même.
     *
     * C'est exactement ce que servait « / » avant que le CMS ne fournisse tout
     * ce qui suit la carte. Garder les deux rendus côte à côte permet de les
     * comparer, et donne où se replier si la page CMS pose problème.
     *
     * En-tête, héro et carte sont identiques sur les deux routes : ils sont
     * rendus par le front dans les deux cas.
     */
    public function ancienneAccueil()
    {
        return view('welcome-home.index', $this->donneesAccueil());
    }

    /** Les données communes aux deux rendus de l'accueil. */
    protected function donneesAccueil(): array
    {
        $sliders = $this->safe(fn () => Slider::active()
            ->where(function ($query) {
                // La page d'accueil publique est portée par l'établissement 10502.
                // Les sliders historiques sans propriétaire restent ses sliders
                // principaux; les sliders attribués à un autre établissement
                // ne doivent jamais apparaître dans ce hero.
                $query->whereNull('settings->cms_etablissement_id')
                    ->orWhere('settings->cms_etablissement_id', 10502);
            })
            ->ordered()
            ->get(), collect());

        $plans = $this->safe(fn () => Plan::active()
            ->ordered()
            ->with([
                'activeDestinations',
                'plugins' => fn ($q) => $q->orderBy('name'),
            ])
            ->get(), collect());

        $naMap = $this->safe(fn () => $this->northAmericaMapData(), null);

        return compact('sliders', 'plans', 'naMap');
    }

    /**
     * Données légères pour la carte Amérique du Nord (points chargés en AJAX).
     */
    protected function northAmericaMapData(): ?array
    {
        $slug = config('welcome.map.continent_slug', 'amerique-du-nord');

        $continent = \App\Helpers\DestinationHelper::continent($slug)
            ?? app(\App\Services\DestinationService::class)->getContinentBySlug($slug);

        if (! $continent) {
            return null;
        }

        return [
            'entity'         => $continent,
            'slug'           => $continent->slug ?? $slug,
            'normalizedType' => 'continent',
            'childEntities'  => $continent->countries()->active()->get(),
            'mapCategories'  => \App\Models\MapCategory::where('is_active', true)
                ->orderBy('sort_order')
                ->get(['slug', 'name', 'icon_class', 'color', 'image']),
        ];
    }

    protected function safe(callable $callback, mixed $fallback): mixed
    {
        try {
            return $callback();
        } catch (\Throwable $e) {
            return $fallback;
        }
    }
}
