<?php
/**
 * Banc d'essai — vidéos de destinations sur /chaine-videos.
 *
 * MySQL local est souvent absent : on amorce l'application sur une SQLite
 * jetable, on y pose le schéma minimal, et on appelle le vrai contrôleur.
 *
 *     php scripts/banc-chaine-videos-destinations.php
 */

putenv('CACHE_STORE=array');
// (pas de DB_CONNECTION ici : la connexion « banc » n'existe pas encore a l'amorcage)

$racine = dirname(__DIR__);
require $racine . '/vendor/autoload.php';

$app = require $racine . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;

$fichier = sys_get_temp_dir() . '/banc_chaine_' . getmypid() . '.sqlite';
@unlink($fichier);
touch($fichier);
$sqlite = ['driver' => 'sqlite', 'database' => $fichier, 'prefix' => '', 'foreign_key_constraints' => false];
config([
    'database.default' => 'banc',
    'database.connections.banc' => $sqlite,
    'database.connections.cms' => $sqlite,
    'cache.default' => 'array',
]);
DB::purge('banc');
DB::purge('cms');
/* Quartier et Arrondissement nomment la connexion « mysql » : sans cela le
   banc lirait la vraie base locale. */
DB::extend('mysql', fn () => DB::connection('banc'));
DB::purge('mysql');

register_shutdown_function(function () use ($fichier) { @unlink($fichier); });

// ---------------------------------------------------------------- schéma
Schema::create('etablissements', function (Blueprint $t) {
    $t->id();
    $t->string('name')->nullable();
    $t->string('slug')->nullable();
    $t->boolean('is_active')->default(true);
    $t->timestamps();
    $t->softDeletes();
});

/* Lue par l'en-tete de l'accueil (publicites video du menu Info). */
Schema::create('ads', function (Blueprint $t) {
    $t->id();
    $t->string('status')->nullable();
    $t->string('video_url')->nullable();
    $t->date('start_date')->nullable();
    $t->date('end_date')->nullable();
    $t->decimal('budget_total', 10, 2)->nullable();
    $t->decimal('budget_spent', 10, 2)->nullable();
    $t->integer('priority')->default(0);
    $t->timestamps();
});

Schema::create('categorie_types', function (Blueprint $t) {
    $t->id();
    $t->string('name')->nullable();
    $t->string('slug')->nullable();
    $t->boolean('is_active')->default(true);
    $t->timestamps();
    $t->softDeletes();
});

Schema::create('map_points', function (Blueprint $t) {
    $t->id();
    $t->string('title')->nullable();
    $t->text('description')->nullable();
    $t->string('category')->nullable();
    $t->unsignedBigInteger('map_category_id')->nullable();
    $t->string('type')->nullable();
    $t->string('main_image')->nullable();
    $t->string('youtube_url')->nullable();
    $t->string('youtube_id')->nullable();
    $t->string('video_type')->default('youtube');
    $t->decimal('latitude', 12, 8)->nullable();
    $t->decimal('longitude', 12, 8)->nullable();
    $t->unsignedBigInteger('etablissement_id')->nullable();
    $t->unsignedBigInteger('activity_id')->nullable();
    $t->unsignedBigInteger('category_id')->nullable();
    $t->unsignedBigInteger('user_id')->nullable();
    $t->boolean('is_active')->default(true);
    $t->boolean('is_featured')->default(false);
    $t->text('display_locations')->nullable();
    $t->date('display_start_date')->nullable();
    $t->date('display_end_date')->nullable();
    $t->unsignedBigInteger('views')->default(0);
    $t->timestamps();
    $t->softDeletes();
});

Schema::create('map_point_videos', function (Blueprint $t) {
    $t->id();
    $t->unsignedBigInteger('map_point_id');
    $t->string('title')->nullable();
    $t->string('youtube_url')->nullable();
    $t->string('youtube_id')->nullable();
    $t->string('video_type')->default('youtube');
    $t->integer('sort_order')->default(0);
    $t->timestamps();
});

/* Un slider global donne une vidéo « établissement » : sans elle, impossible
   de vérifier que les destinations passent bien DEVANT. */
Schema::create('sliders', function (Blueprint $t) {
    $t->id();
    $t->string('name')->nullable();
    $t->text('description')->nullable();
    $t->string('type')->default('video');
    $t->string('image_path')->nullable();
    $t->string('video_path')->nullable();
    $t->string('video_type')->nullable();
    $t->string('video_url')->nullable();
    $t->string('thumbnail_path')->nullable();
    $t->text('settings')->nullable();
    $t->integer('order')->default(0);
    $t->boolean('is_active')->default(true);
    $t->timestamps();
    $t->softDeletes();   /* Slider utilise SoftDeletes : sans deleted_at, la requete echoue en silence. */
});

foreach (['continents', 'countries', 'provinces', 'regions', 'secteurs', 'villes', 'arrondissements', 'quartiers'] as $table) {
    Schema::create($table, function (Blueprint $t) {
        $t->id();
        $t->string('name')->nullable();
        $t->string('slug')->nullable();
        $t->timestamps();
        $t->softDeletes();
    });
}

// ---------------------------------------------------------------- données
DB::table('villes')->insert([
    ['id' => 12, 'name' => 'Montreal', 'slug' => 'montreal'],
    ['id' => 13, 'name' => 'Quebec',   'slug' => 'quebec'],
]);
DB::table('provinces')->insert([['id' => 7, 'name' => 'Ontario', 'slug' => 'ontario']]);
DB::table('etablissements')->insert([['id' => 1, 'name' => 'Hotel du banc', 'slug' => 'hotel']]);

DB::table('sliders')->insert([[
    'name' => 'Promo GoExploria', 'type' => 'video', 'video_type' => 'youtube',
    'video_url' => 'https://www.youtube.com/watch?v=jNQXAC9IVRw',
    'settings' => null, 'order' => 1, 'is_active' => 1,
    'created_at' => now(), 'updated_at' => now(),
]]);

$hier = now()->subDay()->toDateString();
$avantHier = now()->subDays(3)->toDateString();
$demain = now()->addDay()->toDateString();

