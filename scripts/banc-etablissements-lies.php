<?php
/**
 * Banc : la section « Etablissements lies » des pages d'activite et de
 * destination (Vendor\Cms\Support\EtablissementsLies).
 *
 * Base SQLite temporaire : aucune donnee reelle n'est lue ni modifiee.
 *
 * Usage : php scripts/banc-etablissements-lies.php [dossier ou ecrire un apercu]
 */

$racine = dirname(__DIR__);
$base = tempnam(sys_get_temp_dir(), 'etl');
foreach (['DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $base, 'CACHE_DRIVER' => 'array', 'CACHE_STORE' => 'array',
    'SESSION_DRIVER' => 'array', 'LOG_CHANNEL' => 'stderr', 'TELESCOPE_ENABLED' => 'false'] as $k => $v) {
    putenv("$k=$v");
    $_ENV[$k] = $_SERVER[$k] = $v;
}
require $racine . '/vendor/autoload.php';
$app = require $racine . '/bootstrap/app.php';
$noyau = $app->make(Illuminate\Contracts\Console\Kernel::class);
$app->afterBootstrapping(Illuminate\Foundation\Bootstrap\LoadConfiguration::class, function () use ($base) {
    $sqlite = ['driver' => 'sqlite', 'database' => $base, 'prefix' => '', 'foreign_key_constraints' => false];
    config(['database.default' => 'mysql', 'database.connections.mysql' => $sqlite, 'database.connections.cms' => $sqlite,
        'ads.admin_url' => 'https://admin.example.test']);
});
$noyau->bootstrap();

use App\Models\Etablissement;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Vendor\Cms\Support\EtablissementsLies;
use Vendor\Cms\Support\TemplateEtablissements;

if (DB::connection()->getDriverName() !== 'sqlite' || DB::connection('cms')->getDriverName() !== 'sqlite') {
    exit("Arret : la base d'essai n'est pas SQLite.\n");
}

$ok = $ko = 0;
$verifier = function (string $libelle, $attendu, $obtenu) use (&$ok, &$ko) {
    $attendu === $obtenu ? $ok++ : $ko++;
    printf("%-6s %-62s %s\n", $attendu === $obtenu ? 'ok' : 'ECHEC', $libelle, $attendu === $obtenu ? ''
        : 'attendu ' . json_encode($attendu) . ', obtenu ' . json_encode($obtenu));
};

/* ── Schema ─────────────────────────────────────────────────────────── */
Schema::create('etablissements', function (Blueprint $t) {
    $t->id();
    foreach (array_diff((new Etablissement)->getFillable(), ['is_active']) as $c) {
        str_ends_with($c, '_id') ? $t->unsignedBigInteger($c)->nullable() : $t->string($c)->nullable();
    }
    $t->boolean('is_active')->default(true);
    $t->timestamps();
    $t->softDeletes();
});
Schema::create('categories', fn (Blueprint $t) => [$t->id(), $t->string('name'), $t->string('icon')->nullable()]);
Schema::create('activities', fn (Blueprint $t) => [$t->id(), $t->string('name'), $t->unsignedBigInteger('categorie_id')->nullable(), $t->boolean('is_active')->default(true)]);
Schema::create('activity_category', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('activity_id'), $t->unsignedBigInteger('category_id'), $t->timestamps()]);
Schema::create('activity_etablissement', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('activity_id'), $t->unsignedBigInteger('etablissement_id'), $t->boolean('is_active')->default(true), $t->integer('order')->default(0), $t->timestamps()]);
Schema::create('etablissement_destinations', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('etablissement_id'), $t->string('destination_type'), $t->unsignedBigInteger('destination_id')]);
Schema::create('cms_media', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('etablissement_id'), $t->string('type'), $t->string('path'), $t->timestamps(), $t->softDeletes()]);
Schema::create('cms_settings', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('etablissement_id'), $t->string('key'), $t->text('value')->nullable(), $t->timestamps()]);
foreach (['provinces' => ['country_id'], 'regions' => ['province_id'], 'secteurs' => ['region_id'], 'villes' => ['secteur_id', 'region_id', 'province_id', 'country_id'],
    'arrondissements' => ['ville_id'], 'quartiers' => ['arrondissement_id', 'ville_id']] as $table => $parents) {
    Schema::create($table, function (Blueprint $t) use ($parents) {
        $t->id();
        $t->string('name');
        foreach ($parents as $p) {
            $t->unsignedBigInteger($p)->nullable();
        }
    });
}

