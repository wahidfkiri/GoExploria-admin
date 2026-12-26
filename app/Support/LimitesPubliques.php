<?php

namespace App\Support;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Nombre d'envois acceptés par compte connecté, sinon par adresse IP, sur les
 * routes publiques : le chat, dont chaque message consomme le quota de
 * l'IA, et les formulaires ouverts à tous.
 *
 * Derrière un proxy (Cloudflare…), configurer trustProxies : sinon tous les
 * visiteurs partagent la même adresse, donc la même limite.
 */
class LimitesPubliques
{
    public static function enregistrer(): void
    {
        RateLimiter::for('chat-ia', fn (Request $request) => self::limites($request, 10, 60 * 24, 100,
            'Trop de messages envoyés. Patientez un peu avant de réessayer.'));

        // Formulaires, commandes et infolettre : un visiteur, même derrière une
        // adresse partagée, reste loin de ces nombres.
        RateLimiter::for('formulaires-publics', fn (Request $request) => self::limites($request, 10, 60, 40,
            'Trop d\'envois en peu de temps. Patientez quelques minutes avant de réessayer.'));
    }

    /** @return array<int, Limit> */
    private static function limites(Request $request, int $parMinute, int $minutes, int $parPeriode, string $message): array
    {
        $qui = $request->user()?->getAuthIdentifier() ?? $request->ip();
        $refus = fn (Request $request, array $entetes) => self::refuser($request, $message, $entetes);

        return [
            Limit::perMinute($parMinute)->by('minute:' . $qui)->response($refus),
            Limit::perMinutes($minutes, $parPeriode)->by('periode:' . $qui)->response($refus),
        ];
    }

    private static function refuser(Request $request, string $message, array $entetes): Response
    {
        // Formulaire classique : retour à la page, saisie conservée.
        if (! $request->expectsJson() && ! $request->ajax() && $request->hasSession()) {
            return back()->withInput($request->except(['_token', 'password']))
                ->withErrors(['limite' => $message])->with('error', $message);
        }

        return response()->json(['success' => false, 'ok' => false, 'message' => $message], 429, $entetes);
    }
}
