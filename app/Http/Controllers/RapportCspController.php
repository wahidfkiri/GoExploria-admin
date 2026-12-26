<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Reçoit les rapports de la CSP (mode rapport, rien n'est bloqué) et note dans
 * storage/logs/csp-*.log chaque source inconnue, une fois par jour et par page.
 *
 * L'adresse est publique et le contenu vient du navigateur : tout est raccourci,
 * et les paramètres d'adresse, qui peuvent être personnels, sont retirés.
 */
class RapportCspController extends Controller
{
    private const TAILLE_MAX = 16384;

    public function __invoke(Request $request): Response
    {
        $corps = $request->getContent();
        $rapport = strlen($corps) <= self::TAILLE_MAX ? (json_decode($corps, true)['csp-report'] ?? null) : null;

        if (is_array($rapport)) {
            $directive = $rapport['effective-directive'] ?? $rapport['violated-directive'] ?? '';
            $ligne = [
                'directive' => is_string($directive) ? mb_substr(strtok($directive, ' ') ?: '', 0, 40) : '',
                'source' => $this->adresse($rapport['blocked-uri'] ?? ''),
                'page' => $this->adresse($rapport['document-uri'] ?? ''),
            ];

            if ($ligne['directive'] !== '' && Cache::add('csp:' . sha1(implode('|', $ligne)), 1, now()->addDay())) {
                Log::channel('csp')->info('CSP', $ligne);
            }
        }

        return response()->noContent();
    }

    /** « https://hote/chemin », ou le mot-clé du navigateur (inline, eval, data…). */
    private function adresse(mixed $valeur): string
    {
        if (! is_string($valeur)) {
            return '';
        }

        return mb_substr(mb_scrub(strtok($valeur, '?#') ?: ''), 0, 200);
    }
}
