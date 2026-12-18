<?php

namespace Vendor\TravelDestination\Controllers;

use App\Helpers\DestinationHelper;
use App\Models\MapCategory;
use App\Models\MapPoint;
use App\Models\PageContent;
use App\Models\Page;
use App\Services\DestinationService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Vendor\TravelDestination\Support\DestinationDefaultPage;

class TravelDestinationController extends Controller
{
    protected $typeMap = [
        'continent' => 'continent',
        'continents' => 'continent',
        'country' => 'country',
        'countries' => 'country',
        'province' => 'province',
        'provinces' => 'province',
        'region' => 'region',
        'regions' => 'region',
        'city' => 'city',
        'cities' => 'city',
        'ville' => 'city',
        'villes' => 'city',
        'secteur' => 'secteur',
        'secteurs' => 'secteur',
        'arrondissement' => 'arrondissement',
        'arrondissements' => 'arrondissement',
        'quartier' => 'quartier',
        'quartiers' => 'quartier',
    ];

    protected $typeModelMap = [
        'continent' => \App\Models\Continent::class,
        'country' => \App\Models\Country::class,
        'province' => \App\Models\Province::class,
        'region' => \App\Models\Region::class,
        'city' => \App\Models\Ville::class,
        'secteur' => \App\Models\Secteur::class,
        'arrondissement' => \App\Models\Arrondissement::class,
        'quartier' => \App\Models\Quartier::class,
    ];

    protected $typeLabels = [
        'continent' => 'Continent',
        'country' => 'Pays',
        'province' => 'Province',
        'region' => 'Région',
        'city' => 'Ville',
        'secteur' => 'Secteur',
        'arrondissement' => 'Arrondissement',
        'quartier' => 'Quartier',
    ];

    /**
     * Niveaux de destination, du plus large au plus fin.
     *
     * Sert l'index `/destination` : modèle, libellé au singulier et au
     * pluriel, et type d'URL (le type d'URL d'une ville est `city`, pas
     * `ville` — la table, elle, s'appelle `villes`).
     */
    protected const NIVEAUX_INDEX = [
        'continent'      => [\App\Models\Continent::class, 'Continent', 'Continents'],
        'country'        => [\App\Models\Country::class, 'Pays', 'Pays'],
        'province'       => [\App\Models\Province::class, 'Province', 'Provinces'],
        'region'         => [\App\Models\Region::class, 'Région', 'Régions'],
        'secteur'        => [\App\Models\Secteur::class, 'Secteur', 'Secteurs'],
        'city'           => [\App\Models\Ville::class, 'Ville', 'Villes'],
        'arrondissement' => [\App\Models\Arrondissement::class, 'Arrondissement', 'Arrondissements'],
        'quartier'       => [\App\Models\Quartier::class, 'Quartier', 'Quartiers'],
    ];

    /**
     * INDEX DES DESTINATIONS — `/destination`.
     *
     * L'adresse était déjà posée dans le fil d'Ariane et le pied de page de
     * chaque destination, mais aucune route ne la servait : elle rendait 404.
     *
     * Deux affichages :
     *   - sans `?niveau=`, un aperçu de CHAQUE niveau peuplé (huit premières
     *     destinations et le compte total) ;
     *   - avec `?niveau=province` (ou un autre), la liste complète de ce
     *     niveau, paginée.
     *
     * Le champ `?q=` filtre par nom dans les deux cas. La pagination est faite
     * en base et non en mémoire : un pays peut compter des milliers de villes.
     */
    public function index(Request $request)
    {
        $niveau = $request->query('niveau');
        $niveau = isset(self::NIVEAUX_INDEX[$niveau]) ? $niveau : null;
        $recherche = trim((string) $request->query('q', ''));

        $comptes = [];
        $apercus = [];
        $liste = null;

        foreach (self::NIVEAUX_INDEX as $type => [$modele, $libelle, $pluriel]) {
            try {
                $base = fn () => $this->requeteNiveauActif($modele, $recherche);

                $comptes[$type] = [
                    'type'    => $type,
                    'libelle' => $libelle,
                    'pluriel' => $pluriel,
                    'total'   => $base()->count(),
                ];

                if ($comptes[$type]['total'] === 0) {
                    continue;
                }

                if ($niveau === null) {
                    $apercus[$type] = [
                        'type'    => $type,
                        'libelle' => $libelle,
                        'pluriel' => $pluriel,
                        'total'   => $comptes[$type]['total'],
                        'items'   => $base()->orderBy('name')->limit(8)->get(),
                    ];
                } elseif ($niveau === $type) {
                    $liste = $base()->orderBy('name')->paginate(24)->withQueryString();
                }
            } catch (\Throwable $e) {
                // Table absente ou modèle inattendu : le niveau est simplement
                // laissé de côté, la page reste servie.
                unset($comptes[$type], $apercus[$type]);
            }
        }

        // ── Carte : TOUS les points actifs, pas ceux d'une destination ──────
        $mapCategories = $this->safeIndex(
            fn () => MapCategory::where('is_active', true)->orderBy('sort_order')
                ->get(['slug', 'name', 'icon_class', 'color', 'image']),
            collect()
        );

        $mapPoints = $this->safeIndex(
            fn () => MapPoint::with(['details', 'images', 'mainImage'])
                ->active()->inDisplayPeriod()
                ->whereNotNull('latitude')->whereNotNull('longitude')
                ->get(),
            collect()
        );

        /* Les partiels de carte sont écrits pour UNE destination. Ici il n'y
           en a pas : une entité de façade sans coordonnées suffit — le moteur
           ouvre alors la vue monde — et le type `all` fait servir tous les
           points par `mapPoints()`. */
        $entity = (object) ['id' => null, 'name' => 'toutes les destinations', 'latitude' => null, 'longitude' => null, 'image' => null];

        return view('travel-destination::landing.destinations-index', [
            'niveauActif'    => $niveau,
            'recherche'      => $recherche,
            'comptes'        => $comptes,
            'apercus'        => $apercus,
            'liste'          => $liste,
            'niveaux'        => self::NIVEAUX_INDEX,

            // Attendus par landing/partials/map-section et map-scripts.
            'entity'                => $entity,
            'normalizedType'        => 'all',
            'slug'                  => 'all',
            'childEntities'         => collect(),
            'destinationActivities' => collect(),
            'mapFilterChain'        => [],
            'destinationMapBounds'  => null,
            'mapCategories'         => $mapCategories,
            'mapPoints'             => $mapPoints,
        ]);
    }

    /** Les destinations actives d'un niveau, filtrées par nom le cas échéant. */
    protected function requeteNiveauActif(string $modele, string $recherche)
    {
        try {
            $requete = $modele::query()->active();
        } catch (\Throwable $e) {
            $requete = $modele::query()->where('is_active', true);
        }

        if ($recherche !== '') {
            $requete->where('name', 'like', '%' . $recherche . '%');
        }

        return $requete;
    }

    /** Un index ne doit pas tomber parce qu'une table secondaire manque. */
    protected function safeIndex(callable $faire, $repli)
    {
        try {
            return $faire();
        } catch (\Throwable $e) {
            return $repli;
        }
    }

    /**
     * Adresse canonique /travel-destination/{type}/{id}/{slug}.
     * Le slug et l'alias de type ne servent qu'à la lisibilité : s'ils ne
     * correspondent pas à l'adresse canonique, on y redirige (301).
     */
    public function showParId(Request $request, $type, $id, $slug = null)
    {
        $normalizedType = $this->typeMap[$type] ?? null;
        $classe = $normalizedType ? ($this->typeModelMap[$normalizedType] ?? null) : null;
        $entity = $classe ? $classe::query()->find((int) $id) : null;

        if (! $entity) {
            abort(404);
        }

        $canonique = \Vendor\TravelDestination\Support\UrlDestination::pour($normalizedType, $entity, false);
        $actuel = '/' . ltrim($request->path(), '/');
        if ($canonique && rawurldecode($actuel) !== rawurldecode($canonique)) {
            return $this->redirigerVers($request, $canonique);
        }

        // Le rendu existant résout la destination par identifiant.
        return $this->show($normalizedType, (string) $entity->id);
    }

