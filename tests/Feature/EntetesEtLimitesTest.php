<?php

namespace Tests\Feature;

use App\Support\TypeFichier;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** En-têtes de sécurité, rapports CSP et limites d'envoi. Base SQLite en mémoire. */
class EntetesEtLimitesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'array', 'session.driver' => 'array', 'app.debug' => false, 'entetes.csp_rapport' => true]);

        // Base vide : la bannière et les réglages du site la consultent.
        $sqlite = ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''];
        config(['database.default' => 'banc', 'database.connections.banc' => $sqlite, 'database.connections.cms' => $sqlite, 'database.connections.mysql' => $sqlite, 'logging.default' => 'null']);

        // Sous « admin/ » : la route finale des destinations prendrait les autres.
        Route::middleware('web')->group(function () {
            Route::get('/admin/_essai/page', fn () => '<html><body>ok</body></html>');
            Route::get('/admin/_essai/interdit', fn () => abort(403));
            Route::get('/admin/_essai/apercu', fn () => response('ok')->header('X-Frame-Options', 'DENY'));
            Route::post('/admin/_essai/chat', fn () => 'ok')->middleware('throttle:chat-ia');
            Route::post('/admin/_essai/formulaire', fn () => 'ok')->middleware('throttle:formulaires-publics');
        });
        Route::get('/admin/_essai/json', fn () => response()->json([]));
    }

    public function test_toutes_les_reponses_portent_les_en_tetes(): void
    {
        foreach (['/admin/_essai/page' => 200, '/admin/_essai/interdit' => 403, '/admin/_essai/json' => 200] as $adresse => $code) {
            $reponse = $this->get($adresse)->assertStatus($code)
                ->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
                ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
                ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(self)')
                ->assertHeader('Content-Security-Policy', "frame-ancestors 'self' https://goexploriabusiness.com https://*.goexploriabusiness.com");

            $this->assertSame($adresse !== '/admin/_essai/json', $reponse->headers->has('Content-Security-Policy-Report-Only'), $adresse);
        }
        $this->get('/admin/_essai/apercu')->assertHeader('X-Frame-Options', 'DENY');
    }

    public function test_la_csp_reste_en_mode_rapport_et_se_desactive(): void
    {
        $politique = $this->get('/admin/_essai/page')->headers->get('Content-Security-Policy-Report-Only');
        $this->assertStringContainsString("object-src 'none'", $politique);
        $this->assertStringEndsWith('report-uri /csp-rapport', $politique);

        config(['entetes.csp_rapport' => false]);
        $this->get('/admin/_essai/page')->assertHeaderMissing('Content-Security-Policy-Report-Only');
    }

    private function rapporter(string $corps)
    {
        return $this->call('POST', '/csp-rapport', [], [], [], ['CONTENT_TYPE' => 'application/csp-report'], $corps);
    }

    public function test_un_rapport_est_note_une_fois_sans_parametres_d_adresse(): void
    {
        $journal = Mockery::mock();
        $journal->shouldReceive('info')->once()->with('CSP', [
            'directive' => 'script-src-elem', 'source' => 'https://inconnu.test/a.js', 'page' => 'https://site.test/reset',
        ]);
        Log::shouldReceive('channel')->with('csp')->andReturn($journal);
        Log::shouldReceive('error', 'warning', 'info', 'debug')->andReturnNull();

        foreach (['jeton=secret', 'jeton=autre'] as $parametres) {
            $reponse = $this->rapporter(json_encode(['csp-report' => [
                'effective-directive' => 'script-src-elem', 'blocked-uri' => 'https://inconnu.test/a.js?x=1', 'document-uri' => 'https://site.test/reset?' . $parametres,
            ]]))->assertNoContent();
            $this->assertEmpty($reponse->headers->getCookies(), 'Un rapport n\'ouvre pas de session.');
        }
        foreach (['', 'pas du json', '[]', '{"csp-report":"x"}', '{"csp-report":{"effective-directive":["a"]}}', str_repeat('x', 20000)] as $corps) {
            $this->rapporter($corps)->assertNoContent();
        }
    }

    public function test_l_adresse_des_rapports_se_passe_de_session_et_de_jeton(): void
    {
        $route = Route::getRoutes()->getByName('csp.rapport');
        $actifs = app('router')->gatherRouteMiddleware($route);

        $this->assertCount(1, $actifs);
        $this->assertStringEndsWith(':60,1,csp', $actifs[0], 'Compteur séparé de celui des autres routes.');
    }

    public static function routesLimitees(): array
    {
        return [
            ['chat.send', 'chat-ia'],
            ['devis.submit', 'formulaires-publics'],
            ['cms.checkout.submit', 'formulaires-publics'],
            ['cms.company.checkout.submit', 'formulaires-publics'],
            ['cms.company.contact.send', 'formulaires-publics'],
            ['cms.company.immobilier.demande', 'formulaires-publics'],
            ['cms.company.infolettre', 'formulaires-publics'],
            ['cms.newsletter.subscribe', 'formulaires-publics'],
        ];
    }

    #[DataProvider('routesLimitees')]
    public function test_les_routes_publiques_sont_limitees(string $nom, string $limite): void
    {
        $this->assertContains('throttle:' . $limite, Route::getRoutes()->getByName($nom)->middleware());
    }

    public function test_le_chat_refuse_le_onzieme_message_de_la_minute_et_le_centieme_du_jour(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/admin/_essai/chat')->assertOk();
        }
        $this->postJson('/admin/_essai/chat')->assertStatus(429)->assertHeader('Retry-After')
            ->assertJsonPath('message', 'Trop de messages envoyés. Patientez un peu avant de réessayer.');
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.9'])->postJson('/admin/_essai/chat')->assertOk();

        // Un envoi toutes les 7 secondes : seule la limite du jour arrête.
        $acceptes = 0;
        while ($acceptes < 200 && $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.8'])->postJson('/admin/_essai/chat')->status() === 200) {
            $acceptes++;
            $this->travel(7)->seconds();
        }
        $this->assertSame(100, $acceptes);
    }

    public function test_l_api_du_chat_est_limitee_aussi(): void
    {
        foreach (['api/chat/send', 'api/chat/with-context'] as $adresse) {
            $route = collect(Route::getRoutes()->getRoutes())->first(fn ($r) => $r->uri() === $adresse);
            $this->assertContains('throttle:chat-ia', $route->gatherMiddleware(), $adresse);
        }
    }

    public function test_un_formulaire_classique_revient_a_la_page_avec_un_message(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->post('/admin/_essai/formulaire')->assertOk();
        }
        $this->from('/admin/_essai/page')->post('/admin/_essai/formulaire', ['nom' => 'Léa'])
            ->assertRedirect('/admin/_essai/page')->assertSessionHasErrors('limite')->assertSessionHasInput('nom', 'Léa');
        $this->postJson('/admin/_essai/formulaire')->assertStatus(429)->assertJsonPath('success', false);
    }

    public function test_les_fichiers_de_theme_gardent_un_type_accepte_avec_nosniff(): void
    {
        $dossier = sys_get_temp_dir() . '/types_' . uniqid();
        mkdir($dossier);
        foreach (['a.css' => 'body{}', 'b.JS' => 'var a = 1;', 'c.txt' => 'texte'] as $nom => $contenu) {
            file_put_contents("$dossier/$nom", $contenu);
        }

        $this->assertSame('text/css; charset=UTF-8', TypeFichier::pour("$dossier/a.css"));
        $this->assertSame('text/javascript; charset=UTF-8', TypeFichier::pour("$dossier/b.JS"));
        $this->assertSame('text/plain', TypeFichier::pour("$dossier/c.txt"));

        array_map('unlink', glob("$dossier/*"));
        rmdir($dossier);
    }
}
