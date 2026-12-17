{{-- ══════════════════════════════════════════════════════════════════════
     FLÈCHES HAUT / BAS — navigation de section en section, du héros au pied
     de page, sur les pages destination.

     Les « arrêts » sont recalculés à chaque clic (le contenu du CMS, la carte
     et les menus changent de hauteur après chargement) : toutes les <section>
     de <main>, le héros et le <footer>, en ne gardant que les plus fines —
     une section qui en contient d'autres (le bloc du CMS fait 30 000 px) est
     remplacée par ses sections intérieures. L'en-tête est fixé en haut : on
     s'arrête sous lui (--gx-entete-plateforme, mesurée par index.blade.php).

     Placées à gauche de la barre de raccourcis (#gxRail, droite de l'écran),
     au-dessous des fenêtres de la page (z-index 10200) et de l'en-tête.
     ══════════════════════════════════════════════════════════════════════ --}}
<div class="gx-fleches" id="gxFleches" aria-label="Navigation entre les sections">
    <button type="button" class="gx-fleches__btn" data-sens="-1" aria-label="Section précédente" title="Section précédente">
        <svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path d="M12 19V5M5 12l7-7 7 7" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
    </button>
    <button type="button" class="gx-fleches__btn" data-sens="1" aria-label="Section suivante" title="Section suivante">
        <svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path d="M12 5v14M5 12l7 7 7-7" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
    </button>
</div>

<style>
    .gx-fleches {
        position: fixed;
        right: 112px;
        top: 50%;
        transform: translateY(-50%);
        z-index: 10030;
        display: flex;
        flex-direction: column;
        gap: 14px;
    }
    .gx-fleches__btn {
        width: 52px;
        height: 52px;
        border-radius: 50%;
        border: 0;
        background: #ffffff;
        color: #1f2937;
        box-shadow: 0 4px 16px rgba(0, 0, 0, .18);
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        padding: 0;
        transition: transform .2s ease, box-shadow .2s ease, opacity .25s ease;
    }
    .gx-fleches__btn:hover {
        transform: translateY(-1px);
        box-shadow: 0 6px 20px rgba(0, 0, 0, .26);
    }
    .gx-fleches__btn:focus-visible {
        outline: 3px solid #f5a623;
        outline-offset: 2px;
    }
    .gx-fleches__btn[disabled] {
        opacity: .35;
        cursor: default;
        transform: none;
    }
    @media (max-width: 768px) {
        .gx-fleches { right: 12px; top: auto; bottom: 96px; transform: none; gap: 10px; }
        .gx-fleches__btn { width: 42px; height: 42px; }
    }
    @media print {
        .gx-fleches { display: none !important; }
    }
</style>

<script>
(function () {
    var bloc = document.getElementById('gxFleches');
    if (!bloc) return;

    function hauteurEntete() {
        var v = parseInt(getComputedStyle(document.documentElement).getPropertyValue('--gx-entete-plateforme'), 10);
        return isNaN(v) ? 96 : v;
    }

    // Arrêts : sections visibles les plus fines, triées par position.
    function arrets() {
        var main = document.querySelector('main') || document.body;
        var candidats = Array.prototype.slice.call(main.querySelectorAll('section, .builder-hero, #hero'));
        var pied = document.querySelector('footer');
        if (pied) candidats.push(pied);

        candidats = candidats.filter(function (el) {
            if (el.offsetHeight < 120 || el.getClientRects().length === 0) return false;
            // Conteneur d'autres sections : on garde ses sections intérieures.
            var enfant = el.querySelector('section');
            return !(enfant && enfant.offsetHeight >= 120 && el.tagName !== 'FOOTER');
        });

        var tops = candidats.map(function (el) {
            return Math.round(el.getBoundingClientRect().top + window.pageYOffset);
        }).sort(function (a, b) { return a - b; });

        // Sections imbriquées ou collées : un seul arrêt par 40 px.
        var uniques = [0];
        tops.forEach(function (t) {
            if (t - uniques[uniques.length - 1] > 40) uniques.push(t);
        });
        return uniques;
    }

    function position() {
        return window.pageYOffset + hauteurEntete();
    }

    function aller(sens) {
        var liste = arrets();
        var ici = position();
        var cible = null;
        if (sens > 0) {
            for (var i = 0; i < liste.length; i++) {
                if (liste[i] > ici + 8) { cible = liste[i]; break; }
            }
            if (cible === null) cible = document.documentElement.scrollHeight;
        } else {
            for (var j = liste.length - 1; j >= 0; j--) {
                if (liste[j] < ici - 8) { cible = liste[j]; break; }
            }
            if (cible === null) cible = 0;
        }
        var y = cible === 0 ? 0 : Math.max(0, cible - hauteurEntete());
        window.scrollTo({ top: y, behavior: 'smooth' });
    }

    var haut = bloc.querySelector('[data-sens="-1"]');
    var bas = bloc.querySelector('[data-sens="1"]');

    function etat() {
        haut.disabled = window.pageYOffset < 4;
        bas.disabled = window.innerHeight + window.pageYOffset >= document.documentElement.scrollHeight - 4;
    }

    haut.addEventListener('click', function () { aller(-1); });
    bas.addEventListener('click', function () { aller(1); });
    window.addEventListener('scroll', etat, { passive: true });
    window.addEventListener('resize', etat, { passive: true });
    etat();
})();
</script>
