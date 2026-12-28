<?php
/**
 * Banc : compile des vues Blade et passe le PHP produit au lint.
 *
 * Ecrit parce qu'une faute de structure (@if sans @endif, directive mal
 * fermee) ne se voit qu'au rendu de la page, donc en production. Ici elle
 * sort en une seconde, sans base de donnees ni serveur.
 *
 * Usage : php scripts/banc-blade.php chemin/vue.blade.php [...]
 */
require __DIR__ . '/../vendor/autoload.php';

$compilateur = new Illuminate\View\Compilers\BladeCompiler(
    new Illuminate\Filesystem\Filesystem(),
    sys_get_temp_dir()
);

$echecs = 0;
foreach (array_slice($argv, 1) as $vue) {
    $source = @file_get_contents($vue);
    if ($source === false) {
        echo "ABSENTE  $vue\n";
        $echecs++;
        continue;
    }

    $php = $compilateur->compileString($source);
    $tmp = tempnam(sys_get_temp_dir(), 'blade') . '.php';
    file_put_contents($tmp, $php);

    exec('php -l ' . escapeshellarg($tmp) . ' 2>&1', $sortie, $code);
    @unlink($tmp);

    if ($code === 0) {
        echo "OK       $vue\n";
    } else {
        echo "ERREUR   $vue\n         " . implode("\n         ", $sortie) . "\n";
        $echecs++;
    }
    $sortie = [];
}

echo $echecs ? "\n$echecs vue(s) en echec.\n" : "\nToutes les vues compilent.\n";
exit($echecs ? 1 : 0);
