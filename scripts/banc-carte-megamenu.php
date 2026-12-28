<?php
/**
 * Banc : les deux greffes posées dans les gabarits de destination.
 *
 *   - CarteDansGabarit : reconnait-il la section d'attente, et seulement elle ?
 *   - MegaMenuActivites : remplit-il le bon corps, et rien d'autre ?
 *
 * Ecrit sans Laravel : les deux classes n'ont besoin que de `e()` et, pour
 * les chemins d'erreur, de la facade Log — qui n'est pas atteinte ici.
 *
 * Usage : php scripts/banc-carte-megamenu.php
 */

if (! function_exists('e')) {
    function e($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
}

require __DIR__ . '/../packages/vendor/travel_destination/src/Support/CarteDansGabarit.php';
require __DIR__ . '/../packages/vendor/travel_destination/src/Support/MegaMenuActivites.php';

use Vendor\TravelDestination\Support\CarteDansGabarit;
use Vendor\TravelDestination\Support\MegaMenuActivites;

$ok = 0;
$ko = 0;

function verifier($libelle, $attendu, $obtenu)
{
    global $ok, $ko;
    $pareil = $attendu === $obtenu;
    $pareil ? $ok++ : $ko++;
    printf("%-6s %-62s %s\n",
        $pareil ? 'ok' : 'ECHEC',
        $libelle,
        $pareil ? '' : 'attendu ' . var_export($attendu, true) . ', obtenu ' . var_export($obtenu, true));
}

/* ---------------------------------------------------------------- */
/* CarteDansGabarit : le repere                                      */
/* ---------------------------------------------------------------- */
echo "--- Repere de la carte ---\n";

verifier('la section d\'attente est reconnue', true, CarteDansGabarit::present(
    '<div><section class="x-carte" id="carte" data-gx-map data-gx-map-moteur="activite"><p>a</p></section></div>'));

verifier('l\'attribut sur un ENFANT ne compte pas', false, CarteDansGabarit::present(
    '<section class="x"><div data-gx-map></div></section>'));

// ⚠ Le piege qui a motive `(?![\w-])` : un trait d'union est une frontiere
// de mot, donc `\bdata-gx-map\b` repondait a ces deux-la.
verifier('data-gx-map-canvas ne compte pas', false, CarteDansGabarit::present(
    '<section class="x" data-gx-map-canvas></section>'));
verifier('data-gx-map-variante seul ne compte pas', false, CarteDansGabarit::present(
    '<section class="x" data-gx-map-variante="section"></section>'));
verifier('data-gx-destination-map ne compte pas', false, CarteDansGabarit::present(
    '<section class="x" data-gx-destination-map></section>'));

verifier('une page sans carte est laissee telle quelle', '<p>rien</p>',
    CarteDansGabarit::injecter('<p>rien</p>', []));

verifier('la chaine vide ne casse pas', false, CarteDansGabarit::present(''));
verifier('null ne casse pas', false, CarteDansGabarit::present(null));

/* ---------------------------------------------------------------- */
/* MegaMenuActivites                                                 */
/* ---------------------------------------------------------------- */
echo "\n--- Mega-menu des activites ---\n";

$gabarit = '<section class="x-destmenu" data-gx-destmenu>'
    . '<h2>Les activites</h2>'
    . '<div class="gx-dmm" data-gx-destmenu-corps><ul class="gx-dmm-barre"><li>DEMO</li></ul></div>'
    . '</section><p>la suite</p>';

$donnees = ['total' => 3, 'groupes' => [
    [
        'nom' => 'Québec', 'url' => '/travel-destination/city/12/quebec',
        'image' => '/storage/d.jpg', 'niveau' => 'Ville', 'courante' => true, 'nombre' => 2,
        'categories' => [[
            'nom' => 'Plein air', 'lien' => '/categories/plein-air',
            'image' => null, 'icone' => 'fas fa-person-hiking',
            'activites' => [
                ['nom' => 'Kayak de rivière', 'url' => '/activity/kayak', 'image' => '/storage/a.jpg'],
                ['nom' => 'Randonnée & "montagne"', 'url' => '/activity/rando', 'image' => null],
            ],
        ]],
    ],
    [
        'nom' => 'La vallée', 'url' => '/travel-destination/secteur/4/vallee',
        'image' => null, 'niveau' => 'Secteur', 'courante' => false, 'nombre' => 0,
        'categories' => [],
    ],
]];

$rendu = MegaMenuActivites::injecter($gabarit, $donnees);

verifier('la demonstration est remplacee', false, str_contains($rendu, 'DEMO'));
verifier('ce qui suit la section est intact', true, str_contains($rendu, '<p>la suite</p>'));
verifier('le titre du gabarit est intact', true, str_contains($rendu, '<h2>Les activites</h2>'));
verifier('le corps garde son repere', true, str_contains($rendu, 'data-gx-destmenu-corps'));
verifier('deux destinations', 2, substr_count($rendu, 'class="gx-dmm-entree'));
verifier('la destination courante est marquee', 1, substr_count($rendu, 'gx-dmm-onglet-ici'));
// ⚠ Le compteur a ete remplace par un chevron : un nombre n'apprenait rien
// au visiteur, une fleche dit qu'il y a un panneau a ouvrir.
verifier('aucun compteur d\'activites', false, str_contains($rendu, 'gx-dmm-onglet-nb'));
verifier('un chevron par destination depliable', 2,
    substr_count($rendu, 'gx-dmm-onglet-fleche'));
verifier('une destination sans categorie n\'a pas de panneau', 1,
    substr_count($rendu, 'gx-dmm-entree-seule'));
verifier('un seul panneau', 1, substr_count($rendu, 'class="gx-dmm-panneau"'));
verifier('l\'icone de categorie est posee', true, str_contains($rendu, 'fas fa-person-hiking'));
verifier('sans image, la vignette n\'est PAS rendue', 1, substr_count($rendu, 'gx-dmm-act-img'));
verifier('sans image de destination, pas de balise cassee', 1, substr_count($rendu, 'gx-dmm-onglet-img'));

// ⚠ Les noms viennent de la base : un guillemet non echappe casserait
// l'attribut alt et, avec lui, tout le balisage qui suit.
verifier('les guillemets d\'un nom sont echappes', true,
    str_contains($rendu, 'Randonnée &amp; &quot;montagne&quot;'));

verifier('sans groupe, la demonstration RESTE', true,
    str_contains(MegaMenuActivites::injecter($gabarit, ['total' => 0, 'groupes' => []]), 'DEMO'));
verifier('sans donnees du tout, la demonstration RESTE', true,
    str_contains(MegaMenuActivites::injecter($gabarit, null), 'DEMO'));
verifier('une page sans repere est laissee telle quelle', '<p>rien</p>',
    MegaMenuActivites::injecter('<p>rien</p>', $donnees));

// Le corps peut etre n'importe quelle balise : le motif retient la sienne.
$autre = '<div data-gx-destmenu><nav-ish></nav-ish><ul data-gx-destmenu-corps><li>DEMO</li></ul></div>';
$r2 = MegaMenuActivites::injecter($autre, $donnees);
verifier('le corps peut etre un <ul>', true,
    str_contains($r2, '<ul data-gx-destmenu-corps>') && str_contains($r2, '</ul>'));
verifier('le <ul> porteur n\'est pas referme trop tot', false, str_contains($r2, 'DEMO'));

echo "\n$ok verification(s) reussie(s), $ko echec(s).\n";
exit($ko ? 1 : 0);
