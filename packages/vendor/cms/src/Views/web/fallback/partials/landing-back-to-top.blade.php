{{-- ═══════════════════════════════════════════════════════════════════════
     Bouton « retour en haut » — LE composant du site public.

     Rangé sous `web/fallback/` pour des raisons d'histoire : il est en
     réalité partagé par tout le front. Ses hôtes, au 31 décembre 2026 :

       · shell des établissements   cms::web.embed.platform-shell
       · landing de repli          cms::web.fallback.landing  (sous condition)
       · chaîne vidéo / page vidéo cms::web.fallback.landing-chaine-videos,
                                   cms::web.fallback.landing-video
       · pages de GABARIT          activities::landing.activity-page
                                   travel-destination::landing.index
                                   home-v2.pages.category-page

     Pourquoi lui et pas `home-v2.components.ButtonTop` : son icône est un SVG
     en ligne (ButtonTop dépend de Font Awesome, absent de la page d'activité
     et de la page de catégorie — le bouton y serait un rond vide), il est
     centré en bas (ButtonTop est à droite, sous la barre de raccourcis, qui
     recouvre son centre), et son z-index est 9 998 contre 1 000.

     ⚠ Les gabarits n'embarquent PAS ce bouton eux-mêmes : le vérificateur
     (scripts/verifier_gabarit.py, côté admin) interdit `position: fixed`
     dans un gabarit, parce que le site d'un établissement est servi en
     iframe sans défilement propre. C'est la page HÔTE qui le pose.
     ═══════════════════════════════════════════════════════════════════════ --}}
