<?php

namespace Vendor\Individuals\Http\Middleware;

use App\Support\PassageEntreprise;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Vendor\Individuals\Support\IndividualAccounts;

/**
 * Réserve /app aux comptes particuliers actifs. Un compte désactivé ou
 * suspendu par la modération est déconnecté.
 */
class EnsureIndividual
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if (! IndividualAccounts::isIndividual($user)) {
            if (PassageEntreprise::concerne($user)) {
                return redirect()->route('espace-entreprise');
            }
            abort(403, 'Cet espace est réservé aux comptes particuliers.');
        }

        $profile = IndividualAccounts::profileOf($user);

        if (! $user->is_active || ! $profile || $profile->moderation_status !== 'active') {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'email' => 'Votre compte est suspendu. Contactez le support Go Exploria.',
            ]);
        }

        $request->attributes->set('individualProfile', $profile);

        return $next($request);
    }
}
