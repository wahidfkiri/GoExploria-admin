{{-- flag-icons CDN (non bloquant) — services-mega-menu-v2.css est déjà dans welcome.bundle.css --}}
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flag-icons@7.2.3/css/flag-icons.min.css" media="print" onload="this.media='all'">
<noscript><link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flag-icons@7.2.3/css/flag-icons.min.css"></noscript>
<?php request()->attributes->set('gx_flag_icons', true); ?>

<style>
    /* ── Alignement de tous les items du header sur une même ligne ── */
    .header-v2 .nav-container{display:flex;align-items:center}
    .header-v2 .nav-menu{display:flex;align-items:center}
    .header-v2 .nav-menu > li{display:flex;align-items:center;margin:0}
    .header-v2 .nav-menu > li > a{display:inline-flex;align-items:center;line-height:1}
    .header-v2 .nav-right{display:flex;align-items:center}

    /* Item "Next Level" (remplace « Nos Services ») — lien texte stylé */
    .nav-menu-v2-nextlevel a.nav-nextlevel-link{
        display:inline-flex;align-items:center;gap:6px;padding:6px 14px;border-radius:20px;
        font-size:13px;font-weight:700;letter-spacing:.5px;line-height:1;text-decoration:none;
        color:#0a1628;background:linear-gradient(135deg,#f6d365,#d4af37);
        box-shadow:0 2px 8px rgba(212,175,55,.35);transition:transform .2s ease,box-shadow .2s ease,filter .2s ease;
    }
    .nav-menu-v2-nextlevel a.nav-nextlevel-link:hover{transform:translateY(-1px);box-shadow:0 5px 14px rgba(212,175,55,.5);filter:brightness(1.05);color:#0a1628 !important}
    @media(max-width:992px){.nav-menu-v2-nextlevel a.nav-nextlevel-link{padding:5px 11px;font-size:12px}}
</style>

@php
    $supportedLocales = [
        'fr' => ['flag' => 'fr', 'code' => 'FR', 'label' => __('home-v2.language.fr')],
        'en' => ['flag' => 'gb', 'code' => 'EN', 'label' => __('home-v2.language.en')],
        'es' => ['flag' => 'es', 'code' => 'ES', 'label' => __('home-v2.language.es')],
        'de' => ['flag' => 'de', 'code' => 'DE', 'label' => __('home-v2.language.de')],
        'it' => ['flag' => 'it', 'code' => 'IT', 'label' => __('home-v2.language.it')],
    ];
    $currentLocale = app()->getLocale();
    if (! array_key_exists($currentLocale, $supportedLocales)) {
        $currentLocale = 'fr';
    }
    $currentLanguage = $supportedLocales[$currentLocale];
    $headerVideoChannelUrl = \Illuminate\Support\Facades\Route::has('cms.videos.channel')
        ? route('cms.videos.channel')
        : url('/chaine-videos');
@endphp

{{-- Header Component --}}
<header class="header-v2">
    <!-- <div class="header-top">
        <div class="header-contact">
            <a href="mailto:{{ __('home-v2.common.email') }}">{{ __('home-v2.common.email') }}</a>
        </div>
        <div class="header-promo">
            <span>GO PROMO</span>
        </div>
    </div> -->
    
    <nav class="header-nav">
        <div class="nav-container">
            <div class="nav-left">
                <button class="vertical-menu-v2-trigger menu-toggle" id="openVerticalMenu" aria-label="Menu Principal">
                    <span></span>
                    <span></span>
                    <span></span>
                </button>
                
                <a href="/" class="logo">
                    {{-- Logo « GoExploria Business-Tourisme » (fond transparent),
                         même fichier sur desktop et mobile. Dimensions en ligne :
                         styles.css force .logo img en carré 60×60 sous 992 px,
                         ce qui écraserait ce logo horizontal. --}}
                    <img src="{{ asset('logo-business-tourisme.png') }}" alt="GoExploria Business-Tourisme"
                         style="display:block;height:clamp(52px,6.5vw,84px);width:auto;max-width:none;max-height:none;object-fit:contain;">
                </a>
                <a href="#section-carte-amerique-nord" class="logo-map-link" title="Voir la carte interactive">
                    <img src="{{ asset('header_info/map2.png') }}" alt="Carte Interactive" class="logo-map-icon">
                </a>
            </div>
            
            <div class="nav-center">
                <ul class="nav-menu">
                    <li><a href="{{ route('valeurs') }}">{{ __('home-v2.header.menu.values') }}</a></li>
                    <li class="nav-menu-v2-nextlevel" id="nextLevelMenuItem">
                        <a href="/company/3/go-exploria-business-next-level" target="_blank" rel="noopener noreferrer" class="nav-nextlevel-link">Next Level</a>
                    </li>
                    <!-- <li class="nav-menu-v2-has-videos" id="videosMenuItem">
                        <a href="#videos">VIDÃ‰OS</a>
                    </li> -->
                    <li>
                        <a href="{{ $headerVideoChannelUrl }}" class="nav-video-channel-link" target="_blank" rel="noopener noreferrer">
                            <i class="fas fa-video" aria-hidden="true"></i>
                            <span>Chaîne vidéos</span>
                        </a>
                    </li>
                    {{-- « ACTIVITÉS » : seulement si la page l'active (pages destination,
                         via platform-header). Le méga-menu est fourni par la page. --}}
                    @if(!empty($gxHeaderActivitesMenu))
                    <li class="nav-menu-v2-activites">
                        <a href="#activites" id="gxHeaderActivitesTrigger" role="button" aria-haspopup="true" aria-expanded="false" aria-controls="tdActMega">
                            <span>ACTIVITÉS</span>
                            <i class="fas fa-chevron-down" aria-hidden="true"></i>
                        </a>
                    </li>
                    @endif
                    <li class="nav-menu-v2-has-plans" style="display:none" id="plansMenuItem">
                        <a href="#section-nos-plans" id="plansMenuTrigger">{{ __('home-v2.header.menu.plans') }}</a>
                    </li>
                    <li><a href="{{ route('contact') }}">CONTACTEZ NOUS</a></li>
                    {{-- Inscription des particuliers (paquet individuals) ; un particulier déjà connecté va à son espace. --}}
                    {{-- Repli sur l'ancien lien si le paquet n'est pas chargé (cache de routes périmé, déploiement incomplet). --}}
                    @php
                        $gxCompteUrl = route('mon-compte');
                        if (\Illuminate\Support\Facades\Route::has('individuals.register')) {
                            $gxCompteUrl = \Vendor\Individuals\Support\IndividualAccounts::isIndividual(auth()->user())
                                ? route('app.home') : route('individuals.register');
                        }
                    @endphp
                    <li><a href="{{ $gxCompteUrl }}" class="nav-account-icon" title="{{ __('home-v2.common.account') }}" aria-label="{{ __('home-v2.common.account') }}"><i class="fas fa-user-circle"></i>Activer Mon Compte</a></li>
                </ul>
            </div>
            
            @include('welcome-home.components.ServicesMegaMenuV2')
            @include('welcome-home.components.PlansMegaMenu')
            
            <div class="nav-right">
                {{-- Ancienne icône de recherche (#mobileSearchTrigger) retirée : on garde uniquement celle après « PLANS PARTENAIRES » --}}
                <a href="{{ route('devis') }}" class="nav-devis-btn" target="_blank" rel="noopener noreferrer" aria-label="Plans partenaires" title="Plans partenaires">
                    <i class="fas fa-file-signature" aria-hidden="true"></i>
                    <span>PLANS PARTENAIRES</span>
                </a>
                {{-- « PLANS PARTENAIRES » est plus long que l'ancien libellé : sans
                     ces règles la barre débordait de l'écran entre 1201 et 1440 px
                     (mesuré : +52 px à 1280 px). Sous 1280 px, icône seule comme
                     sous 1200 px (styles.css). --}}
                <style>
                    @media (min-width: 1201px) and (max-width: 1440px) {
                        .header-v2 .nav-devis-btn { padding: 10px 14px !important; font-size: 12px !important; letter-spacing: 0 !important; gap: 6px !important; }
                        .header-v2 .nav-right { gap: 12px !important; }
                    }
                    @media (min-width: 1201px) and (max-width: 1279px) {
                        .header-v2 .nav-devis-btn { width: 40px; min-width: 40px; padding: 0 !important; border-radius: 50% !important; }
                        .header-v2 .nav-devis-btn span { display: none; }
                    }
                </style>

                {{-- Icône de recherche (après « PLANS PARTENAIRES ») : ouvre la barre de recherche déroulante --}}
                <button type="button" class="nav-icon hdr-search-toggle" id="hdrSearchToggle" aria-label="Rechercher" aria-expanded="false" aria-controls="hdrSearchPanel">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <circle cx="11" cy="11" r="8"></circle>
                        <path d="m21 21-4.35-4.35"></path>
                    </svg>
                </button>
                {{-- â€”â€” Language Switcher â€”â€” --}}
                <div class="lang-switcher" id="langSwitcher">
                    <button class="lang-btn" id="langBtn" aria-label="{{ __('home-v2.language.select') }}" aria-expanded="false">
                        <span class="fi fi-{{ $currentLanguage['flag'] }} lang-flag" id="langCurrentFlag"></span>
                        <span class="lang-code" id="langCurrentCode">{{ $currentLanguage['code'] }}</span>
                        <svg class="lang-chevron" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                            <polyline points="6 9 12 15 18 9"></polyline>
                        </svg>
                    </button>
                    <ul class="lang-dropdown" id="langDropdown" role="listbox">
                        @foreach ($supportedLocales as $localeCode => $localeData)
                            <li class="lang-option {{ $localeCode === $currentLocale ? 'lang-active' : '' }}" role="option" data-lang="{{ $localeCode }}" data-flag="{{ $localeData['flag'] }}" data-code="{{ $localeData['code'] }}">
                                <span class="fi fi-{{ $localeData['flag'] }} lang-flag"></span>
                                <span class="lang-name">{{ $localeData['label'] }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
                <a href="{{ route('favoris') }}" class="nav-icon" aria-label="{{ __('home-v2.common.favorites') }}">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path>
                    </svg>
                </a>
                <a href="{{ route('panier') }}" class="nav-icon cart" aria-label="{{ __('home-v2.common.cart') }}">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="9" cy="21" r="1"></circle>
                        <circle cx="20" cy="21" r="1"></circle>
                        <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path>
                    </svg>
                    <!-- <span class="cart-badge">0</span> -->
                </a>
            </div>
        </div>
    </nav>

    {{-- Seconde ligne : la zone de recherche de la bannière d'accueil, pour
         les pages qui n'ont pas cette bannière. Posée DANS l'en-tête pour
         entrer dans la hauteur que les pages hôtes mesurent. --}}
    @includeWhen($gxHeaderSearchBar ?? false, 'welcome-home.partials.header-search-bar')
</header>

<script>
    // ── Header transparent en haut de page, verre au scroll ──────────────────
    (function () {
        var setScrolled = function () { document.body.classList.toggle('hdr-scrolled', window.scrollY > 20); };
        setScrolled();
        window.addEventListener('scroll', setScrolled, { passive: true });
    })();

    // ── L'icône de recherche du header AFFICHE / MASQUE la barre du hero (.go-hero-search-layer) ──
    document.addEventListener('DOMContentLoaded', function () {
        var toggle = document.getElementById('hdrSearchToggle');
        if (!toggle) return;

        function isOpen() { return document.body.classList.contains('hero-search-visible'); }
        function open() {
            document.body.classList.add('hero-search-visible');
            toggle.setAttribute('aria-expanded', 'true');
            toggle.classList.add('is-active');
            // Remonter en haut : la barre est ancrée dans le hero, on la rend visible à l'écran
            window.scrollTo({ top: 0, behavior: 'smooth' });
            setTimeout(function () {
                var input = document.getElementById('searchBarInput');
                if (input) input.focus();
            }, 260);
        }
        function close() {
            document.body.classList.remove('hero-search-visible');
            toggle.setAttribute('aria-expanded', 'false');
            toggle.classList.remove('is-active');
        }
        toggle.addEventListener('click', function (e) {
            e.preventDefault(); e.stopPropagation();
            isOpen() ? close() : open();
        });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
    });
</script>

<script>
    // Déclencheur JS pour le dropdown Vidéos
    (function() {
        const trigger = document.getElementById('videosMenuItem');
        const dropdown = document.getElementById('videosDropdown');
        if (!trigger || !dropdown) return;

        function closeDropdown() {
            dropdown.classList.remove('active');
        }

        // Ouverture/fermeture au survol
        trigger.addEventListener('mouseenter', () => dropdown.classList.add('active'));
        trigger.addEventListener('mouseleave', () => {
            setTimeout(() => {
                if (!dropdown.matches(':hover')) closeDropdown();
            }, 100);
        });
        dropdown.addEventListener('mouseleave', () => closeDropdown());
        dropdown.addEventListener('mouseenter', () => dropdown.classList.add('active'));

        // Fermeture automatique dÃ¨s qu'un lien vidÃ©o est cliquÃ©
        dropdown.addEventListener('click', function(e) {
            const link = e.target.closest('a, button, .video-card, [data-video]');
            if (link) {
                closeDropdown();
            }
        });

        // Fermer si on clique ailleurs sur la page
        document.addEventListener('click', function(e) {
            if (!trigger.contains(e.target) && !dropdown.contains(e.target)) {
                closeDropdown();
            }
        });
    })();

    // â€”â€” Language Switcher â€”â€”â€”â€”â€”â€”â€”â€”â€”â€”â€”â€”â€”â€”â€”â€”â€”â€”â€”â€”â€”â€”â€”â€”â€”â€”â€”â€”â€”â€”â€”â€”â€”â€”â€”â€”
    (function() {
        const switcher = document.getElementById('langSwitcher');
        const btn = document.getElementById('langBtn');
        const dropdown = document.getElementById('langDropdown');
        if (!switcher || !btn || !dropdown) return;

        function open() { switcher.classList.add('open'); btn.setAttribute('aria-expanded', 'true'); }
        function close() { switcher.classList.remove('open'); btn.setAttribute('aria-expanded', 'false'); }
        function toggle() { switcher.classList.contains('open') ? close() : open(); }

        btn.addEventListener('click', function(e) { e.stopPropagation(); toggle(); });

        // SÃ©lection d'une langue
        dropdown.querySelectorAll('.lang-option').forEach(function(opt) {
            opt.addEventListener('click', function() {
                dropdown.querySelectorAll('.lang-option').forEach(function(o) { o.classList.remove('lang-active'); });
                opt.classList.add('lang-active');

                const flagEl = document.getElementById('langCurrentFlag');
                flagEl.className = 'fi fi-' + opt.dataset.flag + ' lang-flag';
                document.getElementById('langCurrentCode').textContent = opt.dataset.code;

                close();

                const targetUrl = '{{ route('locale.switch', ['locale' => '__LOCALE__']) }}'.replace('__LOCALE__', opt.dataset.lang);
                window.location.href = targetUrl + '?redirect=' + encodeURIComponent(window.location.href);
            });
        });

        // Fermer si clic Ã  l'extÃ©rieur
        document.addEventListener('click', function(e) {
            if (!switcher.contains(e.target)) close();
        });

        // Fermer sur Escape
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') close();
        });
    })();
</script>
