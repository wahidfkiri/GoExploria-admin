<?php

namespace Vendor\Cms\Support;

use App\Models\Activity;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Grille « Activités » d'un template CMS, remplie avec les activités que
 * l'établissement propose réellement.
 *
 * Même mécanique que [[TemplateProducts]] et [[TemplateCategories]] : le
 * template porte une grille marquée `data-gx-activities` et une carte modèle
 * `data-gx-activity`, dont les éléments sont annotés `data-gx-field`. Sans
 * activité rattachée, la grille garde sa démonstration — [[TemplateGrid]] s'en
 * charge — plutôt que d'afficher une section vide sur un site en ligne.
 *
 * Le lien d'une carte pointe vers la fiche publique de l'activité
 * (`/activity/{slug}`), qui existe déjà côté front : on ne crée pas une
 * seconde page détail par établissement.
 *
 * ─────────────────────────────────────────────────────────────────────────
 * QUATRE CONTEXTES
 * ─────────────────────────────────────────────────────────────────────────
 * 1. ÉTABLISSEMENT (hydrate(), du socle) : les activités que l'établissement
 *    propose, via le pivot `activity_etablissement`.
 * 2. CATÉGORIE (hydrateCategorie()) : les activités CLASSÉES dans la
 *    catégorie, via `activities.categorie_id`. C'est le cœur de la page d'une
 *    catégorie — voir le gabarit page-categorie.html, section
 *    « Les activités de cette catégorie ».
 * 3. ACTIVITÉ VOISINE (hydrateVoisines()) : les autres activités de sa
 *    catégorie, pour la rubrique « Quoi faire aussi ».
 * 4. DESTINATION (hydrateDestination()) : les activités rattachées à la
 *    destination affichée ET à toute sa descendance — la section « Activités
 *    à découvrir » de sa page. Jumelle de
 *    TemplateEtablissements::hydrateDestination(), qui descend la même
 *    chaîne.
 */
class TemplateActivities extends TemplateGrid
{
    /**
     * Contexte CATÉGORIE : identifiant de la catégorie dont on liste les
     * activités. Renseigné par hydrateCategorie() ; null en contexte
     * établissement.
     */
    protected ?int $categorieId = null;

    /**
     * Contexte ACTIVITÉ VOISINE : identifiant de l'activité AFFICHÉE.
     *
     * Renseigné par hydrateVoisines(). La grille liste alors les autres
     * activités de sa catégorie — celle-ci exclue, elle occupe déjà la page.
     */
    protected ?int $activiteCouranteId = null;

    /**
     * Contexte DESTINATION : ['type' => 'ville', 'id' => 12].
     *
     * Renseigné par hydrateDestination(). Quand il l'est, la grille liste les
     * activités rattachées à cette destination et à sa descendance.
     */
    protected ?array $destination = null;

    /**
     * Le pivot de chaque niveau : une activité n'appartient pas à une
     * destination, elle y est pratiquée.
     *
     * ⚠ Les noms ne suivent pas tous la même règle : la ville utilise
     * `activity_city` / `ville_id`. Côté administration, la table de
     * correspondance fait foi — Vendor\Destination\Support\ActivitesDestination.
     *
     * ⚠ Les pivots des trois derniers niveaux (secteur, arrondissement,
     * quartier) n'existent que depuis la migration du 2026-09-30 : un niveau
     * sans pivot est sauté, la grille montre les autres.
     */
    protected const PIVOTS = [
        'continent'      => ['activity_continent',      'continent_id'],
        'country'        => ['activity_country',        'country_id'],
        'province'       => ['activity_province',       'province_id'],
        'region'         => ['activity_region',         'region_id'],
        'secteur'        => ['activity_secteur',        'secteur_id'],
        'ville'          => ['activity_city',           'ville_id'],
        'arrondissement' => ['activity_arrondissement', 'arrondissement_id'],
        'quartier'       => ['activity_quartier',       'quartier_id'],
    ];

    /** Activités retenues avant tri : au-delà, la page paierait pour rien. */
    protected const PLAFOND_ACTIVITES = 500;

    /**
     * Hydrate la section « Activités à découvrir » d'une page de DESTINATION.
     *
     * ⚠ Elle montrait les six activités de la maquette, les mêmes sur toutes
     * les destinations — « Randonnée au Massif » sur une page de la Gaspésie.
     *
     * La descendance est comprise, comme pour les établissements : la page
     * d'une province montre aussi ce qu'on pratique dans ses régions et ses
     * villes. Sans cela, une province à laquelle personne n'a rattaché
     * d'activité directement aurait une section vide, alors que son
     * territoire en compte des centaines.
     *
     * @param string $type Niveau ('ville', 'city', 'region'…)
     */
    public static function hydrateDestination(string $html, string $type, ?int $destinationId): string
    {
        $instance = new static(0);
        $type = self::TYPES_SITE[$type] ?? $type;

        // Sortie immédiate : la plupart des pages n'ont pas la grille.
        if ($destinationId === null
            || ! isset(self::CHAINE[$type])
            || strpos($html, $instance->marqueur()) === false) {
            return $html;
        }

        try {
            $instance = new static(0);
            $instance->destination = ['type' => $type, 'id' => (int) $destinationId];

            return $instance->parcourir($html);
        } catch (\Throwable $e) {
            // Une page affichée avec ses données de démonstration vaut mieux
            // qu'une page cassée.
            Log::warning(static::class . ' : hydratation abandonnée — ' . $e->getMessage(), [
                'destination' => $type . '#' . $destinationId,
            ]);

            return $html;
        }
    }

