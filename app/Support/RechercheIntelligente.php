<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Comprendre une recherche tapée par un visiteur.
 *
 * Partagé par la barre de recherche (DestinationService::rechercher), les
 * pages du site (PagesDuSite) et Go My Tube (WebThemeController) : les trois
 * répondent à la même frappe et doivent la lire de la même façon.
 *
 *   · accents, majuscules, tirets, apostrophes et espaces ne comptent pas ;
 *   · chaque mot est cherché séparément, dans n'importe quel ordre ;
 *   · « st » vaut « saint », « resto » vaut « restaurant » ;
 *   · une faute de frappe est rapprochée d'un mot qui existe (corriger()).
 */
class RechercheIntelligente
{
    private const MOTS_VIDES = [
        'de', 'du', 'des', 'd', 'la', 'le', 'les', 'l', 'a', 'au', 'aux', 'en', 'et', 'un', 'une', 'dans', 'sur', 'pour',
        'pres', 'chez', 'avec', 'ou', 'the', 'of', 'in', 'and', 'at', 'to', 'for', 'near', 'je', 'cherche', 'trouver',
    ];

    /** Abréviation → forme complète. Les deux écritures sont cherchées. */
    private const ABREVIATIONS = [
        'st' => 'saint', 'ste' => 'sainte', 'sts' => 'saints', 'stes' => 'saintes',
        'saint' => 'st', 'sainte' => 'ste', 'mt' => 'mont', 'mtl' => 'montreal', 'qc' => 'quebec',
        '2' => 'deux', '3' => 'trois', '4' => 'quatre', '5' => 'cinq', '7' => 'sept', '1000' => 'mille',
        'deux' => '2', 'trois' => '3', 'quatre' => '4', 'cinq' => '5', 'sept' => '7', 'mille' => '1000',
    ];

    /** Écrites en entier partout : « Baie-St-Paul » est « Baie-Saint-Paul ». */
    private const EN_ENTIER = ['/\bst(?= )/', '/\bste(?= )/', '/\bmt(?= )/'];

    /** Mots qui désignent à peu près la même chose pour un voyageur. */
    private const SYNONYMES = [
        ['restaurant', 'resto', 'restau', 'bistro', 'bistrot', 'brasserie', 'pizzeria', 'dining'],
        ['hotel', 'motel', 'auberge', 'hebergement', 'gite', 'lodge', 'logement', 'accommodation'],
        ['chalet', 'cottage', 'cabane', 'cabin'],
        ['camping', 'campground', 'glamping'],
        ['plage', 'beach'],
        ['musee', 'museum', 'galerie'],
        ['motoneige', 'snowmobile', 'skidoo'],
        ['velo', 'cyclisme', 'bike', 'bicyclette'],
        ['randonnee', 'hiking', 'sentier', 'trail'],
        ['garage', 'mecanique', 'mecanicien', 'automobile'],
        ['voiture', 'auto', 'automobile', 'vehicule'],
        ['magasin', 'boutique', 'shopping', 'commerce', 'magasinage'],
        ['spa', 'massage', 'detente', 'bienetre'],
        ['boulangerie', 'patisserie', 'bakery'],
        ['cafe', 'coffee', 'espresso'],
        ['bijouterie', 'bijoux', 'joaillerie', 'jewelry'],
        ['peche', 'fishing'],
        ['chasse', 'pourvoirie', 'hunting'],
        ['bateau', 'croisiere', 'nautique', 'boat'],
        ['immobilier', 'immobiliere', 'maison'],
        ['evenement', 'festival', 'spectacle', 'event'],
        ['voyage', 'travel', 'tourisme', 'forfait'],
        ['hopital', 'clinique', 'hospital'],
        ['coiffure', 'coiffeur', 'coiffeuse', 'barbier'],
        ['etats unis', 'united states', 'usa'],
        ['allemagne', 'germany'], ['espagne', 'spain'], ['italie', 'italy'], ['mexique', 'mexico'],
        ['suisse', 'switzerland'], ['chine', 'china'], ['angleterre', 'england', 'united kingdom'],
    ];

    /** @var array<int, array{mot:string, formes:string[], proches:string[]}> */
    public array $mots = [];

    /** La recherche normalisée, d'un seul tenant. */
    public string $phrase;

    /** La même sans espaces : « baiesaintpaul ». */
    public string $collee;

