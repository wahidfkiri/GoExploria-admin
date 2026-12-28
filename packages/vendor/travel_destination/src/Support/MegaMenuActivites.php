<?php

namespace Vendor\TravelDestination\Support;

/**
 * Méga-menu des activités d'une destination, posé DANS le gabarit.
 *
 * Le panneau « Voir les activités » existait déjà, mais en superposition :
 * il fallait cliquer le bouton de la bannière pour le voir. Les gabarits de
 * destination demandent le même contenu AFFICHÉ, juste sous la bannière :
 * une barre des destinations, et sous chacune ses catégories et leurs
 * activités.
 *
 * Le gabarit écrit l'emballage et son habillage ; il laisse un corps repéré
 * par `data-gx-destmenu-corps`, rempli ici. Sans activité rattachée, la
 * démonstration du gabarit reste affichée — même règle que les sections
 * « Établissements à proximité » et « Activités à découvrir ».
 *
 * ⚠ AUCUN JavaScript, AUCUNE classe d'état : le dépliement passe par
 * `:hover` / `:focus-within` en CSS, et sous 860 px les panneaux sont tous
 * ouverts. Un menu qui poserait une classe au clic la ferait enregistrer en
 * base par l'éditeur visuel (docs/TEMPLATES-CMS.md §5).
 *
 * ⚠ AUCUNE balise `<nav>` : sous 992 px, le pont de l'iframe cherche le menu
 * mobile du site avec, entre autres, le sélecteur `nav ul`. Un `<nav>` ici se
 * ferait happer comme menu principal du site hôte.
 */
class MegaMenuActivites
{
    /** Bornes : un méga-menu doit rester lisible, et la page légère. */
    private const MAX_DESTINATIONS = 12;
    private const MAX_CATEGORIES = 8;
    private const MAX_ACTIVITES = 8;

    /** Le repère du corps à remplir, tel que les gabarits l'écrivent. */
    private const MOTIF = '#(<([a-z]+)\b[^>]*\bdata-gx-destmenu-corps\b[^>]*>)(.*?)(</\2>)#is';

    /**
     * Remplit le corps du méga-menu avec les activités réelles.
     *
     * @param  array|null  $donnees  Sortie de ActivitesParDestination::pour().
     */
    public static function injecter(?string $html, $donnees): string
    {
        $html = (string) $html;

        if ($html === '' || ! preg_match(self::MOTIF, $html)) {
            return $html;
        }

        $groupes = is_array($donnees) ? ($donnees['groupes'] ?? []) : [];

        // Rien de rattaché : la démonstration du gabarit reste en place. Une
        // barre vide sous la bannière serait pire que six exemples.
        if (! $groupes) {
            return $html;
        }

        $corps = self::barre($groupes);

        // preg_replace lirait les « $ » du rendu comme des références
        // arrière : on passe par un rappel.
        return preg_replace_callback(
            self::MOTIF,
            fn (array $m) => $m[1] . $corps . $m[4],
            $html,
            1
        );
    }

    /** La barre complète : une entrée par destination. */
    private static function barre(array $groupes): string
    {
        $entrees = '';

        foreach (array_slice($groupes, 0, self::MAX_DESTINATIONS) as $groupe) {
            $entrees .= self::entree($groupe);
        }

        return '<ul class="gx-dmm-barre">' . $entrees . '</ul>';
    }

    /** Une destination : son onglet, et le panneau de ses catégories. */
    private static function entree(array $groupe): string
    {
        $nom = (string) ($groupe['nom'] ?? '');
        $url = (string) ($groupe['url'] ?? '#');
        $niveau = (string) ($groupe['niveau'] ?? '');
        $courante = ! empty($groupe['courante']);

        $onglet = '<a class="gx-dmm-onglet' . ($courante ? ' gx-dmm-onglet-ici' : '') . '" href="' . e($url) . '">'
            . self::vignette($groupe['image'] ?? null, $nom, 'gx-dmm-onglet-img')
            . '<span class="gx-dmm-onglet-texte">'
            . '<span class="gx-dmm-onglet-nom">' . e($nom) . '</span>'
            . '<span class="gx-dmm-onglet-niveau">' . e($niveau) . '</span>'
            . '</span>'
            // Un chevron, pas un compteur : le nombre d'activites n'apprend
            // rien au visiteur, une fleche vers le bas dit qu'il y a un
            // panneau a ouvrir. `aria-hidden` : c'est un ornement, le lien
            // porte deja le nom de la destination.
            . '<span class="gx-dmm-onglet-fleche" aria-hidden="true"></span>'
            . '</a>';

        $colonnes = '';
        foreach (array_slice($groupe['categories'] ?? [], 0, self::MAX_CATEGORIES) as $categorie) {
            $colonnes .= self::colonne($categorie);
        }

        if ($colonnes === '') {
            return '<li class="gx-dmm-entree gx-dmm-entree-seule">' . $onglet . '</li>';
        }

        return '<li class="gx-dmm-entree">' . $onglet
            . '<div class="gx-dmm-panneau"><div class="gx-dmm-cols">' . $colonnes . '</div></div>'
            . '</li>';
    }

    /** Une catégorie et ses activités. */
    private static function colonne(array $categorie): string
    {
        $nom = (string) ($categorie['nom'] ?? '');
        $lien = (string) ($categorie['lien'] ?? '#');

        $items = '';
        foreach (array_slice($categorie['activites'] ?? [], 0, self::MAX_ACTIVITES) as $activite) {
            $items .= '<li><a href="' . e((string) ($activite['url'] ?? '#')) . '">'
                . self::vignette($activite['image'] ?? null, (string) ($activite['nom'] ?? ''), 'gx-dmm-act-img')
                . '<span>' . e((string) ($activite['nom'] ?? '')) . '</span>'
                . '</a></li>';
        }

        return '<div class="gx-dmm-col">'
            . '<a class="gx-dmm-cat" href="' . e($lien) . '">'
            . self::pastilleCategorie($categorie, $nom)
            . '<span class="gx-dmm-cat-nom">' . e($nom) . '</span>'
            . '</a>'
            . '<ul class="gx-dmm-liste">' . $items . '</ul>'
            . '</div>';
    }

    /**
     * Pastille d'une catégorie : son image, sinon son icône, sinon l'initiale.
     *
     * ⚠ La colonne `icon` porte SOIT un fichier SOIT une classe Font Awesome.
     * ActivitesParDestination a déjà fait le tri (`image` / `icone`).
     */
    private static function pastilleCategorie(array $categorie, string $nom): string
    {
        if (! empty($categorie['image'])) {
            return '<span class="gx-dmm-cat-pastille">'
                . '<img src="' . e((string) $categorie['image']) . '" alt="" decoding="async">'
                . '</span>';
        }

        if (! empty($categorie['icone'])) {
            return '<span class="gx-dmm-cat-pastille"><i class="' . e((string) $categorie['icone']) . '" aria-hidden="true"></i></span>';
        }

        return '<span class="gx-dmm-cat-pastille">' . e(mb_strtoupper(mb_substr($nom, 0, 1))) . '</span>';
    }

    /**
     * Vignette facultative.
     *
     * Sans visuel on ne rend RIEN plutôt qu'une image cassée : les règles de
     * largeur du gabarit tiennent la ligne sans elle.
     */
    private static function vignette($url, string $alt, string $classe): string
    {
        if (! is_string($url) || trim($url) === '') {
            return '';
        }

        return '<img class="' . $classe . '" src="' . e($url) . '" alt="' . e($alt) . '" decoding="async">';
    }
}
