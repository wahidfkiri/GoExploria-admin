<?php

namespace Vendor\Individuals\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use Vendor\Individuals\Listeners\LinkPendingGoogleAccount;
use Vendor\Individuals\Support\IndividualAccounts as Accounts;

/**
 * Connexion / inscription avec Google.
 *
 * Règles de sécurité :
 *  1. Un compte déjà lié (google_id) se connecte directement.
 *  2. E-mail déjà inscrit mais non lié : PAS de connexion automatique. La
 *     liaison est mise en attente et appliquée après une connexion par mot de
 *     passe au même compte (LinkPendingGoogleAccount).
 *  3. E-mail inconnu : création d'un compte particulier ; l'e-mail est marqué
 *     vérifié seulement si Google l'affirme (email_verified).
 * Aucun jeton Google n'est conservé : seuls l'identifiant, l'e-mail, le nom et
 * la photo sont lus, une fois.
 */
class GoogleController extends Controller
{
    public function redirect(Request $request)
    {
        if (! $this->configured()) {
            return redirect()->route('login')->withErrors(['email' => 'La connexion Google n\'est pas disponible pour le moment.']);
        }

        if ($request->filled('intent')) {
            $request->session()->put('individuals.google_intent', $request->query('intent') === 'register' ? 'register' : 'login');
        }

        return Socialite::driver('google')->scopes(['openid', 'profile', 'email'])->redirect();
    }

    public function callback(Request $request)
    {
        if (! $this->configured()) {
            return redirect()->route('login');
        }

        try {
            $google = Socialite::driver('google')->user();
        } catch (\Throwable $e) {
            Log::warning('individuals: retour Google refusé', ['error' => $e->getMessage()]);

            return redirect()->route('login')->withErrors(['email' => 'Échec de l\'authentification Google. Veuillez réessayer.']);
        }

        $raw = (array) ($google->user ?? []);
        $email = mb_strtolower(trim((string) $google->getEmail()));
        $verified = filter_var($raw['email_verified'] ?? $raw['verified_email'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $googleId = (string) $google->getId();

        if ($email === '' || $googleId === '') {
            return redirect()->route('login')->withErrors(['email' => 'Google n\'a pas transmis d\'adresse e-mail.']);
        }

        // 1. Compte déjà lié.
        if ($user = User::where('google_id', $googleId)->first()) {
            return $this->login($request, $user);
        }

        // 2. E-mail existant non lié : preuve de possession exigée.
        if (User::whereRaw('LOWER(email) = ?', [$email])->exists()) {
            if ($verified) {
                $request->session()->put(LinkPendingGoogleAccount::SESSION_KEY, [
                    'google_id' => $googleId,
                    'email' => $email,
                    'expires' => time() + 900,
                ]);
            }

            return redirect()->route('login')->with('status',
                'Un compte existe déjà avec l\'adresse ' . $email . '. Connectez-vous avec votre mot de passe'
                . ($verified ? ' : votre compte Google y sera lié automatiquement.' : '.'));
        }

        // 3. Nouveau compte particulier.
        $user = Accounts::createFromGoogle([
            'id' => $googleId,
            'email' => $email,
            'name' => $google->getName(),
            'first_name' => $raw['given_name'] ?? null,
            'last_name' => $raw['family_name'] ?? null,
            'avatar' => $google->getAvatar(),
            'verified' => $verified,
        ], $request->session()->get('individuals.utm', []));

        Auth::login($user, true);
        $request->session()->regenerate();
        $request->session()->forget('individuals.google_intent');

        // Compléter les informations manquantes : retour à l'étape 1 pour vérifier nom/prénom.
        return redirect()->route('individuals.register.step', Accounts::STEP_ACCOUNT)
            ->with('status', 'Votre compte Google est connecté. Vérifiez vos informations puis continuez.');
    }

    private function login(Request $request, User $user)
    {
        if (! $user->is_active) {
            return redirect()->route('login')->withErrors(['email' => 'Votre compte est désactivé.']);
        }

        Auth::login($user, true);
        $request->session()->regenerate();

        return Accounts::isIndividual($user)
            ? redirect()->route('app.home')
            : redirect()->route('dashboard');
    }

    private function configured(): bool
    {
        return class_exists(Socialite::class)
            && filled(config('services.google.client_id'))
            && filled(config('services.google.client_secret'))
            && filled(config('services.google.redirect'));
    }
}
