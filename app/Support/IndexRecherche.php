<?php

namespace App\Support;

use App\Models\Activity;
use App\Models\Arrondissement;
use App\Models\Category;
use App\Models\Continent;
use App\Models\Country;
use App\Models\Etablissement;
use App\Models\Province;
use App\Models\Quartier;
use App\Models\Region;
use App\Models\Secteur;
use App\Models\Ville;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Vendor\Cms\Models\Setting;

/**
 * Les noms cherchables du site, déjà normalisés.
 *
 * La base ne sait ignorer ni les tirets ni les apostrophes, et chercher
 * chaque mot séparément sur 50 000 noms y coûterait un parcours complet par
 * mot. L'index tient en quelques Mo dans un fichier de cache.
 *
 * ⚠ Il ne sert qu'à trouver des IDENTIFIANTS : les fiches sont relues en base
 * à chaque recherche, donc une fiche désactivée disparaît tout de suite. Une
 * fiche nouvelle apparaît au rafraîchissement suivant (10 minutes), fait
 * après l'envoi de la réponse pour ne ralentir personne.
 */
class IndexRecherche
{
    private const CLE = 'gx.recherche.index.v1';

    private const FRAIS = 600;

    private const PERIME = 172800;

    /** groupe → [modèle, parents qui situent la fiche] */
    public const GEOGRAPHIE = [
        'continents'      => [Continent::class, []],
        'countries'       => [Country::class, ['continents' => 'continent_id']],
        'provinces'       => [Province::class, ['countries' => 'country_id']],
        'regions'         => [Region::class, ['provinces' => 'province_id']],
        'secteurs'        => [Secteur::class, ['regions' => 'region_id', 'provinces' => 'province_id']],
        'villes'          => [Ville::class, ['secteurs' => 'secteur_id', 'regions' => 'region_id', 'provinces' => 'province_id', 'countries' => 'country_id']],
        'arrondissements' => [Arrondissement::class, ['villes' => 'ville_id', 'regions' => 'region_id', 'provinces' => 'province_id']],
        'quartiers'       => [Quartier::class, ['villes' => 'ville_id', 'regions' => 'region_id', 'provinces' => 'province_id']],
    ];

    /** @var array<string, string>|null */
    private static ?array $index = null;

    /** @return array<string, string> groupe → une ligne « id⇥noms⇥autour » par fiche */
    public static function lire(): array
    {
        if (self::$index !== null) {
            return self::$index;
        }

        try {
            return self::$index = Cache::store('file')->flexible(self::CLE, [self::FRAIS, self::PERIME], fn () => self::construire());
        } catch (\Throwable $e) {
            // Dossier de cache illisible : plus lent, mais la recherche répond.
            Log::warning('Recherche : cache indisponible', ['message' => $e->getMessage()]);

            return self::$index = self::construire();
        }
    }

    public static function vider(): void
    {
        self::$index = null;
        Cache::store('file')->forget(self::CLE);
    }

    /**
     * Les fiches d'un groupe qui répondent le mieux.
     *
     * @return array<int, float> identifiant → note, la meilleure en tête
     */
    public static function chercher(string $groupe, RechercheIntelligente $recherche, bool $souple = false, int $limite = 10): array
    {
        $notes = [];
        $nomRequis = isset(self::GEOGRAPHIE[$groupe]);

        foreach (explode("\n", self::lire()[$groupe] ?? '') as $ligne) {
            if ($ligne === '') {
                continue;
            }
            [$id, $noms, $autour] = explode("\t", $ligne);
            $note = $recherche->noter($noms, $autour, $nomRequis, $souple);
            if ($note > 0) {
                $notes[(int) $id] = $note;
            }
        }

        arsort($notes);

        return array_slice($notes, 0, $limite, true);
    }

    /** @return array<string, int> mot → nombre d'emplois, pour les corrections */
    public static function vocabulaire(): array
    {
        $texte = preg_replace('/^\d+\t|[\t|]/m', ' ', implode("\n", self::lire()));

        return array_count_values(preg_split('/\s+/', $texte, -1, PREG_SPLIT_NO_EMPTY));
    }

