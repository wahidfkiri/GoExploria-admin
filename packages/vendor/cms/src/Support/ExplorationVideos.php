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
 *  2. LA CATÉGORIE est la « catégorie carte » de l'administration
 *     (`map_categories`), celle que porte déjà chaque point. Une vidéo
 *     d'établissement sans catégorie prend celle des points de cet
 *     établissement. À défaut : « Autres vidéos ».
 *
 *  3. LE LIEU est une chaîne complète, du continent au quartier. Une vidéo de
 *     Baie-Saint-Paul se trouve donc aussi en choisissant Charlevoix, le
 *     Québec ou le Canada. Un niveau peut manquer (ville sans secteur).
 *
 * L'administration relie en plus une destination à des catégories (table
 * `destination_map_category`) : les vidéos propres à cette destination y sont
 * alors rangées aussi, et la destination y est proposée même sans vidéo.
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

    /** Variantes d'écriture rencontrées en base → clé retenue. */
    private const SYNONYMES = [
        'centre info tourisque' => 'centre info touristique',
        'immoblier' => 'immobilier',
        'history' => 'historique', 'historic' => 'historique',
        'entertainment' => 'divertissement',
        'museum' => 'musee', 'beach' => 'plage', 'natural' => 'naturel',
        'cultural' => 'culturel', 'religious' => 'religieux',
    ];

    /** Valeurs techniques : elles ne disent rien au visiteur. */
    private const SANS_CATEGORIE = ['', 'video map', 'video', 'point', 'autre'];

    /** @var array<string, array> clé normalisée → fiche de catégorie */
    private array $categories = [];

    /** @var array<int, string> map_categories.id → clé normalisée */
    private array $categorieParId = [];

    /** @var array<string, string[]>|null lu une fois (voir liensDestinations) */
    private ?array $liens = null;

    /** @var array<string, array> `ville:12` → nœud de l'arbre */
    private array $noeuds = [];

    public function __construct()
    {
        $this->chargerCategories();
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
     * Réunit les vidéos identiques et leur donne `categories` et `lieux`.
     *
     * Champs lus sur chaque vidéo, retirés ensuite : `_jetons` (destinations),
     * `_categorie_id` et `_categorie` (celles du point).
     */
    public function ranger(Collection $videos): Collection
    {
        $etablissements = $this->etablissements($videos);
        $parEtablissement = $this->categoriesParEtablissement(array_keys($etablissements));

        // 1. Les jetons de chaque vidéo, puis l'arbre qui les contient tous.
        $lignes = $videos->map(function ($video) use ($etablissements, $parEtablissement) {
            $jetons = $video['_jetons'] ?? [];
            $categorie = $this->cleCategorie($video['_categorie_id'] ?? null, $video['_categorie'] ?? null);

            $etab = $etablissements[(int) ($video['establishment_id'] ?? 0)] ?? null;
            if ($etab) {
                $jetons = array_merge($jetons, $this->jetonsEtablissement($etab));
                $categorie ??= $parEtablissement[(int) $etab->id] ?? null;
            }

            unset($video['_jetons'], $video['_categorie_id'], $video['_categorie']);

            return ['video' => $video, 'jetons' => array_values(array_unique($jetons)), 'categorie' => $categorie];
        });

        $liens = $this->liensDestinations();
        $this->chargerNoeuds($lignes->flatMap(fn ($l) => $l['jetons'])->merge(array_keys($liens))->unique()->all());

        // 2. Une seule entrée par vidéo.
        $uniques = [];
        foreach ($lignes as $ligne) {
            $video = $ligne['video'];
            $cle = self::cleVideo($video);
            $lieux = $this->lieuxPrecis($ligne['jetons']);
            $categories = array_filter([$ligne['categorie']]);

            /* La liaison posée dans l'administration vaut pour les vidéos
               PROPRES à la destination, pas pour celles des commerces qui s'y
               trouvent, ni pour la vidéo générique. */
            if (($video['owner_kind'] ?? '') === 'destination' && empty($video['generique'])) {
                foreach ($lieux as $lieu) {
                    $categories = array_merge($categories, $liens[$lieu] ?? []);
                }
            }

            if (!isset($uniques[$cle])) {
                $video['lieux'] = $lieux;
                $video['categories'] = $categories;
                $video['autres_ids'] = [];
                $uniques[$cle] = $video;
                continue;
            }

            $uniques[$cle]['lieux'] = $this->sansAncetres(array_merge($uniques[$cle]['lieux'], $lieux));
            $uniques[$cle]['categories'] = array_merge($uniques[$cle]['categories'], $categories);
            $uniques[$cle]['autres_ids'][] = (string) $video['id'];
        }

        return collect(array_values($uniques))->map(function ($video) {
            $cles = array_values(array_unique($video['categories']));
            $video['categories'] = $cles === []
                ? [self::AUTRES]
                : array_values(array_unique(array_map(fn ($c) => $this->categories[$c]['slug'], $cles)));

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
        foreach ($this->liensDestinations() as $jeton => $categories) {
            if (isset($this->noeuds[$jeton])) {
                $destinations[] = [
                    'noeud' => $jeton,
                    'categories' => array_values(array_unique(array_map(fn ($c) => $this->categories[$c]['slug'], $categories))),
                ];
            }
        }

        $employees = $videos->flatMap(fn ($v) => $v['categories'])
            ->merge(collect($destinations)->flatMap(fn ($d) => $d['categories']))
            ->unique()->flip();

        $categories = collect($this->categories)
            ->filter(fn ($c) => $employees->has($c['slug']))
            ->sortBy([['ordre', 'asc'], ['nom', 'asc']])
            ->map(fn ($c) => ['slug' => $c['slug'], 'nom' => $c['nom'], 'icone' => $c['icone'], 'couleur' => $c['couleur'], 'image' => $c['image']])
            ->values();

        if ($employees->has(self::AUTRES)) {
            $categories->push(['slug' => self::AUTRES, 'nom' => 'Autres vidéos', 'icone' => 'fa-solid fa-clapperboard', 'couleur' => '#8A8880', 'image' => null]);
        }

        // L'arbre utile seulement : les lieux employés et leurs ancêtres.
        $utiles = [];
        foreach ($videos->flatMap(fn ($v) => $v['lieux'])->merge(array_column($destinations, 'noeud')) as $jeton) {
            for ($n = $jeton; $n && isset($this->noeuds[$n]) && !isset($utiles[$n]); $n = $this->noeuds[$n]['parent']) {
                $utiles[$n] = $this->noeuds[$n];
            }
        }

        return ['categories' => $categories->all(), 'noeuds' => $utiles, 'destinations' => $destinations];
    }

    // ------------------------------------------------------------------
    // Catégories
    // ------------------------------------------------------------------

    private function chargerCategories(): void
    {
        try {
            if (!Schema::hasTable('map_categories')) {
                return;
            }

            foreach (DB::table('map_categories')->orderBy('sort_order')->orderBy('id')->get() as $c) {
                $cle = $this->normaliser($c->name);
                if ($cle === '') {
                    continue;
                }

                // Catégorie coupée dans l'administration : ses vidéos restent
                // visibles, mais sous « Autres vidéos ».
                if (!$c->is_active) {
                    $this->categorieParId[(int) $c->id] = '';
                    continue;
                }

                $this->categorieParId[(int) $c->id] = $cle;
                $this->categories[$cle] ??= [
                    'slug' => Str::slug($c->slug ?: $c->name),
                    'nom' => trim((string) $c->name),
                    'icone' => $c->icon_class ?: 'fa-solid fa-tag',
                    'couleur' => preg_match('/^#[0-9a-f]{3,8}$/i', (string) $c->color) ? $c->color : '#E8A020',
                    'image' => $this->imageCategorie($c->image ?? null),
                    'ordre' => (int) $c->sort_order,
                ];
            }
        } catch (\Throwable $e) {
            Log::warning('Go My Tube : catégories illisibles', ['message' => $e->getMessage()]);
        }
    }

    private function imageCategorie(?string $image): ?string
    {
        $image = trim((string) $image);
        if ($image === '') {
            return null;
        }

        return class_exists(\App\Support\MediaAdmin::class) ? \App\Support\MediaAdmin::url($image) : $image;
    }

    /** Clé de catégorie d'un point, ou null s'il n'en a pas d'utile. */
    private function cleCategorie($id, ?string $slug): ?string
    {
        if ($id && isset($this->categorieParId[(int) $id])) {
            return $this->categorieParId[(int) $id] ?: null;
        }

        $cle = $this->normaliser((string) $slug);
        if (in_array($cle, self::SANS_CATEGORIE, true)) {
            return null;
        }

        // Une catégorie écrite sur le point mais absente du catalogue.
        $this->categories[$cle] ??= [
            'slug' => Str::slug((string) $slug),
            'nom' => Str::ucfirst(str_replace(['-', '_'], ' ', trim((string) $slug))),
            'icone' => 'fa-solid fa-tag', 'couleur' => '#E8A020', 'image' => null, 'ordre' => 900,
        ];

        return $cle;
    }

    /** « Restaurants », « restaurant » et « RESTAURANT » : une seule catégorie. */
    private function normaliser(string $nom): string
    {
        $mots = preg_split('/[^a-z0-9]+/', Str::lower(Str::ascii($nom)), -1, PREG_SPLIT_NO_EMPTY);
        $cle = implode(' ', array_map(fn ($m) => strlen($m) > 3 ? rtrim($m, 's') : $m, $mots));

        return self::SYNONYMES[$cle] ?? $cle;
    }

    /** @return array<string, string[]> `ville:12` → clés de catégories */
    private function liensDestinations(): array
    {
        if ($this->liens !== null) {
            return $this->liens;
        }

        $liens = [];
        try {
            if (Schema::hasTable('destination_map_category')) {
                foreach (DB::table('destination_map_category')->get() as $l) {
                    $cle = $this->categorieParId[(int) $l->map_category_id] ?? '';
                    if ($cle !== '' && isset(self::NIVEAUX[$l->niveau])) {
                        $liens[$l->niveau . ':' . (int) $l->destination_id][] = $cle;
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Go My Tube : liaisons destination / catégorie illisibles', ['message' => $e->getMessage()]);
        }

        return $this->liens = $liens;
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

    /** Catégorie la plus fréquente parmi les points de chaque établissement. */
    private function categoriesParEtablissement(array $ids): array
    {
        if ($ids === [] || !Schema::hasTable('map_points')) {
            return [];
        }

        $comptes = [];
        foreach (MapPoint::query()->active()->whereIn('etablissement_id', $ids)->get(['id', 'etablissement_id', 'category', 'map_category_id']) as $p) {
            $cle = $this->cleCategorie($p->map_category_id, $p->category);
            if ($cle !== null) {
                $comptes[(int) $p->etablissement_id][$cle] = ($comptes[(int) $p->etablissement_id][$cle] ?? 0) + 1;
            }
        }

        return array_map(function ($c) {
            arsort($c);

            return array_key_first($c);
        }, $comptes);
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
