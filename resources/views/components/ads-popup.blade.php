{{-- ═══════════════════════════════════════════════════════════════════════
     Popup publicitaire rotatif (Ads Manager) — bas à droite.

     Rendu CÔTÉ SERVEUR : les annonces de la zone « popup_bottom_right » sont
     lues directement dans la base PARTAGÉE (tables ads / ad_placements), donc
     le popup s'affiche SANS dépendre d'un second serveur (admin) ni de CORS.

       • carrousel Swiper, rotation auto, durée PAR annonce (slide_duration) ;
       • bouton fermeture haut-droite : le popup revient au rafraîchissement
         suivant (ads.popup_dismiss_hours = 0) ;
       • image / vidéo / html / texte ;
       • tracking best-effort (impression pixel + clic beacon) vers l'admin ;
       • clic → destination directe (n'exige pas l'admin en ligne).

     Images : stockées côté admin (storage séparé) => URL ABSOLUE vers l'admin.
     À inclure une fois par page : @include('components.ads-popup')
     ═══════════════════════════════════════════════════════════════════════ --}}
@if(config('ads.popup_enabled', true))
@php
    $gxAdsAdminUrl = rtrim(config('ads.admin_url'), '/');
    $gxAdsZone     = config('ads.popup_zone', 'popup_bottom_right');
    $gxAdsDefault  = (int) config('ads.popup_default_duration', 5);
    // Contexte de page (home, city, activities…) : filtre display_locations.
    $gxCtx = ($adContext ?? null) === 'ville' ? 'city' : ($adContext ?? null);

    try {
        $gxToday     = now()->toDateString();
        $gxPlacement = \Illuminate\Support\Facades\DB::table('ad_placements')
            ->where('code', $gxAdsZone)->where('is_active', true)->first();

        $gxAds = collect();
        if ($gxPlacement) {
            $gxAds = \Illuminate\Support\Facades\DB::table('ads')
                ->join('ad_placement', 'ads.id', '=', 'ad_placement.ad_id')
                ->where('ad_placement.placement_id', $gxPlacement->id)
                ->where('ad_placement.is_active', true)
                ->where('ads.status', 'active')
                ->where(fn ($q) => $q->whereNull('ads.start_date')->orWhere('ads.start_date', '<=', $gxToday))
                ->where(fn ($q) => $q->whereNull('ads.end_date')->orWhere('ads.end_date', '>=', $gxToday))
                ->where(fn ($q) => $q->whereNull('ads.budget_total')->orWhereRaw('ads.budget_total > ads.budget_spent'))
                ->when($gxCtx, fn ($q) => $q->where(fn ($w) => $w
                    ->whereNull('ads.display_locations')
                    ->orWhereRaw('JSON_LENGTH(ads.display_locations) = 0')
                    ->orWhereJsonContains('ads.display_locations', $gxCtx)))
                ->select('ads.*')
                ->orderBy('ads.priority')
                ->limit(($gxPlacement->max_ads ?: 8))
                ->get();
        }
    } catch (\Throwable $e) {
        $gxAds = collect();
    }

    // URL absolue d'une image stockée côté admin (storages front/admin distincts).
    $gxAdsImg = function (?string $path) use ($gxAdsAdminUrl) {
        $path = trim((string) $path);
        if ($path === '') return '';
        if (\Illuminate\Support\Str::startsWith($path, ['http://', 'https://', '//'])) return $path;
        return $gxAdsAdminUrl . '/storage/' . ltrim($path, '/');
    };

    // Embed vidéo : YouTube/Vimeo => iframe ; sinon <video>.
    $gxAdsVideo = function (?string $url) {
        $url = trim((string) $url);
        if ($url === '') return '';
        if (preg_match('/(?:youtube\.com\/(?:watch\?v=|shorts\/|embed\/)|youtu\.be\/)([A-Za-z0-9_-]{11})/i', $url, $m)) {
            return '<div class="gxad-frame"><iframe src="https://www.youtube.com/embed/' . $m[1] . '?rel=0&mute=1" allow="encrypted-media" allowfullscreen></iframe></div>';
        }
        if (preg_match('/vimeo\.com\/(?:video\/)?(\d+)/i', $url, $m)) {
            return '<div class="gxad-frame"><iframe src="https://player.vimeo.com/video/' . $m[1] . '" allow="fullscreen" allowfullscreen></iframe></div>';
        }
        return '<div class="gxad-frame"><video src="' . e($url) . '" muted playsinline preload="metadata" controls></video></div>';
    };
