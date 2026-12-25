<?php

namespace Vendor\Cms\Support;

use App\Models\Etablissement;
use App\Models\MapPoint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Vendor\TravelDestination\Support\UrlDestination;

/**
 * « Go My Tube » : ranger les vidéos par CATÉGORIE, puis par DESTINATION.
 *
 * Trois règles, et tout le reste en découle.
 *
 *  1. UNE VIDÉO = UNE CARTE. L'import des destinations pose la même vidéo par
 *     défaut sur des dizaines de milliers de villes : la grille répétait donc
 *     la même image, et une coupure à 1500 points en écartait de vraies. Une
 *     vidéo partagée paraît une fois ; ses emplacements sont réunis.
 *
 *  2. LA CATÉGORIE est celle du site (`categories`), avec ses ACTIVITÉS
 *     (`activities`). Dans l'ordre : ce que l'administration a coché pour la
 *     vidéo ; sinon pour sa destination ; sinon, d'après la catégorie de son
 *     point de carte (voir associer()). Une vidéo d'établissement prend les
 *     activités de cet établissement. À défaut : « Autres vidéos ».
 *
 *  3. LE LIEU est une chaîne complète, du continent au quartier. Une vidéo de
 *     Baie-Saint-Paul se trouve donc aussi en choisissant Charlevoix, le
 *     Québec ou le Canada. Un niveau peut manquer (ville sans secteur).
 *
 * Une destination reliée à une catégorie y est proposée même sans vidéo. Les
 * liaisons sont dans `go_my_tube_liens`, écrite par l'administration
 * (Vendor\Destination\Support\CategoriesVideoDestination).
 */
class ExplorationVideos
{
    /** Au-delà, une vidéo commune à autant de destinations est « générique ». */
    public const SEUIL_GENERIQUE = 20;

    public const AUTRES = 'autres';

    /** Du plus précis au plus large : [modèle, segment d'URL, libellé]. */
    public const NIVEAUX = [
        'quartier'       => [\App\Models\Quartier::class,       'quartier',       'Quartier'],
        'arrondissement' => [\App\Models\Arrondissement::class, 'arrondissement', 'Arrondissement'],
        'ville'          => [\App\Models\Ville::class,          'city',           'Ville'],
        'secteur'        => [\App\Models\Secteur::class,        'secteur',        'Secteur'],
        'region'         => [\App\Models\Region::class,         'region',         'Région'],
        'province'       => [\App\Models\Province::class,       'province',       'Province'],
        'country'        => [\App\Models\Country::class,        'country',        'Pays'],
        'continent'      => [\App\Models\Continent::class,      'continent',      'Continent'],
    ];

    /** Catégorie d'un point de carte → mot employé par le catalogue du site. */
    private const SYNONYMES = [
        'centre info tourisque' => 'info touristique', 'centre info touristique' => 'info touristique',
        'immoblier' => 'immobilier', 'hotel' => 'hebergement', 'hebergement restaurant' => 'hebergement',
        'history' => 'culture', 'historic' => 'culture', 'historique' => 'culture', 'cultural' => 'culture', 'culturel' => 'culture',
        'entertainment' => 'divertissement', 'attraction' => 'attrait', 'museum' => 'musee', 'beach' => 'plage',
        'natural' => 'plein air', 'naturel' => 'plein air', 'shopping' => 'magasinez', 'sport' => 'sport plein air',
        'parc provinciaux' => 'parc', 'parc canada' => 'parc', 'garage mecanique' => 'automobile',
    ];

    /** Valeurs techniques : elles ne disent rien au visiteur. */
    private const SANS_CATEGORIE = ['', 'video map', 'video', 'point', 'autre'];

