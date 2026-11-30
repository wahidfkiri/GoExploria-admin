<?php

namespace Vendor\Individuals;

use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Vendor\Individuals\Http\Middleware\EnsureIndividual;
use Vendor\Individuals\Http\Middleware\EnsureOnboarded;
use Vendor\Individuals\Listeners\LinkPendingGoogleAccount;
use Vendor\Individuals\Models\IndividualMedia;
use Vendor\Individuals\Models\IndividualPost;
use Vendor\Individuals\Models\MediaCollection;
use Vendor\Individuals\Policies\OwnedContentPolicy;

/**
 * Inscription des particuliers, espace personnel /app, profils publics
 * /individuals/{username} et annuaire.
 */
class IndividualsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/config/individuals.php', 'individuals');
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__ . '/Views', 'individuals');

        $router = $this->app['router'];
        $router->aliasMiddleware('individual', EnsureIndividual::class);
        $router->aliasMiddleware('individual.onboarded', EnsureOnboarded::class);

        Gate::policy(IndividualPost::class, OwnedContentPolicy::class);
        Gate::policy(IndividualMedia::class, OwnedContentPolicy::class);
        Gate::policy(MediaCollection::class, OwnedContentPolicy::class);

        // Liaison Google en attente : appliquée seulement après une connexion
        // réussie par mot de passe au compte qui porte le même e-mail.
        Event::listen(Login::class, LinkPendingGoogleAccount::class);

        $this->limiteurs();

        Route::middleware('web')->group(__DIR__ . '/routes/web.php');
    }

    protected function limiteurs(): void
    {
        // Création de compte (POST /register) : stricte, par IP.
        RateLimiter::for('individuals-register', fn (Request $r) => [
            Limit::perMinute(6)->by('reg:' . $r->ip()),
            Limit::perHour(30)->by('reg-h:' . $r->ip()),
        ]);

        // Étapes suivantes (compte déjà connecté) : assez large pour corriger un champ plusieurs fois.
        RateLimiter::for('individuals-steps', fn (Request $r) => Limit::perMinute(40)->by('steps:' . ($r->user()?->id ?: $r->ip())));

        RateLimiter::for('individuals-oauth', fn (Request $r) => Limit::perMinute(10)->by('oauth:' . $r->ip()));

        RateLimiter::for('individuals-verify-resend', fn (Request $r) => [
            Limit::perMinutes(10, 3)->by('resend:' . ($r->user()?->id ?: $r->ip())),
        ]);

        RateLimiter::for('individuals-contact', fn (Request $r) => [
            Limit::perMinutes(10, 3)->by('contact:' . $r->ip()),
            Limit::perDay(20)->by('contact-d:' . $r->ip()),
        ]);

        RateLimiter::for('individuals-uploads', fn (Request $r) => Limit::perMinute(30)->by('up:' . ($r->user()?->id ?: $r->ip())));

        RateLimiter::for('individuals-sensitive', fn (Request $r) => Limit::perMinutes(10, 5)->by('sens:' . ($r->user()?->id ?: $r->ip())));
    }
}
