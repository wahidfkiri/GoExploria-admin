<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Une erreur SQL ou un chemin du serveur ne sort jamais ; un message rédigé, si. */
class MasquerErreursTechniquesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.debug' => false, 'session.driver' => 'array', 'cache.default' => 'array', 'logging.default' => 'null']);

        Route::get('/app/_essai/json', fn () => response()->json(['success' => false, 'message' => request('m'), 'trace' => 'x'], 500));
        Route::middleware('web')->group(function () {
            Route::get('/app/_essai/redirection', fn () => redirect('/')->with('error', request('m')));
            Route::get('/app/_essai/page', fn () => 'session : ' . session('error'));
        });
    }

    public function test_un_message_technique_est_remplace(): void
    {
        $m = 'Erreur: SQLSTATE[42S02] (Connection: mysql, SQL: select * from `users`)';

        $this->getJson('/app/_essai/json?' . http_build_query(['m' => $m]))->assertStatus(500)->assertJsonMissingPath('trace')
            ->assertJsonPath('message', fn ($recu) => str_starts_with($recu, 'Une erreur technique est survenue. Référence : '));
        $this->get('/app/_essai/redirection?' . http_build_query(['m' => $m]))->assertRedirect();
        $this->assertStringStartsWith('session : Une erreur technique', $this->get('/app/_essai/page')->getContent());
    }

    public function test_un_message_redige_reste_intact(): void
    {
        $m = 'Ce créneau est déjà réservé : choisissez-en un autre.';

        $this->getJson('/app/_essai/json?' . http_build_query(['m' => $m]))->assertJsonPath('message', $m);
        $this->get('/app/_essai/redirection?' . http_build_query(['m' => $m]));
        $this->assertSame('session : ' . $m, $this->get('/app/_essai/page')->getContent());
    }
}