/* ── Donnees ────────────────────────────────────────────────────────── */
DB::table('categories')->insert([['id' => 1, 'name' => 'Hébergement'], ['id' => 2, 'name' => 'Plein air']]);
DB::table('activities')->insert([['id' => 1, 'name' => 'Campings', 'categorie_id' => 1], ['id' => 2, 'name' => 'Kayak', 'categorie_id' => 2], ['id' => 3, 'name' => 'Vide', 'categorie_id' => 2]]);
DB::table('activity_category')->insert(['activity_id' => 1, 'category_id' => 2]);
DB::table('provinces')->insert(['id' => 1, 'name' => 'Québec', 'country_id' => 1]);
DB::table('regions')->insert([['id' => 1, 'name' => 'Bas-Saint-Laurent', 'province_id' => 1], ['id' => 2, 'name' => 'Autre', 'province_id' => 1]]);
DB::table('secteurs')->insert(['id' => 590, 'name' => 'Kamouraska', 'region_id' => 1]);
DB::table('villes')->insert(['id' => 7, 'name' => 'Saint-André', 'secteur_id' => 590, 'region_id' => 1]);

$creer = fn (int $id, string $nom, array $plus = []) => DB::table('etablissements')
    ->insert($plus + ['id' => $id, 'name' => $nom, 'slug' => Illuminate\Support\Str::slug($nom), 'is_active' => 1]);
$lier = fn (int $etab, int $act, int $ordre = 0, bool $actif = true) => DB::table('activity_etablissement')
    ->insert(['etablissement_id' => $etab, 'activity_id' => $act, 'order' => $ordre, 'is_active' => $actif]);

$creer(1, 'Zed Kayak', ['ville' => 'Saint-André', 'ville_id' => 7]);
$creer(2, 'Alpha <b>Kayak</b> & Fils', ['region_id' => 1]);
$creer(3, 'Principale seule', ['primary_activity_id' => 2, 'region_id' => 2]);
$creer(4, 'Masque', ['primary_activity_id' => 2]);
$creer(5, 'Inactif', ['is_active' => 0, 'region_id' => 1]);
$creer(6, 'Par liaison');
$lier(1, 2, 10);
$lier(2, 2, 20);
$lier(4, 2, 5, false);
$lier(5, 2, 1);
DB::table('etablissement_destinations')->insert(['etablissement_id' => 6, 'destination_type' => 'secteur', 'destination_id' => 590]);
DB::table('cms_media')->insert(['etablissement_id' => 1, 'type' => 'image', 'path' => 'cms/media/1/a.jpg']);

$ids = fn (string $c, int $id) => EtablissementsLies::pour($c, $id)?->ids();

echo "--- Selection ---\n";
$verifier('activite : ordre choisi, puis activite principale', [1, 2, 3], $ids('activite', 2));
$verifier('secteur : fiche de la ville et onglet Destinations', [6, 1], $ids('secteur', 590));
$verifier('region : sa descendance comprise', [2, 6, 1], $ids('region', 1));
$verifier('province : toutes ses regions', [2, 6, 3, 1], $ids('province', 1));
$verifier('ville nommee « city » par le site', [1], $ids('city', 7));
$verifier('contexte inconnu', null, EtablissementsLies::pour('nimporte', 1));

echo "--- Section ---\n";
$section = EtablissementsLies::section('activite', 2, 'Kayak');
$verifier('lien direct vers le site', true, str_contains($section, 'href="/company/1/zed-kayak"'));
$verifier('image servie par l administration', true, str_contains($section, 'https://admin.example.test/storage/cms/media/1/a.jpg'));
$verifier('nom echappe', true, str_contains($section, 'Alpha &lt;b&gt;Kayak&lt;/b&gt; &amp; Fils'));
$verifier('petite liste : ni recherche ni script', false, str_contains($section, '<script') || str_contains($section, 'data-etl-recherche'));
$verifier('aucun etablissement : aucune section', '', EtablissementsLies::section('activite', 3, 'Vide'));