    /**
     * Hydrate la page d'une CATÉGORIE d'activités.
     *
     * `hydrate()` du socle prend un établissement : ce point d'entrée le
     * remplace pour ne pas laisser croire qu'on peut appeler l'un pour
     * l'autre — même procédé que [[TemplateEtablissements]].
     */
    public static function hydrateCategorie(string $html, ?int $categorieId): string
    {
        $instance = new static(0);

        // Sortie immédiate : la plupart des pages n'ont pas la grille,
        // inutile de payer un scan pour elles.
        if ($categorieId === null || strpos($html, $instance->marqueur()) === false) {
            return $html;
        }

        try {
            $instance = new static(0);
            $instance->categorieId = (int) $categorieId;

            return $instance->parcourir($html);
        } catch (\Throwable $e) {
            // Une page affichée avec ses données de démonstration vaut mieux
            // qu'une page cassée.
            Log::warning(static::class . ' : hydratation abandonnée — ' . $e->getMessage(), [
                'categorie_id' => $categorieId,
            ]);

            return $html;
        }
    }

    /**
     * Hydrate la rubrique « Quoi faire aussi » de la page d'une ACTIVITÉ.
     *
     * Sur une page d'activité, « quoi faire » ne peut pas désigner l'activité
     * elle-même : elle occupe déjà toute la page. La grille sert donc le
     * rebond vers les AUTRES activités de sa catégorie.
     */
    public static function hydrateVoisines(string $html, ?int $activiteId): string
    {
        $instance = new static(0);

        if ($activiteId === null || strpos($html, $instance->marqueur()) === false) {
            return $html;
        }

        try {
            $instance = new static(0);
            $instance->activiteCouranteId = (int) $activiteId;

            return $instance->parcourir($html);
        } catch (\Throwable $e) {
            Log::warning(static::class . ' : hydratation abandonnée — ' . $e->getMessage(), [
                'activity_id' => $activiteId,
            ]);

            return $html;
        }
    }

    protected function marqueur(): string
    {
        return 'data-gx-activities';
    }

    protected function marqueurCarte(): string
    {
        return 'data-gx-activity';
    }

    /**
     * Activités actives rattachées à cet établissement.
     *
     * Le rattachement passe par le pivot `activity_etablissement`, alimenté
     * depuis l'espace entreprise : une activité n'appartient pas à un
     * établissement, elle y est proposée.
     *
     * @return \Illuminate\Support\Collection<int, Activity>
     */
    protected function elements(int $limite, array $options)
    {
        $query = Activity::query()
            ->where('activities.is_active', true)
            ->with('categoryRelation:id,name');

        if ($this->destination !== null) {
            return $this->elementsDeLaDestination($query, $limite, $options);
        }

        if ($this->activiteCouranteId !== null) {
            // Les voisines : même catégorie, l'activité affichée exclue. La
            // catégorie est lue depuis l'activité plutôt que passée en
            // paramètre — un seul identifiant à faire circuler.
            $categorie = Activity::query()
                ->whereKey($this->activiteCouranteId)
                ->value('categorie_id');

            if (! $categorie) {
                return collect();
            }

            return $query
                ->deLaCategorie($categorie)
                ->whereKeyNot($this->activiteCouranteId)
                ->orderBy('activities.name')
                ->limit($limite)
                ->get();
        }

        if ($this->categorieId !== null) {
            /* Contexte CATÉGORIE. ⚠ Une activité peut appartenir à PLUSIEURS
               catégories : `activities.categorie_id` porte la principale, la
               table `activity_category` la liste entière, et le scope regarde
               les deux. Le filtre `data-gx-activities-category` n'a rien à
               restreindre ici, la grille l'est déjà. */
            $query->deLaCategorie($this->categorieId);

            return $query->orderBy('activities.name')->limit($limite)->get();
        }

        $query->whereHas('etablissements', fn ($q) => $q->where('etablissements.id', $this->etablissementId));

        // Section restreinte à une catégorie : `data-gx-activities-category`
        // porte son nom, ce qui permet plusieurs grilles thématiques sur la
        // même page sans code supplémentaire.
        $categorie = trim((string) ($options['category'] ?? ''));

        if ($categorie !== '') {
            $query->whereHas('categoryRelation', fn ($q) => $q->where('name', $categorie));
        }

        return $query->orderBy('activities.name')->limit($limite)->get();
    }