    /**
     * Ancien format /travel-destination/{type}/{slug ou code}[/{slug2}] :
     * redirection permanente vers l'adresse canonique avec identifiant.
     */
    public function ancienneAdresse(Request $request, $type, $slug, $slug2 = null)
    {
        $normalizedType = $this->typeMap[$type] ?? null;
        $entity = $normalizedType ? $this->loadEntity($normalizedType, rawurldecode((string) $slug)) : null;

        if (! $entity) {
            abort(404);
        }

        $canonique = \Vendor\TravelDestination\Support\UrlDestination::pour($normalizedType, $entity, false);
        if (! $canonique) {
            abort(404);
        }

        return $this->redirigerVers($request, $canonique);
    }

    private function redirigerVers(Request $request, string $chemin)
    {
        $requete = $request->getQueryString();

        return redirect()->to(url($chemin) . ($requete ? '?' . $requete : ''), 301);
    }

    public function show($type, $slug)
    {
        $normalizedType = $this->typeMap[$type] ?? 'continent';
        $entity = $this->loadEntity($normalizedType, $slug);

        if (!$entity) {
            abort(404);
        }

        $breadcrumb = $this->buildBreadcrumb($normalizedType, $entity);
        // Fil d'Ariane à menus déroulants (frères de chaque niveau).
        $filArianeNiveaux = $this->buildBreadcrumbLevels($entity);
        $hierarchy = DestinationHelper::hierarchy(get_class($entity), $entity->id) ?? collect();
        $stats = $this->buildStats($normalizedType, $entity);

        $pageContents = PageContent::whereNull('activity_id')
            ->where('is_active', true)
            ->where('pageable_type', get_class($entity))
            ->where('pageable_id', $entity->id)
            ->orderBy('order')
            ->get()
            ->groupBy('type');

        $heroContents = $pageContents->get('hero', collect());
        $aboutContents = $pageContents->get('about', collect());
        $testimonials = $pageContents->get('testimonial', collect());
        $events = $pageContents->get('event', collect());
        $faqs = $pageContents->get('faq', collect());
        $blogs = $pageContents->get('blog', collect());
        $galleryItems = $pageContents->get('gallery', collect());
        $videos = $pageContents->get('video', collect());
        $contactInfo = $pageContents->get('contact', collect());
        $destinations = $pageContents->get('destination', collect());

        $childEntities = $this->getChildEntities($normalizedType, $entity);
        $heroSlide = $heroContents->first();
        $heroImage = $heroSlide?->image_url ?? $entity->image ?? null;
        $mapCategories = MapCategory::where('is_active', true)->orderBy('sort_order')->get(['slug', 'name', 'icon_class', 'color', 'image']);
        $destinationActivities = method_exists($entity, 'activities') ? $entity->activities()->where('is_active', true)->get() : collect();

        // Méga-menu « Voir les activités » de la bannière : les activités de
        // CETTE destination, puis celles de TOUTES ses destinations
        // descendantes — un pays montre ses provinces, leurs régions, leurs
        // villes et jusqu'aux quartiers —, rangées par catégorie dans chaque
        // groupe, avec leurs visuels (voir ActivitesParDestination).
        $activitesParDestination = \Vendor\TravelDestination\Support\ActivitesParDestination::pour(
            $entity, $normalizedType
        );

        $mapPoints = collect();
        $destinationMapBounds = $normalizedType !== 'continent'
            ? $this->descendantBounds($normalizedType, $entity)
            : null;
        if (in_array($normalizedType, ['continent', 'country', 'province', 'region', 'city', 'secteur', 'arrondissement', 'quartier'])) {
            $radius = match ($normalizedType) {
                'continent' => 45,
                'country' => 10,
                'province' => 3.5,
                'region' => 1.5,
                'city' => 0.3,
                'secteur' => 0.15,
                'arrondissement' => 0.1,
                'quartier' => 0.05,
                default => 5,
            };
            $q = MapPoint::with(['details', 'images', 'mainImage'])->active()
                ->inDisplayPeriod();
            $destinationPreciseUniquement = !in_array($normalizedType, ['continent', 'country'], true);
            if ($destinationPreciseUniquement) {
                $this->ciblerDestinationPrecise($q, $normalizedType, $entity->id);
            } else {
                $q->visibleOn($normalizedType, $entity->id ?? null);
            }
            if ($normalizedType !== 'continent' && !$destinationPreciseUniquement) {
                // Utilise l'enveloppe de toute la descendance : les centres des
                // seuls enfants directs ne couvrent pas les grands pays (ex. Canada).
                // L'API applique déjà cette même enveloppe; sans cela, le jeu
                // préchargé pouvait manquer des points et empêcher le repli AJAX.
                $bornes = $destinationMapBounds;
                if ($bornes) {
                    $padding = match ($normalizedType) {
                        'country' => 2,
                        'province' => 1,
                        'region' => 0.5,
                        'secteur' => 0.2,
                        'arrondissement' => 0.12,
                        'quartier' => 0.08,
                        default => 0.3,
                    };
                    $this->appliquerEmpriseOuDestinationPrecise($q, $bornes, $padding, $normalizedType, $entity->id);
                } else {
                    $childrenWithLat = $childEntities ? $childEntities->whereNotNull('latitude') : collect();
                    if ($childrenWithLat->count() > 0) {
                        $destinationMapBounds = [
                            'minLat' => (float) $childrenWithLat->min('latitude'),
                            'maxLat' => (float) $childrenWithLat->max('latitude'),
                            'minLng' => (float) $childrenWithLat->min('longitude'),
                            'maxLng' => (float) $childrenWithLat->max('longitude'),
                        ];
                        $padding = match ($normalizedType) {
                            'country' => 1.5,
                            'province' => 1,
                            'region' => 0.5,
                            default => 0.3,
                        };
                        $this->appliquerEmpriseOuDestinationPrecise($q, $destinationMapBounds, $padding, $normalizedType, $entity->id);
                    } elseif ($entity->latitude && $entity->longitude) {
                        $this->appliquerEmpriseOuDestinationPrecise($q, [
                            'minLat' => (float) $entity->latitude, 'maxLat' => (float) $entity->latitude,
                            'minLng' => (float) $entity->longitude, 'maxLng' => (float) $entity->longitude,
                        ], $radius, $normalizedType, $entity->id);
                    }
                }
            }
            $mapPoints = $q->orderBy('is_featured', 'desc')->orderBy('views', 'desc')->limit(500)->get();
        }
        if ($destinationMapBounds) {
            $destinationMapBounds['type'] = $normalizedType;
        }

        $ads = DB::table('ads')
            ->where('status', 'active')
            ->where(function ($q) {
                $q->whereNull('start_date')->orWhere('start_date', '<=', now()->toDateString());
            })
            ->where(function ($q) {
                $q->whereNull('end_date')->orWhere('end_date', '>=', now()->toDateString());
            })
            ->where(function ($q) {
                $q->whereNull('budget_total')->orWhereRaw('budget_total > COALESCE(budget_spent, 0)');
            })
            ->orderBy('priority')
            ->orderByDesc('id')
            ->get();

        // LA page de destination (template « Carnet d'Atlas ») : toute
        // destination en possède une. Si l'administrateur ne l'a jamais
        // touchée, elle n'existe pas en base et c'est le gabarit qui est rendu ;
        // s'il l'a masquée, on n'affiche rien.
        $defaultPage = DestinationDefaultPage::resolve($entity);

        // Section « Établissements à proximité » : le gabarit ne porte que des
        // cartes de démonstration, remplacées ici par les établissements
        // situés dans cette destination — elle-même et tout ce qui pend en
        // dessous — et ses filtres par les catégories réellement présentes.
        // Sans établissement rattaché, la démonstration reste affichée.
        if (! empty($defaultPage['html'])) {
            // ⚠ L'ORDRE compte : la section est d'abord posée sur les pages
            // enregistrées avant son arrivée, puis hydratée. L'inverse
            // laisserait la section greffée avec ses cartes de démonstration.
            $defaultPage['html'] = \Vendor\Cms\Support\TemplateEtablissements::hydrateDestination(
                DestinationDefaultPage::avecEtablissements($defaultPage['html']),
                $normalizedType,
                (int) $entity->id
            );

            /* Section « Activités à découvrir », même geste : le gabarit ne
               porte que six activités de maquette — les mêmes sur toutes les
               destinations —, remplacées ici par celles qui sont rattachées à
               celle-ci et à sa descendance. Sans activité rattachée, la
               démonstration reste affichée. */
            $defaultPage['html'] = \Vendor\Cms\Support\TemplateActivities::hydrateDestination(
                // ⚠ MÊME ORDRE que ci-dessus : on balise d'abord la section
                // des pages enregistrées avant les repères, on hydrate
                // ensuite. L'inverse laisserait la maquette en place.
                DestinationDefaultPage::avecActivites($defaultPage['html']),
                $normalizedType,
                (int) $entity->id
            );
        }

        // Chaîne de filtres de la carte, calquée sur le fil d'Ariane.
        $mapFilterChain = $this->buildMapFilterChain($normalizedType, $entity);

        // Pages composées dans l'éditeur visuel côté admin : leur HTML/CSS est
        // injecté tel quel sous les sections standard de la destination.
        $builderPages = Page::where('pageable_type', get_class($entity))
            ->where('pageable_id', $entity->id)
            ->where('is_active', true)
            ->where('is_default', false)
            ->orderBy('id')
            ->get();

        // Le template « Carnet d'Atlas » est le gabarit par défaut de toutes les
        // destinations. L'ancienne page reste accessible via ?template=classic
        // (repli le temps que le contenu de chaque destination soit repris).
        $view = request()->query('template') === 'classic'
            ? 'travel-destination::landing.classic'
            : 'travel-destination::landing.index';

        // Widget météo (onglet « Météo » de l'espace destination dans l'admin) :
        // lu dans destination_meteo, null s'il est désactivé ou périmé.
        $meteo = \Vendor\TravelDestination\Support\MeteoDestination::pour($normalizedType, (int) $entity->id);

        return view($view, compact(
            'meteo',
            'entity',
            'normalizedType',
            'slug',
            'defaultPage',
            'mapFilterChain',
            'builderPages',
            'breadcrumb',
            'filArianeNiveaux',
            'hierarchy',
            'stats',
            'heroContents',
            'heroSlide',
            'heroImage',
            'aboutContents',
            'testimonials',
            'events',
            'faqs',
            'blogs',
            'galleryItems',
            'videos',
            'contactInfo',
            'destinations',
            'childEntities',
            'mapCategories',
            'destinationActivities',
            'activitesParDestination',
            'mapPoints',
            'destinationMapBounds',
            'ads'
        ));
    }

