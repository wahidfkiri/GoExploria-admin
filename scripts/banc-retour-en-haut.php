<?php
/*
 * Banc du bouton « retour en haut ».
 *
 * Ce qu'il tient :
 *   1. les cinq vues touchees compilent (Blade -> PHP -> `php -l`) ;
 *   2. les quatre pages de gabarit du site public rendent le composant
 *      commun, et une seule fois ;
 *   3. aucune d'elles ne rend l'ancien ButtonTop en plus — le doublon
 *      mesure en ligne sur /company/16533 ne peut pas revenir ;
 *   4. le composant garde ce qui le rend posable partout : SVG en ligne
 *      (aucune dependance a Font Awesome), @once, garde-fou d'iframe ;
 *   5. aucune directive Blade egaree dans ses commentaires — un `@unless`
 *      cite dans un commentaire JS est compile quand meme, et casse la vue.
 *
 * Lancement :  php scripts/banc-retour-en-haut.php
 */

$racine = dirname(__DIR__);

$ok = 0;
$ko = 0;

function verifier(string $libelle, $attendu, $obtenu): void
{
    global $ok, $ko;

    if ($attendu === $obtenu) {
        $ok++;
        printf(" OK   %-64s %s\n", $libelle, var_export($obtenu, true));
    } else {
        $ko++;
        printf("ECHEC %-64s attendu %s, obtenu %s\n",
            $libelle, var_export($attendu, true), var_export($obtenu, true));
    }
}

/* ── Le composant lui-meme ───────────────────────────────────────────── */

$composant = $racine . '/packages/vendor/cms/src/Views/web/fallback/partials/landing-back-to-top.blade.php';
$src = file_get_contents($composant);

verifier('le composant existe', true, is_string($src) && $src !== '');
verifier('icone en SVG, pas en Font Awesome', true,
    str_contains($src, '<svg') && ! str_contains($src, 'fa-arrow-up'));
verifier('feuille et script poses une seule fois (@once)', 1, substr_count($src, '@once'));
verifier('@once referme', 1, substr_count($src, '@endonce'));
verifier('garde-fou d iframe', true, str_contains($src, 'window.self !== window.top'));
verifier('le bouton se retire dans une iframe', true, str_contains($src, 'button.remove()'));
verifier('z-index au-dessus des gabarits (max 20)', true, str_contains($src, 'z-index: 9998'));
verifier('clic ramene en haut en douceur', true, str_contains($src, "behavior: 'smooth'"));

/* ⚠ Le degagement de la banniere publicitaire doit figurer dans CHAQUE regle
   qui ecrit `bottom`. La requete mediatique mobile reecrit la propriete en
   entier : sans la variable, le degagement etait perdu sous 992 px, et le
   bouton se retrouvait 84 px A L'INTERIEUR de la banniere — mesure a 375 px
   de large sur les gabarits Poudreuse, Brasero et Nocturne, alors que tout
   etait juste sur grand ecran. */
preg_match_all('~bottom\s*:\s*calc\(([^;]*)\);~', $src, $m);
$sansDegagement = array_values(array_filter(
    $m[1] ?? [],
    static fn ($calcul) => ! str_contains($calcul, '--cms-btt-degagement')
));
verifier('chaque `bottom` reprend le degagement de la banniere', [], $sansDegagement);
verifier('au moins deux regles de `bottom` (base + mobile)', true, count($m[1] ?? []) >= 2);
verifier('le degagement se mesure et ne se code pas en dur', true,
    str_contains($src, 'getBoundingClientRect().height'));
verifier('la banniere reduite rend sa place', true, str_contains($src, 'is-reduit'));
verifier('libelle lisible par un lecteur d ecran', true, str_contains($src, 'aria-label="Retour en haut"'));

// ⚠ Une directive citee dans un commentaire JS est compilee quand meme : Blade
// ne lit pas le JavaScript. `@unless` sans `@endunless` = ParseError a l'execution.
$egarees = [];
foreach (['@unless', '@if', '@foreach', '@endif', '@section', '@extends'] as $directive) {
    if (str_contains($src, $directive)) {
        $egarees[] = $directive;
    }
}
verifier('aucune directive Blade egaree dans les commentaires', [], $egarees);

/* ── Les hotes ───────────────────────────────────────────────────────── */

$hotes = [
    'page d activite'   => 'packages/vendor/activities/src/Views/landing/activity-page.blade.php',
    'page de destination' => 'packages/vendor/travel_destination/src/Views/landing/index.blade.php',
    'page de categorie' => 'packages/vendor/home-v2/src/resources/views/home-v2/pages/category-page.blade.php',
    'shell etablissement' => 'packages/vendor/cms/src/Views/web/embed/platform-shell.blade.php',
];

foreach ($hotes as $nom => $relatif) {
    $texte = file_get_contents($racine . '/' . $relatif);

    verifier($nom . ' : rend le composant', 1,
        substr_count($texte, 'landing-back-to-top'));

    // Le bouton est `fixed` : il doit venir APRES le contenu, sinon un
    // gabarit qui ouvre un calque passerait devant lui.
    $pos = strpos($texte, 'landing-back-to-top');
    $fin = strripos($texte, '</body>');
    verifier($nom . ' : pose avant la fin du body', true, $pos !== false && $fin !== false && $pos < $fin);
}

/* ── Le doublon ne revient pas ───────────────────────────────────────── */

$pied = file_get_contents($racine . '/packages/vendor/cms/src/Views/web/embed/partials/platform-footer.blade.php');
verifier('le pied du shell ne rend plus ButtonTop', 0,
    substr_count($pied, "@includeIf('home-v2.components.ButtonTop')"));
verifier('le pied du shell garde le Footer', 1,
    substr_count($pied, "@includeIf('home-v2.components.Footer')"));

/* ── Compilation ─────────────────────────────────────────────────────── */

$compilateur = null;
$autoload = $racine . '/vendor/autoload.php';

if (is_file($autoload)) {
    require $autoload;

    $fichiers = new Illuminate\Filesystem\Filesystem();
    $cache = sys_get_temp_dir() . '/banc-retour-en-haut-' . getmypid();
    @mkdir($cache, 0777, true);
    $compilateur = new Illuminate\View\Compilers\BladeCompiler($fichiers, $cache);
}

verifier('compilateur Blade disponible', true, $compilateur !== null);

if ($compilateur !== null) {
    $aCompiler = array_merge(
        ['composant' => 'packages/vendor/cms/src/Views/web/fallback/partials/landing-back-to-top.blade.php',
         'pied du shell' => 'packages/vendor/cms/src/Views/web/embed/partials/platform-footer.blade.php'],
        $hotes
    );

    foreach ($aCompiler as $nom => $relatif) {
        $php = $compilateur->compileString(file_get_contents($racine . '/' . $relatif));

        $tmp = tempnam(sys_get_temp_dir(), 'blade') . '.php';
        file_put_contents($tmp, $php);

        $sortie = [];
        $code = 0;
        exec('php -l ' . escapeshellarg($tmp) . ' 2>&1', $sortie, $code);
        @unlink($tmp);

        verifier($nom . ' : compile sans erreur', 0, $code);
    }
}

printf("\n%d controles, %d echec%s\n", $ok + $ko, $ko, $ko > 1 ? 's' : '');
exit($ko === 0 ? 0 : 1);