    /**
     * Activités rattachées à la destination affichée et à sa descendance.
     *
     * Une requête par niveau pour les liens — les pivots n'ont pas la même
     * colonne —, puis UNE SEULE pour les activités : la page d'un pays ne
     * doit pas coûter une requête par ville.
     *
     * @param \Illuminate\Database\Eloquent\Builder $query
     * @return \Illuminate\Support\Collection<int, Activity>
     */
    protected function elementsDeLaDestination($query, int $limite, array $options)
    {
        $paires = $this->pairesDescendantes($this->destination['type'], $this->destination['id']);
        $ids = [];

        foreach ($paires as $niveau => $valeurs) {
            [$pivot, $colonne] = self::PIVOTS[$niveau] ?? [null, null];

            if ($pivot === null || $valeurs === []) {
                continue;
            }

            try {
                if (! \Illuminate\Support\Facades\Schema::hasTable($pivot)) {
                    continue;
                }

                $ids = array_merge($ids, \Illuminate\Support\Facades\DB::table($pivot)
                    ->whereIn($colonne, $valeurs)
                    ->limit(self::PLAFOND_ACTIVITES)
                    ->pluck('activity_id')
                    ->all());
            } catch (\Throwable $e) {
                Log::warning(static::class . ' : pivot ignoré (' . $pivot . ') — ' . $e->getMessage());
            }
        }

        $ids = array_slice(array_values(array_unique(array_map('intval', $ids))), 0, self::PLAFOND_ACTIVITES);

        if ($ids === []) {
            return collect();
        }

        $query->whereIn('activities.id', $ids);

        /* Comme ailleurs, `data-gx-activities-category` restreint une grille
           à une catégorie : une page de destination peut ainsi en porter
           plusieurs — « Plein air », « Culture »… */
        $categorie = trim((string) ($options['category'] ?? ''));

        if ($categorie !== '') {
            $query->whereHas('categoryRelation', fn ($q) => $q->where('name', $categorie));
        }

        return $query->orderBy('activities.name')->limit($limite)->get();
    }

    protected function remplirCarte(
        \DOMDocument $doc,
        \DOMXPath $xpath,
        \DOMElement $carte,
        $activite,
        array $options
    ): void {
        $carte->setAttribute('data-gx-activity-id', (string) $activite->id);

        $categorie = $activite->categoryRelation->name ?? null;
        $lien = $this->lien($activite);

        foreach ($this->champs($xpath, $carte) as $noeud) {
            switch ($noeud->getAttribute('data-gx-field')) {
                case 'image':
                    $this->poserImage($noeud, $this->image($activite), (string) $activite->name);
                    break;

                case 'name':
                    $this->poserTexte($doc, $noeud, (string) $activite->name);
                    break;

                case 'desc':
                    $this->poserTexte($doc, $noeud, $this->description($activite));
                    break;

                case 'category':
                    // Une activité sans catégorie ne doit pas laisser la
                    // pastille de démonstration : on la retire.
                    $categorie === null
                        ? $this->retirer($noeud)
                        : $this->poserTexte($doc, $noeud, $categorie);
                    break;

                case 'link':
                    if ($lien === null) {
                        $this->retirer($noeud);
                        break;
                    }

                    $noeud->setAttribute('href', $lien);
                    break;
            }
        }

        // La carte entière peut être cliquable.
        if ($lien !== null && $carte->tagName === 'a') {
            $carte->setAttribute('href', $lien);
        }
    }

    /**
     * Adresse publique de l'activité, si son slug le permet.
     */
    private function lien(Activity $activite): ?string
    {
        $slug = trim((string) $activite->slug);

        if ($slug === '') {
            return null;
        }

        try {
            return route('landing.activity.show', $slug);
        } catch (\Throwable $e) {
            // Route absente d'une installation partielle : mieux vaut une carte
            // sans lien qu'une page en erreur.
            return null;
        }
    }

    /**
     * Visuel de l'activité, ou null pour laisser celui de la démonstration.
     */
    private function image(Activity $activite): ?string
    {
        $chemin = trim((string) $activite->image);

        if ($chemin === '') {
            return null;
        }

        return Str::startsWith($chemin, ['http://', 'https://', '//'])
            ? $chemin
            : asset('storage/' . ltrim($chemin, '/'));
    }

    /**
     * Description courte, débarrassée de son balisage.
     */
    private function description(Activity $activite): string
    {
        $texte = trim(strip_tags((string) $activite->description));

        return $texte === ''
            ? 'Découvrez cette activité.'
            : Str::limit($texte, 130);
    }
}
