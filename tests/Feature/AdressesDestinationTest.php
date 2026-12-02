<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
use Vendor\TravelDestination\Controllers\TravelDestinationController;
use Vendor\TravelDestination\Support\UrlDestination;

/**
 * Adresses des pages de destination : /travel-destination/{type}/{id}/{slug}.
 * Toute autre forme (ancien slug/code, slug faux, alias de type, slug absent)
 * est redirigée en 301 vers l'adresse canonique.
 */
class AdressesDestinationTest extends TestCase
{
    private string $fichier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fichier = sys_get_temp_dir() . '/adresses_dest_' . getmypid() . '_' . uniqid() . '.sqlite';
        touch($this->fichier);
        $sqlite = ['driver' => 'sqlite', 'database' => $this->fichier, 'prefix' => '', 'foreign_key_constraints' => false];
        config(['database.default' => 'banc', 'database.connections.banc' => $sqlite, 'database.connections.cms' => $sqlite]);
        DB::purge('banc');

        foreach (['regions', 'villes'] as $table) {
            Schema::create($table, function (Blueprint $t) {
                $t->id();
                $t->string('name');
                $t->string('slug')->nullable();
                $t->string('code')->nullable();
                $t->unsignedBigInteger('province_id')->nullable();
                $t->unsignedBigInteger('region_id')->nullable();
                $t->boolean('is_active')->default(true);
                $t->string('latitude')->nullable();
                $t->string('longitude')->nullable();
                $t->timestamps();
                $t->softDeletes();
            });
        }
        DB::table('regions')->insert(['id' => 12, 'name' => 'Québec', 'slug' => null, 'code' => 'QC-REG', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('villes')->insert(['id' => 40, 'name' => 'Baie-Saint-Paul', 'slug' => 'baie-saint-paul', 'created_at' => now(), 'updated_at' => now()]);

        // La page elle-même (show) demande tout le site : on la remplace, seules les adresses sont testées ici.
        $controleur = \Mockery::mock(TravelDestinationController::class)->makePartial();
        $controleur->shouldReceive('show')->andReturnUsing(fn ($type, $id) => response("PAGE {$type} {$id}"));
        $this->app->instance(TravelDestinationController::class, $controleur);

        $this->withoutMiddleware([
            \App\Http\Middleware\InjectGoogleAnalytics::class,
            \App\Http\Middleware\InjectAdsBottomBanner::class,
            \App\Http\Middleware\TranslateHomeV2Components::class,
        ]);
    }

    protected function tearDown(): void
    {
        DB::disconnect('banc');
        parent::tearDown();
        @unlink($this->fichier);
    }

    public function test_url_canonique(): void
    {
        $region = \App\Models\Region::find(12);
        $ville = \App\Models\Ville::find(40);

        $this->assertSame('/travel-destination/region/12/quebec', UrlDestination::pour('region', $region));
        $this->assertSame('/travel-destination/city/40/baie-saint-paul', UrlDestination::pour('ville', $ville));
        $this->assertSame('/travel-destination/city/40/baie-saint-paul', UrlDestination::pour(null, $ville), 'type déduit du modèle');
        $this->assertStringEndsWith('/travel-destination/region/12/quebec', UrlDestination::pour('region', $region, true));
        $this->assertNull(UrlDestination::pour('region', null));
    }

    public function test_page_servie_a_l_adresse_canonique(): void
    {
        $this->get('/travel-destination/region/12/quebec')->assertOk()->assertSee('PAGE region 12');
        $this->get('/travel-destination/city/40/baie-saint-paul')->assertOk()->assertSee('PAGE city 40');
    }

    public function test_redirections_301_vers_l_adresse_canonique(): void
    {
        $cas = [
            '/travel-destination/region/12' => '/travel-destination/region/12/quebec',              // slug absent
            '/travel-destination/region/12/mauvais-nom' => '/travel-destination/region/12/quebec',  // slug faux
            '/travel-destination/regions/12/quebec' => '/travel-destination/region/12/quebec',     // alias de type
            '/travel-destination/ville/40/baie-saint-paul' => '/travel-destination/city/40/baie-saint-paul',
            '/travel-destination/region/quebec' => '/travel-destination/region/12/quebec',         // ancien format (nom)
            '/travel-destination/region/QC-REG' => '/travel-destination/region/12/quebec',         // ancien format (code)
            '/travel-destination/city/baie-saint-paul' => '/travel-destination/city/40/baie-saint-paul',
        ];

        foreach ($cas as $depart => $arrivee) {
            $reponse = $this->get($depart);
            $reponse->assertStatus(301);
            $this->assertSame(url($arrivee), $reponse->headers->get('Location'), $depart);
        }

        // La chaîne de requête est conservée.
        $this->get('/travel-destination/region/quebec?utm_source=x')
            ->assertRedirect(url('/travel-destination/region/12/quebec') . '?utm_source=x');
    }

    public function test_destination_inconnue_404(): void
    {
        $this->get('/travel-destination/region/999/inconnue')->assertNotFound();
        $this->get('/travel-destination/region/nulle-part')->assertNotFound();
    }
}
