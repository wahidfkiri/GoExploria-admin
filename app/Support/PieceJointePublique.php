<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Fichiers envoyés par des visiteurs (contact, devis).
 *
 * Rangés hors du dossier public : posés sous /storage, un fichier choisi par un
 * inconnu s'ouvrirait dans le navigateur avec l'adresse du site. Ils ne sortent
 * que par un lien signé, toujours en téléchargement.
 */
final class PieceJointePublique
{
    private const DOSSIER = 'pieces-jointes';

    /**
     * L'extension vient du CONTENU du fichier, jamais du nom donné par le
     * visiteur.
     *
     * @return array{chemin: string, lien: string}|null
     */
    public static function ranger(UploadedFile $fichier, string $sousDossier): ?array
    {
        // Nom borné : le lien complet doit tenir dans une colonne de 191 caractères.
        $base = Str::limit(Str::slug(pathinfo($fichier->getClientOriginalName(), PATHINFO_FILENAME)), 24, '') ?: 'piece-jointe';
        $nom = $base . '-' . Str::random(12) . '.' . ($fichier->extension() ?: 'bin');

        $chemin = $fichier->storeAs(self::DOSSIER . '/' . trim($sousDossier, '/'), $nom, 'local');

        return $chemin ? ['chemin' => $chemin, 'lien' => self::lien($chemin)] : null;
    }

    /**
     * Signature RELATIVE : le lien est enregistré, il doit survivre à un
     * changement de domaine ou au passage de http à https.
     */
    public static function lien(string $chemin): string
    {
        return url(URL::signedRoute('piece-jointe', ['chemin' => Str::after($chemin, self::DOSSIER . '/')], null, false));
    }

    public static function cheminAbsolu(string $chemin): string
    {
        return Storage::disk('local')->path($chemin);
    }

    public static function chemin(string $relatif): string
    {
        return self::DOSSIER . '/' . $relatif;
    }
}
