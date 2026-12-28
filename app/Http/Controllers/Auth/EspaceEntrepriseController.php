<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\PassageEntreprise;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Passage d'un compte entreprise vers son espace, dans l'administration. */
class EspaceEntrepriseController extends Controller
{
    public function entrer(Request $request)
    {
        $user = $request->user();
        if (! PassageEntreprise::concerne($user)) {
            return redirect()->to(PassageEntreprise::atterrissage($user));
        }

        $request->session()->put(PassageEntreprise::SESSION, true);

        return redirect()->away(PassageEntreprise::urlDEntree($user));
    }

    public function deconnecter(Request $request)
    {
        $user = $request->session()->get(PassageEntreprise::SESSION) ? $request->user() : null;
        Auth::logout();

        if (! $user) {
            return redirect('/login');
        }

        // La session de l'administration se ferme aussi, puis renvoie à la connexion du site.
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->away(PassageEntreprise::urlDeSortie($user));
    }

    /** Déconnexion demandée dans l'administration : la session d'ici se ferme aussi. */
    public function sortir(Request $request, string $jeton)
    {
        $user = PassageEntreprise::disponible() ? PassageEntreprise::consommer($jeton, PassageEntreprise::SORTIE) : null;

        if ($user && Auth::id() === $user->getKey()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return redirect('/login');
    }
}
