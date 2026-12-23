<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Retire des réponses les messages d'erreur destinés aux développeurs.
 *
 * Des centaines de contrôleurs renvoient `$e->getMessage()` : requête SQL, nom
 * de table, chemin du serveur. Le détail part dans le journal, sous une
 * référence donnée à la personne. Les messages rédigés pour elle (« Ce nom est
 * déjà pris ») ne sont pas touchés, et un administrateur voit tout.
 *
 * Posé deux fois dans bootstrap/app.php : sur toutes les routes pour le JSON,
 * et dans le groupe web pour les messages placés en session, qui doivent être
 * corrigés avant que StartSession ne l'enregistre.
 */
class MasquerErreursTechniques
{
    private const CLES_TEXTE = ['message', 'error', 'errors', 'details', 'detail', 'reason'];

    private const CLES_INTERDITES = ['trace', 'exception', 'file', 'line', 'debug'];

    private const TECHNIQUE = '~SQLSTATE|\bSQL:|Stack trace|cURL error|Undefined (?:variable|array key|index|property|offset|method|constant)'
        . '|Call to (?:a member|undefined|private|protected)|must be of type|Argument #\d|Attempt to read property|Trying to access'
        . '|No query results for model|Failed to open stream|Permission denied|Allowed memory|Maximum execution time'
        . '|\.php\b|/(?:var|home|srv|usr|tmp)/|\b[A-Z]:[\\\\/]|\b[A-Z]\w+\\\\[A-Z]\w+~';

    public function handle(Request $request, Closure $next): Response
    {
        $reponse = $next($request);

        if (config('app.debug') || $this->estAdmin($request)) {
            return $reponse;
        }

        if ($reponse instanceof JsonResponse) {
            $this->nettoyerJson($request, $reponse);
        }

        if ($request->hasSession()) {
            $message = $request->session()->get('error');
            if (is_string($message) && $this->estTechnique($message)) {
                $request->session()->put('error', $this->remplacer($request, $message));
            }
        }

        return $reponse;
    }

    private function nettoyerJson(Request $request, JsonResponse $reponse): void
    {
        $donnees = $reponse->getData(true);
        if (! is_array($donnees)) {
            return;
        }

        $echec = $reponse->getStatusCode() >= 400
            || ($donnees['success'] ?? null) === false
            || ($donnees['status'] ?? null) === 'error';
        if (! $echec) {
            return;
        }

        $propres = array_diff_key($donnees, array_flip(self::CLES_INTERDITES));
        foreach (self::CLES_TEXTE as $cle) {
            if (isset($propres[$cle])) {
                $propres[$cle] = $this->nettoyer($request, $propres[$cle]);
            }
        }

        if ($propres !== $donnees) {
            $reponse->setData($propres);
        }
    }

    private function nettoyer(Request $request, mixed $valeur): mixed
    {
        if (is_array($valeur)) {
            return array_map(fn ($v) => $this->nettoyer($request, $v), $valeur);
        }

        return is_string($valeur) && $this->estTechnique($valeur) ? $this->remplacer($request, $valeur) : $valeur;
    }

    private function estTechnique(string $texte): bool
    {
        return preg_match(self::TECHNIQUE, $texte) === 1;
    }

    private function remplacer(Request $request, string $texte): string
    {
        $reference = Str::upper(Str::random(8));
        Log::error("Erreur masquée {$reference}", ['route' => $request->method() . ' ' . $request->path(), 'message' => $texte]);

        return "Une erreur technique est survenue. Référence : {$reference}";
    }

    private function estAdmin(Request $request): bool
    {
        try {
            $user = $request->user();

            return $user !== null && method_exists($user, 'isAdmin') && $user->isAdmin();
        } catch (Throwable) {
            return false;
        }
    }
}
