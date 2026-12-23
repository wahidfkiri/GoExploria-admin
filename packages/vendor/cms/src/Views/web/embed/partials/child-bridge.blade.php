{{-- ═══════════════════════════════════════════════════════════════════════
     Pont iframe → parent (côté ENFANT = site de l'établissement).
     Injecté uniquement quand le template est rendu en mode « embed » à
     l'intérieur du shell GoExploria Business.

     Rôle :
       1. Mesurer la hauteur réelle du contenu et l'envoyer au parent
          (postMessage) → le parent adapte la hauteur de l'iframe.
          Aucune hauteur fixe : ResizeObserver + fallback events.
       2. Neutraliser tout scroll interne parasite (le scroll est géré par
          la page parente, hauteur = contenu).

     Sécurité : on ne poste QUE la hauteur, rien du contexte interne.
     targetOrigin = origine du parent (même origine ici) ; on lit
     window.location.origin car parent et enfant partagent l'origine.
     ═══════════════════════════════════════════════════════════════════════ --}}
<script>
(function () {
    // Ne rien faire si on n'est pas réellement dans une iframe.
    if (window.self === window.top) return;

    var CHANNEL = 'gx-embed';
    var parentOrigin = window.location.origin; // same-origin par conception
    var lastHeight = 0;

    /* ═══════════════════════════════════════════════════════════════════
       ⚠ DANS CETTE IFRAME, `1vh` VAUT TOUTE LA PAGE — ET C'EST UNE BOUCLE

       L'iframe n'a pas de défilement : le parent lui donne la hauteur de son
       contenu. Sa « fenêtre » vaut donc le document entier, et une hauteur
       écrite en `vh` se résout contre cette valeur. Un simple
       `min-height: 88vh` sur un héros s'emballe alors :

           contenu 13 500 px → iframe 13 500 → héros 88 % = 11 900
           → contenu 24 000 → iframe 24 000 → héros 21 000 → …

       Constaté sur /company/9646 (gabarit Graffiti) : page annoncée à
       86 525 px, dont un héros vide de plusieurs dizaines de milliers de
       pixels sous l'en-tête. Le gabarit n'y est pour rien : c'est le mode
       embarqué qui change le sens de l'unité.

       On convertit donc, À L'INTÉRIEUR DE L'IFRAME SEULEMENT, les longueurs
       de fenêtre en pixels d'ÉCRAN réel. `88vh` redevient ce que l'auteur
       voulait : 88 % de la hauteur visible. Rien n'est écrit dans le
       document hors de l'iframe, et les gabarits restent inchangés.
       ═══════════════════════════════════════════════════════════════════ */
    var UNITES_ECRAN = /(-?\d+(?:\.\d+)?)(svh|lvh|dvh|vh|vmax)\b/gi;
    var PROPRIETES_BORNEES = [
        'height', 'min-height', 'max-height',
        'width', 'min-width', 'max-width',
        'top', 'bottom', 'padding-top', 'padding-bottom', 'margin-top', 'margin-bottom'
    ];

    /** Hauteur de l'écran du visiteur, jamais celle de l'iframe. */
    function hauteurEcranReelle() {
        var h = 0;
        try {
            h = window.parent.innerHeight
                || (window.parent.document.documentElement || {}).clientHeight || 0;
        } catch (e) { h = 0; }               // parent d'une autre origine
        if (!h) { h = (window.screen && window.screen.availHeight) || 0; }
        if (!h) { h = 800; }

        return Math.max(360, Math.min(1400, Math.round(h)));
    }

    function remplacerUnites(valeur, ecran) {
        return valeur.replace(UNITES_ECRAN, function (_, nombre) {
            return Math.round(parseFloat(nombre) / 100 * ecran) + 'px';
        });
    }

    /** Parcourt une feuille (et ses @media) et borne ce qui dépend de `vh`. */
    function bornerRegles(regles, ecran) {
        for (var i = 0; i < regles.length; i++) {
            var regle = regles[i];

            if (regle.cssRules && regle.cssRules.length) {
                bornerRegles(regle.cssRules, ecran);   // @media, @supports…
            }
            if (!regle.style) { continue; }

            for (var p = 0; p < PROPRIETES_BORNEES.length; p++) {
                var nom = PROPRIETES_BORNEES[p];
                var valeur = regle.style.getPropertyValue(nom);
                if (!valeur || valeur.indexOf('v') === -1) { continue; }
                UNITES_ECRAN.lastIndex = 0;
                if (!UNITES_ECRAN.test(valeur)) { continue; }

                try {
                    regle.style.setProperty(nom, remplacerUnites(valeur, ecran), regle.style.getPropertyPriority(nom));
                } catch (e) { /* règle en lecture seule : on passe */ }
            }
        }
    }

    var dernierEcran = 0;

    function bornerHauteursEcran() {
        var ecran = hauteurEcranReelle();
        if (ecran === dernierEcran) { return; }   // rien de neuf : on ne retouche rien
        dernierEcran = ecran;

        var feuilles = document.styleSheets || [];
        for (var i = 0; i < feuilles.length; i++) {
            var regles = null;
            try {
                regles = feuilles[i].cssRules;    // feuille d'une autre origine : lève
            } catch (e) { continue; }
            if (regles) { bornerRegles(regles, ecran); }
        }

        // Styles en ligne posés par le gabarit (data-gx-video, héros…).
        var enLigne = document.querySelectorAll('[style*="vh"]');
        for (var j = 0; j < enLigne.length; j++) {
            var style = enLigne[j].getAttribute('style') || '';
            UNITES_ECRAN.lastIndex = 0;
            if (UNITES_ECRAN.test(style)) {
                enLigne[j].setAttribute('style', remplacerUnites(style, ecran));
            }
        }
    }

    /* ⚠ NE JAMAIS MESURER SUR documentElement — C'EST UN CLIQUET

       Le parent donne à l'iframe la hauteur que nous annonçons ; cette
       hauteur DEVIENT notre fenêtre. Or `documentElement.scrollHeight` ne
       descend jamais sous la fenêtre : il vaut donc toujours au moins la
       dernière valeur annoncée. Un `Math.max` qui l'inclut ne peut plus
       jamais redescendre — la moindre inflation accidentelle est définitive.

       Constaté en production : contenu réel 10 288 px, hauteur annoncée
       30 706 px, soit 20 418 px de blanc sous le pied de page, et rien pour
       s'en défaire à part recharger. On ne mesure donc plus que le CORPS,
       dont la hauteur suit le contenu. */
    function currentHeight() {
        var b = document.body;
        if (!b) { return 0; }

        var boite = b.getBoundingClientRect();
        var bas = boite.bottom + (window.pageYOffset || 0);
        var style = window.getComputedStyle(b);
        bas += parseFloat(style.marginBottom) || 0;

        return Math.ceil(Math.max(b.scrollHeight, b.offsetHeight, bas));
    }

    /* Hauteur gelée pendant qu'un calque est ancré.

       Un calque recalé sur la bande visible est en `position:absolute` à
       plusieurs milliers de pixels du haut : il entre alors dans le débord
       du document et rallonge la page d'autant. Pire, la page rallongée
       agrandit l'iframe, donc la bande visible, donc le décalage du calque —
       l'emballement est immédiat.

       Le contenu ne bouge pas pendant qu'une modale est ouverte (le
       défilement du corps est verrouillé) : on annonce donc la hauteur
       mesurée AVANT l'ancrage, jusqu'à la fermeture. */
    var hauteurGelee = null;

    function postHeight(force) {
        // Avant toute mesure : sans cela, on annoncerait une hauteur déjà
        // gonflée par les `vh`, que le parent appliquerait… ce qui les
        // gonflerait encore (voir l'avertissement en tête de fichier).
        bornerHauteursEcran();

        var h = hauteurGelee !== null ? hauteurGelee : currentHeight();
        if (!force && Math.abs(h - lastHeight) < 2) return; // anti-bruit
        lastHeight = h;
        try {
            window.parent.postMessage({ channel: CHANNEL, type: 'height', height: h }, parentOrigin);
        } catch (e) { /* silencieux */ }
    }

    // Au plus tôt : les feuilles du gabarit sont déjà là (le pont est injecté
    // en fin de corps), donc la toute première mesure est déjà saine.
    bornerHauteursEcran();

    // 1) ResizeObserver = source principale (contenu dynamique, images, menus…)
    if (typeof ResizeObserver !== 'undefined') {
        try {
            var ro = new ResizeObserver(function () { postHeight(false); });
            ro.observe(document.documentElement);
            if (document.body) ro.observe(document.body);
        } catch (e) { /* ignore */ }
    }

    // 2) Filets de sécurité : événements qui changent la hauteur.
    ['load', 'resize', 'orientationchange', 'transitionend', 'animationend'].forEach(function (evt) {
        window.addEventListener(evt, function () { postHeight(true); }, { passive: true });
    });
    document.addEventListener('DOMContentLoaded', function () { postHeight(true); });

    // 3) Chaque image qui finit de charger peut agrandir la page.
    function watchImages() {
        var imgs = document.images || [];
        for (var i = 0; i < imgs.length; i++) {
            if (!imgs[i].complete) {
                imgs[i].addEventListener('load', function () { postHeight(true); }, { passive: true });
                imgs[i].addEventListener('error', function () { postHeight(true); }, { passive: true });
            }
        }
    }

    /* Ouvre le menu mobile du template, sur demande du parent.

       POURQUOI : l'en-tête de l'établissement est en position:fixed, mais
       l'iframe n'a pas de défilement propre — sa hauteur suit le contenu et
       c'est la page parente qui défile. Un position:fixed s'y cale donc sur
       la boîte de l'iframe : l'en-tête reste en haut du document et sort de
       l'écran dès qu'on défile. Mesuré : le burger passe à −1 397 px après
       1 500 px de défilement, et le menu devient inatteignable.

       Aucune règle CSS écrite ICI ne peut corriger cela — seul un élément du
       document PARENT peut se caler sur l'écran. Le parent affiche donc un
       bouton flottant, et nous ouvrons le menu du template à sa demande.

       On cherche le déclencheur parmi les noms préfixés des templates maison
       puis les noms génériques. À défaut, on se contente de remonter en haut :
       l'en-tête y est, l'utilisateur reprend la main. */
    function ouvrirMenuMobile() {
        var candidats = [
            '.calibre-burger', '.ae-burger', '[class$="-burger"]', '[class*="-burger "]',
            '.navbar-toggler', '.menu-toggle', '.hamburger', '.burger', '.nav-toggle', '.menu-btn'
        ];
        var declencheur = null;

        for (var i = 0; i < candidats.length && !declencheur; i++) {
            try {
                var el = document.querySelector(candidats[i]);
                // Uniquement s'il est réellement affiché : sous 1025 px les
                // templates masquent leur navigation de bureau et montrent le
                // burger — c'est celui-là qu'on veut.
                if (el && el.getClientRects().length) { declencheur = el; }
            } catch (err) { /* sélecteur non supporté : on passe */ }
        }

        // Remonter en haut dans TOUS les cas : le panneau s'ouvre sous
        // l'en-tête, qui se trouve en haut du document.
        try {
            window.parent.postMessage({ channel: CHANNEL, type: 'scroll-top' }, parentOrigin);
        } catch (err) { /* silencieux */ }

        if (!declencheur) { return; }
        // Laisser le défilement du parent se faire avant d'ouvrir, sinon le
        // panneau s'ouvre hors de vue.
        setTimeout(function () { try { declencheur.click(); } catch (err) {} }, 320);
    }

    /* ── 4) Modales du template ────────────────────────────────────────────
       L'iframe est haute comme son contenu et n'a pas de défilement propre :
       sa « fenêtre » couvre donc TOUT le document. Une modale en
       position:fixed s'y centre au milieu de la page, pas de l'écran — le
       visiteur qui a défilé ne voit rien s'ouvrir.

       Le template signale ses ouvertures par un événement (gx:overlay-open).
       On demande alors au parent quelle bande de l'iframe est visible, et on
       y recale la modale en position absolue. Le template, lui, ignore tout
       de l'embarquement. */
    var modaleCourante = null;
    var stylesInitiaux = null;

    function ancrerModale(offset, hauteur) {
        if (!modaleCourante) return;

        var s = modaleCourante.style;
        s.position = 'absolute';
        s.bottom = 'auto';

        /* `offset` compte depuis le haut du DOCUMENT, mais `top` s'exprime
           dans le repère du parent POSITIONNÉ. L'enveloppe du template
           (.immo-tpl, .calibre-tpl…) est en position:relative, et celle qui
           porte le contenu commence sous la région d'en-tête. Sans cette
           correction la modale se pose la hauteur de l'en-tête trop bas —
           c'est-à-dire hors de l'écran.

           offsetParent n'est lisible qu'une fois la position passée en
           absolute : un élément fixed n'en a pas. */
        var origine = 0;
        var parent = modaleCourante.offsetParent;
        if (parent && parent !== document.body && parent !== document.documentElement) {
            origine = parent.getBoundingClientRect().top + (window.pageYOffset || 0);
        }

        // Volontairement non borné à 0 : si la bande visible est au-dessus de
        // l'enveloppe, un `top` négatif est la bonne réponse.
        s.top = Math.round(offset - origine) + 'px';
        s.height = Math.max(160, hauteur) + 'px';
    }

    function demanderBandeVisible() {
        try {
            window.parent.postMessage({ channel: CHANNEL, type: 'request-viewport' }, parentOrigin);
        } catch (err) { /* silencieux */ }
    }

    /* Bande visible LUE DIRECTEMENT dans le parent.
       `parentOrigin` vaut l'origine de l'enfant : si le parent est servi
       depuis une autre origine, le postMessage part dans le vide et la
       reponse « viewport » n'arrive jamais. La modale resterait alors en
       position:fixed, c'est-a-dire centree sur TOUT le document de l'iframe,
       donc hors de l'ecran. Cette lecture directe ne demande rien a personne ;
       elle echoue proprement si le parent est d'une autre origine. */
    function bandeVisibleDirecte() {
        try {
            var cadre = window.frameElement;
            if (!cadre) { return null; }

            var boite = cadre.getBoundingClientRect();
            var hauteurEcran = window.parent.innerHeight
                || (window.parent.document.documentElement || {}).clientHeight
                || 0;

            if (!hauteurEcran) { return null; }

            var debut = Math.max(0, -boite.top);
            var fin = Math.min(boite.height, hauteurEcran - boite.top);

            return { offset: debut, height: Math.max(160, fin - debut) };
        } catch (err) {
            return null;                    // parent d'une autre origine
        }
    }

    function recalerDirectement() {
        var bande = bandeVisibleDirecte();
        if (bande) { ancrerModale(bande.offset, bande.height); }
    }

    /* Suivi du defilement du parent.
       Un ecouteur `scroll` pose sur `window.parent` depuis l'iframe ne se
       declenche pas de facon fiable d'un contexte a l'autre. Tant qu'une
       modale est ouverte, on recalcule donc a chaque trame : c'est quelques
       lectures de geometrie, et cela ne depend ni d'un evenement ni d'une
       reponse du parent. La boucle s'arrete a la fermeture. */
    var minuteur = null;
    var derniereBande = '';

    function boucler() {
        if (!modaleCourante) { suivreParent(false); return; }

        var bande = bandeVisibleDirecte();
        if (!bande) { return; }

        // On n'ecrit que si la bande a bouge : sinon on toucherait au style
        // dix fois par seconde pour rien.
        var signature = bande.offset + 'x' + bande.height;
        if (signature === derniereBande) { return; }

        derniereBande = signature;
        ancrerModale(bande.offset, bande.height);
    }

    /* Minuteur et non requestAnimationFrame : rAF est suspendu des que le
       document ne produit plus d'images (onglet en arriere-plan, panneau
       masque, iframe non composee), et la modale resterait alors figee la ou
       le visiteur l'a ouverte. Un intervalle court ne depend de rien de tout
       cela, et ne tourne que pendant l'ouverture. */
    function suivreParent(actif) {
        if (actif) {
            derniereBande = '';
            if (minuteur === null) { minuteur = window.setInterval(boucler, 100); }
            return;
        }

        if (minuteur !== null) { window.clearInterval(minuteur); minuteur = null; }
    }

    window.addEventListener('gx:overlay-open', function (e) {
        var el = e.detail && e.detail.element;
        if (!el) return;
        modaleCourante = el;
        // AVANT tout ancrage : une fois le calque en position absolue, la
        // mesure inclurait sa hauteur ajoutée au décalage de la bande.
        if (hauteurGelee === null) { hauteurGelee = currentHeight(); }
        // On garde l'écriture d'origine pour la rendre telle quelle à la
        // fermeture : le template doit retrouver sa feuille de style intacte.
        stylesInitiaux = el.getAttribute('style');
        // D'abord la lecture directe — immediate et sans aller-retour — puis
        // la demande au parent, qui affinera s'il repond.
        recalerDirectement();
        suivreParent(true);
        demanderBandeVisible();
        try {
            window.parent.postMessage({ channel: CHANNEL, type: 'overlay-open' }, parentOrigin);
        } catch (err) { /* silencieux */ }
    });

    window.addEventListener('gx:overlay-close', function () {
        if (modaleCourante) {
            if (stylesInitiaux === null) { modaleCourante.removeAttribute('style'); }
            else { modaleCourante.setAttribute('style', stylesInitiaux); }
        }
        modaleCourante = null;
        stylesInitiaux = null;
        suivreParent(false);
        // Le calque a repris sa place : on remesure, et on corrige au parent
        // même si rien n'a changé — c'est le seul moment où la page peut
        // RAPETISSER.
        hauteurGelee = null;
        postHeight(true);
        try {
            window.parent.postMessage({ channel: CHANNEL, type: 'overlay-close' }, parentOrigin);
        } catch (err) { /* silencieux */ }
    });

    // 5) Messages du parent : recalcul de hauteur, menu, bande visible.
    window.addEventListener('message', function (e) {
        if (e.origin !== parentOrigin) return;
        var data = e.data || {};
        if (data.channel !== CHANNEL) return;
        if (data.type === 'request-height') postHeight(true);
        if (data.type === 'open-menu') ouvrirMenuMobile();
        if (data.type === 'viewport') ancrerModale(data.offset, data.height);
    });

    /* 6) Liens du menu du site → navigation de la PAGE ENTIÈRE.
       L'accueil et les pages personnalisées sont servis dans le shell
       GoExploria (header + barre latérale globaux). Suivis dans l'iframe,
       ils y chargeraient un shell imbriqué ; on ouvre donc la page en haut,
       ce qui met aussi l'URL de la barre d'adresse à jour. Les autres routes
       du site (boutique, panier, recherche…) restent dans l'iframe. */
    var ROUTES_INTERNES = /^(produits|achat|contact|search|chaine-videos|go-my-tube|videos|themes|preview|clear-preview|sitemap\.xml|robots\.txt|embed|infolettre|immobilier|newsletter|api|blog)$/;
    function estPageShell(url) {
        if (url.origin !== window.location.origin) return false;
        // page/{slug} éventuellement suivi du slug de l'entreprise (sauf /embed).
        // Segment de langue facultatif : /company/{id}/en/page/... (multilingue).
        var m = url.pathname.match(/^\/company\/\d+(?:\/(?:fr|en|es|de|it)(?=\/|$))?(?:\/(page\/[^\/]+(?:\/(?!embed\/?$)[^\/]+)?|[^\/]+))?\/?$/);
        if (!m) return false;
        if (!m[1]) return true;                       // accueil
        if (m[1].indexOf('page/') === 0) return true; // page personnalisée
        return !ROUTES_INTERNES.test(m[1]);           // URL SEO /company/{id}/{slug}
    }
    /* Page de la PLATEFORME, hors site d'établissement (activité, destination,
       Go My Tube…) : elle a son propre en-tête et ses hauteurs en vh. Chargée
       dans l'iframe, haute de tout le site, elle s'étirait sur des milliers de
       pixels (constaté sur les cartes « Nos activités »). Restent dans
       l'iframe : le paiement commun, les fichiers et les adresses techniques. */
    function estPagePlateforme(url) {
        if (url.origin !== window.location.origin) return false;
        if (/^\/(company|achat|storage|themes|theme-iframe|api)(\/|$)/.test(url.pathname)) return false;
        return !/\.[a-z0-9]{2,5}$/i.test(url.pathname);
    }
    document.addEventListener('click', function (e) {
        if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        var a = e.target.closest && e.target.closest('a[href]');
        if (!a || a.hasAttribute('download')) return;
        var cible = (a.getAttribute('target') || '').toLowerCase();
        if (cible && cible !== '_self' && cible !== '_top' && cible !== '_parent') return;
        var url;
        try { url = new URL(a.getAttribute('href'), window.location.href); } catch (err) { return; }
        // Ancre dans la page courante : traitée en capture (voir plus bas).
        if (url.pathname === window.location.pathname && url.search === window.location.search && url.hash) return;
        if (!estPageShell(url) && !estPagePlateforme(url)) return;
        e.preventDefault();
        naviguerEnHaut(url.href);
    });

    /* Ouvre une page du site dans la PAGE ENTIÈRE (l'adresse affichée
       change), y compris depuis le sélecteur de langue. L'iframe est
       « sandbox » : la navigation directe n'est permise qu'au clic
       (allow-top-navigation-by-user-activation). À défaut, la page parente
       navigue elle-même sur demande (message « navigate ») ; en dernier
       recours, l'iframe charge la page. */
    function naviguerEnHaut(href) {
        try {
            window.top.location.href = href;
            return;
        } catch (err) { /* bloqué par le bac à sable */ }
        try {
            window.parent.postMessage({ channel: CHANNEL, type: 'navigate', url: href }, parentOrigin);
        } catch (err) { /* parent indisponible */ }
        setTimeout(function () { window.location.href = href; }, 600);
    }

    /* ── ANCRES DE LA PAGE — le défilement appartient au parent ───────────
       ⚠ L'iframe est haute comme son contenu : elle NE DÉFILE PAS
       (`scrollHeight === clientHeight`). Un lien « #services » n'allait donc
       nulle part, et aucun gabarit ne pouvait y remédier seul : un
       `scrollIntoView` dans un document sans défilement ne fait rien.
       Constaté sur /company/9659 — cible à 14 299 px dans l'iframe, parent
       resté à 0.

       ⚠ En phase de CAPTURE, et c'est essentiel : les gabarits posent leur
       propre défilement doux et appellent `preventDefault()`. L'écouteur de
       navigation ci-dessus sort sur `e.defaultPrevented` et ne voyait jamais
       ces clics. En capture, on passe avant eux ; on ne coupe PAS la
       propagation, pour que leurs autres effets — fermeture du menu mobile,
       état actif — continuent de jouer.                                     */
    function hauteurEnTeteCollant() {
        var haut = 0;
        var noeuds = document.querySelectorAll('header, nav, .ae-nav, [data-gx-sticky]');
        for (var i = 0; i < noeuds.length; i++) {
            var cs;
            try { cs = window.getComputedStyle(noeuds[i]); } catch (err) { continue; }
            if (cs.position !== 'sticky' && cs.position !== 'fixed') continue;
            var r = noeuds[i].getBoundingClientRect();
            if (r.height > haut && r.height < 240) { haut = r.height; }
        }
        return haut;
    }

    function cibleDeLAncre(hash) {
        if (!hash || hash === '#') return null;
        var nom = hash.slice(1);
        try { nom = decodeURIComponent(nom); } catch (err) { /* tel quel */ }
        return document.getElementById(nom)
            || (document.getElementsByName(nom)[0] || null);
    }

    function defilerVers(el, doux) {
        var r = el.getBoundingClientRect();
        var haut = r.top + (window.pageYOffset || document.documentElement.scrollTop || 0);
        haut -= hauteurEnTeteCollant() + 12;
        try {
            window.parent.postMessage({
                channel: CHANNEL,
                type: 'scroll-to',
                offset: Math.max(0, Math.round(haut)),
                smooth: doux !== false
            }, parentOrigin);
        } catch (err) { /* pas de shell à l'écoute : rien de plus à faire */ }
    }

    document.addEventListener('click', function (e) {
        if (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        var a = e.target.closest && e.target.closest('a[href]');
        if (!a || a.hasAttribute('download')) return;
        var cible = (a.getAttribute('target') || '').toLowerCase();
        if (cible && cible !== '_self') return;
        var brut = a.getAttribute('href') || '';
        var url;
        try { url = new URL(brut, window.location.href); } catch (err) { return; }
        if (url.pathname !== window.location.pathname || url.search !== window.location.search) return;
        if (!url.hash) return;
        var el = cibleDeLAncre(url.hash);
        if (!el) return;                 // ancre morte : on laisse faire
        e.preventDefault();              // sans stopPropagation (voir ci-dessus)
        defilerVers(el, true);
    }, true);

    // Une adresse ouverte avec une ancre (#contact) doit s'y rendre aussi.
    function ancreInitiale() {
        var el = cibleDeLAncre(window.location.hash);
        if (el) { defilerVers(el, false); }
    }

    // Démarrage + pouls régulier léger pour les contenus qui grandissent
    // sans déclencher d'observer (widgets tiers, polices web…).
    /* ── LA MOLETTE — le défilement appartient au parent ──────────────────
       ⚠ L'iframe est haute comme son contenu et porte `scrolling="no"` : son
       document ne défile pas. Une molette qui s'y arrête ne remonte PAS
       jusqu'à la page parente — mesuré en direct sur /company/9659 à 1100 ×
       760 : `window.scrollY` du parent reste à 0, où que soit le curseur.
       Le symptôme lu par le client est « je ne peux pas descendre, ça reste
       sur le héros », parce que c'est là qu'on essaie en premier ; mais la
       page entière était concernée.

       On transmet donc le delta au parent — sauf si un conteneur interne peut
       réellement l'absorber (une liste qui défile, une fiche ouverte) : dans
       ce cas on ne touche à rien, c'est à lui de défiler.                   */
    function peutAbsorber(depart, deltaY) {
        for (var n = depart; n && n !== document.body && n !== document.documentElement; n = n.parentElement) {
            if (n.nodeType !== 1) { continue; }
            var style;
            try { style = window.getComputedStyle(n); } catch (err) { continue; }
            if (!/(auto|scroll|overlay)/.test(style.overflowY)) { continue; }
            var marge = n.scrollHeight - n.clientHeight;
            if (marge <= 1) { continue; }                 // scrollable en théorie, pas en pratique
            if (deltaY > 0 && n.scrollTop < marge - 1) { return true; }
            if (deltaY < 0 && n.scrollTop > 1) { return true; }
        }
        return false;
    }

    document.addEventListener('wheel', function (e) {
        if (e.defaultPrevented || e.ctrlKey) { return; }   // ctrl+molette = zoom
        var dy = e.deltaY;
        if (!dy) { return; }
        // deltaMode 1 = lignes, 2 = pages : on ramène en pixels.
        if (e.deltaMode === 1) { dy *= 16; }
        else if (e.deltaMode === 2) { dy *= (window.innerHeight || 600); }
        if (peutAbsorber(e.target, dy)) { return; }
        e.preventDefault();
        try {
            window.parent.postMessage({ channel: CHANNEL, type: 'wheel', deltaY: dy }, parentOrigin);
        } catch (err) { /* hors shell : rien à faire de plus */ }
    }, { passive: false });

    /* ══════════════════════════════════════════════════════════════════
       MÉDIAS DIFFÉRÉS — pourquoi le site plantait sur téléphone

       Le site est servi dans une iframe que le parent dimensionne à la
       HAUTEUR TOTALE de son contenu : c'est le parent qui défile. Il en
       découle une propriété que rien ne signale et qui coûte cher :

           la « fenêtre » de ce document fait 375 × 39 806 px,
           soit exactement la taille du document.

       Pour le navigateur, RIEN n'est donc hors écran. Aucun chargement
       différé ne se déclenche, aucun décodage n'est reporté : tout est
       « visible ». Sur la fiche 15865, mesuré en vue mobile :

           94 images décodées d'un coup ......... 137 Mo de pixels
           12 lecteurs YouTube vivants .......... ~180 Mo
           hauteur de page ...................... 39 806 px

       Au-delà du budget mémoire d'un onglet de téléphone : le moteur de
       rendu est tué, Chrome réessaie (d'où les deux rechargements), puis
       affiche « Impossible d'ouvrir cette page ». Sur ordinateur, la même
       page tient — d'où un défaut invisible au bureau.

       CE QU'ON FAIT. Les iframes ne gardent leur `src` que tant qu'elles
       sont proches de la bande réellement visible à l'écran, lue dans le
       parent par `bandeVisibleDirecte()`. Celles qui s'en éloignent le
       rendent, et le reprennent en approchant.

       ⚠ MESURÉ AVANT D'ÊTRE ÉCRIT : retirer le `src` des 12 iframes ne
       déplace RIEN — 12/12 boîtes identiques, hauteur de page inchangée
       (39 806 px avant comme après). Une iframe sans `src` conserve sa
       géométrie CSS. Le visiteur ne voit donc aucun saut.

       ⚠ ON NE TOUCHE PAS AUX IMAGES, et c'est une mesure, pas une intuition :
       le même essai sur les 94 images laisse 89 boîtes intactes mais en
       déforme 5 — l'une passe de 375 × 333 à 375 × 490 —, et la page se
       déplace de 32 px. Une feuille qui pose `object-fit: cover` sans fixer
       la hauteur laisse la boîte dépendre de l'image. Cinq sauts sous les
       doigts du visiteur ne valent pas les 137 Mo en jeu ici.

       Le poids des images se traite à la source : sur cette fiche, 53 des
       94 images sont servies bien plus grandes qu'elles ne s'affichent
       (1536 × 1024 pour une vignette de 84 px). Les demander au double de
       leur taille d'affichage rendrait ~61 Mo, sans une ligne de script.
       ══════════════════════════════════════════════════════════════════ */
    var MARGE_CHARGE = 1.5;   // on charge à 1,5 écran de distance
    var MARGE_REND   = 4;     // on rend au-delà de 4 écrans

    function mediasDifferes() {
        var bande = bandeVisibleDirecte();
        if (!bande) { return; }               // parent d'une autre origine

        var doc = document.documentElement.scrollHeight;

        // Page courte : la totalité tient en quelques écrans, le navigateur
        // s'en sort seul. On ne complique la vie de personne pour rien.
        if (doc < bande.height * 3) { return; }

        var cadres = document.getElementsByTagName('iframe');

        for (var i = 0; i < cadres.length; i++) {
            var cadre = cadres[i];
            var boite = cadre.getBoundingClientRect();
            var haut = boite.top + (window.pageYOffset || 0);
            var bas = haut + boite.height;

            // Distance en écrans entre l'élément et la bande visible.
            var ecart = Math.max(bande.offset - bas, haut - (bande.offset + bande.height));
            var ecrans = ecart / Math.max(1, bande.height);

            var src = cadre.getAttribute('src');

            if (src) {
                // Le gabarit a pu réécrire le `src` lui-même (liste de
                // lecture, composant vidéo) : on garde toujours la dernière
                // valeur vue, jamais une version périmée.
                cadre.setAttribute('data-gx-differe', src);

                if (ecrans > MARGE_REND) {
                    cadre.removeAttribute('src');
                }
            } else if (ecrans <= MARGE_CHARGE) {
                var garde = cadre.getAttribute('data-gx-differe');
                if (garde) { cadre.setAttribute('src', garde); }
            }
        }
    }

    /* Un écouteur `scroll` posé sur `window.parent` depuis l'iframe ne se
       déclenche pas de façon fiable d'un contexte à l'autre — c'est déjà le
       constat du suivi des modales plus haut. On relit donc la bande à
       intervalle : quelques lectures de géométrie, quatre fois par seconde. */
    function surveillerMedias() {
        try { mediasDifferes(); } catch (err) { /* jamais au prix de la page */ }
    }

    function boot() {
        watchImages();
        postHeight(true);
        var ticks = 0;
        var iv = setInterval(function () {
            postHeight(false);
            if (++ticks >= 20) clearInterval(iv); // ~10 s puis on s'appuie sur RO
        }, 500);

        // Au plus tôt : avant que les douze lecteurs n'aient fini de naître.
        surveillerMedias();
        setInterval(surveillerMedias, 250);
    }

    if (document.readyState === 'complete' || document.readyState === 'interactive') boot();
    else document.addEventListener('DOMContentLoaded', boot);
    window.addEventListener('load', function () {
        watchImages();
        postHeight(true);
        // Après la mise en page finale, sinon l'offset viserait à côté.
        setTimeout(ancreInitiale, 450);
    });
})();
</script>