    /** Mot du nom → pictogramme. Le premier trouvé l'emporte. */
    private const PICTOGRAMMES = [
        'restaurant' => 'utensils', 'alimentation' => 'utensils', 'hebergement' => 'bed', 'chalet' => 'house-chimney', 'camping' => 'campground',
        'hivern' => 'snowflake', 'estivale' => 'sun', 'nautique' => 'sailboat', 'aerienne' => 'plane', 'plein' => 'person-hiking', 'sport' => 'person-running',
        'motorise' => 'motorcycle', 'chasse' => 'fish', 'peche' => 'fish', 'parc' => 'tree', 'terroir' => 'wheat-awn', 'agri' => 'wheat-awn', 'agro' => 'wheat-awn',
        'sante' => 'heart-pulse', 'culture' => 'palette', 'art' => 'palette', 'evenement' => 'calendar-days', 'attrait' => 'ticket', 'divertissement' => 'ticket',
        'info' => 'circle-info', 'road' => 'road', 'vehicule' => 'car', 'auto' => 'car', 'transport' => 'bus', 'voyage' => 'plane-departure', 'forfait' => 'suitcase',
        'immobilier' => 'building', 'maison' => 'house', 'magasin' => 'bag-shopping', 'boutique' => 'bag-shopping', 'commerce' => 'store', 'cadeau' => 'gift',
        'web' => 'tv', 'photo' => 'camera', 'media' => 'photo-film', 'ville' => 'city', 'entreprise' => 'briefcase', 'enseignement' => 'graduation-cap', 'education' => 'graduation-cap',
    ];

    private const COULEURS = ['#E8A020', '#0D9B80', '#E03040', '#2060D8', '#9B4DCA', '#0DA86E', '#E05020', '#2090B8'];

    /** @var array<int, array> categories.id → fiche */
    private array $categories = [];

    /** @var array<int, array> activities.id → [slug, nom, categories (ids)] */
    private array $activites = [];

    /** @var array<int, string> map_categories.id → nom ('' si désactivée) */
    private array $categoriesCarte = [];

    /** @var array<string, array>|null `ville:12` ou `point:3` → classement */
    private ?array $liens = null;

    /** @var array<string, ?array> */
    private array $associations = [];

    /** @var array<string, array> `ville:12` → nœud de l'arbre */
    private array $noeuds = [];

    public function __construct()
    {
        $this->chargerCatalogue();
    }

    // ------------------------------------------------------------------
    // Vidéos génériques
    // ------------------------------------------------------------------

    /**
     * Adresses de vidéo posées sur un grand nombre de destinations.
     *
     * @return array<string, int> adresse → nombre de points
     */
    public static function adressesGeneriques(): array
    {
        return MapPoint::query()->active()->inDisplayPeriod()
            ->whereNull('etablissement_id')
            ->whereNotNull('youtube_url')->where('youtube_url', '!=', '')
            ->groupBy('youtube_url')
            ->havingRaw('COUNT(*) > ?', [self::SEUIL_GENERIQUE])
            ->selectRaw('youtube_url, COUNT(*) AS nombre')
            ->pluck('nombre', 'youtube_url')
            ->map(fn ($n) => (int) $n)
            ->all();
    }

    /**
     * Le lieu commun à tous les points d'une vidéo générique : l'Ontario pour
     * celle de ses villes, rien du tout pour celle du monde entier.
     */
    public static function lieuCommun(string $adresse, int $nombre, $emplacements): ?string
    {
        foreach (self::jetons($emplacements) as $jeton) {
            $porteurs = MapPoint::query()->active()->inDisplayPeriod()
                ->whereNull('etablissement_id')
                ->where('youtube_url', $adresse)
                ->where('display_locations', 'like', '%"' . $jeton . '"%')
                ->count();

            if ($porteurs === $nombre) {
                return $jeton;
            }
        }

        return null;
    }

