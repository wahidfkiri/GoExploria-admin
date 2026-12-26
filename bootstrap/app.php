<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Alias middleware
        $middleware->alias([
            'auth' => \App\Http\Middleware\Authenticate::class,
            'auth.basic' => \Illuminate\Auth\Middleware\AuthenticateWithBasicAuth::class,
            'auth.session' => \Illuminate\Session\Middleware\AuthenticateSession::class,
            'cache.headers' => \Illuminate\Http\Middleware\SetCacheHeaders::class,
            'can' => \Illuminate\Auth\Middleware\Authorize::class,
            'guest' => \App\Http\Middleware\RedirectIfAuthenticated::class,
            'password.confirm' => \Illuminate\Auth\Middleware\RequirePassword::class,
            'precognitive' => \Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests::class,
            'signed' => \App\Http\Middleware\ValidateSignature::class,
            'throttle' => \Illuminate\Routing\Middleware\ThrottleRequests::class,
            'verified' => \Illuminate\Auth\Middleware\EnsureEmailIsVerified::class,
            'user.active' => \App\Http\Middleware\CheckUserActive::class,
            'set.locale' => \App\Http\Middleware\SetLocale::class,
            'translate.home-v2' => \App\Http\Middleware\TranslateHomeV2Components::class,
            'cdn.auth' => \App\Http\Middleware\CdnAuthMiddleware::class,
            'force.https' => \App\Http\Middleware\ForceHttps::class,
        ]);

        // En premier : couvre toutes les réponses, erreurs comprises.
        $middleware->prepend(\App\Http\Middleware\EntetesSecurite::class);

        // Messages SQL, chemins du serveur… : jamais dans une réponse.
        $middleware->append(\App\Http\Middleware\MasquerErreursTechniques::class);
        $middleware->appendToGroup('web', \App\Http\Middleware\MasquerErreursTechniques::class);

        // Balise Google Analytics 4 sur toutes les pages HTML. Global, car les
        // routes du package activités ne sont pas dans le groupe « web ».
        $middleware->append(\App\Http\Middleware\InjectGoogleAnalytics::class);

        // Bannière publicitaire pleine largeur en bas de toutes les pages HTML
        // (zone « banner_bottom_full »). Globale pour la même raison.
        $middleware->append(\App\Http\Middleware\InjectAdsBottomBanner::class);

        $middleware->appendToGroup('web', \App\Http\Middleware\ForceHttps::class);
        $middleware->appendToGroup('web', \App\Http\Middleware\SetLocale::class);
        $middleware->appendToGroup('web', \App\Http\Middleware\TranslateHomeV2Components::class);
        
        // API middleware (Sanctum)
        $middleware->statefulApi();
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
