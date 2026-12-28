<?php

namespace Vendor\Individuals\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Vendor\Individuals\Support\IndividualAccounts;

/**
 * Un compte dont l'inscription n'est pas terminée (étapes manquantes ou
 * e-mail non vérifié) est renvoyé à l'étape où il s'est arrêté.
 * À placer après `individual`.
 */
class EnsureOnboarded
{
    public function handle(Request $request, Closure $next)
    {
        $profile = $request->attributes->get('individualProfile')
            ?? IndividualAccounts::profileOf($request->user());

        if ($profile && ! $profile->onboarding_completed_at) {
            if (IndividualAccounts::completeIfReady($profile)) {
                // Compte entreprise : il vient de quitter l'espace des particuliers.
                return $profile->isBusiness()
                    ? redirect()->route('individuals.register.step', IndividualAccounts::STEP_WELCOME)
                    : $next($request);
            }

            $step = min(max(1, (int) $profile->onboarding_step), IndividualAccounts::STEP_VERIFY);

            return redirect()->route('individuals.register.step', $step)
                ->with('status', 'Terminez votre inscription pour accéder à votre espace.');
        }

        return $next($request);
    }
}
