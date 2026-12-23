<?php

/**
 * Banc de la recherche tolérante. Lancer : php scripts/banc-recherche.php
 * Aucune base : on vérifie la lecture de la frappe et les notes.
 */
require __DIR__ . '/../vendor/autoload.php';

use App\Support\RechercheIntelligente as R;

$ko = 0;
$n = 0;
$verifier = function (string $quoi, bool $ok) use (&$ko, &$n) {
    $n++;
    if (!$ok) {
        $ko++;
    }
    echo $ok ? 'OK   ' : 'KO   ', $quoi, "\n";
};
$note = fn (string $q, string $nom, string $autour = '') => (new R($q))->noter('| ' . R::normaliser($nom) . ' |', $autour === '' ? '' : ' ' . R::normaliser($autour) . ' ');

foreach ([
    ['montreal', 'Montréal'], ['MONTRÉAL', 'Montreal'], ['baie st paul', 'Baie-Saint-Paul'], ['Baie-Saint-Paul', 'Gîtes Baie-St-Paul'],
    ['  paul   baie  ', 'Baie-Saint-Paul'], ['baiesaintpaul', 'Baie-Saint-Paul'], ["l'isle", 'L’Isle-Verte'], ['ile d’orléans', "Île d'Orléans"],
    ['resto', 'Restaurant du Port'], ['campings', 'Camping Amqui'], ['3 rivières', 'Trois-Rivières'], ['oeufs', 'Œufs du jour'],
    ['goexploria', 'Go Exploria'], ['états-unis', 'United States'], ['chalet à louer', 'Chalets à louer'],
] as [$q, $nom]) {
    $verifier("« $q » trouve « $nom »", $note($q, $nom) > 0);
}
foreach ([['%%', 'Montréal'], ['_', 'Montréal'], ['', 'Montréal'], ['a&', 'Montréal'], ['états unis', 'Saint-Usage'], ['montréal hôtel', 'Montréal']] as [$q, $nom]) {
    $verifier("« $q » ne trouve pas « $nom »", $note($q, $nom) == 0);
}
$verifier('la ville voisine compte', $note('resto charlevoix', 'Restaurant du Port', 'Charlevoix') > 0);
$verifier('nom exact avant nom plus long', $note('paris', 'Paris') > $note('paris', 'Paris Yum'));
$verifier('mot exact avant synonyme', $note('hotel', 'Hôtel Bleu') > $note('hotel', 'Auberge Bleue'));

$vocabulaire = ['montreal' => 900, 'charlevoix' => 200, 'montrell' => 1, 'quebec' => 800];
foreach (['montrael' => 'montreal', 'charlevoi' => 'charlevoix', 'restorant' => 'restaurant', 'motoniege quebec' => 'motoneige quebec'] as $q => $attendu) {
    $verifier("« $q » → « $attendu »", (new R($q))->corriger($vocabulaire) === $attendu);
}
$verifier('un mot connu n’est pas corrigé', (new R('quebec'))->corriger($vocabulaire) === null);
$verifier('un mot sans voisin n’est pas corrigé', (new R('xqzwvkj'))->corriger($vocabulaire) === null);

$copies = ['packages/vendor/welcome/src/resources/js', 'packages/vendor/home-v2/src/resources/js', 'public/js/welcome', 'public/js/home-v2'];
$verifier('les 4 copies de search-bar.js sont identiques', count(array_unique(array_map(fn ($d) => md5_file(__DIR__ . "/../$d/search-bar.js"), $copies))) === 1);

echo "\n", $n - $ko, "/$n\n";
exit($ko ? 1 : 0);
