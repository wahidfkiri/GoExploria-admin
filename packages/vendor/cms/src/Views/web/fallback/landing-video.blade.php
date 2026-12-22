@php
    /**
     * Page d'une vidéo — « Go Exploria My Tube ».
     *
     * La vidéo occupe la page entière sous l'en-tête et démarre seule, son
     * coupé (aucun navigateur ne lance une vidéo sonore sans geste de
     * l'utilisateur ; sans `mute`, rien ne démarre du tout). Le bouton « Son »
     * le rétablit, et « Plein écran » passe à l'écran entier.
     *
     * Rendue par WebThemeController::globalVideoShow.
     */
    $videoChannelUrl = $videoChannelUrl ?? (\Illuminate\Support\Facades\Route::has('cms.videos.channel') ? route('cms.videos.channel') : url('/go-my-tube'));
    $videosASuivre = collect($videosASuivre ?? []);
    $lecture = $videoAutoplayUrl ?: data_get($video, 'play_url');
    $estIframe = (bool) data_get($video, 'is_iframe');
    $source = (string) (data_get($video, 'source') ?: 'local');
    $titreVideo = (string) (data_get($video, 'title') ?: 'Video');
    $chaineVideo = (string) (data_get($video, 'channel') ?: 'Go Exploria My Tube');
    $estDestination = (string) data_get($video, 'owner_kind') === 'destination';
    $lienProprietaire = $estDestination ? data_get($video, 'destination_url') : data_get($video, 'establishment_url');
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $titreVideo }} - {{ $chaineVideo }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Syne:wght@400..800&family=DM+Sans:opsz,wght@9..40,300..700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    {{-- L'en-tete du site est inclus plus bas : sans ces feuilles il
         s'affiche nu — le menu en liste a puces, le logo en pleine
         taille, le selecteur de langue brut. La page de la chaine les
         charge deja ; celle d'une video les avait oubliees. --}}
    <link rel="stylesheet" href="{{ asset('css/home-v2/styles.css') }}">
    <link rel="stylesheet" href="{{ asset('css/home-v2/navigation.css') }}">
    <link rel="stylesheet" href="{{ asset('css/home-v2/mega-menu.css') }}">
    <link rel="stylesheet" href="{{ asset('css/home-v2/search-bar.css') }}">
    <link rel="stylesheet" href="{{ asset('css/home-v2/footer.css') }}">
    <style>
        .gmt-page{--cream:#FAF8F4;--warm-white:#fff;--ink:#0F0E0C;--ink-soft:#3A3832;--ink-muted:#8A8880;--amber:#E8A020;--amber-light:#FDF3E0;--amber-dark:#B87A10;--border:rgba(15,14,12,.08);--border-md:rgba(15,14,12,.14);--shadow-sm:0 1px 3px rgba(15,14,12,.06),0 1px 2px rgba(15,14,12,.04);--shadow-md:0 4px 16px rgba(15,14,12,.08),0 2px 6px rgba(15,14,12,.05);--r-lg:20px;--r-xl:28px;--font-display:'Syne',sans-serif;--font-body:'DM Sans',sans-serif;margin:0;font-family:var(--font-body);background:var(--cream);color:var(--ink);min-height:100vh;overflow-x:hidden;-webkit-font-smoothing:antialiased}
        .gmt-page *{box-sizing:border-box}
        .gmt-page a{color:inherit;text-decoration:none}
        /* Hauteur de l'en-tete du site. 96px n'est qu'un depart : le
           script de bas de page mesure l'en-tete reel et reecrit cette
           variable. Il fait 116px en grand ecran, et une scene calee
           sur 96 debordait d'une vingtaine de pixels. */
        :root{--gmt-entete:96px}
        .gmt-wrap{padding-top:var(--gmt-entete)}
        .gmt-container{max-width:1200px;margin:0 auto;padding:0 40px}

        /* La scene : la video occupe toute la page sous l'en-tete. */
        .gmt-stage{position:relative;width:100%;height:calc(100vh - var(--gmt-entete));min-height:420px;background:#000;display:grid;place-items:center;overflow:hidden}
        .gmt-frame{position:relative;width:100%;height:100%;display:grid;place-items:center}
        .gmt-frame iframe{width:min(100%,calc((100vh - var(--gmt-entete)) * 16 / 9));aspect-ratio:16/9;max-height:100%;border:0;display:block;background:#000}
        .gmt-frame video{width:100%;height:100%;object-fit:contain;background:#000;display:block}

        .gmt-overlay{position:absolute;left:0;right:0;top:0;padding:18px 24px;display:flex;align-items:center;gap:14px;background:linear-gradient(to bottom,rgba(0,0,0,.65),transparent);color:#fff;pointer-events:none;z-index:2}
        .gmt-overlay > *{pointer-events:auto}
        .gmt-back{display:inline-flex;align-items:center;gap:8px;background:rgba(255,255,255,.14);border:1px solid rgba(255,255,255,.26);color:#fff;border-radius:50px;padding:8px 16px;font-size:13px;font-weight:500;backdrop-filter:blur(8px);transition:.2s;cursor:pointer;font-family:var(--font-body)}
        .gmt-back:hover{background:rgba(255,255,255,.26)}
        .gmt-overlay-title{min-width:0;flex:1}
        .gmt-overlay-title strong{display:block;font-family:var(--font-display);font-size:15px;font-weight:700;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .gmt-overlay-title span{display:block;font-size:12px;opacity:.75;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .gmt-tools{display:flex;gap:8px;flex-shrink:0}
        .gmt-tool{width:38px;height:38px;border-radius:50%;background:rgba(255,255,255,.14);border:1px solid rgba(255,255,255,.26);color:#fff;display:grid;place-items:center;cursor:pointer;backdrop-filter:blur(8px);transition:.2s;font-size:14px}
        .gmt-tool:hover{background:rgba(255,255,255,.3)}
        .gmt-stage.est-plein .gmt-frame iframe{width:100%;height:100%;max-height:none;aspect-ratio:auto}

        .gmt-info{padding:34px 0 10px}
        .gmt-badges{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px}
        .gmt-badge{display:inline-flex;align-items:center;gap:6px;font-size:11px;font-weight:600;border-radius:50px;padding:4px 12px;background:var(--amber-light);color:var(--amber-dark);border:1px solid rgba(232,160,32,.3)}
        .gmt-badge.est-sombre{background:var(--ink);color:#fff;border-color:var(--ink)}
        .gmt-info h1{font-family:var(--font-display);font-size:clamp(23px,3vw,34px);font-weight:800;line-height:1.15;margin:0 0 12px;color:var(--ink)}
        .gmt-info p.gmt-desc{font-size:15px;line-height:1.7;color:var(--ink-soft);margin:0 0 20px;max-width:760px}
        .gmt-owner{display:flex;align-items:center;gap:12px;flex-wrap:wrap;padding:16px 0;border-top:1px solid var(--border);border-bottom:1px solid var(--border)}
        .gmt-owner-avatar{width:40px;height:40px;border-radius:50%;background:var(--amber);color:#fff;display:grid;place-items:center;font-family:var(--font-display);font-weight:700;font-size:14px;flex-shrink:0}
        .gmt-owner-text{min-width:0;flex:1}
        .gmt-owner-text strong{display:block;font-size:14px;font-weight:600}
        .gmt-owner-text span{display:block;font-size:12px;color:var(--ink-muted)}
        .gmt-link{display:inline-flex;align-items:center;gap:8px;border-radius:50px;padding:10px 20px;font-size:14px;font-weight:500;background:var(--ink);color:#fff;transition:.2s}
        .gmt-link:hover{background:#2A2920;transform:translateY(-1px)}
        .gmt-link.est-clair{background:transparent;color:var(--ink-soft);border:1px solid var(--border-md)}
        .gmt-link.est-clair:hover{background:var(--warm-white);transform:none}

        .gmt-suite{padding:38px 0 70px}
        .gmt-suite h2{font-family:var(--font-display);font-size:20px;font-weight:700;margin:0 0 4px}
        .gmt-suite p.gmt-suite-note{font-size:13px;color:var(--ink-muted);margin:0 0 22px}
        .gmt-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(250px,1fr));gap:22px}
        .gmt-card{background:var(--warm-white);border:1px solid var(--border);border-radius:var(--r-lg);overflow:hidden;box-shadow:var(--shadow-sm);transition:.2s;display:block}
        .gmt-card:hover{transform:translateY(-3px);box-shadow:var(--shadow-md);border-color:var(--border-md)}
        .gmt-card-thumb{position:relative;aspect-ratio:16/9;background:linear-gradient(135deg,#1A1814,#2C2920);overflow:hidden;display:grid;place-items:center}
        .gmt-card-thumb img{width:100%;height:100%;object-fit:cover;display:block}
        .gmt-card-thumb .gmt-ph{color:rgba(255,255,255,.4);font-size:26px}
        .gmt-card-play{position:absolute;inset:0;display:grid;place-items:center;background:rgba(15,14,12,.18);opacity:0;transition:.2s}
        .gmt-card:hover .gmt-card-play{opacity:1}
        .gmt-card-play i{width:46px;height:46px;border-radius:50%;background:rgba(255,255,255,.22);border:1.5px solid rgba(255,255,255,.4);display:grid;place-items:center;color:#fff;backdrop-filter:blur(6px)}
        .gmt-card-body{padding:14px 16px 16px}
        .gmt-card-body h3{font-family:var(--font-display);font-size:14px;font-weight:700;margin:0 0 6px;line-height:1.3;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
        .gmt-card-meta{font-size:12px;color:var(--ink-muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}

        .gmt-footer{display:flex;align-items:center;justify-content:space-between;padding:22px 40px;border-top:1px solid var(--border);font-size:12px;color:var(--ink-muted)}

        @media (max-width:860px){
            .gmt-container{padding:0 20px}
            .gmt-stage{height:min(62vh,540px);min-height:230px}
            .gmt-frame iframe{width:100%;height:auto;max-height:100%}
            .gmt-overlay{padding:12px 14px;gap:10px}
            .gmt-back span{display:none}
            .gmt-footer{padding:18px 20px}
        }
    </style>
</head>
<body class="gmt-page">
    @unless($embedInPlatform ?? false)
        @include('home-v2.components.Header')
    @endunless

    <main class="gmt-wrap">
        <section class="gmt-stage" id="gmtStage">
            <div class="gmt-frame" id="gmtFrame">
                @if($lecture && $estIframe)
                    <iframe id="gmtPlayer"
                            src="{{ $lecture }}"
                            title="{{ $titreVideo }}"
                            allow="accelerometer; autoplay; encrypted-media; picture-in-picture; fullscreen"
                            allowfullscreen></iframe>
                @elseif($lecture)
                    <video id="gmtPlayer" src="{{ $lecture }}" autoplay muted loop playsinline controls preload="auto"
                           @if(data_get($video, 'thumbnail')) poster="{{ data_get($video, 'thumbnail') }}" @endif></video>
                @else
                    <div class="gmt-ph"><i class="fa-solid fa-video-slash"></i></div>
                @endif
            </div>

            <div class="gmt-overlay">
                <a class="gmt-back" href="{{ $videoChannelUrl }}"><i class="fa-solid fa-chevron-left"></i><span>Go My Tube</span></a>
                <div class="gmt-overlay-title">
                    <strong>{{ $titreVideo }}</strong>
                    <span>{{ $chaineVideo }}</span>
                </div>
                <div class="gmt-tools">
                    <button class="gmt-tool" type="button" id="gmtSound" data-source="{{ $source }}" aria-label="Activer le son" title="Activer le son"><i class="fa-solid fa-volume-xmark"></i></button>
                    <button class="gmt-tool" type="button" id="gmtFull" aria-label="Plein ecran" title="Plein ecran"><i class="fa-solid fa-expand"></i></button>
                </div>
            </div>
        </section>

        <section class="gmt-info">
            <div class="gmt-container">
                <div class="gmt-badges">
                    <span class="gmt-badge est-sombre">{{ data_get($video, 'source_label') ?: 'Video' }}</span>
                    <span class="gmt-badge">{{ data_get($video, 'origin_label') ?: 'Video' }}</span>
                    @if($estDestination && data_get($video, 'destination_level_label'))
                        <span class="gmt-badge"><i class="fa-solid fa-location-dot"></i>{{ data_get($video, 'destination_level_label') }}</span>
                    @endif
                </div>

                <h1>{{ $titreVideo }}</h1>

                @if(trim((string) data_get($video, 'description')) !== '')
                    <p class="gmt-desc">{{ data_get($video, 'description') }}</p>
                @endif

                <div class="gmt-owner">
                    <div class="gmt-owner-avatar">{{ mb_strtoupper(mb_substr($chaineVideo, 0, 2, 'UTF-8'), 'UTF-8') }}</div>
                    <div class="gmt-owner-text">
                        <strong>{{ $chaineVideo }}</strong>
                        <span>{{ $estDestination ? 'Destination' : 'Etablissement' }}</span>
                    </div>
                    @if($lienProprietaire)
                        <a class="gmt-link" href="{{ $lienProprietaire }}">
                            <i class="fa-solid fa-arrow-up-right-from-square"></i>
                            {{ $estDestination ? 'Voir la destination' : 'Voir l\'etablissement' }}
                        </a>
                    @endif
                    <a class="gmt-link est-clair" href="{{ $videoChannelUrl }}"><i class="fa-solid fa-film"></i> Toutes les videos</a>
                </div>
            </div>
        </section>

        @if($videosASuivre->isNotEmpty())
            <section class="gmt-suite">
                <div class="gmt-container">
                    <h2>A suivre</h2>
                    <p class="gmt-suite-note">{{ $videosASuivre->count() }} autre(s) video(s), en commencant par celles de {{ $chaineVideo }}</p>
                    <div class="gmt-grid">
                        @foreach($videosASuivre as $suite)
                            <a class="gmt-card" href="{{ route('cms.videos.show', ['video' => data_get($suite, 'id')]) }}">
                                <div class="gmt-card-thumb">
                                    @if(data_get($suite, 'thumbnail'))
                                        <img src="{{ data_get($suite, 'thumbnail') }}" alt="{{ data_get($suite, 'title') }}" loading="lazy">
                                    @else
                                        <span class="gmt-ph"><i class="fa-solid fa-play"></i></span>
                                    @endif
                                    <span class="gmt-card-play"><i class="fa-solid fa-play"></i></span>
                                </div>
                                <div class="gmt-card-body">
                                    <h3>{{ data_get($suite, 'title') }}</h3>
                                    <div class="gmt-card-meta">{{ data_get($suite, 'channel') }} - {{ data_get($suite, 'source_label') }}</div>
                                </div>
                            </a>
                        @endforeach
                    </div>
                </div>
            </section>
        @endif
    </main>

    <footer class="gmt-footer">
        <span>&copy; {{ date('Y') }} {{ $siteName ?? 'Go Exploria My Tube' }}</span>
        <span style="color:var(--amber)"><i class="fa-solid fa-star"></i></span>
    </footer>

    <script>
        (function () {
            var scene = document.getElementById('gmtStage');
            var lecteur = document.getElementById('gmtPlayer');
            var boutonSon = document.getElementById('gmtSound');
            var boutonPlein = document.getElementById('gmtFull');
            if (!scene) { return; }

            /* --- Le son ---------------------------------------------------
               La page demarre muette : c'est la seule facon qu'un navigateur
               lance la lecture tout seul. Un fichier local se demute
               directement ; un lecteur YouTube ou Vimeo s'en charge par
               postMessage, d'ou enablejsapi dans l'adresse. */
            var coupe = true;
            var source = boutonSon ? boutonSon.dataset.source : 'local';

            function direAuLecteur(muet) {
                if (!lecteur || lecteur.tagName !== 'IFRAME' || !lecteur.contentWindow) { return; }
                var message = null;
                if (source === 'youtube') {
                    message = JSON.stringify({ event: 'command', func: muet ? 'mute' : 'unMute', args: [] });
                } else if (source === 'vimeo') {
                    message = JSON.stringify({ method: 'setVolume', value: muet ? 0 : 1 });
                }
                if (message) {
                    try { lecteur.contentWindow.postMessage(message, '*'); } catch (e) {}
                }
            }

            if (boutonSon) {
                boutonSon.addEventListener('click', function () {
                    coupe = !coupe;
                    if (lecteur && lecteur.tagName === 'VIDEO') {
                        lecteur.muted = coupe;
                        if (!coupe) { lecteur.play().catch(function () {}); }
                    } else {
                        direAuLecteur(coupe);
                    }
                    boutonSon.innerHTML = '<i class="fa-solid ' + (coupe ? 'fa-volume-xmark' : 'fa-volume-high') + '"></i>';
                    boutonSon.setAttribute('aria-label', coupe ? 'Activer le son' : 'Couper le son');
                    boutonSon.setAttribute('title', coupe ? 'Activer le son' : 'Couper le son');
                });
            }

            /* --- Plein ecran ---------------------------------------------- */
            if (boutonPlein) {
                boutonPlein.addEventListener('click', function () {
                    if (document.fullscreenElement) {
                        document.exitFullscreen();
                        return;
                    }
                    var demande = scene.requestFullscreen || scene.webkitRequestFullscreen || scene.msRequestFullscreen;
                    if (demande) { demande.call(scene); }
                });
            }

            document.addEventListener('fullscreenchange', function () {
                var plein = !!document.fullscreenElement;
                scene.classList.toggle('est-plein', plein);
                if (boutonPlein) {
                    boutonPlein.innerHTML = '<i class="fa-solid ' + (plein ? 'fa-compress' : 'fa-expand') + '"></i>';
                }
            });

            /* Un fichier local peut se voir refuser le demarrage malgre
               `muted` : on reessaie une fois, sans bruit si cela echoue. */
            if (lecteur && lecteur.tagName === 'VIDEO') {
                var essai = lecteur.play();
                if (essai && typeof essai.catch === 'function') { essai.catch(function () {}); }
            }
        })();
    </script>

    <script>
    /**
     * L'en-tete du site n'a pas une hauteur fixe : elle change avec la
     * largeur de l'ecran (116px en grand, 62px en compact). La scene
     * video occupe « tout sauf l'en-tete » — la supposer a 96px la
     * faisait deborder, donc on la mesure.
     */
    (function () {
        var entete = document.querySelector('header, .nav-container, nav');
        if (!entete) { return; }

        function caler() {
            var h = Math.round(entete.getBoundingClientRect().height);
            /* Un en-tete replie ou pas encore dessine rendrait 0 : on
               garde alors la valeur de depart plutot qu'une scene
               pleine hauteur qui sauterait a l'affichage. */
            if (h > 0) {
                document.documentElement.style.setProperty('--gmt-entete', h + 'px');
            }
        }

        caler();
        window.addEventListener('resize', caler, { passive: true });
        window.addEventListener('load', caler);
        if (window.ResizeObserver) { new ResizeObserver(caler).observe(entete); }
    })();
    </script>

    @include('cms::web.fallback.partials.landing-back-to-top')
</body>
</html>