    /**
     * Enfants directs d'une destination, pour la cascade de filtres de la carte.
     *
     * Le filtre descend la chaîne un niveau à la fois : on ne précharge pas
     * l'arborescence entière (551 destinations, et les villes vont croître),
     * chaque niveau est demandé au moment où l'utilisateur ouvre son champ.
     */
    /**
     * Contenu du méga-menu « Activités » de l'en-tête des pages destination.
     *
     * Chargé à la première ouverture du menu, pas avec la page : il liste
     * TOUTES les activités actives (près d'un millier), soit plusieurs
     * centaines de Ko de HTML que la plupart des visiteurs n'ouvrent jamais.
     * Mis en cache 10 minutes ; la clé suit la date de la vue, pour qu'un
     * changement de gabarit soit visible sans vider le cache.
     */
    public function activitiesMenu()
    {
        $vue = 'travel-destination::landing.partials.activities-mega-menu-content';
        $cle = 'travel-destination.activities-menu.v3.' . (@filemtime(view()->getFinder()->find($vue)) ?: '0');

        $html = \Illuminate\Support\Facades\Cache::remember($cle, 600, fn () => $this->compacterHtml(view($vue)->render()));

        return response($html)
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Cache-Control', 'public, max-age=600');
    }

    /**
     * Contenu du méga-menu « Destinations » de la barre latérale.
     *
     * Même principe que activitiesMenu : chargé à la première ouverture, mis
     * en cache 10 minutes, clé indexée sur la date de la vue.
     *
     * Rendu côté serveur plutôt que via /api/v1/destinations : cette API
     * répond par identifiant ET par slug selon les routes (provinces d'un
     * pays : vide avec le slug), et ne donne pas les URL du gabarit.
     */
    public function destinationsMenu()
    {
        $vue = 'travel-destination::landing.partials.destinations-menu-content';
        $cle = 'travel-destination.destinations-menu.v3.' . (@filemtime(view()->getFinder()->find($vue)) ?: '0');

        $html = \Illuminate\Support\Facades\Cache::remember($cle, 600, fn () => $this->compacterHtml(view($vue)->render()));

        return response($html)
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Cache-Control', 'public, max-age=600');
    }

    /**
     * Retire l'indentation Blade ENTRE balises (« >   < » → « >< »).
     *
     * Le menu Activités pèse ~570 Ko, dont ~165 Ko d'espaces : autant de
     * moins à transférer, à analyser et à garder en cache. Le texte n'est pas
     * touché (seuls les blancs situés entre deux balises disparaissent) et les
     * blocs concernés sont en flex/grille, où ces blancs ne s'affichent pas.
     */
    protected function compacterHtml(string $html): string
    {
        return preg_replace('/>\s+</', '><', $html) ?? $html;
    }

    public function children($type, $slug)
    {
        $normalizedType = $this->typeMap[$type] ?? null;

        if ($normalizedType === null) {
            return response()->json(['success' => false, 'message' => 'Type inconnu'], 404);
        }

        $entity = $this->loadEntity($normalizedType, $slug);

        if (! $entity) {
            return response()->json(['success' => false, 'message' => 'Destination introuvable'], 404);
        }

        [$childType, $children] = $this->filterChildren($normalizedType, $entity);

        return response()->json([
            'success' => true,
            'type'    => $childType,
            'label'   => $childType ? ($this->typeLabels[$childType] ?? $childType) : null,
            'items'   => $this->formatFilterOptions($childType, $children),
        ]);
    }

    /**
     * Enfants d'une destination pour le filtre.
     *
     * Diffère de getChildEntities() sur un point : une région expose ses
     * SECTEURS quand elle en a (sinon ses villes). La chaîne du fil d'Ariane
     * comporte ce niveau, le filtre doit donc pouvoir s'y arrêter.
     *
     * @return array{0: ?string, 1: \Illuminate\Support\Collection}
     */
    protected function filterChildren($type, $entity): array
    {
        // Rattachement souple : enfants DIRECTS, tous niveaux confondus (une
        // province propose ses régions ET ses secteurs sans région, ses villes
        // sans région…). Chaque option garde son propre niveau.
        $enfants = $this->enfantsDirects((string) $type, $entity);
        if ($enfants->isEmpty()) {
            return [null, collect()];
        }

        // Libellé du champ : le niveau le plus représenté (le niveau naturel
        // en cas d'égalité, puisqu'il vient en premier).
        $parNiveau = $enfants->groupBy(fn ($e) => $e->gx_niveau);
        $niveau = $parNiveau->sortByDesc(fn ($groupe) => $groupe->count())->keys()->first();

        return [$niveau, $enfants];
    }

    /**
     * Options prêtes pour le champ : le zoom accompagne chaque entrée, la carte
     * n'a donc pas à deviner l'échelle du niveau sélectionné.
     */
    protected function formatFilterOptions(?string $childType, $children): array
    {
        if ($childType === null) {
            return [];
        }

        $zooms = [
            'continent' => 3, 'country' => 5, 'province' => 7, 'region' => 9,
            'secteur' => 11, 'city' => 12, 'arrondissement' => 14, 'quartier' => 15,
        ];

        return $children
            ->filter(fn ($child) => filled($child->name ?? null))
            ->map(function ($child) use ($childType, $zooms) {
                // Rattachement souple : chaque option garde SON niveau (un
                // secteur proposé parmi des régions), précisé dans son nom.
                $niveau = $child->gx_niveau ?? $childType;

                return [
                    'name'      => $niveau !== $childType
                        ? $child->name . ' (' . ($this->typeLabels[$niveau] ?? $niveau) . ')'
                        : $child->name,
                    'slug'      => (string) ($child->slug ?? $child->id),
                    'type'      => $niveau,
                    'latitude'  => is_numeric($child->latitude ?? null) ? (float) $child->latitude : null,
                    'longitude' => is_numeric($child->longitude ?? null) ? (float) $child->longitude : null,
                    'zoom'      => $zooms[$niveau] ?? 10,
                ];
            })
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }

