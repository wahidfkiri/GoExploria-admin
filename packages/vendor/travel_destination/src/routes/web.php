<?php

use Illuminate\Support\Facades\Route;
use Vendor\TravelDestination\Controllers\TravelDestinationController;

/* INDEX DES DESTINATIONS.

   L'adresse `/destination` était déjà écrite dans le fil d'Ariane et le pied
   de page de chaque destination, mais aucune route ne la servait : elle
   rendait 404. `/destinations` accepte le pluriel, par tolérance. */
Route::get('/destination', [TravelDestinationController::class, 'index'])
    ->name('travel-destination.index');
Route::get('/destinations', fn () => redirect()->route('travel-destination.index', request()->query(), 301));

Route::prefix('travel-destination')->group(function () {
    // Contenu du méga-menu « Activités » de l'en-tête (chargé à l'ouverture).
    // « menu » n'est pas un {type} autorisé : aucun conflit avec les routes
    // de destination ci-dessous.
    Route::get('/menu/activites', [TravelDestinationController::class, 'activitiesMenu'])
        ->name('travel-destination.activities-menu');

    // Contenu du méga-menu « Destinations » de la barre latérale.
    Route::get('/menu/destinations', [TravelDestinationController::class, 'destinationsMenu'])
        ->name('travel-destination.destinations-menu');

    // `all` : la carte de l'index `/destination`, qui montre TOUS les points.
    Route::get('/{type}/{slug}/map-points', [TravelDestinationController::class, 'mapPoints'])
        ->name('travel-destination.map-points')
        ->whereIn('type', ['all', 'continent', 'continents', 'country', 'countries', 'province', 'provinces', 'region', 'regions', 'city', 'cities', 'secteur', 'secteurs', 'arrondissement', 'arrondissements', 'quartier', 'quartiers']);

    // Enfants directs d'une destination : alimente la cascade de filtres posée
    // au-dessus de la carte, un niveau à la fois.
    // ⚠ Doit rester AVANT la route générique /{type}/{slug}/{slug2?}, sinon
    //   « children » serait lu comme un second segment de slug.
    Route::get('/{type}/{slug}/children', [TravelDestinationController::class, 'children'])
        ->name('travel-destination.children')
        ->whereIn('type', ['continent', 'continents', 'country', 'countries', 'province', 'provinces', 'region', 'regions', 'city', 'cities', 'secteur', 'secteurs', 'arrondissement', 'arrondissements', 'quartier', 'quartiers']);

    // Adresse canonique : /travel-destination/{type}/{id}/{slug}
    // (UrlDestination::pour). Slug absent ou différent → 301 vers la bonne.
    Route::get('/{type}/{id}/{slug?}', [TravelDestinationController::class, 'showParId'])
        ->name('travel-destination.show')
        ->whereNumber('id')
        ->where('slug', '[A-Za-z0-9\-_]+')
        ->whereIn('type', ['continent', 'continents', 'country', 'countries', 'province', 'provinces', 'region', 'regions', 'city', 'cities', 'ville', 'villes', 'secteur', 'secteurs', 'arrondissement', 'arrondissements', 'quartier', 'quartiers']);

    // Ancien format /travel-destination/{type}/{slug ou code}[/{slug2}] :
    // la destination est retrouvée puis redirigée en 301 vers l'adresse canonique,
    // pour que les liens déjà publiés (pages enregistrées, e-mails, moteurs) restent valides.
    Route::get('/{type}/{slug}/{slug2?}', [TravelDestinationController::class, 'ancienneAdresse'])
        ->name('travel-destination.legacy')
        ->whereIn('type', ['continent', 'continents', 'country', 'countries', 'province', 'provinces', 'region', 'regions', 'city', 'cities', 'ville', 'villes', 'secteur', 'secteurs', 'arrondissement', 'arrondissements', 'quartier', 'quartiers']);
});
