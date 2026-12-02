/* ==========================================================================
   Cadre des cartes — GoExploria
   --------------------------------------------------------------------------
   Ajoute les deux boutons de défilement décrits dans
   public/css/gx-carte-cadre.css, et les relie à la carte visible.

   Le fichier est chargé sur toutes les pages à carte, parfois deux fois
   (certains gabarits chargent Leaflet à deux endroits) : le garde-fou
   ci-dessous rend la deuxième exécution inoffensive.
   ========================================================================== */
(function () {
    'use strict';

    if (window.__gxCarteCadre) { return; }
    window.__gxCarteCadre = true;

    /* Les sections de carte des quatre gabarits du site. */
    var SELECTEURS = [
        '.map-section',        // accueil CMS + travel-destination
        '.destination-map',    // pages destination
        '.emap-section',       // section « Enhanced Map » du helper CMS
        '#geo-carte-videos'    // geo-map, repris par /welcome
    ].join(',');

    var FLECHE_HAUT = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 19V5"/><path d="M5 12l7-7 7 7"/></svg>';
    var FLECHE_BAS  = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14"/><path d="M19 12l-7 7-7-7"/></svg>';

    /* Toutes les sections de carte de la page, et la barre de boutons. */
    var sections = [];
    var barre = null;

    /* La carte que visent les boutons : celle dont la plus grande hauteur est
       réellement à l'écran, mesurée à l'instant du clic.

       Deux fausses pistes écartées en chemin :
       — « la plus haute des cartes visibles » : un simple liseré de la carte
         précédente, encore accroché en haut de la fenêtre, l'emportait sur
         celle qui occupait tout l'écran ;
       — « choisir dans la liste tenue par l'IntersectionObserver » : cette
         liste se désynchronise sur les sauts de défilement (ancre, clic sur
         la barre de défilement), car l'observateur ne signale un passage que
         lorsque le seuil est franchi. Les flèches partaient alors vers la
         mauvaise section.

       Mesurer les sections au moment du clic coûte un calcul de mise en page
       pour quelques éléments, une fois par clic : négligeable, et toujours
       juste. */
    function carteRegardee() {
        var meilleure = null, meilleureHauteur = 0;
        for (var i = 0; i < sections.length; i++) {
            var r = sections[i].getBoundingClientRect();
            var hauteur = Math.min(r.bottom, window.innerHeight) - Math.max(r.top, 0);
            if (hauteur > meilleureHauteur) { meilleureHauteur = hauteur; meilleure = sections[i]; }
        }
        return meilleure;
    }

    /* ----------------------------------------------------------------------
       Hauteur d'un éventuel en-tête fixe, pour que le défilement vers le haut
       ne glisse pas sous le menu.
       ---------------------------------------------------------------------- */
    function hauteurEntete() {
        var candidats = document.querySelectorAll('header, .navbar, .site-header, .lp-header');
        var haut = 0;
        for (var i = 0; i < candidats.length; i++) {
            var el = candidats[i];
            var pos = getComputedStyle(el).position;
            if (pos !== 'fixed' && pos !== 'sticky') { continue; }
            var r = el.getBoundingClientRect();
            /* Seuls comptent les en-têtes réellement posés en haut de fenêtre. */
            if (r.height > 0 && r.top <= 2) { haut = Math.max(haut, r.height); }
        }
        return haut;
    }

    function douceur() {
        return window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth';
    }

    function allerA(y) {
        window.scrollTo({ top: Math.max(0, Math.round(y)), behavior: douceur() });
    }

    /* Juste au-dessus de la carte : le haut de la section, moins l'en-tête. */
    function versLeHaut() {
        var carte = carteRegardee();
        if (!carte) { return; }
        var r = carte.getBoundingClientRect();
        allerA(window.pageYOffset + r.top - hauteurEntete() - 8);
    }

    /* Juste en dessous : le bas de la section arrive en haut de la fenêtre,
       sous l'en-tête. */
    function versLeBas() {
        var carte = carteRegardee();
        if (!carte) { return; }
        var r = carte.getBoundingClientRect();
        allerA(window.pageYOffset + r.bottom - hauteurEntete());
    }

    function construireBarre() {
        barre = document.createElement('div');
        barre.className = 'gx-carte-nav';
        barre.setAttribute('data-gx-visible', 'non');
        /* Les boutons ne sont qu'un raccourci de défilement : rien à annoncer
           tant qu'aucune carte n'est à l'écran, d'où aria-hidden piloté. */
        barre.setAttribute('role', 'group');
        barre.setAttribute('aria-label', 'Défilement autour de la carte');

        var haut = document.createElement('button');
        haut.type = 'button';
        haut.className = 'gx-carte-nav__btn';
        haut.innerHTML = FLECHE_HAUT;
        haut.setAttribute('aria-label', 'Aller au-dessus de la carte');
        haut.title = 'Au-dessus de la carte';
        haut.addEventListener('click', versLeHaut);

        var bas = document.createElement('button');
        bas.type = 'button';
        bas.className = 'gx-carte-nav__btn';
        bas.innerHTML = FLECHE_BAS;
        bas.setAttribute('aria-label', 'Aller en dessous de la carte');
        bas.title = 'En dessous de la carte';
        bas.addEventListener('click', versLeBas);

        barre.appendChild(haut);
        barre.appendChild(bas);
        document.body.appendChild(barre);
    }

    function afficher(oui) {
        if (!barre) { return; }
        barre.setAttribute('data-gx-visible', oui ? 'oui' : 'non');
        barre.setAttribute('aria-hidden', oui ? 'false' : 'true');
    }

    function demarrer() {
        sections = [].slice.call(document.querySelectorAll(SELECTEURS));
        if (!sections.length) { return; }

        construireBarre();

        /* Sans IntersectionObserver (navigateurs anciens), on s'en tient à la
           première carte et les boutons restent visibles : dégradation sans
           casse. */
        /* Sans IntersectionObserver (navigateurs anciens), les boutons restent
           affichés en permanence : dégradation sans casse, puisque le choix de
           la carte, lui, ne dépend pas de l'observateur. */
        if (typeof IntersectionObserver !== 'function') {
            afficher(true);
            return;
        }

        /* L'observateur ne sert plus qu'à montrer ou masquer la barre. */
        var visibles = [];

        var observateur = new IntersectionObserver(function (entrees) {
            entrees.forEach(function (e) {
                var i = visibles.indexOf(e.target);
                if (e.isIntersecting && i === -1) { visibles.push(e.target); }
                else if (!e.isIntersecting && i !== -1) { visibles.splice(i, 1); }
            });

            afficher(visibles.length > 0);
        }, {
            /* Il faut qu'une part réelle de la carte soit à l'écran : sinon les
               boutons clignoteraient au passage d'un simple liseré. */
            threshold: 0.15
        });

        for (var i = 0; i < sections.length; i++) { observateur.observe(sections[i]); }

        /* La feuille de style réduit la largeur de la toile : Leaflet a calculé
           sa grille de tuiles sur l'ancienne largeur si la carte s'est
           initialisée avant. Un évènement resize suffit — Leaflet y répond par
           invalidateSize() — et évite d'avoir à atteindre l'instance de carte,
           qui n'est exposée par aucun des quatre gabarits. */
        window.dispatchEvent(new Event('resize'));
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', demarrer);
    } else {
        demarrer();
    }
})();