    /**
     * Chaîne de filtres affichée au-dessus de la carte, calquée sur le fil
     * d'Ariane : un champ par niveau, du plus large au plus fin.
     *
     * Les niveaux au-dessus de la destination courante (et elle-même) sont
     * figés — on est déjà sur cette page. Le premier niveau en dessous est
     * pré-rempli avec les enfants déjà chargés ; les suivants se remplissent
     * en cascade via l'endpoint `children`.
     */
    protected function buildMapFilterChain($type, $entity): array
    {
        $chain = [];

        foreach ($this->ancestorsOf($type, $entity) as $ancestor) {
            $chain[] = [
                'type'    => $ancestor['type'],
                'label'   => $this->typeLabels[$ancestor['type']] ?? $ancestor['type'],
                'fixed'   => true,
                'current' => $ancestor['name'],
                'options' => [],
            ];
        }

        $chain[] = [
            'type'    => $type,
            'label'   => $this->typeLabels[$type] ?? $type,
            'fixed'   => true,
            'current' => $entity->name,
            'options' => [],
        ];

        [$childType, $children] = $this->filterChildren($type, $entity);

        if ($childType !== null && $children->count() > 0) {
            $chain[] = [
                'type'    => $childType,
                'label'   => $this->typeLabels[$childType] ?? $childType,
                'fixed'   => false,
                'current' => null,
                'options' => $this->formatFilterOptions($childType, $children),
            ];
        }

        return $chain;
    }

    /**
     * Ancêtres d'une destination, du plus large au plus proche.
     *
     * Chaque niveau est facultatif (une ville peut pendre d'un secteur, d'une
     * région, d'une province ou directement d'un pays) : on remonte donc de
     * parent en parent au lieu de supposer une chaîne complète.
     */
    protected function ancestorsOf($type, $entity): array
    {
        $parents = [];
        $cursor = $entity;
        $cursorType = $type;

        $parentOf = [
            'country'        => ['continent' => 'continent'],
            'province'       => ['country' => 'country'],
            'region'         => ['province' => 'province'],
            // Rattachement souple : le parent est l'ancêtre le plus précis
            // renseigné (un secteur sans région pend de la province, etc.).
            'secteur'        => ['region' => 'region', 'province' => 'province', 'country' => 'country'],
            'city'           => ['secteur' => 'secteur', 'region' => 'region', 'province' => 'province', 'country' => 'country'],
            'arrondissement' => ['ville' => 'city', 'secteur' => 'secteur', 'region' => 'region', 'province' => 'province', 'country' => 'country'],
            'quartier'       => ['arrondissement' => 'arrondissement', 'ville' => 'city', 'secteur' => 'secteur', 'region' => 'region', 'province' => 'province', 'country' => 'country'],
        ];

        // Garde-fou : la chaîne compte 8 niveaux, une boucle de relations mal
        // formées ne doit pas faire tourner la page indéfiniment.
        for ($depth = 0; $depth < 8; $depth++) {
            $candidates = $parentOf[$cursorType] ?? [];
            $found = null;

            foreach ($candidates as $relation => $parentType) {
                $parent = $cursor->{$relation} ?? null;
                if ($parent) {
                    $found = [$parent, $parentType];
                    break;
                }
            }

            if ($found === null) {
                break;
            }

            [$parent, $parentType] = $found;
            array_unshift($parents, [
                'type' => $parentType,
                'name' => $parent->name,
                'slug' => (string) ($parent->slug ?? $parent->id),
            ]);

            $cursor = $parent;
            $cursorType = $parentType;
        }

        return $parents;
    }

    /** Charge utile d'un point de carte, telle que l'attend le moteur Leaflet. */
    protected function formaterPointsCarte($points)
    {
        return $points->map(function ($p) {
            $data = [
                'id' => $p->id,
                'title' => $p->title,
                'description' => $p->description,
                'latitude' => (float) $p->latitude,
                'longitude' => (float) $p->longitude,
                'category' => $p->category,
                'type' => $p->type,
                'address' => $p->adresse,
                'city' => $p->ville,
                'youtube_url' => $p->youtube_url,
                'youtube_id' => $p->youtube_id,
                'thumbnail' => $p->thumbnail,
                'is_featured' => (bool) $p->is_featured,
                'has_details_page' => (bool) $p->has_details_page,
                'views' => $p->views,
            ];
            if ($p->details) {
                $data['details'] = [
                    'long_description' => $p->details->long_description,
                    'phone' => $p->details->phone,
                    'email' => $p->details->email,
                    'website' => $p->details->website,
                    'horaires' => $p->details->horaires,
                    'services' => $p->details->services,
                    'tarifs' => $p->details->tarifs,
                    'rating' => (float) $p->details->rating,
                    'reviews_count' => $p->details->reviews_count,
                    'slug' => $p->details->slug,
                ];
            }
            if ($p->images && $p->images->count() > 0) {
                $data['images'] = $p->images->map(fn($img) => ['url' => $img->url, 'thumbnail' => $img->thumb_url, 'caption' => $img->caption, 'is_main' => (bool) $img->is_main]);
            }
            return $data;
        });
    }

    /**
     * TOUS les points actifs — carte de l'index `/destination`.
     *
     * Les autres appels partent d'une destination et réduisent la sélection à
     * son emprise ; ici il n'y a pas de destination : la carte du monde les
     * montre tous. Le filtre par catégorie de la barre reste client.
     */
    protected function mapPointsGlobaux()
    {
        $points = MapPoint::with(['details', 'images', 'mainImage'])
            ->active()->inDisplayPeriod()
            ->whereNotNull('latitude')->whereNotNull('longitude')
            ->orderBy('is_featured', 'desc')->orderBy('views', 'desc')
            ->limit(500)
            ->get();

        return response()->json([
            'success' => true,
            'data'    => $this->formaterPointsCarte($points),
            'bounds'  => null,
            'entity'  => ['id' => null, 'name' => 'Toutes les destinations', 'type' => 'all', 'latitude' => 0, 'longitude' => 0],
        ]);
    }

