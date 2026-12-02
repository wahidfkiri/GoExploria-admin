<?php

namespace Vendor\TravelDestination\Support;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Adresse publique d'une destination — SOURCE UNIQUE.
 *
 *   /travel-destination/{type}/{id}/{slug}      ex. /travel-destination/region/12/quebec
 *
 * L'identifiant rend l'adresse stable et sans ambiguïté (deux destinations
 * peuvent porter le même nom) ; le slug n'est là que pour la lisibilité et le
 * référencement. Une adresse au mauvais slug, ou au format historique
 * /travel-destination/{type}/{slug}, est redirigée en 301 vers celle-ci
 * (TravelDestinationController::showParId / ancienneAdresse).
 *
 * Même règle côté administration : Vendor\Destination\Support\DestinationNiveaux::urlPublique.
 */
class UrlDestination
{
    /** Segment d'URL par type (alias acceptés en entrée). */
    public const SEGMENTS = [
        'continent' => 'continent', 'continents' => 'continent',
        'country' => 'country', 'countries' => 'country', 'pays' => 'country',
        'province' => 'province', 'provinces' => 'province',
        'region' => 'region', 'regions' => 'region',
        'city' => 'city', 'cities' => 'city', 'ville' => 'city', 'villes' => 'city',
        'secteur' => 'secteur', 'secteurs' => 'secteur',
        'arrondissement' => 'arrondissement', 'arrondissements' => 'arrondissement',
        'quartier' => 'quartier', 'quartiers' => 'quartier',
    ];

    /** Type déduit de la classe du modèle. */
    private const PAR_CLASSE = [
        'Continent' => 'continent', 'Country' => 'country', 'Province' => 'province', 'Region' => 'region',
        'Ville' => 'city', 'Secteur' => 'secteur', 'Arrondissement' => 'arrondissement', 'Quartier' => 'quartier',
    ];

    public static function segment(?string $type): ?string
    {
        return self::SEGMENTS[strtolower(trim((string) $type))] ?? null;
    }

    public static function typeDe(object $destination): ?string
    {
        return self::PAR_CLASSE[class_basename($destination)] ?? null;
    }

    /** Partie lisible de l'adresse : le slug enregistré, sinon le nom. */
    public static function slug(object $destination): string
    {
        $slug = Str::slug((string) ($destination->slug ?? ''));
        if ($slug === '') {
            $slug = Str::slug((string) ($destination->name ?? ''));
        }

        return $slug !== '' ? $slug : 'destination';
    }

    /**
     * @param  string|null  $type         continent, country, province, region, city (ou ville), secteur, arrondissement, quartier ;
     *                                     null = déduit de la classe du modèle
     * @param  object|null  $destination  modèle ou objet portant id + slug/name
     * @param  bool         $absolu       true = adresse complète (plan du site, partage) ;
     *                                     défaut false = chemin relatif. En absolu, route()
     *                                     reprend l'adresse du serveur (prod.goexploriabusiness.com
     *                                     en production) : les liens sortiraient du domaine public.
     */
    public static function pour(?string $type, $destination, bool $absolu = false): ?string
    {
        if (! is_object($destination) || empty($destination->id)) {
            return null;
        }

        $segment = self::segment($type ?? self::typeDe($destination)) ?? self::segment(self::typeDe($destination));
        if ($segment === null) {
            return null;
        }

        $parametres = ['type' => $segment, 'id' => (int) $destination->id, 'slug' => self::slug($destination)];

        if (Route::has('travel-destination.show')) {
            return route('travel-destination.show', $parametres, $absolu);
        }

        $chemin = '/travel-destination/' . $segment . '/' . $parametres['id'] . '/' . $parametres['slug'];

        return $absolu ? url($chemin) : $chemin;
    }
}
