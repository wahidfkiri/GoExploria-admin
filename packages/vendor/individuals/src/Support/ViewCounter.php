<?php

namespace Vendor\Individuals\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Statistiques de vues : une vue par visiteur, par contenu et par jour.
 * Le visiteur est identifié par un hachage (IP + navigateur + clé de l'app),
 * l'IP n'est jamais stockée. Les robots et le propriétaire ne comptent pas.
 */
class ViewCounter
{
    public static function record(Request $request, int $ownerUserId, string $subjectType, int $subjectId): bool
    {
        if ($request->user()?->id === $ownerUserId || self::isBot($request)) {
            return false;
        }

        $hash = hash('sha256', $request->ip() . '|' . $request->userAgent() . '|' . config('app.key'));

        $inserted = DB::table('individual_view_stats')->insertOrIgnore([
            'owner_user_id' => $ownerUserId,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'visitor_hash' => $hash,
            'viewed_on' => now()->toDateString(),
            'created_at' => now(),
        ]);

        return $inserted > 0;
    }

    public static function visitorHash(Request $request): string
    {
        return hash('sha256', $request->ip() . '|' . config('app.key'));
    }

    private static function isBot(Request $request): bool
    {
        $ua = strtolower((string) $request->userAgent());

        return $ua === '' || (bool) preg_match('/bot|crawl|spider|slurp|preview|facebookexternalhit|headless/', $ua);
    }

    /** Vues par jour sur N jours (pour le graphique du tableau de bord). */
    public static function daily(int $ownerUserId, int $days = 30): array
    {
        $since = now()->subDays($days - 1)->toDateString();
        $rows = DB::table('individual_view_stats')
            ->selectRaw('viewed_on, subject_type, COUNT(*) as total')
            ->where('owner_user_id', $ownerUserId)
            ->where('viewed_on', '>=', $since)
            ->groupBy('viewed_on', 'subject_type')
            ->get();

        $serie = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $serie[now()->subDays($i)->toDateString()] = ['profile' => 0, 'post' => 0, 'video' => 0];
        }
        foreach ($rows as $r) {
            $jour = substr((string) $r->viewed_on, 0, 10);
            if (isset($serie[$jour][$r->subject_type])) {
                $serie[$jour][$r->subject_type] = (int) $r->total;
            }
        }

        return $serie;
    }
}