    public function mapPoints($type, $slug, Request $request)
    {
        // L'index des destinations demande la carte du monde entière.
        if ($type === 'all') {
            return $this->mapPointsGlobaux();
        }

        $normalizedType = $this->typeMap[$type] ?? 'continent';
        $entity = $this->loadEntity($normalizedType, $slug);

        if (!$entity) {
            return response()->json(['success' => false, 'message' => 'Entity not found'], 404);
        }

        // Filtre par destination (cascade de map-filter.blade.php).
        //
        // Continent et pays en font partie : la chaîne du filtre commence au
        // continent sur la carte mondiale des pages d'activité, et au pays sur
        // une page de continent. Les omettre laissait la carte zoomer sur la
        // destination choisie tout en gardant les points du monde entier.
        $filterType = $request->query('filter_type');
        $filterSlug = $request->query('filter_slug');
        $filterEntity = null;
        $normFilter = null;

        if ($filterType && $filterSlug) {
            $filterMap = ['continent' => 'continent', 'country' => 'country', 'province' => 'province', 'region' => 'region', 'city' => 'city', 'ville' => 'city', 'secteur' => 'secteur', 'arrondissement' => 'arrondissement', 'quartier' => 'quartier'];
            $normFilter = $filterMap[$filterType] ?? null;
            if ($normFilter) {
                $filterEntity = $this->loadEntity($normFilter, $filterSlug);
            }
        }

        $target = $filterEntity ?: $entity;
        $targetType = $filterEntity ? $normFilter : $normalizedType;

        $radius = match ($targetType) {
            'continent' => 45,
            'country' => 10,
            'province' => 3.5,
            'region' => 1.5,
            'city' => 0.3,
            'secteur' => 0.15,
            'arrondissement' => 0.1,
            'quartier' => 0.05,
            default => 5,
        };

        // La carte de la page d'accueil globale partage cette route avec les
        // cartes de destination. Elle précise son emplacement pour respecter
        // la sélection « Page accueil » enregistrée dans l'espace entreprise.
        $displayLocation = $request->query('location') ?: $targetType;
        $displayDestinationId = $displayLocation === $targetType ? ($target->id ?? null) : null;

        $query = MapPoint::with(['details', 'images', 'mainImage'])->active()
            ->inDisplayPeriod();
        $destinationPreciseUniquement = $displayLocation === $targetType
            && !in_array($targetType, ['continent', 'country'], true);
        if ($destinationPreciseUniquement) {
            $this->ciblerDestinationPrecise($query, $targetType, $target->id);
        } else {
            $query->visibleOn($displayLocation, $displayDestinationId);
        }

        // La PAGE d'un continent montre tous les points du monde (elle sert de
        // vue d'ensemble) ; un continent CHOISI dans le filtre doit au
        // contraire restreindre la carte à son enveloppe, comme les autres
        // niveaux — sinon filtrer ne filtrerait rien.
        $vueMondiale = $filterEntity === null && $targetType === 'continent';

        // Enveloppe de la DESCENDANCE COMPLÈTE, réservée à une sélection du
        // filtre. Les seuls enfants directs ne suffisent pas dès qu'on remonte
        // la hiérarchie : le Canada n'a que quatre provinces référencées, dont
        // les centres géométriques (Alberta, Ontario, Québec) dessinent une
        // boîte qui n'atteint même pas la ville de Québec. En descendant
        // jusqu'aux quartiers, l'enveloppe épouse le territoire réellement
        // couvert par la base.
        $bornes = $filterEntity ? $this->descendantBounds($targetType, $target) : null;
        $mapBounds = $bornes;

        if ($bornes) {
            $mapBounds['type'] = $targetType;
            // Marge autour de l'enveloppe : la base ne connaît pas tous les
            // lieux d'un territoire, et un point d'intérêt se trouve souvent
            // un peu au-delà de la dernière destination référencée.
            $padding = match ($targetType) {
                'continent' => 3,
                'country' => 2,
                'province' => 1,
                'region' => 0.5,
                'secteur' => 0.2,
                'arrondissement' => 0.12,
                'quartier' => 0.08,
                default => 0.3,
            };
            if (!$destinationPreciseUniquement) {
                $this->appliquerEmpriseOuDestinationPrecise($query, $bornes, $padding, $targetType, $target->id);
            }
        } elseif (! $vueMondiale && !$destinationPreciseUniquement) {
            // Try child entities first for accurate bounds (works even if entity lacks lat/lng)
            $childEntities = $this->getChildEntities($targetType, $target);
            $childrenWithLat = $childEntities ? $childEntities->whereNotNull('latitude') : collect();
            if ($childrenWithLat->count() > 0) {
                $mapBounds = [
                    'minLat' => (float) $childrenWithLat->min('latitude'),
                    'maxLat' => (float) $childrenWithLat->max('latitude'),
                    'minLng' => (float) $childrenWithLat->min('longitude'),
                    'maxLng' => (float) $childrenWithLat->max('longitude'),
                    'type' => $targetType,
                ];
                $padding = match ($targetType) {
                    'continent' => 2,
                    'country' => 1.5,
                    'province' => 1,
                    'region' => 0.5,
                    default => 0.3,
                };
                $this->appliquerEmpriseOuDestinationPrecise($query, [
                    'minLat' => (float) $childrenWithLat->min('latitude'), 'maxLat' => (float) $childrenWithLat->max('latitude'),
                    'minLng' => (float) $childrenWithLat->min('longitude'), 'maxLng' => (float) $childrenWithLat->max('longitude'),
                ], $padding, $targetType, $target->id);
            } elseif ($target->latitude && $target->longitude) {
                // Fallback to fixed radius around entity center
                $this->appliquerEmpriseOuDestinationPrecise($query, [
                    'minLat' => (float) $target->latitude, 'maxLat' => (float) $target->latitude,
                    'minLng' => (float) $target->longitude, 'maxLng' => (float) $target->longitude,
                ], $radius, $targetType, $target->id);
            }
        }

        $points = $query->orderBy('is_featured', 'desc')->orderBy('views', 'desc')->limit(100)->get();

        $formatted = $this->formaterPointsCarte($points);

        return response()->json([
            'success' => true,
            'data' => $formatted,
            'bounds' => $mapBounds,
            'entity' => ['id' => $entity->id, 'name' => $entity->name, 'type' => $normalizedType, 'latitude' => (float) ($entity->latitude ?? 0), 'longitude' => (float) ($entity->longitude ?? 0)],
        ]);
    }

    /** Une destination sous le niveau pays/continent ne reçoit que ses points ciblés. */
    protected function ciblerDestinationPrecise($query, string $type, $destinationId): void
    {
        $niveau = $type === 'city' ? 'ville' : $type;
        $query->whereJsonContains('display_locations', $niveau . ':' . (int) $destinationId);
    }

    /**
     * Pour les vues géographiques générales, les points explicitement affectés
     * restent visibles même si l'emprise approximative les exclut.
     */
    protected function appliquerEmpriseOuDestinationPrecise($query, array $bornes, float $marge, string $type, $destinationId): void
    {
        // Le modèle public du site n'expose pas le helper présent dans le
        // module admin. Reprendre ici la même normalisation d'alias.
        $niveau = $type === 'city' ? 'ville' : $type;
        $jeton = $niveau . ':' . (int) $destinationId;

        $query->where(function ($scope) use ($bornes, $marge, $jeton) {
            $scope->where(function ($coords) use ($bornes, $marge) {
                $coords->whereBetween('latitude', [$bornes['minLat'] - $marge, $bornes['maxLat'] + $marge])
                    ->whereBetween('longitude', [$bornes['minLng'] - $marge, $bornes['maxLng'] + $marge]);
            })->orWhereJsonContains('display_locations', $jeton);
        });
    }

    protected function loadEntity($type, $slug)
    {
        $slug = trim($slug);
        $service = app(DestinationService::class);

        /* Par identifiant (toutes les adresses canoniques) : lecture DIRECTE
           en base. DestinationHelper passe par DestinationService, qui met le
           modèle entier en cache 24 h sans que l'admin ne l'invalide : une
           ville déplacée d'un secteur à un autre gardait son ancien parent
           (Saint-Tite-des-Caps affichait « Île d'Orléans » sous « La Côte de
           Beaupré »), alors que les listes d'enfants, elles, sont lues en
           direct. Même filtre « active » que le service. */
        if (ctype_digit($slug) && isset($this->typeModelMap[$type])) {
            $modele = $this->typeModelMap[$type];
            $requete = $modele::query()->whereKey((int) $slug);
            if (\Illuminate\Support\Facades\Schema::hasColumn((new $modele)->getTable(), 'is_active')) {
                $requete->where('is_active', true);
            }
            $entity = $requete->first();
            if ($entity) {
                return $entity;
            }
        }

        $entity = match ($type) {
            'continent' => DestinationHelper::continent($slug),
            'country' => DestinationHelper::country($slug),
            'province' => DestinationHelper::province($slug),
            'region' => DestinationHelper::region($slug),
            'city' => DestinationHelper::ville($slug),
            'secteur' => DestinationHelper::secteur($slug),
            'arrondissement' => DestinationHelper::arrondissement($slug),
            'quartier' => DestinationHelper::quartier($slug),
            default => null,
        };

        if ($entity) {
            return $entity;
        }

        // Fallback: resolve by slug if not found by code/iso2/id
        return match ($type) {
            'continent' => $service->getContinentBySlug($slug),
            'country' => $service->getCountryBySlug($slug),
            'province' => $service->getProvinceBySlug($slug),
            'region' => $service->getRegionBySlug($slug),
            'city' => $service->getVilleBySlug($slug),
            'secteur' => $service->getSecteurBySlug($slug),
            'arrondissement' => $service->getArrondissementBySlug($slug),
            'quartier' => $service->getQuartierBySlug($slug),
            default => null,
        };
    }