DB::table('etablissements')->where('id', 1)->update(['is_active' => 0]);
$verifier('desactive depuis : absent malgre le cache', false, str_contains(EtablissementsLies::section('activite', 2, 'Kayak'), 'zed-kayak'));
DB::table('etablissements')->where('id', 1)->update(['is_active' => 1]);

echo "--- Place dans la page ---\n";
$verifier('avant le pied du gabarit', '<div><section>a</section>[S]<footer>p</footer></div>',
    EtablissementsLies::poserAvantPied('<div><section>a</section><footer>p</footer></div>', '[S]'));
$verifier('pied d une carte ignore', '<section><footer>avis</footer></section>[S]',
    EtablissementsLies::poserAvantPied('<section><footer>avis</footer></section>', '[S]'));
$verifier('sans section : page intacte', '<footer></footer>', EtablissementsLies::poserAvantPied('<footer></footer>', ''));

echo "--- Grille du gabarit ---\n";
$grille = '<div data-gx-etablissements data-gx-etablissements-limit="6"><a data-gx-etablissement href="#"><h3 data-gx-field="name">Exemple fictif</h3></a></div>';
$rendu = TemplateEtablissements::hydrateDestination($grille, 'secteur', 590);
$verifier('l exemple fictif cede la place', [false, true], [str_contains($rendu, 'fictif'), str_contains($rendu, 'Zed Kayak')]);

echo "--- Grande liste ---\n";
for ($i = 100; $i < 130; $i++) {
    $creer($i, 'Camping ' . $i, ['ville' => $i % 2 ? 'Rimouski' : '100% Nature', 'region_id' => 1]);
    $lier($i, 1, $i);
}
$creer(130, 'Kayak et camping', ['region_id' => 1]);
$lier(130, 1, 130);
$lier(130, 2, 130);
Cache::flush();
$lies = EtablissementsLies::pour('region', 1);
$p1 = $lies->page();
$p3 = $lies->page(3);
$verifier('34 etablissements, 12 par page', [34, 12, 22], [$p1['total'], $p1['lignes']->count(), $p1['reste']]);
$verifier('derniere page', [10, 0], [$p3['lignes']->count(), $p3['reste']]);
$verifier('recherche nom + ville', 1, $lies->page(1, 'camping 101 rimou')['total']);
$verifier('le signe % n est pas un joker', 15, $lies->page(1, '100%')['total']);
$verifier('recherche sans resultat', 0, $lies->page(1, 'zzz')['total']);
$verifier('categories, activite secondaire comprise', [['Hébergement', 31], ['Plein air', 33]],
    array_map(fn ($c) => [$c['nom'], $c['nombre']], $lies->categoriesPresentes()));
$verifier('filtre par categorie', 31, $lies->page(1, '', 1)['total']);

$http = $app->make(Illuminate\Contracts\Http\Kernel::class);
$appeler = fn (string $url) => $http->handle(tap(Illuminate\Http\Request::create($url), fn ($r) => $r->headers->set('Accept', 'application/json')));
$reponse = $appeler('/etablissements-lies/region/1?page=2&categorie=1');
$verifier('adresse de la suite', [200, 31, 7], [$reponse->getStatusCode(), $reponse->getData()->total ?? null, $reponse->getData()->reste ?? null]);
$verifier('contexte inconnu : 404', 404, $appeler('/etablissements-lies/abc/1')->getStatusCode());
$verifier('page invalide : 422', 422, $appeler('/etablissements-lies/region/1?page=0')->getStatusCode());

if (isset($argv[1])) {
    file_put_contents($argv[1] . '/region.section', EtablissementsLies::section('region', 1, 'Bas-Saint-Laurent'));
    file_put_contents($argv[1] . '/activite.section', EtablissementsLies::section('activite', 1, 'Campings'));
    file_put_contents($argv[1] . '/petite.section', EtablissementsLies::section('secteur', 590, 'Kamouraska'));
    file_put_contents($argv[1] . '/suite.json', $appeler('/etablissements-lies/region/1?page=2')->getContent());
}

DB::disconnect('mysql');
DB::disconnect('cms');
@unlink($base);
printf("\n%d verification(s), %d echec(s)\n", $ok + $ko, $ko);
exit($ko ? 1 : 0);