    /**
     * Jetons de destination précise (`ville:12`), du plus précis au plus large.
     *
     * @return string[]
     */
    public static function jetons($emplacements): array
    {
        $trouves = [];
        foreach ((array) ($emplacements ?: []) as $jeton) {
            if (is_string($jeton) && preg_match('/^([a-z]+):(\d+)$/', trim($jeton), $m)) {
                $niveau = $m[1] === 'city' ? 'ville' : $m[1];
                if (isset(self::NIVEAUX[$niveau])) {
                    $trouves[$niveau . ':' . (int) $m[2]] = array_search($niveau, array_keys(self::NIVEAUX), true);
                }
            }
        }
        asort($trouves);

        return array_keys($trouves);
    }

    /** Deux adresses de la même vidéo donnent la même clé. */
    public static function cleVideo(array $video): string
    {
        return !empty($video['source_id'])
            ? $video['source'] . ':' . $video['source_id']
            : mb_strtolower(trim((string) ($video['play_url'] ?? '')), 'UTF-8');
    }

    // ------------------------------------------------------------------
    // Rangement
    // ------------------------------------------------------------------

    /**
     * Réunit les vidéos identiques et leur donne `categories`, `activites` et
     * `lieux`.
     *
     * Champs lus sur chaque vidéo, retirés ensuite : `_jetons` (destinations),
     * `_point_id`, `_categorie_id` et `_categorie` (ceux du point de carte).
     */
    public function ranger(Collection $videos): Collection
    {
        $etablissements = $this->etablissements($videos);
        $parEtablissement = $this->classementsEtablissements($etablissements);

        // 1. Les jetons de chaque vidéo, puis l'arbre qui les contient tous.
        $lignes = $videos->map(function ($video) use ($etablissements, $parEtablissement) {
            $jetons = $video['_jetons'] ?? [];
            $auto = $this->associer($video['_categorie_id'] ?? null, $video['_categorie'] ?? null);
            $choisi = $this->liens()['point:' . (int) ($video['_point_id'] ?? 0)] ?? null;

            $etab = $etablissements[(int) ($video['establishment_id'] ?? 0)] ?? null;
            if ($etab) {
                $jetons = array_merge($jetons, $this->jetonsEtablissement($etab));
                $auto = $parEtablissement[(int) $etab->id] ?? $auto;
            }

            unset($video['_jetons'], $video['_point_id'], $video['_categorie_id'], $video['_categorie']);

            return ['video' => $video, 'jetons' => array_values(array_unique($jetons)), 'choisi' => $choisi, 'auto' => $auto];
        });

        $liens = $this->liensDestinations();
        $vide = ['categories' => [], 'activites' => []];
        $this->chargerNoeuds($lignes->flatMap(fn ($l) => $l['jetons'])->merge(array_keys($liens))->unique()->all());

        // 2. Une seule entrée par vidéo.
        $uniques = [];
        foreach ($lignes as $ligne) {
            $video = $ligne['video'];
            $cle = self::cleVideo($video);
            $lieux = $this->lieuxPrecis($ligne['jetons']);
            $classement = $ligne['choisi'];

            /* La liaison d'une destination vaut pour ses vidéos PROPRES, pas
               pour celles des commerces qui s'y trouvent, ni pour la vidéo
               générique. */
            if (!$classement && ($video['owner_kind'] ?? '') === 'destination' && empty($video['generique'])) {
                foreach ($lieux as $lieu) {
                    if (isset($liens[$lieu])) {
                        $classement = array_merge_recursive($classement ?? $vide, $liens[$lieu]);
                    }
                }
            }
            $classement ??= $ligne['auto'] ?? $vide;

            if (!isset($uniques[$cle])) {
                $video['lieux'] = $lieux;
                $video['categories'] = $classement['categories'];
                $video['activites'] = $classement['activites'];
                $video['autres_ids'] = [];
                $uniques[$cle] = $video;
                continue;
            }

            $uniques[$cle]['lieux'] = $this->sansAncetres(array_merge($uniques[$cle]['lieux'], $lieux));
            $uniques[$cle]['categories'] = array_merge($uniques[$cle]['categories'], $classement['categories']);
            $uniques[$cle]['activites'] = array_merge($uniques[$cle]['activites'], $classement['activites']);
            $uniques[$cle]['autres_ids'][] = (string) $video['id'];
        }

        return collect(array_values($uniques))->map(function ($video) {
            $video['categories'] = $this->slugs($this->categories, $video['categories']) ?: [self::AUTRES];
            $video['activites'] = $this->slugs($this->activites, $video['activites']);

            return $video;
        });
    }