    /**
     * Fil d'Ariane « à niveaux » : chaque maillon porte la liste de ses FRÈRES,
     * pour un menu déroulant — les autres continents, les autres pays du
     * continent, les autres provinces du pays, etc.
     *
     * Rendu par landing/partials/destination-breadcrumb.blade.php.
     * Les listes sont plafonnées : une région peut compter des centaines de
     * villes, qu'on ne met pas dans la bannière.
     */
    /**
     * Publique : le fil de l'accueil part d'une destination posée d'office
     * (FilArianeDestinations::defaut) et doit sortir exactement la même chaîne
     * que la page de cette destination — d'où l'appel depuis l'extérieur
     * plutôt qu'une seconde version de ce calcul.
     */
    public function buildBreadcrumbLevels($entity): array
    {
        /* Plusieurs parents possibles : une ville dépend d'un secteur, sinon
           d'une région, sinon d'une province. On prend le premier renseigné. */
        $PARENT = [
            'Country' => ['continent'],
            'Province' => ['country'],
            'Region' => ['province'],
            // Rattachement souple : premier ancêtre renseigné, du plus précis
            // au plus général (secteur sans région → province…).
            'Secteur' => ['region', 'province', 'country'],
            'Ville' => ['secteur', 'region', 'province', 'country'],
            'Arrondissement' => ['ville', 'secteur', 'region', 'province', 'country'],
            'Quartier' => ['arrondissement', 'ville', 'secteur', 'region', 'province', 'country'],
        ];
        $TYPE = [
            'Continent' => 'continent', 'Country' => 'country', 'Province' => 'province',
            'Region' => 'region', 'Secteur' => 'secteur', 'Ville' => 'city',
            'Arrondissement' => 'arrondissement', 'Quartier' => 'quartier',
        ];
        $FRERES = [
            'Country' => 'countries', 'Province' => 'provinces', 'Region' => 'regions',
            'Secteur' => 'secteurs', 'Ville' => 'villes',
            'Arrondissement' => 'arrondissements', 'Quartier' => 'quartiers',
        ];
        $PLAFOND = 80;

        // Chaîne racine → entité courante, en remontant les parents.
        $chaine = [];
        $courant = $entity;
        $garde = 0;
        while ($courant && $garde++ < 10) {
            array_unshift($chaine, $courant);
            $suivantParent = null;
            foreach ($PARENT[class_basename($courant)] ?? [] as $relation) {
                if (method_exists($courant, $relation) && $courant->{$relation}) {
                    $suivantParent = $courant->{$relation};
                    break;
                }
            }
            $courant = $suivantParent;
        }

        $lien = fn ($type, $e) => \Vendor\TravelDestination\Support\UrlDestination::pour($type, $e, false);

        $niveaux = [];
        foreach ($chaine as $i => $maillon) {
            $classe = class_basename($maillon);
            $type = $TYPE[$classe] ?? null;
            if (! $type) {
                continue;
            }

            // Frères = enfants du parent ; à la racine, tous les continents.
            $freres = collect();
            try {
                if ($i === 0) {
                    $freres = \App\Models\Continent::query()->where('is_active', true)->orderBy('name')->get();
                } else {
                    $relation = $FRERES[$classe] ?? null;
                    $parent = $chaine[$i - 1];
                    if ($relation && method_exists($parent, $relation)) {
                        $requete = $parent->{$relation}();
                        try {
                            $requete = $requete->active();
                        } catch (\Throwable $e) {
                            $requete = $parent->{$relation}()->where('is_active', true);
                        }
                        $freres = $requete->orderBy('name')->limit($PLAFOND + 1)->get();
                    }
                }
            } catch (\Throwable $e) {
                $freres = collect();   // un niveau sans liste reste un simple lien
            }

            $tronque = $freres->count() > $PLAFOND;

            $niveaux[] = [
                'type'       => $type,
                'label'      => $maillon->name,
                'url'        => $lien($type, $maillon),
                'courant'    => $i === count($chaine) - 1,
                'suivant'    => false,
                'verrouille' => false,
                'tronque'    => $tronque,
                'options'    => $freres->take($PLAFOND)->map(fn ($f) => [
                    'label'  => $f->name,
                    'url'    => $lien($type, $f),
                    'actuel' => (int) $f->id === (int) $maillon->id,
                ])->values()->all(),
            ];
        }

        /* Niveaux INFÉRIEURS : sur la page d'un pays, on montre aussi la suite
           du fil (Province, Région, Ville…). Le premier porte ses vrais choix
           — les enfants de la destination affichée ; les suivants attendent
           qu'un choix soit fait, et s'ouvriront sur la page ainsi atteinte. */
        /* ⚠ Le SECTEUR fait partie de l'échelle, entre la région et la ville :
           il manquait, et le fil sautait de « Région » à « Ville ». */
        $ECHELLE = [
            'continent' => 'country', 'country' => 'province', 'province' => 'region',
            'region' => 'secteur', 'secteur' => 'city',
            'city' => 'arrondissement', 'arrondissement' => 'quartier',
        ];
        $LIBELLES = [
            'country' => 'Pays', 'province' => 'Province', 'region' => 'Région',
            'secteur' => 'Secteur', 'city' => 'Ville',
            'arrondissement' => 'Arrondissement', 'quartier' => 'Quartier',
        ];
        /* (Historique — remplacé par les enfants DIRECTS, voir plus bas : un
           niveau s'ouvre s'il compte des destinations rattachées directement.)
           SEUL le niveau immédiatement inférieur s'ouvrait ; les autres restaient
           verrouillés jusqu'à ce qu'on les atteigne.

           Le fil descend d'un cran à la fois : sur un pays on choisit une
           province, sur un secteur une ville. Plusieurs modèles portent
           pourtant des relations DIRECTES qui sautent des échelons — un pays
           expose ses villes — et la page d'un pays ouvrait donc « Ville » en
           même temps que « Province », deux crans d'un coup.

           Conséquence voulue : si le niveau immédiat ne compte aucune
           destination active, la suite du fil reste fermée. Mieux vaut un fil
           qui s'arrête qu'un fil qui saute des niveaux. */
        $ENFANTS = [
            'country' => 'countries', 'province' => 'provinces', 'region' => 'regions',
            'secteur' => 'secteurs', 'city' => 'villes',
            'arrondissement' => 'arrondissements', 'quartier' => 'quartiers',
        ];

        $typeCourant = $TYPE[class_basename($entity)] ?? null;
        $suivant = $ECHELLE[$typeCourant] ?? null;
        $premierInferieur = true;

        /* Rattachement SOUPLE : sous la province, un niveau peut manquer (ville
           rattachée à la région sans secteur…). Chaque niveau inférieur
           s'ouvre donc sur les enfants DIRECTS de la destination à ce niveau :
           sur une région, « Secteur » liste ses secteurs ET « Ville » ses
           villes sans secteur. Ce n'est pas un saut d'échelon : une ville
           d'un secteur n'y figure pas (elle s'ouvre depuis son secteur). */
        $directs = null;   // null = non calculable : repli sur la relation du modèle
        if ($typeCourant && $typeCourant !== 'continent') {
            try {
                $directs = $this->enfantsDirects($typeCourant, $entity)->groupBy('gx_niveau');
            } catch (\Throwable $e) {
                $directs = null;
            }
        }

        while ($suivant) {
            $options = [];
            $tronqueSuivant = false;
            $relation = $ENFANTS[$suivant] ?? null;

            if ($directs !== null) {
                $enfants = $directs->get($suivant, collect());
                $tronqueSuivant = $enfants->count() > $PLAFOND;
                $options = $enfants->take($PLAFOND)->map(fn ($e) => [
                    'label'  => $e->name,
                    'url'    => $lien($suivant, $e),
                    'actuel' => false,
                ])->values()->all();
            } elseif ($premierInferieur && $relation && method_exists($entity, $relation)) {
                // Niveau immédiat sans enfant direct calculable (continent…) :
                // relation du modèle, comme avant.
                try {
                    $requete = $entity->{$relation}();
                    try {
                        $requete = $requete->active();
                    } catch (\Throwable $e) {
                        $requete = $entity->{$relation}()->where('is_active', true);
                    }
                    $enfants = $requete->orderBy('name')->limit($PLAFOND + 1)->get();
                    $tronqueSuivant = $enfants->count() > $PLAFOND;
                    $options = $enfants->take($PLAFOND)->map(fn ($e) => [
                        'label'  => $e->name,
                        'url'    => $lien($suivant, $e),
                        'actuel' => false,
                    ])->values()->all();
                } catch (\Throwable $e) {
                    $options = [];
                }
            }

            $niveaux[] = [
                'type'       => $suivant,
                'label'      => $LIBELLES[$suivant] ?? ucfirst($suivant),
                'url'        => null,
                'courant'    => false,
                'suivant'    => true,
                'verrouille' => empty($options),
                'tronque'    => $tronqueSuivant,
                'options'    => $options,
            ];

            $premierInferieur = false;
            $suivant = $ECHELLE[$suivant] ?? null;
        }

        return $niveaux;
    }

