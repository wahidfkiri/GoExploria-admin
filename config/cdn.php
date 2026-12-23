<?php

/*
 * Serveurs de fichiers (upload.goexploriabusiness.com et thèmes).
 *
 * ⚠ Ces réglages se lisent avec config('cdn.…'), jamais avec env() : après
 * `php artisan config:cache`, env() ne lit plus le fichier .env en dehors du
 * dossier config/ et rendrait une valeur vide.
 */
return [
    'enabled' => filter_var(env('CDN_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
    'url' => env('CDN_URL', 'https://upload.goexploriabusiness.com'),

    'theme' => [
        'enabled' => filter_var(env('THEME_CDN_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'url' => env('THEME_CDN_URL', 'https://goexploriabusiness.com'),
        'key' => env('THEME_CDN_API_KEY'),
        'secret' => env('THEME_CDN_API_SECRET'),
        'timeout' => (int) env('THEME_CDN_TIMEOUT', 60),
        'retry_times' => (int) env('THEME_CDN_RETRY_TIMES', 3),
    ],

    // Clés attendues par CE site quand l'administration lui envoie un fichier.
    'reception' => [
        'key' => env('API_KEY'),
        'secret' => env('API_SECRET'),
    ],
];