$points = [
    // 1. le cas ordinaire : une ville, une vidéo YouTube
    ['id' => 1, 'title' => 'Vieux-Port', 'youtube_url' => 'https://www.youtube.com/watch?v=aqz-KE-bpKQ',
     'display_locations' => '["ville:12"]', 'is_active' => 1],
    // 2. deux jetons : la VILLE doit l'emporter sur la province
    ['id' => 2, 'title' => 'Mont Royal', 'youtube_url' => 'https://youtu.be/dQw4w9WgXcQ',
     'display_locations' => '["province:7","ville:12"]', 'is_active' => 1],
    // 3. une province seule
    ['id' => 3, 'title' => 'Chutes', 'youtube_url' => 'https://www.youtube.com/watch?v=9bZkp7q19f0',
     'display_locations' => '["province:7"]', 'is_active' => 1],
    // 4. fichier .mp4 : pas une iframe
    ['id' => 4, 'title' => 'Survol', 'youtube_url' => 'https://exemple.test/survol.mp4', 'video_type' => 'file',
     'display_locations' => '["ville:13"]', 'is_active' => 1],
    // 5. aucun jeton précis : hors chaîne
    ['id' => 5, 'title' => 'Partout', 'youtube_url' => 'https://www.youtube.com/watch?v=aaaaaaaaaaa',
     'display_locations' => '["home","ville"]', 'is_active' => 1],
    // 6. aucun emplacement du tout : hors chaîne
    ['id' => 6, 'title' => 'Sans emplacement', 'youtube_url' => 'https://www.youtube.com/watch?v=bbbbbbbbbbb',
     'display_locations' => null, 'is_active' => 1],
    // 7. désactivé : hors chaîne
    ['id' => 7, 'title' => 'Desactive', 'youtube_url' => 'https://www.youtube.com/watch?v=ccccccccccc',
     'display_locations' => '["ville:12"]', 'is_active' => 0],
    // 8. période d'affichage expirée : hors chaîne
    ['id' => 8, 'title' => 'Expire', 'youtube_url' => 'https://www.youtube.com/watch?v=ddddddddddd',
     'display_locations' => '["ville:12"]', 'is_active' => 1,
     'display_start_date' => $avantHier, 'display_end_date' => $hier],
    // 9. période en cours : gardé
    ['id' => 9, 'title' => 'En cours', 'youtube_url' => 'https://www.youtube.com/watch?v=eeeeeeeeeee',
     'display_locations' => '["ville:12"]', 'is_active' => 1,
     'display_start_date' => $avantHier, 'display_end_date' => $demain],
    // 10. destination inconnue (ville 999 absente) : hors chaîne, sans erreur
    ['id' => 10, 'title' => 'Ville fantome', 'youtube_url' => 'https://www.youtube.com/watch?v=fffffffffff',
     'display_locations' => '["ville:999"]', 'is_active' => 1],
    // 11. sans vidéo propre, mais deux vidéos liées
    ['id' => 11, 'title' => 'Galerie', 'youtube_url' => '',
     'display_locations' => '["ville:13"]', 'is_active' => 1],
    /* 12. point d'un ÉTABLISSEMENT, posé sur la carte d'une ville.
       Il s'affiche sur la page de Montreal, mais la vidéo est celle de
       l'hôtel : elle doit sortir sous SON nom, pas sous « Montreal ». */
    ['id' => 12, 'title' => 'Bijouterie BP', 'youtube_url' => 'https://www.youtube.com/watch?v=ggggggggggg',
     'display_locations' => '["ville:12"]', 'is_active' => 1, 'etablissement_id' => 1],
    /* 13. point d'une ACTIVITÉ : ni destination, ni établissement.
       Il sort de la chaîne plutôt que d'être rangé sous une
       destination qui n'est pas la sienne. */
    ['id' => 13, 'title' => 'Point activite', 'youtube_url' => 'https://www.youtube.com/watch?v=hhhhhhhhhhh',
     'display_locations' => '["ville:12"]', 'is_active' => 1, 'activity_id' => 5],
    /* 14. point d'un établissement ABSENT (ou inactif) : rien à
       montrer, et surtout pas sous une destination. */
    ['id' => 14, 'title' => 'Etab fantome', 'youtube_url' => 'https://www.youtube.com/watch?v=iiiiiiiiiii',
     'display_locations' => '["ville:12"]', 'is_active' => 1, 'etablissement_id' => 999],
];

