<?php

namespace Vendor\TravelDestination\Support;

use Illuminate\Support\Facades\Log;

/**
 * Carte d'une destination posée LÀ OÙ LE GABARIT LA VEUT.
 *
 * Jusqu'ici la page de destination imposait sa carte en première position et
 * SUPPRIMAIT l'emplacement que le gabarit avait prévu (le motif
 * `data-gx-destination-map` de landing/index.blade.php) : un gabarit ne
 * pouvait pas la mettre ailleurs, ni l'habiller.
 *
 * Un gabarit qui porte une section
 *
 *     <section ... data-gx-map data-gx-map-moteur="activite"> … </section>
 *
 * reçoit à sa place la carte complète — Leaflet, cascade de destinations,
 * filtres de catégories, grappes et fiche détaillée —, celle-là même que
 * montre une page d'activité. La page n'ajoute alors plus la sienne en tête.
 *
 * ⚠ C'est un CHOIX du gabarit, jamais un changement de comportement : les
 * gabarits qui gardent `data-gx-destination-map` (« Carnet d'Atlas » et toutes
 * les pages enregistrées avant aujourd'hui) continuent de voir la carte en
 * tête de page, exactement comme avant.
 *
 * ⚠ Le balisage rendu vient du paquet des activités
 * (`activities::landing.partials.world-map`) : un seul balisage pour les trois
 * espaces, donc une seule feuille à tenir. Il inclut lui-même `map-scripts` et
 * `map-filter` — la page doit donc cesser de les inclure de son côté, sans
 * quoi le moteur démarrerait deux fois sur le même `#travel-map`.
 */
class CarteDansGabarit
{
    /**
     * Le repère, tel que les gabarits l'écrivent.
     *
     * ⚠ `(?![\w-])` et pas `\b` : sans lui, `data-gx-map-canvas` et
     * `data-gx-map-variante` répondraient aussi, un trait d'union étant une
     * frontière de mot. `data-gx-destination-map` ne contient pas la chaîne et
     * ne risque rien.
     */
    private const MOTIF = '#<section\b(?=[^>]*\bdata-gx-map(?![\w-]))[^>]*>.*?</section>#is';

    /** Le gabarit demande-t-il la carte chez lui ? */
    public static function present(?string $html): bool
    {
        return is_string($html) && $html !== '' && (bool) preg_match(self::MOTIF, $html);
    }

    /**
     * Remplace l'emplacement du gabarit par la vraie carte.
     *
     * Une carte en panne ne doit pas emporter la page : en cas d'échec, le
     * carton d'attente du gabarit reste affiché et la page se rend.
     */
    public static function injecter(?string $html, array $contexte): string
    {
        $html = (string) $html;

        if (! self::present($html)) {
            return $html;
        }

        try {
            $carte = view('activities::landing.partials.world-map', $contexte + [
                // La carte est celle d'UNE destination : « tout remontrer »
                // doit revenir sur elle, pas sur le globe.
                'carteMondiale' => false,
                // Le gabarit ne charge ni Bootstrap ni la feuille d'un thème :
                // la feuille de la carte fournit sa propre grille.
                'carteAutonome' => true,
                'fitToPoints' => false,
                'carteEntete' => null,
            ])->render();
        } catch (\Throwable $e) {
            Log::warning('Carte de destination dans le gabarit : ' . $e->getMessage());

            return $html;
        }

        // preg_replace lirait les « $ » du rendu comme des références
        // arrière : on passe par un rappel.
        return preg_replace_callback(self::MOTIF, fn () => $carte, $html, 1);
    }

    /**
     * Libellés des niveaux, pour les champs que la cascade charge en route.
     *
     * Ils vivent en `protected` dans TravelDestinationController et n'étaient
     * pas passés à la vue : `map-filter` retombait sur une liste vide et les
     * niveaux chargés par l'API sortaient sans intitulé.
     */
    public const LIBELLES_NIVEAUX = [
        'continent' => 'Continent',
        'country' => 'Pays',
        'province' => 'Province',
        'region' => 'Région',
        'secteur' => 'Secteur',
        'city' => 'Ville',
        'arrondissement' => 'Arrondissement',
        'quartier' => 'Quartier',
    ];
}
