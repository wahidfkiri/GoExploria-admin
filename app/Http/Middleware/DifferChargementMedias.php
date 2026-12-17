<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Chargement différé des images et des iframes de la page d'accueil.
 *
 * L'accueil compte plus de 500 balises <img> (méga-menus cachés, carrousels
 * de produits, miniatures YouTube, sections du CMS…) et une dizaine
 * d'iframes YouTube. Sans `loading="lazy"`, le navigateur les téléchargeait
 * TOUTES dès l'ouverture : ~14 Mo d'images et ~250 requêtes avant que la page
 * ne soit « chargée ». Ces balises viennent de dizaines de vues du paquet
 * Welcome et du contenu CMS : une seule passe sur la réponse les couvre
 * toutes, y compris celles à venir.
 *
 * Règles :
 *  - une balise qui porte déjà `loading=` est laissée telle quelle ;
 *  - le héros (`.go-home-hero`, au-dessus de la ligne de flottaison) reste
 *    en chargement immédiat ;
 *  - le contenu des <script>, <style>, <template>, <textarea> et <noscript>
 *    n'est jamais touché : les gabarits HTML écrits dans des chaînes JS
 *    pourraient être cassés par l'ajout de guillemets.
 *
 * Le chargement différé natif ne bloque rien : une image visible à
 * l'affichage part aussitôt, une image dans un panneau caché ou un carrousel
 * hors écran attend d'en avoir besoin.
 */
class DifferChargementMedias
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->isMethod('GET')
            || $response->getStatusCode() !== 200
            || $response instanceof \Symfony\Component\HttpFoundation\StreamedResponse
            || $response instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse
            || ! str_contains((string) $response->headers->get('Content-Type', 'text/html'), 'html')) {
            return $response;
        }

        $content = $response->getContent();

        if (! is_string($content) || $content === '') {
            return $response;
        }

        $response->setContent(self::transformer($content));

        return $response;
    }

    /**
     * Ajoute `loading="lazy"` (et `decoding="async"` aux images) hors du
     * héros et hors des blocs de code. Publique et statique pour être testée
     * sur une page enregistrée.
     */
    public static function transformer(string $html): string
    {
        // Découpe : blocs intouchables (script, style…) et le reste.
        $morceaux = preg_split(
            '~(<(script|style|template|textarea|noscript)\b[^>]*>.*?</\2\s*>)~is',
            $html,
            -1,
            PREG_SPLIT_DELIM_CAPTURE
        );

        if ($morceaux === false) {
            return $html;
        }

        $sortie = '';
        $dansHeros = false;
        $profondeurHeros = 0;

        // PREG_SPLIT_DELIM_CAPTURE donne : texte, bloc, nom de balise, texte…
        for ($i = 0, $n = count($morceaux); $i < $n; $i++) {
            if ($i % 3 === 1) {
                $sortie .= $morceaux[$i];
                continue;
            }
            if ($i % 3 === 2) {
                continue;
            }

            $sortie .= preg_replace_callback(
                '~<(/?)(section|img|iframe)\b([^>]*)>~i',
                function (array $m) use (&$dansHeros, &$profondeurHeros): string {
                    $fermante = $m[1] === '/';
                    $balise = strtolower($m[2]);
                    $attributs = $m[3];

                    if ($balise === 'section') {
                        if ($fermante) {
                            if ($dansHeros && --$profondeurHeros <= 0) {
                                $dansHeros = false;
                            }
                        } elseif ($dansHeros) {
                            $profondeurHeros++;
                        } elseif (preg_match('~class\s*=\s*["\'][^"\']*\bgo-home-hero\b~i', $attributs)) {
                            $dansHeros = true;
                            $profondeurHeros = 1;
                        }

                        return $m[0];
                    }

                    // Guillemets impairs : un « > » dans une valeur d'attribut a
                    // coupé la balise trop tôt ; on n'y touche pas.
                    if ($fermante || $dansHeros
                        || preg_match('~\bloading\s*=~i', $attributs)
                        || substr_count($attributs, '"') % 2 === 1
                        || substr_count($attributs, "'") % 2 === 1) {
                        return $m[0];
                    }

                    $ajout = ' loading="lazy"';
                    if ($balise === 'img' && ! preg_match('~\bdecoding\s*=~i', $attributs)) {
                        $ajout .= ' decoding="async"';
                    }

                    // Balise auto-fermante « <img … /> » : l'ajout passe avant le « / ».
                    if (preg_match('~^(.*?)(\s*/)$~s', $attributs, $a)) {
                        return '<' . $m[2] . $a[1] . $ajout . $a[2] . '>';
                    }

                    return '<' . $m[2] . $attributs . $ajout . '>';
                },
                $morceaux[$i]
            ) ?? $morceaux[$i];
        }

        return $sortie;
    }
}
