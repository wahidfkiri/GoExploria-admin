<?php

namespace Vendor\Cms\Support;

use App\Models\Activity;
use App\Models\Etablissement;
use App\Support\MediaAdmin;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * TOUS les établissements liés à une activité ou à une destination.
 *
 * Alimente la section posée en bas de ces pages, quel que soit leur gabarit,
 * et sert de source aux grilles `data-gx-etablissements` des gabarits : les
 * deux ne peuvent donc pas se contredire.
 *
 *  - activité : ceux qui la proposent (`activity_etablissement`), et ceux dont
 *    c'est l'activité principale ;
 *  - destination : ceux qui y sont situés, sous-destinations comprises, par
 *    l'onglet Destinations (`etablissement_destinations`) ou par leur fiche
 *    (`region_id`, `ville_id`…).
 *
 * La liste est gardée 10 minutes ; un établissement désactivé entre-temps
 * n'est jamais affiché.
 */
class EtablissementsLies extends TemplateEtablissements
{
    public const PAR_PAGE = 12;

    private const DUREE = 600;

    /** Au-delà, la page reste utilisable et la recherche affine. */
    private const PLAFOND = 5000;

    private const COLONNES = [
        'continent' => 'continent_id', 'country' => 'country_id', 'province' => 'province_id',
        'region' => 'region_id', 'secteur' => 'secteur_id', 'ville' => 'ville_id',
    ];

    private string $contexte = 'activite';

    private int $cible = 0;

    /** @param string $contexte `activite`, ou un niveau de destination (`city`, `region`…) */
    public static function pour(string $contexte, int $id): ?self
    {
        $contexte = self::TYPES_SITE[$contexte] ?? $contexte;
        if ($id <= 0 || ($contexte !== 'activite' && ! isset(self::CHAINE[$contexte]))) {
            return null;
        }

        $instance = new self($contexte === 'activite' ? $id : 0);
        $instance->contexte = $contexte;
        $instance->cible = $id;

        return $instance;
    }

    /** La section complète, ou une chaîne vide s'il n'y a aucun établissement. */
    public static function section(string $contexte, int $id, string $nom): string
    {
        try {
            $lies = self::pour($contexte, $id);
            $total = $lies ? count($lies->ids()) : 0;
            if ($total === 0) {
                return '';
            }

            return view('cms::web.etablissements-lies.section', [
                'nom' => $nom,
                'total' => $total,
                'page' => $lies->page(),
                'categories' => $total > self::PAR_PAGE ? $lies->categoriesPresentes() : [],
                'adresse' => route('cms.etablissements-lies', ['contexte' => $lies->contexte, 'id' => $id], false),
            ])->render();
        } catch (\Throwable $e) {
            // Une section en moins vaut mieux qu'une page en erreur.
            Log::warning('Établissements liés indisponibles : ' . $e->getMessage(), ['contexte' => $contexte . '#' . $id]);

            return '';
        }
    }

    /**
     * Pose la section juste avant le pied de page du gabarit ; à la fin du
     * contenu s'il n'en a pas. Un `<footer>` suivi d'autres sections est celui
     * d'une carte (avis, article), pas celui de la page.
     */
    public static function poserAvantPied(string $html, string $section): string
    {
        if ($section === '') {
            return $html;
        }

        $pied = strripos($html, '<footer');
        if ($pied === false || stripos($html, '</section>', $pied) !== false) {
            return $html . $section;
        }

        return substr_replace($html, $section, $pied, 0);
    }

    /** @return int[] identifiants, dans l'ordre d'affichage */
    public function ids(): array
    {
        return Cache::remember($this->cle('ids'), self::DUREE, fn () => array_values(array_unique(array_map(
            'intval',
            $this->contexte === 'activite' ? $this->idsDeLActivite() : $this->idsDeLaDestination()
        ))));
    }

    /**
     * Une page de cartes.
     *
     * @return array{lignes: Collection, total: int, reste: int}
     */
    public function page(int $page = 1, string $recherche = '', int $categorie = 0): array
    {
        $ids = $this->ids();
        $mots = array_slice(preg_split('/\s+/u', trim($recherche), -1, PREG_SPLIT_NO_EMPTY), 0, 6);

        if ($mots !== [] || $categorie > 0) {
            $requete = Etablissement::query()->whereIn('etablissements.id', $ids)->where('is_active', true);
            foreach ($mots as $mot) {
                $motif = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $mot) . '%';
                $requete->whereRaw("(name LIKE ? ESCAPE '!' OR ville LIKE ? ESCAPE '!')", [$motif, $motif]);
            }
            if ($categorie > 0) {
                $requete->whereIn('etablissements.id', $this->requeteCategories([])
                    ->where('l.category_id', $categorie)->select('l.etablissement_id'));
            }
            $ids = array_values(array_intersect($ids, $requete->pluck('etablissements.id')->map(fn ($v) => (int) $v)->all()));
        }