    public function __construct(string $recherche)
    {
        $this->phrase = self::normaliser($recherche);
        $this->collee = str_replace(' ', '', $this->phrase);

        // Les noms en deux mots (« états unis ») se cherchent d'un bloc.
        $reste = ' ' . $this->phrase . ' ';
        foreach (array_merge(...self::SYNONYMES) as $nom) {
            if (str_contains($nom, ' ') && str_contains($reste, ' ' . $nom . ' ')) {
                $this->mots[] = ['mot' => $nom, 'formes' => [$nom], 'proches' => self::proches($nom)];
                $reste = str_replace(' ' . $nom . ' ', ' ', $reste);
            }
        }

        // Une lettre seule ramènerait la moitié du site.
        $mots = strlen($this->collee) < 2 ? [] : array_values(array_unique(array_filter(explode(' ', $reste), fn ($m) => $m !== '')));
        $utiles = array_values(array_diff($mots, self::MOTS_VIDES));

        // Une recherche faite seulement de petits mots reste une recherche.
        foreach (array_slice($utiles ?: ($this->mots === [] ? $mots : []), 0, 8) as $mot) {
            $this->mots[] = ['mot' => $mot, 'formes' => self::formes($mot), 'proches' => self::proches($mot)];
        }
    }

    /** Minuscules, sans accents, ponctuation remplacée par une espace. */
    public static function normaliser(?string $texte): string
    {
        $texte = (string) $texte;
        if (preg_match('/[^\x00-\x7F]/', $texte)) {
            // Les apostrophes courbes disparaîtraient en collant deux mots.
            $texte = Str::ascii(str_replace(['’', '‘', 'ʼ', '´', '–', '—', '·', '•', '…', "\u{00A0}"], ' ', $texte));
        }

        $texte = trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower($texte)));

        return preg_replace(self::EN_ENTIER, ['saint', 'sainte', 'mont'], $texte);
    }

    /** Le mot, sa forme courte ou longue, son singulier. */
    private static function formes(string $mot): array
    {
        $formes = [$mot];
        if (isset(self::ABREVIATIONS[$mot])) {
            $formes[] = self::ABREVIATIONS[$mot];
        }
        if (strlen($mot) > 4 && str_ends_with($mot, 'aux')) {
            $formes[] = substr($mot, 0, -3) . 'al';
        }
        if (strlen($mot) > 3 && preg_match('/[sx]$/', $mot)) {
            $formes[] = substr($mot, 0, -1);
        }

        return $formes;
    }

    private static function proches(string $mot): array
    {
        $singulier = strlen($mot) > 3 ? rtrim($mot, 's') : $mot;
        $proches = [];
        foreach (self::SYNONYMES as $groupe) {
            if (in_array($mot, $groupe, true) || in_array($singulier, $groupe, true)) {
                $proches = array_merge($proches, array_diff($groupe, [$mot, $singulier]));
            }
        }

        return array_values(array_unique($proches));
    }

    /**
     * Force de la présence d'un mot dans un texte normalisé, ENTOURÉ d'espaces.
     * 10 = le mot, 8 = son début, 5 = au milieu d'un mot, 4 = un mot proche.
     */
    private function force(array $mot, string $texte): float
    {
        $mieux = 0;
        foreach ($mot['formes'] as $rang => $forme) {
            if (!str_contains($texte, $forme)) {
                continue;
            }
            if (str_contains($texte, ' ' . $forme . ' ')) {
                return 10 - min($rang, 1) * 0.5;
            }
            /* « st » ne doit pas ramener « station » : une forme courte
               ajoutée par nous vaut seulement comme mot entier. */
            if ($rang > 0 && strlen($forme) < 4) {
                continue;
            }
            if (str_contains($texte, ' ' . $forme)) {
                $mieux = max($mieux, 8);
            } elseif (strlen($forme) > 3) {
                $mieux = max($mieux, 5);
            }
        }
        if ($mieux > 0) {
            return $mieux;
        }
        foreach ($mot['proches'] as $proche) {
            if (str_contains($texte, ' ' . $proche . (strlen($proche) < 5 ? ' ' : ''))) {
                return 4;
            }
        }

        return 0;
    }

    /**
     * Note d'une fiche ; 0 = elle ne répond pas à la recherche.
     *
     * @param string $noms    noms de la fiche, chacun entouré de « | »
     * @param string $autour  ce qui la situe : ville, région, activité…
     * @param bool   $nomRequis  au moins un mot doit être dans le nom
     * @param bool   $souple  accepter qu'une partie des mots manque
     */
    public function noter(string $noms, string $autour = '', bool $nomRequis = false, bool $souple = false): float
    {
        if ($this->mots === []) {
            return 0;
        }

        $somme = 0;
        $trouves = 0;
        $dansNom = false;
        foreach ($this->mots as $mot) {
            $force = $this->force($mot, $noms);
            if ($force > 0) {
                $dansNom = true;
            } elseif ($autour !== '') {
                $force = $this->force($mot, $autour) * 0.35;
            }
            if ($force > 0) {
                $trouves++;
            } elseif (!$souple) {
                break;
            }
            $somme += $force;
        }

        $total = count($this->mots);
        $suffisant = $souple ? $trouves > 0 && $trouves * 2 >= $total : $trouves === $total;
        if (!$suffisant || ($nomRequis && !$dansNom)) {
            // « baiesaintpaul », « go exploria » pour « GoExploria ».
            return strlen($this->collee) >= 5 && str_contains(str_replace(' ', '', $noms), $this->collee) ? 45 : 0;
        }

        $note = $somme / $total * 6;
        if (str_contains($noms, '| ' . $this->phrase . ' |')) {
            $note += 40;
        } elseif (str_contains($noms, '| ' . $this->phrase)) {
            $note += 20;
        } elseif (str_contains($noms, ' ' . $this->phrase)) {
            $note += 10;
        }

        return max(0.1, $note - min(strlen($noms), 100) * 0.05);
    }

    /** Un texte libre répond-il à la recherche ? */
    public function correspond(string $texte): bool
    {
        return $this->noter('| ' . self::normaliser($texte) . ' |') > 0;
    }

    /** Les écritures à mettre en évidence dans les résultats. */
    public function surlignage(): array
    {
        $formes = [];
        foreach ($this->mots as $mot) {
            $formes = array_merge($formes, $mot['formes'], $mot['proches']);
        }

        return array_values(array_unique($formes));
    }

    /**
     * Remplace chaque mot inconnu par le plus proche des mots connus.
     *
     * @param  array<string, int> $vocabulaire  mot → nombre d'emplois
     * @return string|null  la recherche corrigée, ou null si rien à corriger
     */
    public function corriger(array $vocabulaire): ?string
    {
        foreach (self::SYNONYMES as $groupe) {
            foreach ($groupe as $mot) {
                $vocabulaire[$mot] = ($vocabulaire[$mot] ?? 0) + 50;
            }
        }

        $corriges = [];
        $change = false;
        foreach ($this->mots as $mot) {
            $proche = isset($vocabulaire[$mot['mot']]) || str_contains($mot['mot'], ' ') ? null : self::plusProche($mot['mot'], $vocabulaire);
            $corriges[] = $proche ?? $mot['mot'];
            $change = $change || $proche !== null;
        }

        return $change ? implode(' ', $corriges) : null;
    }

    private static function plusProche(string $mot, array $vocabulaire): ?string
    {
        $longueur = strlen($mot);
        if ($longueur < 4 || $longueur > 30 || preg_match('/\d/', $mot)) {
            return null;
        }

        $permis = $longueur <= 5 ? 1 : ($longueur <= 8 ? 2 : 3);
        $son = metaphone($mot);
        $lettres = count_chars($mot, 1);
        $mieux = null;
        $meilleure = INF;

        foreach ($vocabulaire as $candidat => $emplois) {
            $candidat = (string) $candidat;
            if (strlen($candidat) < 4 || abs(strlen($candidat) - $longueur) > $permis) {
                continue;
            }
            $ecart = levenshtein($mot, $candidat);
            // Deux lettres inversées : une seule faute, pas deux.
            if ($ecart === 2 && strlen($candidat) === $longueur && count_chars($candidat, 1) === $lettres) {
                $ecart = 1;
            }
            if ($ecart > $permis) {
                continue;
            }
            $note = $ecart * 10
                - (metaphone($candidat) === $son ? 8 : 0)
                - ($candidat[0] === $mot[0] ? 3 : 0)
                - log10($emplois + 1) * 3;
            if ($note < $meilleure) {
                $meilleure = $note;
                $mieux = $candidat;
            }
        }

        return $mieux;
    }
}