foreach ($points as $p) {
    DB::table('map_points')->insert($p + [
        'youtube_id' => null, 'video_type' => 'youtube', 'main_image' => null,
        /* ⚠ Par défaut un point appartient à la DESTINATION :
           etablissement_id vide, comme l'écrit l'administration quand
           on crée un point depuis une destination. Le banc mettait 1
           partout — il encodait le bug qu'on corrige. */
        'latitude' => 45.5, 'longitude' => -73.5,
        'etablissement_id' => null, 'activity_id' => null, 'category_id' => null,
        'is_featured' => 0, 'display_start_date' => null, 'display_end_date' => null,
        'views' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

DB::table('map_point_videos')->insert([
    ['map_point_id' => 1, 'title' => 'Visite guidee', 'youtube_url' => 'https://www.youtube.com/watch?v=11111111111', 'sort_order' => 1, 'created_at' => now(), 'updated_at' => now()],
    ['map_point_id' => 11, 'title' => 'Ete',   'youtube_url' => 'https://www.youtube.com/watch?v=22222222222', 'sort_order' => 1, 'created_at' => now(), 'updated_at' => now()],
    ['map_point_id' => 11, 'title' => 'Hiver', 'youtube_url' => 'https://www.youtube.com/watch?v=33333333333', 'sort_order' => 2, 'created_at' => now(), 'updated_at' => now()],
    ['map_point_id' => 11, 'title' => 'Vide',  'youtube_url' => '',                                            'sort_order' => 3, 'created_at' => now(), 'updated_at' => now()],
]);

// ---------------------------------------------------------------- contrôle
$echecs = 0;
$verifs = 0;
function verifier(string $quoi, $attendu, $obtenu): void
{
    global $echecs, $verifs;
    $verifs++;
    $ok = $attendu === $obtenu;
    if (!$ok) {
        $echecs++;
    }
    printf("%s %-58s %s%s", $ok ? ' OK ' : 'ECHEC', $quoi,
        $ok ? json_encode($obtenu, JSON_UNESCAPED_UNICODE)
            : 'attendu ' . json_encode($attendu, JSON_UNESCAPED_UNICODE) . ', obtenu ' . json_encode($obtenu, JSON_UNESCAPED_UNICODE),
        PHP_EOL);
}

$requete = Request::create('/chaine-videos', 'GET');
app()->instance('request', $requete);
$controleur = new Vendor\Cms\Controllers\Web\WebThemeController($requete);

$methode = new ReflectionMethod($controleur, 'getGlobalDestinationVideoChannelItems');
$methode->setAccessible(true);
$items = $methode->invoke($controleur);

echo PHP_EOL . '--- Source « destinations » ---' . PHP_EOL;

$parChaine = $items->groupBy('channel')->map->count()->toArray();
ksort($parChaine);

verifier('Montreal : point 1 + sa video liee + points 2 et 9', 4, $parChaine['Montreal'] ?? 0);
verifier('Quebec : point 4 + les 2 videos du point 11', 3, $parChaine['Quebec'] ?? 0);
verifier('Ontario : le seul point province', 1, $parChaine['Ontario'] ?? 0);
verifier('aucune autre chaine', ['Hotel du banc', 'Montreal', 'Ontario', 'Quebec'], array_keys($parChaine));
verifier('total', 9, $items->count());

$titres = $items->pluck('title')->all();
foreach (['Partout', 'Sans emplacement', 'Desactive', 'Expire', 'Ville fantome'] as $exclu) {
    verifier('exclu : ' . $exclu, false, in_array($exclu, $titres, true));
}
verifier('garde le point dans sa periode', true, in_array('En cours', $titres, true));
verifier('la video vide du point 11 est ignoree', false, in_array('Vide', $titres, true));

$montRoyal = $items->firstWhere('title', 'Mont Royal');
verifier('deux jetons : la ville l emporte', 'Montreal', $montRoyal['channel'] ?? null);
verifier('niveau retenu', 'ville', $montRoyal['destination_level'] ?? null);
verifier('libelle du niveau', 'Ville', $montRoyal['destination_level_label'] ?? null);
verifier('adresse de la destination', '/travel-destination/city/12/montreal', $montRoyal['destination_url'] ?? null);
verifier('nature', 'destination', $montRoyal['owner_kind'] ?? null);
verifier('identifiant de destination', 12, $montRoyal['destination_id'] ?? null);

$vieuxPort = $items->firstWhere('title', 'Vieux-Port');
verifier('vignette YouTube deduite', 'https://i.ytimg.com/vi/aqz-KE-bpKQ/hqdefault.jpg', $vieuxPort['thumbnail'] ?? null);
verifier('lecture en iframe', true, $vieuxPort['is_iframe'] ?? null);

$survol = $items->firstWhere('title', 'Survol');
verifier('un .mp4 n est pas une iframe', false, $survol['is_iframe'] ?? null);
verifier('source du .mp4', 'local', $survol['source'] ?? null);
verifier('provenance affichee', 'Carte de la destination', $survol['origin_label'] ?? null);

$ontario = $items->firstWhere('channel', 'Ontario');
verifier('province : adresse publique', '/travel-destination/province/7/ontario', $ontario['destination_url'] ?? null);

echo PHP_EOL . '--- Les destinations passent devant ---' . PHP_EOL;

$m = new ReflectionMethod($controleur, 'getGlobalVideoChannelItems');
$m->setAccessible(true);
$globales = $m->invoke($controleur);

$natures = $globales->pluck('owner_kind')->all();
verifier('la liste melange bien les deux natures', ['destination', 'etablissement'],
    array_values(array_unique(array_values(array_count_values($natures) ? array_keys(array_count_values($natures)) : []))));
verifier('8 destinations + 2 etablissements', 10, $globales->count());
verifier('les 8 premieres sont des destinations', true,
    array_slice($natures, 0, 8) === array_fill(0, 8, 'destination'));
verifier('la video d etablissement est la derniere', 'etablissement', end($natures));
verifier('rang 0 pour une destination', 0, $globales->first()['owner_rank']);
verifier('rang 1 pour un etablissement', 1, $globales->last()['owner_rank']);
verifier('la video en vedette vient d une destination', 'destination', $globales->first()['owner_kind']);

echo PHP_EOL . '--- A qui appartient un point de carte ---' . PHP_EOL;

/* `display_locations` dit OU un point se montre, pas A QUI il est. Une
   boutique posee sur la carte du Canada n'est pas une video de Canada. */
$parNature = $globales->groupBy('owner_kind');
$titresDest = $parNature->get('destination', collect())->pluck('title')->all();
$titresEtab = $parNature->get('etablissement', collect())->pluck('title')->all();

verifier('la bijouterie n est PAS une video de destination', false, in_array('Bijouterie BP', $titresDest, true));
verifier('elle est une video d etablissement', true, in_array('Bijouterie BP', $titresEtab, true));

$bijou = $globales->firstWhere('title', 'Bijouterie BP');
verifier('sous le nom de son etablissement', 'Hotel du banc', $bijou['channel'] ?? null);
verifier('et non sous celui de la ville', false, ($bijou['channel'] ?? '') === 'Montreal');
verifier('son lien mene a l etablissement', true, str_contains((string) ($bijou['establishment_url'] ?? ''), '/company/1'));
verifier('pas de destination collee dessus', null, $bijou['destination_name'] ?? null);
verifier('son identifiant n annonce plus une destination', false, str_starts_with((string) ($bijou['id'] ?? ''), 'destination-'));

/* Ni destination, ni etablissement : hors chaine plutot que mal range. */
verifier('le point d une activite est ecarte', null, $globales->firstWhere('title', 'Point activite'));
verifier('le point d un etablissement absent aussi', null, $globales->firstWhere('title', 'Etab fantome'));

verifier('les 8 videos de destination sont intactes', 8, $parNature->get('destination', collect())->count());

echo PHP_EOL . '--- Categories puis destinations ---' . PHP_EOL;

/* Une transaction : ces donnees ne doivent pas changer les comptes des
   controles suivants. */
Schema::create('map_categories', function (Blueprint $t) {
    $t->id();
    $t->string('name');
    $t->string('slug')->nullable();
    $t->string('icon_class')->nullable();
    $t->string('color')->nullable();
    $t->string('image')->nullable();
    $t->boolean('is_active')->default(true);
    $t->integer('sort_order')->default(0);
    $t->timestamps();
});
Schema::create('categories', function (Blueprint $t) {
    $t->id();
    $t->string('name');
    $t->string('slug')->nullable();
    $t->string('icon')->nullable();
    $t->boolean('is_active')->default(true);
});
Schema::create('activities', function (Blueprint $t) {
    $t->id();
    $t->string('name');
    $t->string('slug')->nullable();
    $t->unsignedBigInteger('categorie_id')->nullable();
    $t->boolean('is_active')->default(true);
});
Schema::create('activity_etablissement', function (Blueprint $t) {
    $t->id();
    $t->unsignedBigInteger('etablissement_id');
    $t->unsignedBigInteger('activity_id');
    $t->boolean('is_active')->default(true);
});
Schema::create('go_my_tube_liens', function (Blueprint $t) {
    $t->id();
    $t->string('porteur');
    $t->unsignedBigInteger('porteur_id');
    $t->string('cible');
    $t->unsignedBigInteger('cible_id');
});
foreach (['provinces' => ['country_id'], 'countries' => ['continent_id'], 'regions' => ['province_id'], 'villes' => ['region_id', 'province_id'],
    'quartiers' => ['ville_id'], 'etablissements' => ['ville_id', 'province_id']] as $table => $colonnes) {
    foreach ($colonnes as $colonne) {
        if (!Schema::hasColumn($table, $colonne)) {
            Schema::table($table, fn (Blueprint $t) => $t->unsignedBigInteger($colonne)->nullable());
        }
    }
}

DB::beginTransaction();

DB::table('continents')->insert(['id' => 1, 'name' => 'Amerique du Nord', 'slug' => 'amerique-du-nord']);
DB::table('countries')->insert(['id' => 2, 'name' => 'Canada', 'slug' => 'canada', 'continent_id' => 1]);
DB::table('provinces')->insert(['id' => 8, 'name' => 'Province Quebec', 'slug' => 'quebec', 'country_id' => 2]);
/* Region 200 rattachee a la province ; ville 12 directement a la province :
   un niveau absent ne doit pas couper la chaine. */
DB::table('regions')->insert(['id' => 200, 'name' => 'Charlevoix', 'slug' => 'charlevoix', 'province_id' => 8]);
DB::table('villes')->where('id', 12)->update(['province_id' => 8]);
DB::table('quartiers')->insert(['id' => 5, 'name' => 'Plateau', 'slug' => 'plateau', 'ville_id' => 12]);
DB::table('etablissements')->where('id', 1)->update(['ville_id' => 13]);
DB::table('map_categories')->insert([
    ['id' => 1, 'name' => 'Restaurants', 'slug' => 'restaurants', 'is_active' => 1, 'sort_order' => 2],
    ['id' => 2, 'name' => 'Musée', 'slug' => 'musee', 'is_active' => 1, 'sort_order' => 1],
    ['id' => 3, 'name' => 'Plage', 'slug' => 'plage', 'is_active' => 1, 'sort_order' => 3],
    ['id' => 4, 'name' => 'Coupee', 'slug' => 'coupee', 'is_active' => 0, 'sort_order' => 4],
    ['id' => 5, 'name' => 'Sport', 'slug' => 'sport', 'is_active' => 1, 'sort_order' => 5],
]);
/* Le catalogue du site : c'est lui que voit le voyageur. */
DB::table('categories')->insert([
    ['id' => 11, 'name' => 'Restaurants et Alimentation', 'slug' => 'restaurants-et-alimentation', 'is_active' => 1],
    ['id' => 12, 'name' => 'Art et culture', 'slug' => 'art-et-culture', 'is_active' => 1],
    ['id' => 13, 'name' => 'Activités nautiques', 'slug' => 'nautiques', 'is_active' => 1],
    ['id' => 14, 'name' => 'Coupee', 'slug' => 'coupee', 'is_active' => 0],
    ['id' => 15, 'name' => 'Sports et Plein-Air', 'slug' => 'sports', 'is_active' => 1],
]);
DB::table('activities')->insert([
    ['id' => 21, 'name' => 'Musées', 'slug' => 'musees', 'categorie_id' => 12, 'is_active' => 1],
    ['id' => 22, 'name' => 'Kayak', 'slug' => 'kayak', 'categorie_id' => 13, 'is_active' => 1],
    ['id' => 23, 'name' => 'Bijouteries', 'slug' => 'bijouteries', 'categorie_id' => 12, 'is_active' => 1],
]);
DB::table('map_points')->where('id', 1)->update(['map_category_id' => 1]);
DB::table('map_points')->where('id', 2)->update(['category' => 'restaurant']);      // singulier, sans identifiant
DB::table('map_points')->where('id', 9)->update(['category' => 'video_map']);       // valeur technique
DB::table('map_points')->where('id', 3)->update(['map_category_id' => 4]);          // categorie desactivee
DB::table('map_points')->where('id', 12)->update(['map_category_id' => 1]);         // point d'etablissement
$lier = fn (string $porteur, int $id, string $cible, int $cibleId) => DB::table('go_my_tube_liens')
    ->insert(['porteur' => $porteur, 'porteur_id' => $id, 'cible' => $cible, 'cible_id' => $cibleId]);
$lier('ville', 12, 'activity', 22);       // Montreal : Kayak, donc Activites nautiques
$lier('region', 200, 'category', 15);     // aucune video
$lier('point', 1, 'category', 11);        // une video classee a la main
$lier('point', 1, 'category', 999);       // categorie supprimee depuis
$gabarit = (array) DB::table('map_points')->find(1);
$poser = function (int $id, array $valeurs) use ($gabarit) {
    DB::table('map_points')->insert(array_merge($gabarit, ['id' => $id, 'map_category_id' => null, 'category' => null], $valeurs));
};
$poser(50, ['title' => 'Au Plateau', 'youtube_url' => 'https://youtu.be/ppppppppppp', 'map_category_id' => 2, 'display_locations' => '["quartier:5","ville:12"]']);
/* La meme video, posee ailleurs sous une autre ecriture. */
$poser(51, ['title' => 'Copie', 'youtube_url' => 'https://www.youtube.com/watch?v=ppppppppppp', 'map_category_id' => 1, 'display_locations' => '["ville:13"]']);
/* La video par defaut de 25 destinations, toutes au Quebec. */
foreach (range(100, 124) as $i) {
    $poser($i, ['title' => 'A ville ' . $i, 'youtube_url' => 'https://youtu.be/GGGGGGGGGGG', 'map_category_id' => 2,
        'display_locations' => json_encode(['ville:' . ($i % 2 ? 12 : 13), 'province:8', 'country:2'])]);
}
DB::table('map_point_videos')->insert(['map_point_id' => 100, 'title' => 'Vraie video', 'youtube_url' => 'https://youtu.be/VVVVVVVVVVV', 'sort_order' => 1]);

Illuminate\Support\Facades\Cache::flush();
$chaine = (new ReflectionMethod($controleur, 'chaineVideosGlobale'))->invoke($controleur);
$v = collect($chaine['videos']);
$r = $chaine['reperes'];
$de = fn (string $titre, string $champ) => $v->firstWhere('title', $titre)[$champ] ?? null;

$video1 = $v->firstWhere('id', 'destination-point-1');
verifier('video classee : son choix, sans celui de la ville', [['restaurants-et-alimentation'], []], [$video1['categories'], $video1['activites']]);
$video2 = $v->firstWhere('id', 'destination-point-2');
verifier('sans choix : l activite de la ville et sa categorie', [['nautiques'], ['kayak']], [$video2['categories'], $video2['activites']]);
verifier('categorie de carte desactivee : autres videos', ['autres'], $de('Chutes', 'categories'));
verifier('etablissement sans activite : d apres son point', ['restaurants-et-alimentation'], $de('Bijouterie BP', 'categories'));
verifier('etablissement : lieu de sa fiche et de son point', ['ville:12', 'ville:13'], collect($de('Bijouterie BP', 'lieux'))->sort()->values()->all());

$plateau = $v->filter(fn ($x) => ($x['source_id'] ?? '') === 'ppppppppppp');
verifier('la meme video ne parait qu une fois', 1, $plateau->count());
verifier('avec ses deux lieux', ['quartier:5', 'ville:13'], collect($plateau->first()['lieux'])->sort()->values()->all());
verifier('« Musée » : l activite du meme nom', ['musees'], $plateau->first()['activites']);
verifier('et ses deux categories', ['art-et-culture', 'restaurants-et-alimentation'], collect($plateau->first()['categories'])->sort()->values()->all());

$chaineDe = function (string $cle) use ($r) {
    for ($noms = []; $cle && count($noms) < 9; $cle = $r['noeuds'][$cle]['parent']) { $noms[] = $r['noeuds'][$cle]['nom']; }
    return $noms;
};
verifier('fil complet, niveaux absents sautes', ['Plateau', 'Montreal', 'Province Quebec', 'Canada', 'Amerique du Nord'], $chaineDe('quartier:5'));

$gen = $v->filter(fn ($x) => ($x['source_id'] ?? '') === 'GGGGGGGGGGG')->values();
verifier('la video par defaut : une carte pour 25 villes', 1, $gen->count());
verifier('placee au lieu commun', ['province:8'], $gen[0]['lieux']);
verifier('la vraie video d un tel point est gardee', true, $de('Vraie video', 'id') !== null);
$reunie = (new ReflectionMethod($controleur, 'videoReunie'))->invoke($controleur, $v, 'destination-point-117');
verifier('ancienne adresse d une copie : la video reunie', $gen[0]['id'], $reunie['id'] ?? null);

verifier('categories par nom, autres a la fin', ['nautiques', 'art-et-culture', 'restaurants-et-alimentation', 'sports', 'autres'], array_column($r['categories'], 'slug'));
verifier('activites employees, avec leur categorie', ['kayak' => ['nautiques'], 'musees' => ['art-et-culture']], array_column($r['activites'], 'categories', 'slug'));
verifier('destination reliee sans video', ['region:200' => ['sports']], collect($r['destinations'])->where('noeud', 'region:200')->pluck('categories', 'noeud')->all());

DB::table('activity_etablissement')->insert(['etablissement_id' => 1, 'activity_id' => 23]);
Illuminate\Support\Facades\Cache::flush();
$apres = collect((new ReflectionMethod($controleur, 'chaineVideosGlobale'))->invoke($controleur)['videos'])->firstWhere('title', 'Bijouterie BP');
verifier('etablissement : ses activites du catalogue d abord', [['art-et-culture'], ['bijouteries']], [$apres['categories'], $apres['activites']]);
verifier('adresse de sa page', '/travel-destination/region/200/charlevoix', $r['noeuds']['region:200']['url']);

DB::rollBack();
Schema::drop('map_categories');
foreach (['categories', 'activities', 'activity_etablissement', 'go_my_tube_liens'] as $table) { Schema::drop($table); }
Illuminate\Support\Facades\Cache::flush();

echo PHP_EOL . '--- Recherche et filtres ---' . PHP_EOL;

$appel = function (array $parametres) use (&$controleur) {
    $r = Request::create('/chaine-videos/search', 'GET', $parametres);
    app()->instance('request', $r);
    return json_decode($controleur->globalVideoSearch($r)->getContent(), true);
};

$tout = $appel([]);
verifier('sans filtre : 8 destinations + 2 etablissements', 10, $tout['total']);
verifier('compteur par nature : destination', 8, $tout['kinds']['destination']);
verifier('compteur par nature : etablissement', 2, $tout['kinds']['etablissement']);
verifier('compteur par nature : toutes', 10, $tout['kinds']['all']);
verifier('5 pastilles de chaine', 5, count($tout['channels']));
verifier('chaque pastille porte sa nature', 'destination', $tout['channels'][0]['kind'] ?? null);

$dest = $appel(['kind' => 'destination']);
verifier('nature destination : 8 videos', 8, $dest['total']);

$etab = $appel(['kind' => 'etablissement']);
verifier('nature etablissement : le slider et la bijouterie', 2, $etab['total']);
verifier('et leurs pastilles', 2, count($etab['channels']));

$mtl = $appel(['kind' => 'destination', 'channel' => 'Montreal']);
verifier('chaine Montreal : 4 videos', 4, $mtl['total']);
verifier('les AUTRES pastilles restent listees', 3, count($mtl['channels']));

$cherche = $appel(['q' => 'Mont Royal']);
verifier('recherche par titre', 1, $cherche['total']);

$chercheDest = $appel(['q' => 'Montreal']);
// 4 vidéos de Montreal + la vidéo d'établissement rattachée à cette ville.
verifier('recherche par nom de destination', 5, $chercheDest['total']);

$chercheNiveau = $appel(['q' => 'Province']);
verifier('recherche par libelle de niveau', 1, $chercheNiveau['total']);

$croise = $appel(['kind' => 'destination', 'channel' => 'Quebec', 'q' => 'Hiver']);
verifier('nature + chaine + recherche', 1, $croise['total']);

$vide = $appel(['kind' => 'etablissement', 'channel' => 'Montreal']);
verifier('combinaison impossible : 0 video, sans erreur', 0, $vide['total']);

echo PHP_EOL . '--- Page d une video ---' . PHP_EOL;

/* Le motif /go-my-tube/{video} ne doit PAS avaler /go-my-tube/search. */
$routes = app('router')->getRoutes();
$resoudre = function (string $chemin) use ($routes) {
    try {
        return $routes->match(Request::create($chemin, 'GET'))->getName() ?: '(sans nom)';
    } catch (\Throwable $e) {
        return 'AUCUNE (' . class_basename($e) . ')';
    }
};
verifier('/go-my-tube', 'cms.videos.channel', $resoudre('/go-my-tube'));
verifier('/go-my-tube/search reste la recherche', 'cms.videos.search', $resoudre('/go-my-tube/search'));
verifier('/go-my-tube/{id} est la page video', 'cms.videos.show', $resoudre('/go-my-tube/destination-point-1'));

/* Adresse de lecture automatique, par source. */
$auto = new ReflectionMethod($controleur, 'videoChannelAutoplayUrl');
$auto->setAccessible(true);
$vp = $items->firstWhere('title', 'Vieux-Port');
$urlAuto = $auto->invoke($controleur, $vp);
verifier('YouTube : demarrage automatique', true, str_contains($urlAuto, 'autoplay=1'));
verifier('YouTube : son coupe au depart', true, str_contains($urlAuto, 'mute=1'));
verifier('YouTube : pilotable par le bouton son', true, str_contains($urlAuto, 'enablejsapi=1'));
verifier('un .mp4 garde son adresse telle quelle',
    $survol['play_url'], $auto->invoke($controleur, $survol));

/* Rendu de la page. */
try {
    $r = Request::create('/go-my-tube/destination-point-1', 'GET');
    app()->instance('request', $r);
    /* L'ancien identifiant redirige vers l'adresse qui porte le titre. */
    $ancien = $controleur->globalVideoShow($r, 'destination-point-1');
    verifier('ancien identifiant : redirection permanente', 301, $ancien->getStatusCode());
    verifier('vers l adresse au titre', true, str_ends_with((string) $ancien->headers->get('Location'), '/go-my-tube/vieux-port'));
    $page = $controleur->globalVideoShow($r, 'vieux-port')->getContent();
    verifier('adresse officielle au titre', true, str_contains($page, '/go-my-tube/vieux-port"'));
    verifier('invitation a activer le son', true, str_contains($page, 'id="gmtInviteSon"'));

    $slugs = $globales->pluck('slug');
    verifier('toutes les videos ont un slug', $globales->count(), $slugs->filter()->count());
    verifier('slugs uniques', $slugs->count(), $slugs->unique()->count());

    $poser = new ReflectionMethod($controleur, 'poserSlugsVideos');
    $poser->setAccessible(true);
    $essaiSlugs = fn (array $l) => $poser->invoke($controleur, collect($l)->map(
        fn ($v, $i) => ['id' => $v[0], 'title' => $v[1], 'display_id' => 'global-video-' . ($i + 1)]
    ))->pluck('slug', 'id')->all();
    $s = $essaiSlugs([['cms-media-10', 'Été à Québec'], ['cms-media-9', 'ÉTÉ À QUÉBEC !'], ['slider-10', 'Été à Québec'],
        ['cms-media-3', 'Search'], ['cms-media-4', '日本'], ['cms-media-5', ''], ['cms-media-6', 'cms media 3']]);
    verifier('accents et ponctuation', 'ete-a-quebec', $s['cms-media-9']);
    verifier('doublon : numero de la video', 'ete-a-quebec-10', $s['cms-media-10']);
    verifier('double collision', 'ete-a-quebec-slider-10', $s['slider-10']);
    verifier('un titre search ne prend pas la recherche', 'search-3', $s['cms-media-3']);
    verifier('titre sans lettre latine ou vide', 2, count(array_unique([$s['cms-media-5'], $s['cms-media-4']])));
    verifier('un titre ne prend pas un identifiant', 'cms-media-3-6', $s['cms-media-6']);
    verifier('l ordre d affichage ne change rien', 'ete-a-quebec',
        $essaiSlugs([['cms-media-9', 'Été à Québec'], ['cms-media-10', 'Été à Québec']])['cms-media-9']);
    @file_put_contents(sys_get_temp_dir() . '/go-my-tube-video.html', $page);
    file_put_contents(sys_get_temp_dir() . '/page-video.html', $page);

    verifier('la page se rend', true, strlen($page) > 6000);
    verifier('titre de la video', true, str_contains($page, '<h1>Vieux-Port</h1>'));
    verifier('lecteur present', true, str_contains($page, 'id="gmtPlayer"'));
    verifier('lecture automatique dans le lecteur', true, str_contains($page, 'autoplay=1'));
    verifier('bouton son', true, str_contains($page, 'id="gmtSound"'));
    verifier('bouton plein ecran', true, str_contains($page, 'id="gmtFull"'));
    verifier('retour vers la chaine', true, str_contains($page, 'Go My Tube</span>'));
    verifier('lien vers la destination', true, str_contains($page, '/travel-destination/city/12/montreal'));
    verifier('niveau affiche', true, str_contains($page, 'Ville</span>'));
    verifier('section A suivre', true, str_contains($page, '<h2>A suivre</h2>'));
    /* 8 videos en tout, moins celle qu on regarde. */
    verifier('9 videos a suivre', 9, substr_count($page, 'class="gmt-card"'));

    /* La fenetre de lecture restait NOIRE : « autoplay=1 » sans
       « mute=1 », et le navigateur refuse de demarrer. Les deux
       lecteurs prennent desormais l'adresse construite par le
       serveur, une seule fois, pour chaque hebergeur. */
    $uneYoutube = $globales->first(fn ($v) => ($v['source'] ?? '') === 'youtube');
    verifier('une video YouTube dans la chaine', true, $uneYoutube !== null);
    verifier('elle porte son adresse de demarrage', true, !empty($uneYoutube['autoplay_url']));
    verifier('demarrage automatique', true, str_contains((string) ($uneYoutube['autoplay_url'] ?? ''), 'autoplay=1'));
    verifier('et son coupe, sinon rien ne demarre', true, str_contains((string) ($uneYoutube['autoplay_url'] ?? ''), 'mute=1'));
    $vue = (string) file_get_contents(__DIR__ . '/../packages/vendor/cms/src/Views/web/fallback/landing-chaine-videos.blade.php');
    verifier('la fenetre prend l adresse du serveur', true, str_contains($vue, 'video.autoplay_url'));
    verifier('plus d adresse bricolee dans la page', false, str_contains($vue, "modalSrc(video.play_url)"));

    /* L'en-tete du site est inclus dans cette page : sans ses feuilles
       il s'affiche nu (menu en liste a puces, logo en pleine taille).
       Elles avaient ete oubliees ici alors que la page de la chaine
       les charge. */
    foreach (['styles', 'navigation', 'mega-menu', 'search-bar', 'welcome-premium'] as $feuille) {
        verifier('feuille de l en-tete : ' . $feuille, true,
            str_contains($page, 'css/welcome/' . $feuille . '.css'));
    }
    verifier('en-tete de l accueil', true, str_contains($page, 'class="gx-platform-header"'));
    /* Les deux pages portent le MEME en-tete, celui de l'accueil. */
    $vues = __DIR__ . '/../packages/vendor/cms/src/Views/web/fallback/';
    foreach (['landing-chaine-videos', 'landing-video'] as $laVue) {
        verifier('en-tete partage : ' . $laVue, 1,
            substr_count((string) file_get_contents($vues . $laVue . '.blade.php'), "@include('welcome-home.partials.platform-header')"));
    }
    verifier('les voisines de Montreal viennent en tete', true,
        strpos($page, 'En cours') < strpos($page, 'Survol'));
    echo '      page ecrite dans ' . sys_get_temp_dir() . '/page-video.html' . PHP_EOL;
} catch (\Throwable $e) {
    verifier('la page se rend', true, 'EXCEPTION ' . get_class($e) . ' : ' . $e->getMessage());
}

/* Le rang reste accepte, pour les adresses deja partagees. */
try {
    $parRang = $controleur->globalVideoShow(Request::create('/go-my-tube/global-video-1', 'GET'), 'global-video-1');
    verifier('le rang est encore accepte', 302, $parRang->getStatusCode());
} catch (\Throwable $e) {
    verifier('le rang est encore accepte', 200, 'EXCEPTION : ' . $e->getMessage());
}

/* Identifiant inconnu : 404, pas une erreur serveur. */
try {
    $controleur->globalVideoShow(Request::create('/go-my-tube/nexiste-pas', 'GET'), 'nexiste-pas');
    verifier('identifiant inconnu : 404', true, 'aucune exception');
} catch (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e) {
    verifier('identifiant inconnu : 404', true, true);
}

echo PHP_EOL . '--- Rendu de la page ---' . PHP_EOL;

try {
    $reponse = $controleur->globalVideoChannel(Request::create('/go-my-tube', 'GET'));
    $html = $reponse->getContent();
    $sortie = sys_get_temp_dir() . '/go-my-tube.html';
    file_put_contents($sortie, $html);

    verifier('la page se rend', true, strlen($html) > 20000);
    /* Le titre du bandeau est desormais le logo : une image dans le
       h1, avec le nom en texte de remplacement. */
    verifier('le logo porte le titre', true, str_contains($html, '<h1 class="hero-brand">'));
    verifier('le fichier du logo', true, str_contains($html, 'go-exploria-my-tube-banniere-large.webp'));
    verifier('la banniere du telephone', true, str_contains($html, 'go-exploria-my-tube-banniere-mobile.webp'));
    verifier('le filtre des categories', true, str_contains($html, 'id="categorieRecherche"'));
    /* Le logo est remplacé en gardant le même nom : sans marqueur de
       version, les navigateurs continueraient de servir l'ancien. */
    verifier('son adresse porte un marqueur de version', 1,
        preg_match('~go-exploria-my-tube-banniere-large\.webp\?v=\d+~', $html));
    verifier('son texte de remplacement', true, str_contains($html, 'alt="Go Exploria My Tube"'));
    verifier('plus de titre ecrit en double', false, str_contains($html, '<h1>Go Exploria<br>'));
    /* Le banc rend la vue, pas la reponse : l'image de partage se lit
       dans la source du controleur. */
    verifier('image de partage de la chaine', true, str_contains(
        (string) file_get_contents(__DIR__ . '/../packages/vendor/cms/src/Controllers/Web/WebThemeController.php'),
        '\'image\' => $this->urlLogoMyTube()'));
    verifier('plus d ancien titre', false, str_contains($html, 'Go Exploria Business</h1>'));
    verifier('rangee des natures', true, str_contains($html, 'id="kindsRow"'));
    verifier('bouton Destinations', true, str_contains($html, "label: 'Destinations'"));
    verifier('les 8 videos sont dans la page', 8, substr_count($html, '"owner_kind":"destination"'));
    /* @json echappe les barres obliques : on cherche les deux ecritures. */
    verifier('adresse de recherche', true,
        str_contains($html, '/go-my-tube/search') || str_contains($html, '\\/go-my-tube\\/search'));
    verifier('en-tete de section', true, str_contains($html, '<h2>Chaines</h2>'));
    verifier('bouton Visiter le site', true, str_contains($html, 'id="modalVideoSite"'));
    verifier('bouton En savoir plus', true, str_contains($html, 'En savoir plus</a>'));
    verifier('plus de Voir en pleine page', false, str_contains($html, 'Voir en pleine page'));
    verifier('les suggestions sont conditionnees', true, str_contains($html, 'avecSuggestions = false'));
    verifier('fermeture des suggestions', true, str_contains($html, 'function fermerSuggestions()'));
    verifier('les filtres ne demandent pas de suggestions', 2,
        substr_count($html, "runSearch(document.getElementById('videoSearchInput').value);"));
    verifier('la saisie et le bouton, si', 2, substr_count($html, 'value, true)'));
    verifier('il s ouvre dans un onglet', true, str_contains($html, 'rel="noopener"'));
    verifier('adresses de site dans les donnees', 8, substr_count($html, '"destination_url":"\\/travel-destination'));
    echo '      page ecrite dans ' . $sortie . PHP_EOL;
} catch (\Throwable $e) {
    verifier('la page se rend', true, 'EXCEPTION ' . get_class($e) . ' : ' . $e->getMessage());
}


/* ------------------------------------------------------------------
   La recherche globale du site
   ------------------------------------------------------------------ */
echo PHP_EOL . '--- Une seule iframe dans la page ---' . PHP_EOL;

/* Chrome ne dessine qu'un millier d'iframes par page. Les cartes en
   creaient une chacune : avec 1418 videos, l'iframe de la fenetre de
   lecture, creee en dernier, n'obtenait plus aucune boite (0x0) et
   restait insensible au CSS — le cadre etait noir. */
$vue = (string) file_get_contents(__DIR__ . '/../packages/vendor/cms/src/Views/web/fallback/landing-chaine-videos.blade.php');

verifier('un seul endroit cree une iframe', 1, substr_count($vue, '<iframe'));
verifier('et c est celui du lecteur', 1, preg_match('~<iframe src="\$\{esc\(modalSrc\(video\)\)\}"~', $vue));
verifier('une carte montre la vignette', 1, preg_match(
    '~function apercuVideoHtml\(video\) \{\s*if \(video\.thumbnail\)~', $vue));
verifier('les cartes passent par cet apercu', 1, preg_match(
    '~function cardVideoPreviewHtml\(video\) \{(?:(?!function ).)*apercuVideoHtml\(video\)~s', $vue));
verifier('les vignettes du heros aussi', 1, preg_match(
    '~function videoThumbHtml\(video, iconClass = .fa-play.\) \{(?:(?!function ).)*apercuVideoHtml\(video\)~s', $vue));
verifier('une video locale ne precharge rien', 1, preg_match('~preload="none"~', $vue));

/* La hauteur du cadre vient d'un aspect-ratio que le flex peut
   comprimer : un pourcentage ne s'y resout pas toujours, inset:0 si. */
verifier('le lecteur remplit son cadre sans pourcentage', 1, preg_match(
    '~\.modal-video-frame iframe,[^\{]*\{position:absolute;inset:0;~', $vue));
verifier('et son cadre lui sert de repere', 1, preg_match(
    '~\.modal-video-frame\{position:relative;~', $vue));

echo PHP_EOL . '--- Pagination par tranches ---' . PHP_EOL;

/* Les 1418 videos posees d'un coup donnaient une page de 471 000 px. */
verifier('une tranche de 60', 1, preg_match('~const PAS_AFFICHAGE = 60;~', $vue));
verifier('seule la tranche est posee', 1, preg_match(
    '~const tranche = list\.slice\(0, nbAffichees\);~', $vue));
verifier('les groupes sont faits sur la tranche', 1, preg_match(
    '~grouper\(tranche\)~', $vue));
verifier('le bouton n apparait que s il reste', 1, preg_match(
    '~reste > 0 \? `[^`]*id="voirPlus"~s', $vue));
verifier('il annonce ce qui reste', 1, preg_match('~voir-plus-reste~', $vue));
verifier('et il en redemande une tranche', 1, preg_match(
    '~nbAffichees \+= PAS_AFFICHAGE;\s*renderGrid\(true\);~', $vue));
/* Un filtre ou une recherche repart de la premiere tranche : garder
   l'etendue d'une liste qui n'est plus la meme n'aurait aucun sens. */
verifier('un autre appel repart du debut', 1, preg_match(
    '~function renderGrid\(garderLaTranche = false\) \{.*?if \(!garderLaTranche\) \{\s*nbAffichees = PAS_AFFICHAGE;~s', $vue));
verifier('le compteur dit la tranche et le total', 1, preg_match(
    '~\$\{tranche\.length\} sur \$\{list\.length\} vidéos~', $vue));
/* Le clic refait la grille en entier : sans rendre la page ou elle
   etait, il renverrait le lecteur tout en haut. */
verifier('le clic ne renvoie pas en haut', 1, preg_match(
    '~const position = window\.scrollY;.*?window\.scrollTo\(\{ top: position \}\);~s', $vue));
/* La tranche est un prefixe de la liste : le rang d'une carte y
   designe donc la meme video. */
verifier('une carte ouvre bien sa video', 1, preg_match(
    '~openPlayer\(list\[Number\(card\.dataset\.videoIndex\)\]\)~', $vue));

echo PHP_EOL . '--- La recherche globale connait les videos ---' . PHP_EOL;

$copies = [
    'packages/vendor/welcome/src/resources/js/search-bar.js',
    'packages/vendor/home-v2/src/resources/js/search-bar.js',
    'public/js/welcome/search-bar.js',
    'public/js/home-v2/search-bar.js',
];

$empreintes = [];
foreach ($copies as $relatif) {
    $chemin = __DIR__ . '/../' . $relatif;
    $empreintes[] = is_file($chemin) ? md5_file($chemin) : 'absent:' . $relatif;
}

/* Le meme fichier existe en quatre exemplaires (deux sources, deux
   publies). Les laisser diverger, c'est corriger un defaut dans une
   copie et le garder dans les trois autres. */
verifier('les 4 copies du script sont identiques', 1, count(array_unique($empreintes)));

$js = (string) file_get_contents(__DIR__ . '/../public/js/welcome/search-bar.js');
verifier('la chaine video est interrogee', true, str_contains($js, '/go-my-tube/search'));
verifier('le type video existe', true, str_contains($js, "video: 'Vid"));
verifier('video dans l ordre des types', true, str_contains($js, "'category', 'video'"));
verifier('son icone', true, str_contains($js, "case 'video': return 'fas fa-circle-play'"));
verifier('adresse prise telle quelle', true, str_contains($js, "dest.type === 'video' || dest.type === 'page'"));
verifier('les pages du site sont un type', true, str_contains($js, "pages: 'page'"));
verifier('les pages viennent en tete', true, str_contains($js, "'page', 'continent'"));
verifier('leur icone', true, str_contains($js, "case 'page': return 'fas fa-file-lines'"));
verifier('repli sur display_id', true, str_contains($js, 'video.slug || video.id || video.display_id'));
verifier('le service video est secondaire', true, str_contains($js, 'return null;'));

$ctrl = (string) file_get_contents(__DIR__ . '/../packages/vendor/cms/src/Controllers/Web/WebThemeController.php');
verifier('la chaine est mise en cache', true, str_contains($ctrl, 'CACHE_CHAINE_VIDEOS'));
verifier('peremption courte, faute d invalidation', true, str_contains($ctrl, 'CACHE_CHAINE_VIDEOS_SECONDES = 120'));
verifier('construction isolee du cache', true, str_contains($ctrl, 'function construireChaineVideosGlobale'));

echo PHP_EOL;
printf("%d verification(s), %d echec(s)%s", $verifs, $echecs, PHP_EOL);
exit($echecs === 0 ? 0 : 1);