        $debut = (max(1, $page) - 1) * self::PAR_PAGE;

        return [
            'lignes' => $this->lignes($this->etablissements(array_slice($ids, $debut, self::PAR_PAGE)), self::PAR_PAGE, []),
            'total' => count($ids),
            'reste' => max(0, count($ids) - $debut - self::PAR_PAGE),
        ];
    }

    /** @return array<int, array{id:int, nom:string, nombre:int}> */
    public function categoriesPresentes(): array
    {
        return Cache::remember($this->cle('categories'), self::DUREE, fn () => $this->requeteCategories($this->ids())
            ->join('categories as c', 'c.id', '=', 'l.category_id')
            ->groupBy('c.id', 'c.name')
            ->orderBy('c.name')
            ->get(['c.id', 'c.name', DB::raw('COUNT(DISTINCT l.etablissement_id) as nombre')])
            ->map(fn ($c) => ['id' => (int) $c->id, 'nom' => (string) $c->name, 'nombre' => (int) $c->nombre])
            ->all());
    }

    /** Les établissements demandés, dans l'ordre des identifiants. */
    public function etablissements(array $ids): Collection
    {
        $rang = array_flip($ids);

        return Etablissement::query()
            ->whereIn('id', $ids)
            ->where('is_active', true)
            ->with(['activities' => fn ($q) => $q->select('activities.id', 'activities.name', 'activities.categorie_id')->with('categoryRelation:id,name')])
            ->get()
            ->sortBy(fn ($e) => $rang[(int) $e->id])
            ->values();
    }

    private function cle(string $quoi): string
    {
        return 'gx.etablissements-lies.v1.' . $this->contexte . '.' . $this->cible . '.' . $quoi;
    }

    private function idsDeLActivite(): array
    {
        $id = $this->cible;
        $requete = Etablissement::query()
            ->leftJoin('activity_etablissement as p', fn ($j) => $j
                ->on('p.etablissement_id', '=', 'etablissements.id')->where('p.activity_id', $id))
            ->where('etablissements.is_active', true);

        if ($this->pivotComplet()) {
            // Une liaison décochée l'emporte sur l'activité principale.
            $requete->where(fn ($q) => $q->where('p.is_active', true)
                ->orWhere(fn ($s) => $s->whereNull('p.activity_id')->where('etablissements.primary_activity_id', $id)))
                ->orderByRaw('CASE WHEN p.activity_id IS NULL THEN 1 ELSE 0 END')
                ->orderBy('p.order');
        } else {
            $requete->where(fn ($q) => $q->whereNotNull('p.activity_id')->orWhere('etablissements.primary_activity_id', $id));
        }

        return $requete->orderBy('etablissements.name')->limit(self::PLAFOND)->pluck('etablissements.id')->all();
    }

    private function idsDeLaDestination(): array
    {
        $paires = $this->pairesDescendantes($this->contexte, $this->cible);
        $avecLiaisons = Schema::hasTable('etablissement_destinations');

        return Etablissement::query()
            ->where('is_active', true)
            ->where(function ($q) use ($paires, $avecLiaisons) {
                foreach ($paires as $type => $ids) {
                    if (isset(self::COLONNES[$type])) {
                        $q->orWhereIn(self::COLONNES[$type], $ids);
                    }
                }
                if ($avecLiaisons) {
                    $q->orWhereIn('id', DB::table('etablissement_destinations')->select('etablissement_id')
                        ->where(function ($l) use ($paires) {
                            foreach ($paires as $type => $ids) {
                                $l->orWhere(fn ($s) => $s->where('destination_type', $type)->whereIn('destination_id', $ids));
                            }
                        }));
                }
            })
            ->orderBy('name')->limit(self::PLAFOND)->pluck('id')->all();
    }

    /** Couples établissement / catégorie d'après les activités proposées, sous l'alias `l`. */
    private function requeteCategories(array $ids)
    {
        $couples = function (bool $secondaires) use ($ids) {
            $q = DB::table('activity_etablissement as p')
                ->join('activities as a', 'a.id', '=', 'p.activity_id')
                ->where('a.is_active', true);
            if ($ids !== []) {
                $q->whereIn('p.etablissement_id', $ids);
            }
            if ($secondaires) {
                return $q->join('activity_category as ac', 'ac.activity_id', '=', 'a.id')->select('p.etablissement_id', 'ac.category_id');
            }

            return $q->whereNotNull('a.categorie_id')->select('p.etablissement_id', 'a.categorie_id as category_id');
        };

        $source = $couples(false);
        if (Activity::liaisonDisponible()) {
            $source->union($couples(true));
        }

        return DB::query()->fromSub($source, 'l');
    }

    /** Les médias viennent de l'administration. */
    protected function url(string $chemin): string
    {
        return (string) MediaAdmin::url($chemin);
    }
}