    protected function buildBreadcrumb($type, $entity)
    {
        $breadcrumb = collect([
            // Pas de maillon « Destinations » : le fil part de l'accueil.
            ['label' => 'Accueil', 'url' => url('/')],
        ]);

        switch ($type) {
            case 'continent':
                $breadcrumb->push(['label' => $entity->name, 'url' => null]);
                break;

            case 'country':
                if ($entity->continent) {
                    $breadcrumb->push([
                        'label' => $entity->continent->name,
                        'url' => \Vendor\TravelDestination\Support\UrlDestination::pour('continent', $entity->continent),
                    ]);
                }
                $breadcrumb->push(['label' => $entity->name, 'url' => null]);
                break;

            case 'province':
                $country = $entity->country;
                if ($country) {
                    if ($country->continent) {
                        $breadcrumb->push([
                            'label' => $country->continent->name,
                            'url' => \Vendor\TravelDestination\Support\UrlDestination::pour('continent', $country->continent),
                        ]);
                    }
                    $breadcrumb->push([
                        'label' => $country->name,
                        'url' => \Vendor\TravelDestination\Support\UrlDestination::pour('country', $country),
                    ]);
                }
                $breadcrumb->push(['label' => $entity->name, 'url' => null]);
                break;

            case 'region':
                $hierarchy = $this->getHierarchyChain($entity);
                foreach ($hierarchy as $item) {
                    $breadcrumb->push($item);
                }
                $breadcrumb->push(['label' => $entity->name, 'url' => null]);
                break;

            case 'city':
                $hierarchy = $this->getHierarchyChain($entity);
                foreach ($hierarchy as $item) {
                    $breadcrumb->push($item);
                }
                $breadcrumb->push(['label' => $entity->name, 'url' => null]);
                break;

            case 'secteur':
                $hierarchy = $this->getHierarchyChain($entity);
                foreach ($hierarchy as $item) {
                    $breadcrumb->push($item);
                }
                $breadcrumb->push(['label' => $entity->name, 'url' => null]);
                break;

            case 'arrondissement':
            case 'quartier':
                $hierarchy = $this->getHierarchyChain($entity);
                foreach ($hierarchy as $item) {
                    $breadcrumb->push($item);
                }
                $breadcrumb->push(['label' => $entity->name, 'url' => null]);
                break;
        }

        return $breadcrumb;
    }

    /**
     * Fil des ancêtres d'une destination (continent → … → parent), chaque
     * maillon avec son lien.
     *
     * Rattachement SOUPLE : on remonte de parent en parent, le parent étant
     * l'ancêtre le PLUS PRÉCIS renseigné (un secteur sans région pend de la
     * province, un arrondissement sans ville du secteur, de la région ou de
     * la province…). L'ancienne version suivait une chaîne fixe par niveau :
     * un secteur sans région n'avait plus de fil du tout.
     * Pays et provinces gardent un fil vide, comme auparavant.
     */
    protected function getHierarchyChain($entity)
    {
        $chain = collect();
        if (in_array(class_basename($entity), ['Continent', 'Country', 'Province'], true)) {
            return $chain;
        }

        $parents = [
            'Region'         => ['province'],
            'Province'       => ['country'],
            'Country'        => ['continent'],
            'Secteur'        => ['region', 'province', 'country'],
            'Ville'          => ['secteur', 'region', 'province', 'country'],
            'Arrondissement' => ['ville', 'secteur', 'region', 'province', 'country'],
            'Quartier'       => ['arrondissement', 'ville', 'secteur', 'region', 'province', 'country'],
        ];
        $types = [
            'Continent' => 'continent', 'Country' => 'country', 'Province' => 'province',
            'Region' => 'region', 'Secteur' => 'secteur', 'Ville' => 'city',
            'Arrondissement' => 'arrondissement', 'Quartier' => 'quartier',
        ];

        $courant = $entity;
        for ($garde = 0; $garde < 10 && $courant; $garde++) {
            $parent = null;
            foreach ($parents[class_basename($courant)] ?? [] as $relation) {
                if (method_exists($courant, $relation) && $courant->{$relation}) {
                    $parent = $courant->{$relation};
                    break;
                }
            }
            if (! $parent) {
                break;
            }

            $classe = class_basename($parent);
            $chain->prepend([
                'label' => $parent->name,
                'url'   => \Vendor\TravelDestination\Support\UrlDestination::pour($types[$classe] ?? strtolower($classe), $parent),
            ]);
            $courant = $parent;
        }

        return $chain->values();
    }

    protected function buildStats($type, $entity)
    {
        $stats = [];

        if (isset($entity->population) && $entity->population) {
            $stats[] = [
                'label' => 'Population',
                'value' => $entity->population > 1000000
                    ? number_format($entity->population / 1000000, 1) . 'M'
                    : number_format($entity->population),
            ];
        }

        if (isset($entity->area) && $entity->area) {
            $stats[] = [
                'label' => 'Superficie',
                'value' => $entity->area > 10000
                    ? number_format($entity->area / 1000, 0) . 'k km²'
                    : number_format($entity->area) . ' km²',
            ];
        }

        switch ($type) {
            case 'continent':
                if ($entity->countries_count) {
                    $stats[] = ['label' => 'Pays', 'value' => $entity->countries_count];
                }
                $stats[] = ['label' => 'Activités', 'value' => $entity->activities->count()];
                break;
            case 'country':
                $stats[] = ['label' => 'Provinces', 'value' => $entity->provinces->count()];
                $stats[] = ['label' => 'Activités', 'value' => $entity->activities->count()];
                break;
            case 'province':
                $stats[] = ['label' => 'Régions', 'value' => $entity->regions->count()];
                $stats[] = ['label' => 'Villes', 'value' => $entity->villes->count()];
                break;
            case 'region':
                $stats[] = ['label' => 'Villes', 'value' => $entity->villes->count()];
                $stats[] = ['label' => 'Secteurs', 'value' => $entity->secteurs->count()];
                break;
            case 'city':
                $stats[] = ['label' => 'Arrondissements', 'value' => $entity->arrondissements->count()];
                if ($entity->density) {
                    $stats[] = ['label' => 'Densité', 'value' => number_format($entity->density) . '/km²'];
                }
                break;
            case 'secteur':
                $stats[] = ['label' => 'Villes', 'value' => $entity->villes->count()];
                break;
            case 'arrondissement':
                $stats[] = ['label' => 'Quartiers', 'value' => $entity->quartiers->count()];
                if ($entity->density) {
                    $stats[] = ['label' => 'Densité', 'value' => number_format($entity->density) . '/km²'];
                }
                break;
            case 'quartier':
                if ($entity->density) {
                    $stats[] = ['label' => 'Densité', 'value' => number_format($entity->density) . '/km²'];
                }
                if ($entity->households) {
                    $stats[] = ['label' => 'Ménages', 'value' => number_format($entity->households)];
                }
                break;
        }

        return $stats;
    }

    private function entitySlug($entity): string
    {
        return $entity->slug ?? Str::slug($entity->name ?? $entity->id);
    }

