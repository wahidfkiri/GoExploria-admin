<?php

namespace App\Support;

use Illuminate\Support\Facades\File;

/**
 * Type MIME d'un fichier servi par Laravel. Le contenu ne suffit pas : une
 * feuille de style est vue comme « text/plain », et le navigateur la refuse
 * depuis l'en-tête « nosniff ». L'extension tranche donc pour ces formats.
 */
class TypeFichier
{
    private const PAR_EXTENSION = [
        'css' => 'text/css; charset=UTF-8',
        'js' => 'text/javascript; charset=UTF-8',
        'mjs' => 'text/javascript; charset=UTF-8',
        'json' => 'application/json',
        'map' => 'application/json',
        'svg' => 'image/svg+xml',
        'webp' => 'image/webp',
        'avif' => 'image/avif',
        'woff' => 'font/woff',
        'woff2' => 'font/woff2',
        'ttf' => 'font/ttf',
        'otf' => 'font/otf',
    ];

    public static function pour(string $chemin): string
    {
        return self::PAR_EXTENSION[strtolower(pathinfo($chemin, PATHINFO_EXTENSION))]
            ?? (File::mimeType($chemin) ?: 'application/octet-stream');
    }
}
