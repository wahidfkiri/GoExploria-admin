<?php

namespace Vendor\Individuals\Listeners;

use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Log;

/**
 * Liaison sûre d'un compte Google à un compte existant.
 *
 * Quand Google renvoie un e-mail déjà inscrit, on NE connecte PAS la personne :
 * l'identifiant Google est mis en attente dans la session et la personne doit
 * d'abord prouver qu'elle possède le compte (connexion par mot de passe). Ce
 * n'est qu'à cette connexion réussie, et si l'e-mail correspond, qu'on lie.
 */
class LinkPendingGoogleAccount
{
    public const SESSION_KEY = 'individuals.google_link';

    public function handle(Login $event): void
    {
        if (! app()->bound('session')) {
            return;
        }
        $session = app('session');
        $pending = $session->get(self::SESSION_KEY);
        if (! is_array($pending)) {
            return;
        }

        $user = $event->user;
        $session->forget(self::SESSION_KEY);

        $expire = (int) ($pending['expires'] ?? 0);
        if ($expire < time() || strcasecmp((string) $user->email, (string) ($pending['email'] ?? '')) !== 0) {
            return;
        }

        // Ne jamais écraser une liaison existante, ni réutiliser un identifiant déjà pris.
        if (filled($user->google_id) || \App\Models\User::where('google_id', $pending['google_id'])->exists()) {
            return;
        }

        $user->forceFill(['google_id' => $pending['google_id']])->save();
        Log::info('individuals: compte Google lié après connexion par mot de passe', ['user' => $user->id]);
        $session->flash('status', 'Votre compte Google est maintenant lié : vous pourrez vous connecter avec Google.');
    }
}
