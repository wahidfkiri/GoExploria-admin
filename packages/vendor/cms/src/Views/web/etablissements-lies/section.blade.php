{{-- Établissements liés à une activité ou à une destination, en bas de page.
     Autonome : la section tombe dans des gabarits très différents, d'où les
     classes doublées, qui l'emportent sur les règles générales du gabarit. --}}
<style>
.gx-etl.gx-etl{all:initial;display:block;position:relative;box-sizing:border-box;clear:both;width:100%;padding:64px 20px;background:#f5f7f9;color:#16232b;font-family:inherit;font-size:16px;line-height:1.5}
.gx-etl.gx-etl *,.gx-etl.gx-etl *::before{box-sizing:border-box}
.gx-etl .gx-etl-cadre.gx-etl-cadre{max-width:1240px;margin:0 auto}
.gx-etl .gx-etl-tete.gx-etl-tete{display:flex;flex-wrap:wrap;align-items:flex-end;justify-content:space-between;gap:18px;margin:0 0 26px}
.gx-etl h2.gx-etl-titre.gx-etl-titre{margin:0;padding:0;color:#16232b;font-family:inherit;font-size:clamp(24px,3vw,34px);font-weight:700;line-height:1.2;letter-spacing:0;text-transform:none;text-align:left;overflow-wrap:anywhere}
.gx-etl p.gx-etl-compte.gx-etl-compte{margin:6px 0 0;padding:0;color:#51636d;font-size:15px;text-align:left}
.gx-etl .gx-etl-outils.gx-etl-outils{display:flex;flex-wrap:wrap;gap:10px}
.gx-etl .gx-etl-outils input.gx-etl-champ,.gx-etl .gx-etl-outils select.gx-etl-champ{width:230px;max-width:100%;height:44px;margin:0;padding:0 14px;border:1px solid #c5d0d6;border-radius:10px;background-color:#fff;color:#16232b;font:inherit;font-size:15px;box-shadow:none}
.gx-etl .gx-etl-grille.gx-etl-grille{display:grid;grid-template-columns:repeat(auto-fill,minmax(250px,1fr));gap:20px;transition:opacity .15s}
.gx-etl .gx-etl-grille[aria-busy="true"]{opacity:.5}
.gx-etl a.gx-etl-carte.gx-etl-carte{display:flex;flex-direction:column;overflow:hidden;margin:0;padding:0;border:1px solid #dde4e8;border-radius:14px;background:#fff;color:#16232b;text-decoration:none;transition:transform .2s,box-shadow .2s}
.gx-etl a.gx-etl-carte.gx-etl-carte:hover{transform:translateY(-3px);box-shadow:0 14px 30px rgba(16,35,43,.13)}
.gx-etl a.gx-etl-carte.gx-etl-carte:focus-visible,.gx-etl button.gx-etl-plus.gx-etl-plus:focus-visible{outline:3px solid #0b6b88;outline-offset:2px}
.gx-etl .gx-etl-photo.gx-etl-photo{position:relative;display:flex;align-items:center;justify-content:center;aspect-ratio:16/10;background:#e3eaee}
.gx-etl .gx-etl-photo svg{width:44px;height:44px;fill:#a3b4bd}
.gx-etl .gx-etl-photo img{position:absolute;inset:0;z-index:1;width:100%;height:100%;max-width:none;margin:0;object-fit:cover;border-radius:0}
.gx-etl .gx-etl-corps.gx-etl-corps{display:flex;flex:1;flex-direction:column;gap:4px;padding:16px;text-align:left}
.gx-etl .gx-etl-corps strong{color:#16232b;font-size:17px;font-weight:700;line-height:1.3;overflow-wrap:anywhere}
.gx-etl .gx-etl-categorie.gx-etl-categorie{color:#0b6b88;font-size:13px;font-weight:600}
.gx-etl .gx-etl-ville.gx-etl-ville{color:#51636d;font-size:14px}
.gx-etl .gx-etl-lien.gx-etl-lien{margin-top:auto;padding-top:10px;color:#0b6b88;font-size:14px;font-weight:700}
.gx-etl p.gx-etl-vide.gx-etl-vide{margin:0;padding:30px 0;color:#51636d;text-align:center}
.gx-etl .gx-etl-suite.gx-etl-suite{margin-top:28px;text-align:center}
.gx-etl button.gx-etl-plus.gx-etl-plus{display:inline-block;min-height:46px;margin:0;padding:0 26px;border:0;border-radius:999px;background:#0b6b88;color:#fff;font:inherit;font-size:15px;font-weight:700;cursor:pointer}
.gx-etl button.gx-etl-plus.gx-etl-plus:hover{background:#08536a}
.gx-etl .gx-etl-suite[hidden],.gx-etl p.gx-etl-vide[hidden]{display:none}
@media(max-width:600px){.gx-etl.gx-etl{padding:44px 16px}.gx-etl .gx-etl-outils.gx-etl-outils,.gx-etl .gx-etl-outils input.gx-etl-champ,.gx-etl .gx-etl-outils select.gx-etl-champ{width:100%}}
</style>
<section class="gx-etl" id="etablissements-lies" data-adresse="{{ $adresse }}" aria-labelledby="gxEtlTitre">
    <div class="gx-etl-cadre">
        <div class="gx-etl-tete">
            <div>
                <h2 class="gx-etl-titre" id="gxEtlTitre">Établissements · {{ $nom }}</h2>
                <p class="gx-etl-compte" aria-live="polite">{{ $total }} établissement{{ $total > 1 ? 's' : '' }}</p>
            </div>
            @if($total > \Vendor\Cms\Support\EtablissementsLies::PAR_PAGE)
            <div class="gx-etl-outils">
                <input type="search" class="gx-etl-champ" data-etl-recherche maxlength="80" placeholder="Nom ou ville…" aria-label="Rechercher un établissement">
                @if(count($categories) > 1)
                <select class="gx-etl-champ" data-etl-categorie aria-label="Filtrer par catégorie">
                    <option value="">Toutes les catégories</option>
                    @foreach($categories as $c)<option value="{{ $c['id'] }}">{{ $c['nom'] }} ({{ $c['nombre'] }})</option>@endforeach
                </select>
                @endif
            </div>
            @endif
        </div>
        <div class="gx-etl-grille">@include('cms::web.etablissements-lies.cartes', ['lignes' => $page['lignes']])</div>
        <p class="gx-etl-vide" hidden>Aucun établissement ne correspond.</p>
        <div class="gx-etl-suite" @if($page['reste'] === 0) hidden @endif>
            <button type="button" class="gx-etl-plus">Voir plus d'établissements</button>
        </div>
    </div>
</section>
@if($total > \Vendor\Cms\Support\EtablissementsLies::PAR_PAGE)
<script>
(function () {
    var zone = document.getElementById('etablissements-lies');
    if (!zone) { return; }
    var un = function (s) { return zone.querySelector(s); };
    var grille = un('.gx-etl-grille'), suite = un('.gx-etl-suite'), compte = un('.gx-etl-compte'), vide = un('.gx-etl-vide');
    var recherche = un('[data-etl-recherche]'), categorie = un('[data-etl-categorie]');
    var page = 1, numero = 0, attente = null;

    function charger(voulue) {
        var moi = ++numero;
        var p = new URLSearchParams({ page: voulue });
        if (recherche.value.trim()) { p.set('q', recherche.value.trim()); }
        if (categorie && categorie.value) { p.set('categorie', categorie.value); }
        grille.setAttribute('aria-busy', 'true');

        fetch(zone.getAttribute('data-adresse') + '?' + p, { headers: { Accept: 'application/json' } })
            .then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.json(); })
            .then(function (d) {
                if (moi !== numero) { return; }
                if (voulue === 1) { grille.innerHTML = d.html; } else { grille.insertAdjacentHTML('beforeend', d.html); }
                page = voulue;
                suite.hidden = d.reste === 0;
                vide.hidden = d.total !== 0;
                compte.textContent = d.total + ' établissement' + (d.total > 1 ? 's' : '');
            })
            .catch(function () { if (moi === numero) { compte.textContent = 'La liste n’a pas pu être chargée. Réessayez.'; } })
            .then(function () { if (moi === numero) { grille.removeAttribute('aria-busy'); } });
    }

    un('.gx-etl-plus').addEventListener('click', function () { charger(page + 1); });
    recherche.addEventListener('input', function () { clearTimeout(attente); attente = setTimeout(function () { charger(1); }, 300); });
    if (categorie) { categorie.addEventListener('change', function () { charger(1); }); }
})();
</script>
@endif