@once
    <style>
        /* Centré en bas : le coin bas-gauche est occupé par la pop-up
           publicitaire, et le bord droit par la barre de raccourcis.

           ⚠ Centrage par marges automatiques (left:0 + right:0 + margin auto),
           PAS par `left:50%` + `translateX(-50%)` : le `transform` porte déjà
           l'animation d'apparition (translateY), et les deux usages se
           remplaçaient l'un l'autre — mesuré en ligne, le bouton restait
           décalé d'une demi-largeur. */
        .cms-back-to-top {
            position: fixed;
            left: 0;
            right: 0;
            margin-left: auto;
            margin-right: auto;
            /* `--cms-btt-degagement` est posé par le script quand la bannière
               publicitaire de bas de page (.gxbb) est déployée : elle part du
               bord droit jusqu'à 360 px du bord gauche, c'est-à-dire PAR-DESSUS
               le centre, et son z-index est 2 147 483 600 — le bouton
               disparaissait dessous. Un décalage ADDITIF, et non un `bottom`
               réécrit : la règle mobile ci-dessous garde ainsi la main sur la
               valeur de base. */
            bottom: calc(24px + var(--cms-btt-degagement, 0px) + env(safe-area-inset-bottom, 0px));
            z-index: 9998;
            width: 46px;
            height: 46px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: #111827;
            background: #f2b705;
            border: 1px solid rgba(255, 255, 255, .5);
            border-radius: 50%;
            box-shadow: 0 14px 34px rgba(0, 0, 0, .28);
            opacity: 0;
            pointer-events: none;
            transform: translateY(14px);
            transition: opacity .22s ease, transform .22s ease, background .22s ease;
        }

        .cms-back-to-top.is-visible {
            opacity: 1;
            pointer-events: auto;
            transform: translateY(0);
        }

        .cms-back-to-top:hover,
        .cms-back-to-top:focus {
            color: #111827;
            background: #ffd84a;
            text-decoration: none;
            outline: none;
        }

        .cms-back-to-top svg {
            width: 20px;
            height: 20px;
            display: block;
        }

        /* Sous 992px, la barre de raccourcis devient une barre horizontale en
           bas (≈ 76px) : le bouton passe au-dessus d'elle.

           ⚠ `--cms-btt-degagement` DOIT être repris ici. Cette règle réécrit
           `bottom` en entier : sans la variable, le dégagement de la bannière
           publicitaire était simplement perdu sous 992px. Mesuré à 375 px de
           large sur les gabarits Poudreuse, Brasero et Nocturne — le bouton
           se retrouvait 84 px À L'INTÉRIEUR de la bannière, donc invisible,
           alors que tout était juste sur grand écran. */
        @media (max-width: 992px) {
            .cms-back-to-top {
                bottom: calc(92px + var(--cms-btt-degagement, 0px) + env(safe-area-inset-bottom, 0px));
            }
        }

        @media (max-width: 640px) {
            .cms-back-to-top {
                width: 42px;
                height: 42px;
            }
        }
    </style>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const button = document.querySelector('[data-cms-back-to-top]');
            if (!button) return;

            /* Garde-fou : dans une iframe, `position: fixed` se cale sur la
               boîte de l'iframe — haute comme tout le document et sans
               défilement propre. Le bouton resterait collé tout en bas de la
               page au lieu de suivre le visiteur, et `window.scrollY` y vaut
               toujours 0 : il ne se montrerait même jamais. C'est le shell
               PARENT qui en pose un, au bon endroit.

               Même première ligne que le pont enfant (child-bridge). La vue
               `landing` fait déjà ce tri avec sa propre condition ;
               cette ligne protège les hôtes à venir, qui l'oublieront. */
            if (window.self !== window.top) { button.remove(); return; }

            /* Dégagement de la bannière publicitaire de bas de page.

               Elle est injectée sur TOUTES les pages du site public par
               App\Http\Middleware\InjectAdsBottomBanner, donc aussi sur les
               pages de gabarit. Elle occupe la bande basse du bord droit
               jusqu'à 360 px du bord gauche — le bouton, centré, tombe en
               plein dedans — et son z-index (2 147 483 600) passe très
               au-dessus du nôtre. Le remonter d'une hauteur de bannière est
               la seule issue : lui disputer le z-index la masquerait, elle.

               On mesure la scène plutôt que de coder sa hauteur en dur : elle
               vaut 112 px au-dessus de 1 100 px de large, 92 px en dessous,
               et rien ne dit qu'elle ne changera pas. Quand le visiteur la
               réduit (classe `is-reduit`), il ne reste qu'une pastille dans
               le coin DROIT : le centre se libère, et le décalage retombe. */
            let degagement = null;

            function calerSurLaBanniere() {
                const banniere = document.querySelector('.gxbb');
                const scene = banniere && banniere.querySelector('.gxbb__stage');

                let valeur = 0;

                if (scene && ! banniere.classList.contains('is-reduit')) {
                    // +10px d'air entre la bannière et le bouton.
                    valeur = Math.round(scene.getBoundingClientRect().height) + 10;
                }

                if (valeur === degagement) return;      // rien n'a bougé

                degagement = valeur;
                button.style.setProperty('--cms-btt-degagement', valeur + 'px');
            }

            function syncBackToTop() {
                button.classList.toggle('is-visible', window.scrollY > 420);
                calerSurLaBanniere();
            }

            button.addEventListener('click', function (event) {
                event.preventDefault();
                window.scrollTo({ top: 0, behavior: 'smooth' });
            });

            syncBackToTop();
            window.addEventListener('scroll', syncBackToTop, { passive: true });
            window.addEventListener('resize', calerSurLaBanniere, { passive: true });

            /* La bannière arrive APRÈS nous : le middleware l'insère en fin de
               document, et son propre script peut la réduire plus tard. Deux
               mesures différées suffisent — le premier défilement recalera de
               toute façon. */
            setTimeout(calerSurLaBanniere, 400);
            setTimeout(calerSurLaBanniere, 1600);

            /* Réduire ou rouvrir la bannière ne produit ni défilement ni
               redimensionnement : sans cette ligne, le bouton resterait
               remonté de 122 px au-dessus du vide. En phase de capture, pour
               ne pas dépendre de l'ordre des écouteurs, et avec le délai de
               sa propre transition (.35s). */
            document.addEventListener('click', function (event) {
                const cible = event.target;
                if (cible && cible.closest && cible.closest('.gxbb')) {
                    setTimeout(calerSurLaBanniere, 400);
                }
            }, true);
        });
    </script>
@endonce

<a href="#top" class="cms-back-to-top" data-cms-back-to-top aria-label="Retour en haut" title="Retour en haut">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M12 19V5"></path>
        <path d="M5 12l7-7 7 7"></path>
    </svg>
</a>