    /**
     * Ce dont la page a besoin pour naviguer : catégories employées, arbre des
     * lieux employés, et destinations reliées à une catégorie.
     */
    public function reperes(Collection $videos): array
    {
        $destinations = [];
        foreach ($this->liensDestinations() as $jeton => $classement) {
            if (isset($this->noeuds[$jeton])) {
                $destinations[] = [
                    'noeud' => $jeton,
                    'categories' => $this->slugs($this->categories, $classement['categories']),
                    'activites' => $this->slugs($this->activites, $classement['activites']),
                ];
            }
        }

        $employees = $videos->flatMap(fn ($v) => $v['categories'])
            ->merge(collect($destinations)->flatMap(fn ($d) => $d['categories']))
            ->unique()->flip();

        $categories = collect($this->categories)
            ->filter(fn ($c) => $employees->has($c['slug']))
            ->sortBy(fn ($c) => $this->normaliser($c['nom']))
            ->map(fn ($c) => ['slug' => $c['slug'], 'nom' => $c['nom'], 'icone' => $c['icone'], 'couleur' => $c['couleur'], 'image' => $c['image']])
            ->values();

        if ($employees->has(self::AUTRES)) {
            $categories->push(['slug' => self::AUTRES, 'nom' => 'Autres vidéos', 'icone' => 'fa-solid fa-clapperboard', 'couleur' => '#8A8880', 'image' => null]);
        }

        $activitesEmployees = $videos->flatMap(fn ($v) => $v['activites'])
            ->merge(collect($destinations)->flatMap(fn ($d) => $d['activites']))
            ->unique()->flip();
        $activites = collect($this->activites)
            ->filter(fn ($a) => $activitesEmployees->has($a['slug']))
            ->sortBy(fn ($a) => $this->normaliser($a['nom']))
            ->map(fn ($a) => ['slug' => $a['slug'], 'nom' => $a['nom'], 'categories' => $this->slugs($this->categories, $a['categories'])])
            ->values();

        // L'arbre utile seulement : les lieux employés et leurs ancêtres.
        $utiles = [];
        foreach ($videos->flatMap(fn ($v) => $v['lieux'])->merge(array_column($destinations, 'noeud')) as $jeton) {
            for ($n = $jeton; $n && isset($this->noeuds[$n]) && !isset($utiles[$n]); $n = $this->noeuds[$n]['parent']) {
                $utiles[$n] = $this->noeuds[$n];
            }
        }

        return ['categories' => $categories->all(), 'activites' => $activites->all(), 'noeuds' => $utiles, 'destinations' => $destinations];
    }

    // ------------------------------------------------------------------
    // Catégories et activités
    // ------------------------------------------------------------------

