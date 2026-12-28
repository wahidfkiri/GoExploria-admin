<?php

namespace Vendor\Individuals\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Vendor\Individuals\Support\IndividualAccounts as Accounts;

/**
 * Lien de vérification signé et à durée limitée (middleware `signed`).
 * Le hash lie le lien à l'adresse : changer d'e-mail invalide les anciens liens.
 */
class VerificationController extends Controller
{
    public function verify(Request $request, int $id, string $hash)
    {
        $user = User::find($id);

        if (! $user || ! hash_equals(sha1((string) $user->email), $hash)) {
            return redirect()->route('login')->withErrors(['email' => 'Ce lien de vérification n\'est plus valide.']);
        }

        // Le lien ouvert dans une autre session ne connecte personne : il confirme seulement l'adresse.
        if ($request->user() && $request->user()->id !== $user->id) {
            abort(403);
        }

        if (! $user->email_verified_at) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        $profile = Accounts::profileOf($user);

        if (! $request->user()) {
            return redirect()->route('login')->with('status', 'Adresse e-mail confirmée. Connectez-vous pour accéder à votre espace.');
        }

        if ($profile && Accounts::completeIfReady($profile)) {
            return redirect()->route('individuals.register.step', Accounts::STEP_WELCOME);
        }

        return redirect()->route('individuals.register.step', $profile?->onboarding_step ?? Accounts::STEP_PERSONAL)
            ->with('status', 'Adresse e-mail confirmée. Terminez les étapes restantes.');
    }

    public function resend(Request $request)
    {
        $user = $request->user();
        if ($user->email_verified_at) {
            return redirect()->to(\App\Support\PassageEntreprise::atterrissage($user));
        }
        if (! Accounts::isIndividual($user)) {
            abort(403);
        }

        $ok = Accounts::sendVerification($user);

        return back()->with($ok ? 'status' : 'error', $ok
            ? 'Un nouveau lien a été envoyé à ' . $user->email . '.'
            : 'L\'e-mail n\'a pas pu être envoyé. Réessayez dans quelques minutes.');
    }
}
