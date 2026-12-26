<?php

/*
 | En-têtes de sécurité HTTP, posés par App\Http\Middleware\EntetesSecurite.
 */

// « *. » ne couvre pas le domaine lui-même.
$plateforme = ['https://goexploriabusiness.com', 'https://*.goexploriabusiness.com'];
$cdn = [
    'https://cdn.jsdelivr.net', 'https://unpkg.com', 'https://cdnjs.cloudflare.com', 'https://code.jquery.com',
    'https://ajax.googleapis.com', 'https://cdn.tailwindcss.com', 'https://cdn.ckeditor.com', 'https://cdn.quilljs.com',
];

return [

    // Le site d'un client s'affiche dans un cadre, avec ou sans « www ».
    'cadres_autorises' => array_merge(
        ["'self'", 'https://goexploriabusiness.com', 'https://*.goexploriabusiness.com'],
        array_filter(array_map('trim', explode(' ', (string) env('CADRES_AUTORISES', '')))),
    ),

    // CSP en mode rapport : rien n'est bloqué, les sources absentes de la liste
    // sont notées dans storage/logs/csp-*.log. Compléter la liste d'après ce
    // journal avant toute politique contraignante.
    'csp_rapport' => (bool) env('CSP_RAPPORT', true),

    'csp' => [
        'default-src' => ["'self'", ...$plateforme],
        'script-src' => ["'self'", "'unsafe-inline'", "'unsafe-eval'", 'blob:', ...$plateforme, ...$cdn,
            'https://maps.googleapis.com', 'https://maps.gstatic.com', 'https://www.google.com', 'https://www.gstatic.com',
            'https://www.youtube.com', 'https://www.googletagmanager.com', 'https://*.paypal.com', 'https://www.paypalobjects.com'],
        'style-src' => ["'self'", "'unsafe-inline'", ...$plateforme, ...$cdn, 'https://fonts.googleapis.com'],
        'font-src' => ["'self'", 'data:', ...$plateforme, ...$cdn, 'https://fonts.gstatic.com'],
        // Images, vidéos et cadres : les clients en ajoutent de partout.
        'img-src' => ["'self'", 'data:', 'blob:', 'https:'],
        'media-src' => ["'self'", 'data:', 'blob:', 'https:'],
        'frame-src' => ["'self'", 'blob:', 'https:'],
        'connect-src' => ["'self'", 'data:', 'blob:', ...$plateforme, ...$cdn, 'https://*.googleapis.com', 'https://*.google-analytics.com',
            'https://*.analytics.google.com', 'https://www.googletagmanager.com', 'https://www.google.com',
            'https://nominatim.openstreetmap.org', 'https://*.tile.openstreetmap.org', 'https://*.paypal.com'],
        'worker-src' => ["'self'", 'blob:'],
        'object-src' => ["'none'"],
        'base-uri' => ["'self'"],
        'form-action' => ["'self'", ...$plateforme, 'https://*.paypal.com'],
    ],

];