@endphp

@if($gxAds->isNotEmpty())
<style>
    /* À GAUCHE : le bord droit est pris par la barre de raccourcis
       (welcome-home/partials/side-rail), qui recouvrait la pop-up. */
    #gx-ads-popup{position:fixed;left:20px;right:auto;bottom:20px;z-index:99990;width:320px;max-width:calc(100vw - 32px);background:#fff;border-radius:16px;box-shadow:0 24px 60px rgba(2,6,23,.30);overflow:hidden;opacity:0;visibility:hidden;transform:translateY(18px);transition:opacity .35s ease,transform .35s ease,width .35s ease,height .35s ease,left .35s ease,border-radius .35s ease}
    #gx-ads-popup.is-open{opacity:1;visibility:visible;transform:none}

    /* ── État RÉDUIT ──────────────────────────────────────────────────────
       Le « × » ne ferme plus la carte : elle glisse vers la GAUCHE et se
       réduit à un onglet collé au bord de l'écran. Il reste donc toujours de
       quoi la rouvrir — le visiteur dégage le coin sans perdre l'annonce.
       Sélecteurs id + classe : ils l'emportent sur les media queries plus
       bas, qui ne portent que l'id. */
    /* Doré de la charte : l'onglet est la SEULE porte de sortie de l'état
       réduit, et un onglet bleu nuit sur une page sombre serait invisible. */
    #gx-ads-popup.is-reduit{left:0;width:38px;height:128px;border-radius:0 12px 12px 0;background:#d4af37;max-width:38px;box-shadow:0 8px 22px rgba(212,175,55,.38)}
    #gx-ads-popup.is-reduit .swiper,
    #gx-ads-popup.is-reduit .gxad-label,
    #gx-ads-popup.is-reduit .gxad-close{display:none}
    #gx-ads-popup .gxad-poignee{display:none;position:absolute;inset:0;width:100%;height:100%;
        align-items:center;justify-content:center;border:0;background:transparent;color:#1a1304;cursor:pointer;
        font-size:11px;font-weight:800;letter-spacing:.09em;text-transform:uppercase;
        writing-mode:vertical-rl;transform:rotate(180deg)}
    #gx-ads-popup.is-reduit .gxad-poignee{display:flex}
    #gx-ads-popup.is-reduit:hover{background:#e3c254}
    #gx-ads-popup .gxad-close{position:absolute;top:8px;right:8px;z-index:6;width:30px;height:30px;border:0;border-radius:50%;background:rgba(15,23,42,.55);color:#fff;font-size:15px;line-height:1;cursor:pointer;display:flex;align-items:center;justify-content:center}
    #gx-ads-popup .gxad-close:hover{background:rgba(15,23,42,.85)}
    #gx-ads-popup .gxad-label{position:absolute;top:8px;left:10px;z-index:5;font-size:10px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:#fff;background:rgba(15,23,42,.45);border-radius:6px;padding:2px 7px}
    #gx-ads-popup .swiper{width:100%}
    #gx-ads-popup .gxad-slide{display:block;text-decoration:none;color:inherit;background:#0f172a}
    #gx-ads-popup .gxad-media{position:relative;width:100%;background:#0f172a}
    #gx-ads-popup .gxad-media img{width:100%;display:block;max-height:230px;object-fit:cover}
    #gx-ads-popup .gxad-frame{position:relative;padding-top:56.25%}
    #gx-ads-popup .gxad-frame iframe,#gx-ads-popup .gxad-frame video{position:absolute;inset:0;width:100%;height:100%;border:0;object-fit:cover}
    #gx-ads-popup .gxad-body{padding:12px 14px 14px;background:#fff}
    #gx-ads-popup .gxad-title{font-size:15px;font-weight:800;color:#0f172a;margin:0 0 4px;line-height:1.3}
    #gx-ads-popup .gxad-desc{font-size:13px;color:#64748b;line-height:1.5;margin:0}
    #gx-ads-popup .gxad-html{padding:12px 14px;background:#fff;font-size:13px;color:#0f172a}
    #gx-ads-popup .gxad-cta{display:inline-flex;align-items:center;gap:6px;margin-top:10px;padding:8px 16px;border-radius:999px;background:#0284c7;color:#fff;font-weight:700;font-size:13px;text-decoration:none}
    #gx-ads-popup .swiper-pagination{position:static;margin-top:8px;padding-bottom:10px}
    #gx-ads-popup .swiper-pagination-bullet-active{background:#0284c7}
    /* Flèches de navigation manuelle (annonce précédente / suivante) */
    #gx-ads-popup .gxad-nav{position:absolute;top:50%;transform:translateY(-50%);z-index:5;width:32px;height:32px;border:0;border-radius:50%;background:rgba(15,23,42,.5);color:#fff;font-size:14px;cursor:pointer;display:flex;align-items:center;justify-content:center;transition:background .2s}
    #gx-ads-popup .gxad-nav:hover{background:rgba(2,132,199,.9)}
    #gx-ads-popup .gxad-prev{left:8px}
    #gx-ads-popup .gxad-next{right:8px}
    #gx-ads-popup .gxad-nav.swiper-button-disabled{opacity:.35;cursor:default}
    /* Sous 992px, le bas de l'écran est occupé par la barre de raccourcis
       (≈ 76px) PUIS par le bouton « retour en haut », centré juste au-dessus
       (bas 92px, haut 134px) : la pop-up se place au-dessus des deux. */
    @media(max-width:992px){#gx-ads-popup{left:12px;bottom:146px}}
    @media(max-width:420px){#gx-ads-popup{right:12px;width:auto}}
</style>

<div id="gx-ads-popup" role="complementary" aria-label="Annonce"
     data-admin="{{ $gxAdsAdminUrl }}"
     data-reduit-minutes="{{ max(1, (int) config('ads.collapse_minutes', 30)) }}"
     data-zone="{{ $gxAdsZone }}">
    <span class="gxad-label">Annonce</span>
    <button class="gxad-close" type="button" aria-label="Réduire l'annonce">&times;</button>
    <button class="gxad-poignee" type="button" data-gxad-open aria-label="Afficher l'annonce">Annonce</button>
    <div class="swiper gxad-swiper">
        <div class="swiper-wrapper">
            @foreach($gxAds as $ad)
                @php
                    $dur = max(1, (int) ($ad->slide_duration ?: $gxAdsDefault)) * 1000;
                    $dest = trim((string) $ad->destination_url);
                    $newTab = (int) $ad->open_new_tab === 1;
                    $trackClick = $gxAdsAdminUrl . '/ads/track/click/' . $ad->id;
                    $trackImp   = $gxAdsAdminUrl . '/ads/track/impression/' . $ad->id;
                    $openTag = $dest !== ''
                        ? '<a class="gxad-slide" href="' . e($dest) . '"' . ($newTab ? ' target="_blank" rel="noopener"' : '') . ' data-gxad-click="' . e($trackClick) . '">'
                        : '<div class="gxad-slide">';
                    $closeTag = $dest !== '' ? '</a>' : '</div>';
                @endphp
                <div class="swiper-slide" data-swiper-autoplay="{{ $dur }}" data-gxad-imp="{{ e($trackImp) }}">
                    {!! $openTag !!}
                    @if($ad->type === 'video')
                        <div class="gxad-media">{!! $gxAdsVideo($ad->video_url ?: $ad->destination_url) !!}</div>
                        <div class="gxad-body"><h3 class="gxad-title">{{ $ad->titre }}</h3></div>
                    @elseif($ad->type === 'html' && $ad->html_content)
                        <div class="gxad-html">{!! $ad->html_content !!}</div>
                    @elseif($ad->type === 'text')
                        <div class="gxad-body">
                            <h3 class="gxad-title">{{ $ad->titre }}</h3>
                            @if($ad->text_content)<p class="gxad-desc">{{ $ad->text_content }}</p>@endif
                            @if($dest !== '')<span class="gxad-cta">En savoir plus <i class="fas fa-arrow-right"></i></span>@endif
                        </div>
                    @else
                        @php $img = $gxAdsImg($ad->image_path); @endphp
                        @if($img)<div class="gxad-media"><img src="{{ $img }}" alt="{{ $ad->titre }}" loading="lazy"></div>@endif
                        <div class="gxad-body">
                            <h3 class="gxad-title">{{ $ad->titre }}</h3>
                            @if($dest !== '')<span class="gxad-cta">Découvrir <i class="fas fa-arrow-right"></i></span>@endif
                        </div>
                    @endif
                    {!! $closeTag !!}
                </div>
            @endforeach
        </div>
        @if($gxAds->count() > 1)
            <div class="swiper-pagination"></div>
            <button class="gxad-nav gxad-prev" type="button" aria-label="Annonce précédente"><i class="fas fa-chevron-left"></i></button>
            <button class="gxad-nav gxad-next" type="button" aria-label="Annonce suivante"><i class="fas fa-chevron-right"></i></button>
        @endif
    </div>
</div>

<script>
(function () {
    var pop = document.getElementById('gx-ads-popup');
    if (!pop) return;

    var zone = pop.getAttribute('data-zone') || 'popup';

    /* ── Réduction retenue ~30 MINUTES ────────────────────────────────────
       Le « × » ne ferme plus l'annonce : il la replie en onglet contre le
       bord gauche, et cet état est retenu pendant la durée réglée (30 minutes
       par défaut).

       `localStorage` plutôt que `sessionStorage` : l'état doit valoir pour
       TOUTES les pages du domaine, les sites d'établissement compris — servis
       sous la même origine, iframe incluse, ils partagent ce stockage. Il
       survit donc à un changement de page, à un rechargement et à un nouvel
       onglet, ce que `sessionStorage`, propre à l'onglet, ne faisait pas.

       La valeur rangée est l'ÉCHÉANCE, pas un drapeau : relire une date évite
       d'avoir à purger le stockage au bon moment. La clé porte la zone, pour
       que deux emplacements d'annonce se replient indépendamment. */
    var CLE_REDUIT = 'gx_ads_popup_reduit_' + zone;

    var minutesReduit = parseFloat(pop.getAttribute('data-reduit-minutes'));
    if (!isFinite(minutesReduit) || minutesReduit <= 0) { minutesReduit = 30; }

    function reduitJusqua() {
        try { return parseInt(localStorage.getItem(CLE_REDUIT) || '0', 10) || 0; } catch (e) { return 0; }
    }

    function memoriser(echeance) {
        try {
            if (echeance) { localStorage.setItem(CLE_REDUIT, String(echeance)); }
            else { localStorage.removeItem(CLE_REDUIT); }
        } catch (e) {}
    }

    /* Reliquats des versions précédentes, qui SUPPRIMAIENT l'annonce : sans
       ce nettoyage, un visiteur l'ayant fermée hier ne reverrait jamais le
       nouvel onglet réduit. */
    try {
        sessionStorage.removeItem('gx_ads_popup_session_' + zone);
        localStorage.removeItem('gx_ads_popup_dismissed_' + zone);
    } catch (e) {}

    var reduit = Date.now() < reduitJusqua();
    if (reduit) { pop.classList.add('is-reduit'); }

    var slides = pop.querySelectorAll('.swiper-slide');
    var count  = slides.length;

    // Repliée, l'annonce ne montre rien : la compter serait une fausse vue.
    function fireImpression(slide) {
        if (!slide || slide._seen || reduit) return;
        slide._seen = true;
        var url = slide.getAttribute('data-gxad-imp');
        if (!url) return;
        try {
            var sep = url.indexOf('?') === -1 ? '?' : '&';
            var px = new Image();
            px.src = url + sep + 'url=' + encodeURIComponent(location.href) + '&_=' + Date.now();
        } catch (e) {}
    }

    // Clic tracké sans bloquer la navigation (beacon best-effort vers l'admin).
    pop.querySelectorAll('[data-gxad-click]').forEach(function (a) {
        a.addEventListener('click', function () {
            var url = a.getAttribute('data-gxad-click');
            if (!url) return;
            try {
                if (navigator.sendBeacon) { navigator.sendBeacon(url); }
                else { var px = new Image(); px.src = url + (url.indexOf('?') === -1 ? '?' : '&') + '_=' + Date.now(); }
            } catch (e) {}
        });
    });

    // Le carrousel tourne pendant que l'annonce est dépliée ; replié, il
    // n'aurait aucun spectateur — et ferait défiler des impressions fantômes.
    var swiper = null;

    function replier() {
        reduit = true;
        pop.classList.add('is-reduit');
        memoriser(Date.now() + minutesReduit * 60000);
        if (swiper && swiper.autoplay) { swiper.autoplay.stop(); }
    }

    function deplier() {
        reduit = false;
        pop.classList.remove('is-reduit');
        // Le geste du visiteur l'emporte sur la mémorisation : on efface
        // l'échéance plutôt que d'attendre qu'elle expire.
        memoriser(0);
        if (swiper) {
            // Le carrousel était en `display:none` : ses dimensions sont à
            // recalculer avant de le relancer, sinon la diapositive reste
            // large de zéro.
            if (typeof swiper.update === 'function') { swiper.update(); }
            if (swiper.autoplay && count > 1) { swiper.autoplay.start(); }
        }
        fireImpression(slides[swiper ? swiper.realIndex : 0] || slides[0]);
    }

    // Réduire : l'annonce occupe le coin de l'écran ; le visiteur doit pouvoir
    // le dégager. Elle n'est pas supprimée pour autant — elle se replie en
    // onglet, et l'échéance évite de refaire le geste à chaque page.
    pop.querySelector('.gxad-close').addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        replier();
    });

    pop.querySelector('[data-gxad-open]').addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        deplier();
    });

    // Charge Swiper (CSS+JS) si absent, puis initialise le carrousel.
    function ensureSwiper(cb) {
        if (typeof window.Swiper !== 'undefined') { return cb(); }
        if (!document.querySelector('link[data-gxad-swiper]')) {
            var l = document.createElement('link');
            l.rel = 'stylesheet'; l.setAttribute('data-gxad-swiper', '1');
            l.href = 'https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.css';
            document.head.appendChild(l);
        }
        var s = document.createElement('script');
        s.src = 'https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.js';
        s.onload = cb; s.onerror = cb;
        document.head.appendChild(s);
    }

    function reveal() { requestAnimationFrame(function () { pop.classList.add('is-open'); }); }

    ensureSwiper(function () {
        if (typeof window.Swiper === 'undefined') {
            // CDN indisponible : on affiche quand même la 1re annonce (statique).
            fireImpression(slides[0]);
            reveal();
            return;
        }
        var firstDur = parseInt(slides[0].getAttribute('data-swiper-autoplay'), 10) || 5000;
        swiper = new Swiper(pop.querySelector('.gxad-swiper'), {
            loop: count > 1,
            autoplay: count > 1 ? { delay: firstDur, disableOnInteraction: false } : false,
            pagination: count > 1 ? { el: pop.querySelector('.swiper-pagination'), clickable: true } : false,
            // Flèches manuelles précédent / suivant.
            navigation: count > 1 ? { prevEl: pop.querySelector('.gxad-prev'), nextEl: pop.querySelector('.gxad-next') } : false,
            on: {
                init: function () { fireImpression(slides[this.realIndex] || slides[0]); },
                slideChange: function () { fireImpression(slides[this.realIndex]); }
            }
        });
        // Arrivée en état replié : le carrousel ne doit pas défiler derrière
        // l'onglet.
        if (reduit && swiper.autoplay) { swiper.autoplay.stop(); }
        reveal();
    });
})();
</script>
@endif
@endif