    private static function construire(): array
    {
        $index = [];
        $noms = [];

        foreach (self::GEOGRAPHIE as $groupe => [$modele, $parents]) {
            $noms[$groupe] = [];
            $index[$groupe] = self::groupe($groupe, function () use ($modele, $parents, $groupe, &$noms) {
                foreach ($modele::active()->toBase()->get(array_merge(['id', 'name'], array_values($parents))) as $f) {
                    $nom = RechercheIntelligente::normaliser($f->name);
                    $noms[$groupe][$f->id] = $nom;
                    $autour = [];
                    foreach ($parents as $parent => $colonne) {
                        $autour[] = $noms[$parent][$f->{$colonne} ?? 0] ?? '';
                    }
                    yield [$f->id, [$nom], $autour];
                }
            });
        }

        $index['categories'] = self::groupe('categories', function () {
            foreach (Category::query()->where('is_active', true)->with('type:id,name')->get(['id', 'name', 'slug', 'categorie_type_id']) as $c) {
                yield [$c->id, [$c->name], [$c->slug, $c->type->name ?? '']];
            }
        });

        $activites = [];
        $index['activities'] = self::groupe('activities', function () use (&$activites) {
            foreach (Activity::active()->toBase()->get(['id', 'name']) as $a) {
                $activites[$a->id] = RechercheIntelligente::normaliser($a->name);
                yield [$a->id, [$activites[$a->id]], []];
            }
        });

        $index['etablissements'] = self::groupe('etablissements', function () use ($noms, $activites) {
            $sites = [];
            try {
                foreach (Setting::query()->where('group', 'general')->whereIn('key', ['name', 'site_name'])->get(['etablissement_id', 'value']) as $s) {
                    $sites[(int) $s->etablissement_id][] = is_string($s->value) ? $s->value : '';
                }
            } catch (\Throwable $e) {
                Log::warning('Recherche : noms de sites illisibles', ['message' => $e->getMessage()]);
            }

            $lignes = Etablissement::query()->where('is_active', true)->toBase()->select([
                'id', 'name', 'lname', 'ville', 'other_activity_label', 'primary_activity_id',
                'ville_id', 'secteur_id', 'region_id', 'province_id', 'country_id',
            ])->orderBy('id')->get();

            foreach ($lignes as $e) {
                yield [
                    $e->id,
                    array_merge([trim($e->name . ' ' . $e->lname)], $sites[$e->id] ?? []),
                    [
                        $e->other_activity_label, $activites[$e->primary_activity_id ?? 0] ?? '', $e->ville,
                        $noms['villes'][$e->ville_id ?? 0] ?? '', $noms['secteurs'][$e->secteur_id ?? 0] ?? '',
                        $noms['regions'][$e->region_id ?? 0] ?? '', $noms['provinces'][$e->province_id ?? 0] ?? '',
                        $noms['countries'][$e->country_id ?? 0] ?? '',
                    ],
                ];
            }
        });

        return $index;
    }

    /** Une table absente ou une colonne manquante ne prive que de son groupe. */
    private static function groupe(string $nom, callable $fiches): string
    {
        $lignes = [];
        try {
            foreach ($fiches() as [$id, $noms, $autour]) {
                $noms = array_unique(array_filter(array_map([RechercheIntelligente::class, 'normaliser'], $noms)));
                if ($noms === []) {
                    continue;
                }
                $autour = array_unique(array_filter(array_map([RechercheIntelligente::class, 'normaliser'], $autour)));
                $lignes[] = $id . "\t| " . implode(' | ', $noms) . " |\t" . ($autour === [] ? '' : ' ' . implode(' ', $autour) . ' ');
            }
        } catch (\Throwable $e) {
            Log::warning('Recherche : groupe « ' . $nom . ' » indisponible', ['message' => $e->getMessage()]);
        }

        return implode("\n", $lignes);
    }
}
