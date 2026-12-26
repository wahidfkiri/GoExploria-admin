<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * En-têtes de sécurité de toutes les réponses, erreurs comprises (réglages :
 * config/entetes.php). Un en-tête déjà posé par une route est conservé.
 *
 * Les fichiers servis directement par Apache ne passent pas ici : voir
 * public/.htaccess.
 */
class EntetesSecurite
{
    public function handle(Request $request, Closure $next): Response
    {
        $reponse = $next($request);

        $entetes = [
            'X-Content-Type-Options' => 'nosniff',
            // Repli des anciens navigateurs : les autres suivent frame-ancestors.
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(self)',
            'Content-Security-Policy' => 'frame-ancestors ' . implode(' ', config('entetes.cadres_autorises', ["'self'"])),
        ];

        if (config('entetes.csp_rapport') && $this->estHtml($reponse)) {
            $entetes['Content-Security-Policy-Report-Only'] = $this->politique();
        }

        foreach ($entetes as $nom => $valeur) {
            if (! $reponse->headers->has($nom)) {
                $reponse->headers->set($nom, $valeur);
            }
        }

        return $reponse;
    }

    private function estHtml(Response $reponse): bool
    {
        return str_starts_with(strtolower((string) $reponse->headers->get('Content-Type', 'text/html')), 'text/html');
    }

    private function politique(): string
    {
        $directives = [];
        foreach (config('entetes.csp', []) as $directive => $sources) {
            $directives[] = $directive . ' ' . implode(' ', $sources);
        }
        $directives[] = 'report-uri /csp-rapport';

        return implode('; ', $directives);
    }
}
