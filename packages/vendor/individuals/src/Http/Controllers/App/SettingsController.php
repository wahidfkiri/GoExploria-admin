<?php

namespace Vendor\Individuals\Http\Controllers\App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Vendor\Individuals\Support\IndividualAccounts;

class SettingsController extends AppController
{
    public function edit(Request $request)
    {
        return $this->view($request, 'individuals::app.settings', [
            'prefs' => array_merge(config('individuals.notification_defaults'), $this->profile($request)->notification_preferences ?? []),
        ]);
    }

    /** Changer d'e-mail : mot de passe exigé, puis nouvelle vérification. */
    public function email(Request $request)
    {
        $user = $request->user();
        $profile = $this->profile($request);

        if (filled($user->google_id) && ! $profile->has_password) {
            return back()->withErrors(['email' => 'Définissez d\'abord un mot de passe pour changer l\'adresse d\'un compte créé avec Google.']);
        }

        $data = $request->validate([
            'email' => ['required', 'email:rfc', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'current_password' => ['required', 'current_password'],
        ], ['current_password.current_password' => 'Mot de passe incorrect.']);

        $email = mb_strtolower(trim($data['email']));
        if ($email === $user->email) {
            return back()->with('status', 'Adresse inchangée.');
        }

        // L'ancienne liaison Google ne correspond plus à la nouvelle adresse.
        $user->forceFill(['email' => $email, 'email_verified_at' => null, 'google_id' => null])->save();
        IndividualAccounts::sendVerification($user);

        return back()->with('status', 'Adresse modifiée. Un lien de confirmation a été envoyé à ' . $email . '.');
    }

    public function password(Request $request)
    {
        $user = $request->user();
        $profile = $this->profile($request);

        $rules = ['password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()]];
        if ($profile->has_password) {
            $rules['current_password'] = ['required', 'current_password'];
        }
        $request->validate($rules, ['current_password.current_password' => 'Mot de passe actuel incorrect.']);

        $user->forceFill(['password' => Hash::make($request->input('password'))])->save();
        $profile->has_password = true;
        $profile->save();

        // Déconnecte les autres sessions ouvertes avec l'ancien mot de passe.
        Auth::logoutOtherDevices($request->input('password'));

        return back()->with('status', 'Mot de passe mis à jour.');
    }

    public function notifications(Request $request)
    {
        $keys = array_keys(config('individuals.notification_defaults'));
        $prefs = [];
        foreach ($keys as $k) {
            $prefs[$k] = $request->boolean('notify.' . $k);
        }
        $profile = $this->profile($request);
        $profile->notification_preferences = $prefs;
        $profile->save();

        return back()->with('status', 'Préférences de notification enregistrées.');
    }

    public function privacy(Request $request)
    {
        $data = $request->validate([
            'visibility' => ['required', Rule::in(['public', 'private'])],
            'allow_contact' => ['nullable', 'boolean'],
        ]);
        $profile = $this->profile($request);
        $profile->visibility = $data['visibility'];
        $profile->allow_contact = $request->boolean('allow_contact');
        $profile->save();

        return back()->with('status', 'Paramètres de confidentialité enregistrés.');
    }

    /** Suppression définitive : mot de passe, ou saisie de « SUPPRIMER » pour un compte Google sans mot de passe. */
    public function destroy(Request $request)
    {
        $user = $request->user();
        $profile = $this->profile($request);

        if ($profile->has_password) {
            $request->validate(['current_password' => ['required', 'current_password']], [
                'current_password.current_password' => 'Mot de passe incorrect.',
            ]);
        } else {
            $request->validate(['confirm' => ['required', Rule::in(['SUPPRIMER'])]], [
                'confirm.in' => 'Tapez SUPPRIMER pour confirmer.',
            ]);
        }

        Auth::logout();
        IndividualAccounts::deleteAccount($user);
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/')->with('status', 'Votre compte et vos contenus ont été supprimés.');
    }
}