    /** Le catalogue du site. Une fiche désactivée n'y figure pas. */
    private function chargerCatalogue(): void
    {
        try {
            foreach (DB::table('categories')->where('is_active', true)->orderBy('id')->get() as $c) {
                $this->categories[(int) $c->id] = [
                    'slug' => Str::slug($c->slug ?: $c->name) ?: 'categorie-' . $c->id,
                    'nom' => trim((string) $c->name),
                    'icone' => $this->pictogramme((string) $c->name),
                    'couleur' => self::COULEURS[$c->id % count(self::COULEURS)],
                    'image' => $this->imageCategorie($c->icon ?? null),
                ];
            }

            foreach (DB::table('activities')->where('is_active', true)->get(['id', 'name', 'slug', 'categorie_id']) as $a) {
                $this->activites[(int) $a->id] = [
                    'slug' => Str::slug($a->slug ?: $a->name) ?: 'activite-' . $a->id,
                    'nom' => trim((string) $a->name),
                    'categories' => isset($this->categories[(int) $a->categorie_id]) ? [(int) $a->categorie_id] : [],
                ];
            }
            if (Schema::hasTable('activity_category')) {
                foreach (DB::table('activity_category')->get(['activity_id', 'category_id']) as $l) {
                    if (isset($this->activites[(int) $l->activity_id], $this->categories[(int) $l->category_id])) {
                        $this->activites[(int) $l->activity_id]['categories'][] = (int) $l->category_id;
                    }
                }
            }

            if (Schema::hasTable('map_categories')) {
                foreach (DB::table('map_categories')->get(['id', 'name', 'is_active']) as $m) {
                    $this->categoriesCarte[(int) $m->id] = $m->is_active ? (string) $m->name : '';
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Go My Tube : catalogue illisible', ['message' => $e->getMessage()]);
        }
    }

    private function pictogramme(string $nom): string
    {
        $nom = $this->normaliser($nom);
        foreach (self::PICTOGRAMMES as $mot => $icone) {
            if (str_contains(' ' . $nom, ' ' . $mot)) {
                return 'fa-solid fa-' . $icone;
            }
        }

        return 'fa-solid fa-tag';
    }

    private function imageCategorie(?string $image): ?string
    {
        $image = trim((string) $image);
        /* La colonne contient parfois un nom d'icône (« fa-folder ») : ce n'est
           pas une image, le pictogramme prend alors le relais. */
        if ($image === '' || preg_match('~^(fa[a-z]*\s+)?fa-[a-z0-9 -]+$~i', $image)) {
            return null;
        }

        return class_exists(\App\Support\MediaAdmin::class) ? \App\Support\MediaAdmin::url($image) : $image;
    }

    /** @return string[] */
    private function slugs(array $catalogue, array $ids): array
    {
        return array_values(array_unique(array_map(fn ($id) => $catalogue[$id]['slug'], array_filter($ids, fn ($id) => isset($catalogue[$id])))));
    }

    /**
     * Un classement complet : une activité range aussi dans ses catégories.
     *
     * @return array{categories: int[], activites: int[]}|null null si rien d'utile
     */
    private function classer(array $categories, array $activites): ?array
    {
        $activites = array_values(array_unique(array_filter($activites, fn ($a) => isset($this->activites[$a]))));
        foreach ($activites as $a) {
            $categories = array_merge($categories, $this->activites[$a]['categories']);
        }
        $categories = array_values(array_unique(array_filter($categories, fn ($c) => isset($this->categories[$c]))));

        return $categories === [] && $activites === [] ? null : ['categories' => $categories, 'activites' => $activites];
    }

    /**
     * Le classement qui répond le mieux à la catégorie d'un point de carte :
     * « Restaurants » → « Restaurants et Alimentation ». D'abord une catégorie
     * qui contient tous ses mots (la plus fournie en activités), sinon une
     * activité du même nom.
     */
    private function associer($id, ?string $texte): ?array
    {
        $nom = $id && isset($this->categoriesCarte[(int) $id]) ? $this->categoriesCarte[(int) $id] : (string) $texte;
        $cle = $this->normaliser($nom);
        if (in_array($cle, self::SANS_CATEGORIE, true)) {
            return null;
        }
        if (array_key_exists($cle, $this->associations)) {
            return $this->associations[$cle];
        }

        $contient = function (string $candidat) use ($cle) {
            foreach (explode(' ', self::SYNONYMES[$cle] ?? $cle) as $mot) {
                if (!str_contains(' ' . $candidat . ' ', ' ' . $mot . ' ')) {
                    return false;
                }
            }

            return true;
        };

        $activitesPar = array_count_values(array_merge([], ...array_column($this->activites, 'categories')));
        $retenue = null;
        $meilleure = -1;
        foreach ($this->categories as $idCategorie => $c) {
            $nomCategorie = $this->normaliser($c['nom']);
            if (!$contient($nomCategorie)) {
                continue;
            }
            $note = ($nomCategorie === $cle ? 100000 : 0) + ($activitesPar[$idCategorie] ?? 0);
            if ($note > $meilleure) {
                $meilleure = $note;
                $retenue = $idCategorie;
            }
        }
        if ($retenue !== null) {
            return $this->associations[$cle] = $this->classer([$retenue], []);
        }

        foreach ($this->activites as $idActivite => $a) {
            if (in_array($this->normaliser($a['nom']), [$cle, self::SYNONYMES[$cle] ?? $cle], true)) {
                return $this->associations[$cle] = $this->classer([], [$idActivite]);
            }
        }

        return $this->associations[$cle] = null;
    }

    /** « Restaurants », « restaurant » et « RESTAURANT » : le même nom. */
    private function normaliser(string $nom): string
    {
        $mots = preg_split('/[^a-z0-9]+/', Str::lower(Str::ascii($nom)), -1, PREG_SPLIT_NO_EMPTY);

        return implode(' ', array_map(fn ($m) => strlen($m) > 3 ? rtrim($m, 's') : $m, $mots));
    }

    /** @return array<string, array> `ville:12` ou `point:3` → classement */
    private function liens(): array
    {
        if ($this->liens !== null) {
            return $this->liens;
        }

        $bruts = [];
        try {
            if (Schema::hasTable('go_my_tube_liens')) {
                foreach (DB::table('go_my_tube_liens')->orderBy('id')->get() as $l) {
                    $bruts[$l->porteur . ':' . (int) $l->porteur_id][$l->cible][] = (int) $l->cible_id;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Go My Tube : liaisons illisibles', ['message' => $e->getMessage()]);
        }

        return $this->liens = array_filter(array_map(
            fn ($l) => $this->classer($l['category'] ?? [], $l['activity'] ?? []),
            $bruts
        ));
    }

    /** Les seules liaisons posées sur des destinations. */
    private function liensDestinations(): array
    {
        return array_filter($this->liens(), fn ($cle) => isset(self::NIVEAUX[strtok($cle, ':')]), ARRAY_FILTER_USE_KEY);
    }

    // ------------------------------------------------------------------
    // Établissements
    // ------------------------------------------------------------------

    private function etablissements(Collection $videos): array
    {
        $ids = $videos->pluck('establishment_id')->filter()->unique()->values()->all();

        return $ids === [] ? [] : Etablissement::query()->whereIn('id', $ids)->get()->keyBy('id')->all();
    }

    /** La destination la plus précise renseignée sur la fiche. */
    private function jetonsEtablissement($etablissement): array
    {
        foreach (array_keys(self::NIVEAUX) as $niveau) {
            $id = (int) $etablissement->getAttribute($niveau . '_id');
            if ($id > 0) {
                return [$niveau . ':' . $id];
            }
        }

        return [];
    }

    /**
     * Les activités de chaque établissement ; sans activité, la catégorie la
     * plus fréquente parmi ses points de carte.
     */
    private function classementsEtablissements(array $etablissements): array
    {
        $ids = array_keys($etablissements);
        if ($ids === []) {
            return [];
        }

        $activites = [];
        foreach ($etablissements as $id => $e) {
            $activites[$id] = array_filter([(int) $e->getAttribute('primary_activity_id')]);
        }
        try {
            if (Schema::hasTable('activity_etablissement')) {
                foreach (DB::table('activity_etablissement')->whereIn('etablissement_id', $ids)->where('is_active', true)->get(['etablissement_id', 'activity_id']) as $l) {
                    $activites[(int) $l->etablissement_id][] = (int) $l->activity_id;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Go My Tube : activités des établissements illisibles', ['message' => $e->getMessage()]);
        }

        $classements = array_filter(array_map(fn ($a) => $this->classer([], $a), $activites));
        $restants = array_values(array_diff($ids, array_keys($classements)));
        if ($restants === [] || !Schema::hasTable('map_points')) {
            return $classements;
        }

        $comptes = [];
        $trouves = [];
        foreach (MapPoint::query()->active()->whereIn('etablissement_id', $restants)->get(['id', 'etablissement_id', 'category', 'map_category_id']) as $p) {
            if ($classement = $this->associer($p->map_category_id, $p->category)) {
                $cle = json_encode($classement);
                $trouves[$cle] = $classement;
                $comptes[(int) $p->etablissement_id][$cle] = ($comptes[(int) $p->etablissement_id][$cle] ?? 0) + 1;
            }
        }
        foreach ($comptes as $id => $c) {
            arsort($c);
            $classements[$id] = $trouves[array_key_first($c)];
        }

        return $classements;
    }

    // ------------------------------------------------------------------
    // Arbre des destinations
    // ------------------------------------------------------------------

    /**
     * Charge les lieux demandés et tous leurs ancêtres : UNE requête par
     * niveau, en montant du quartier au continent.
     */
    private function chargerNoeuds(array $jetons): void
    {
        $aCharger = [];
        foreach ($jetons as $jeton) {
            [$niveau, $id] = explode(':', $jeton, 2);
            $aCharger[$niveau][(int) $id] = true;
        }

        $niveaux = array_keys(self::NIVEAUX);

        foreach ($niveaux as $rang => $niveau) {
            if (empty($aCharger[$niveau])) {
                continue;
            }
            [$modele, $segment, $libelle] = self::NIVEAUX[$niveau];

            try {
                $lignes = collect(array_keys($aCharger[$niveau]))->chunk(1000)
                    ->flatMap(fn ($lot) => $modele::query()->whereIn('id', $lot->all())->get());
            } catch (\Throwable $e) {
                continue;
            }

            foreach ($lignes as $d) {
                $parent = null;
                foreach (array_slice($niveaux, $rang + 1) as $dessus) {
                    $id = (int) $d->getAttribute($dessus . '_id');
                    if ($id > 0) {
                        $parent = $dessus . ':' . $id;
                        $aCharger[$dessus][$id] = true;
                        break;
                    }
                }

                $this->noeuds[$niveau . ':' . $d->id] = [
                    'nom' => trim((string) $d->name) ?: $libelle,
                    'niveau' => $niveau,
                    'libelle' => $libelle,
                    'parent' => $parent,
                    'url' => UrlDestination::pour($segment, $d),
                ];
            }
        }

        // Un parent supprimé couperait la chaîne sur un lieu inexistant.
        foreach ($this->noeuds as &$noeud) {
            if ($noeud['parent'] !== null && !isset($this->noeuds[$noeud['parent']])) {
                $noeud['parent'] = null;
            }
        }
    }

    private function lieuxPrecis(array $jetons): array
    {
        return $this->sansAncetres(array_filter($jetons, fn ($j) => isset($this->noeuds[$j])));
    }

    /**
     * Un point porte souvent toute sa chaîne (ville, région, pays). Seul le
     * bout compte : les autres s'en déduisent.
     */
    private function sansAncetres(array $jetons): array
    {
        $jetons = array_values(array_unique($jetons));
        $ancetres = [];
        foreach ($jetons as $jeton) {
            $vus = 0;
            for ($n = $this->noeuds[$jeton]['parent'] ?? null; $n && $vus < 10; $n = $this->noeuds[$n]['parent'] ?? null, $vus++) {
                $ancetres[$n] = true;
            }
        }

        return array_values(array_filter($jetons, fn ($j) => !isset($ancetres[$j])));
    }
}
