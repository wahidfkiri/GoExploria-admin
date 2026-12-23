<?php

namespace App\Http\Controllers;

use App\Support\PieceJointePublique;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Télécharge une pièce jointe de visiteur, avec le lien signé reçu par l'équipe. */
class PieceJointeController extends Controller
{
    public function __invoke(Request $request, string $chemin)
    {
        abort_unless($request->hasValidSignature(false), 403, 'Lien non valide.');

        $fichier = PieceJointePublique::chemin($chemin);
        abort_if(str_contains($chemin, '..') || ! Storage::disk('local')->exists($fichier), 404);

        return Storage::disk('local')->download($fichier, basename($fichier), [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