    /**
     * Enveloppe géographique d'une destination : le rectangle qui contient
     * TOUTE sa descendance connue (pays, provinces, régions, secteurs, villes,
     * arrondissements, quartiers) et la destination elle-même.
     *
     * Les points d'intérêt ne portent pas de rattachement à une destination :
     * seules leurs coordonnées permettent de les rapporter à un territoire.
     * D'où cette enveloppe, qui suit la descendance niveau par niveau — une
     * requête par niveau, jamais une par entité.
     *
     * Les destinations INACTIVES comptent ici : il s'agit d'une géométrie, pas
     * d'une liste affichée. Les États-Unis et le Mexique ne sont pas publiés,
     * mais l'Amérique du Nord ne s'arrête pas pour autant à la frontière
     * canadienne.
     *
     * @return array{minLat: float, maxLat: float, minLng: float, maxLng: float}|null
     */
    protected function descendantBounds(string $type, $entity): ?array
    {
        $latitudes = [];
        $longitudes = [];

        $retenir = function ($rows) use (&$latitudes, &$longitudes) {
            foreach ($rows as $row) {
                if (is_numeric($row->latitude) && is_numeric($row->longitude)) {
                    $latitudes[] = (float) $row->latitude;
                    $longitudes[] = (float) $row->longitude;
                }
            }
        };

        $retenir([$entity]);

        // Identifiants connus à chaque niveau, alimentés de proche en proche
        // depuis le niveau de départ.
        $ids = [
            'continent' => [], 'country' => [], 'province' => [], 'region' => [],
            'secteur' => [], 'city' => [], 'arrondissement' => [],
        ];

        if (array_key_exists($type, $ids)) {
            $ids[$type] = [$entity->id];
        } elseif ($type !== 'quartier') {
            return null;
        }

        $descendre = function (string $modelClass, array $conditions) use ($retenir) {
            // `$conditions` : colonne => identifiants du parent. Une ville peut
            // pendre d'un secteur, d'une région, d'une province ou directement
            // d'un pays : plusieurs colonnes sont donc interrogées en OU.
            $conditions = array_filter($conditions, fn ($valeurs) => !empty($valeurs));
            // Colonnes du rattachement souple : ignorées tant que la migration
            // admin (2026_11_12_000001) n'est pas passée.
            $table = (new $modelClass)->getTable();
            $conditions = array_filter($conditions, fn ($v, $colonne) => \Illuminate\Support\Facades\Schema::hasColumn($table, $colonne), ARRAY_FILTER_USE_BOTH);

            if (!$conditions) {
                return collect();
            }

            $rows = $modelClass::query()
                ->where(function ($q) use ($conditions) {
                    foreach ($conditions as $colonne => $valeurs) {
                        $q->orWhereIn($colonne, $valeurs);
                    }
                })
                ->get(['id', 'latitude', 'longitude']);

            $retenir($rows);

            return $rows;
        };

        $ids['country'] = array_merge($ids['country'], $descendre(\App\Models\Country::class, [
            'continent_id' => $ids['continent'],
        ])->pluck('id')->all());

        $ids['province'] = array_merge($ids['province'], $descendre(\App\Models\Province::class, [
            'country_id' => $ids['country'],
        ])->pluck('id')->all());

        $ids['region'] = array_merge($ids['region'], $descendre(\App\Models\Region::class, [
            'province_id' => $ids['province'],
        ])->pluck('id')->all());

        $ids['secteur'] = array_merge($ids['secteur'], $descendre(\App\Models\Secteur::class, [
            'region_id'   => $ids['region'],
            'province_id' => $ids['province'],
            'country_id'  => $ids['country'],
        ])->pluck('id')->all());

        $ids['city'] = array_merge($ids['city'], $descendre(\App\Models\Ville::class, [
            'secteur_id'  => $ids['secteur'],
            'region_id'   => $ids['region'],
            'province_id' => $ids['province'],
            'country_id'  => $ids['country'],
        ])->pluck('id')->all());

        $ids['arrondissement'] = array_merge($ids['arrondissement'], $descendre(\App\Models\Arrondissement::class, [
            'ville_id'    => $ids['city'],
            'secteur_id'  => $ids['secteur'],
            'region_id'   => $ids['region'],
            'province_id' => $ids['province'],
            'country_id'  => $ids['country'],
        ])->pluck('id')->all());

        $descendre(\App\Models\Quartier::class, [
            'arrondissement_id' => $ids['arrondissement'],
            'ville_id'          => $ids['city'],
            'secteur_id'        => $ids['secteur'],
            'region_id'         => $ids['region'],
            'province_id'       => $ids['province'],
            'country_id'        => $ids['country'],
        ]);

        if (!$latitudes) {
            return null;
        }

        return [
            'minLat' => min($latitudes),
            'maxLat' => max($latitudes),
            'minLng' => min($longitudes),
            'maxLng' => max($longitudes),
        ];
    }

    /**
     * Enfants d'une destination affichés sur sa page (repères de la carte,
     * liste de recherche) : ses enfants DIRECTS, tous niveaux confondus
     * (voir enfantsDirects).
     */
    protected function getChildEntities($type, $entity)
    {
        return $this->enfantsDirects($type, $entity);
    }

    /** Niveaux de la chaîne : type => [modèle, colonne de rattachement]. */
    private const CHAINE_NIVEAUX = [
        'continent'      => [\App\Models\Continent::class, 'continent_id'],
        'country'        => [\App\Models\Country::class, 'country_id'],
        'province'       => [\App\Models\Province::class, 'province_id'],
        'region'         => [\App\Models\Region::class, 'region_id'],
        'secteur'        => [\App\Models\Secteur::class, 'secteur_id'],
        'city'           => [\App\Models\Ville::class, 'ville_id'],
        'arrondissement' => [\App\Models\Arrondissement::class, 'arrondissement_id'],
        'quartier'       => [\App\Models\Quartier::class, null],
    ];

    /**
     * Enfants DIRECTS d'une destination, tous niveaux inférieurs confondus.
     *
     * Rattachement SOUPLE (admin : RattachementDestination) : un niveau
     * intermédiaire peut manquer. Les enfants d'une province sont donc ses
     * régions, MAIS AUSSI ses secteurs sans région, ses villes sans région ni
     * secteur, etc. Un enfant direct de P au niveau L : colonne de P = id, et
     * toutes les colonnes des niveaux entre P et L vides. Les colonnes absentes
     * d'une table sont ignorées.
     *
     * Chaque enfant porte `gx_niveau` (country, secteur, city…) ; le niveau
     * naturel (juste en dessous) vient en premier.
     */
    protected function enfantsDirects(string $type, $entity): \Illuminate\Support\Collection
    {
        $niveaux = array_keys(self::CHAINE_NIVEAUX);
        $rang = array_search($type, $niveaux, true);
        $colonneParent = self::CHAINE_NIVEAUX[$type][1] ?? null;
        if ($rang === false || ! $colonneParent) {
            return collect();
        }

        $enfants = collect();
        foreach (array_slice($niveaux, $rang + 1) as $i => $niveau) {
            [$modele] = self::CHAINE_NIVEAUX[$niveau];
            $table = (new $modele)->getTable();
            if (! \Illuminate\Support\Facades\Schema::hasColumn($table, $colonneParent)) {
                continue;
            }

            try {
                $requete = $modele::query()->where($colonneParent, $entity->id);
                // Niveaux intermédiaires vides (sinon l'enfant appartient à
                // l'un d'eux et y sera listé).
                foreach (array_slice($niveaux, $rang + 1, $i) as $intermediaire) {
                    $colonne = self::CHAINE_NIVEAUX[$intermediaire][1];
                    if ($colonne && \Illuminate\Support\Facades\Schema::hasColumn($table, $colonne)) {
                        $requete->whereNull($colonne);
                    }
                }
                if (\Illuminate\Support\Facades\Schema::hasColumn($table, 'is_active')) {
                    $requete->where('is_active', true);
                }
                $requete->orderBy('name')->limit(500)->get()->each(function ($enfant) use ($niveau, $enfants) {
                    $enfant->setAttribute('gx_niveau', $niveau);
                    $enfants->push($enfant);
                });
            } catch (\Throwable $e) {
                // Niveau dont la table manque : ignoré.
            }
        }

        return $enfants;
    }
}
