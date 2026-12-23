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
    /* Fil d'Ariane : la catégorie, puis le lieu du continent au quartier.
       Chaque étape rouvre Go My Tube sur cette sélection. */
    $noeudsVideo = $exploration['noeuds'] ?? [];
    $filLieux = [];
    for ($cle = data_get($video, 'lieux.0'); $cle && isset($noeudsVideo[$cle]) && !isset($filLieux[$cle]); $cle = $noeudsVideo[$cle]['parent']) {
        $filLieux[$cle] = $noeudsVideo[$cle];
    }
    $filLieux = array_reverse($filLieux, true);
    $categorieVideo = collect($exploration['categories'] ?? [])->firstWhere('slug', data_get($video, 'categories.0'));
    $lienExploration = fn (array $choix) => $videoChannelUrl . '?' . http_build_query($choix);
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
    <style>
        .gmt-page{--cream:#FAF8F4;--warm-white:#fff;--ink:#0F0E0C;--ink-soft:#3A3832;--ink-muted:#8A8880;--amber:#E8A020;--amber-light:#FDF3E0;--amber-dark:#B87A10;--border:rgba(15,14,12,.08);--border-md:rgba(15,14,12,.14);--shadow-sm:0 1px 3px rgba(15,14,12,.06),0 1px 2px rgba(15,14,12,.04);--shadow-md:0 4px 16px rgba(15,14,12,.08),0 2px 6px rgba(15,14,12,.05);--r-lg:20px;--r-xl:28px;--font-display:'Syne',sans-serif;--font-body:'DM Sans',sans-serif;margin:0;font-family:var(--font-body);background:var(--cream);color:var(--ink);min-height:100vh;overflow-x:hidden;-webkit-font-smoothing:antialiased}
        .gmt-page *{box-sizing:border-box}
        .gmt-wrap a{color:inherit;text-decoration:none}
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
        .gmt-invite{position:absolute;left:50%;bottom:76px;transform:translateX(-50%);z-index:3;display:inline-flex;align-items:center;gap:10px;border:0;border-radius:50px;padding:13px 24px;background:var(--amber);color:var(--ink);font-family:var(--font-body);font-size:15px;font-weight:600;white-space:nowrap;cursor:pointer;box-shadow:0 8px 28px rgba(0,0,0,.45)}
        .gmt-invite[hidden]{display:none}
        .gmt-stage.est-plein .gmt-frame iframe{width:100%;height:100%;max-height:none;aspect-ratio:auto}

        .gmt-info{padding:34px 0 10px}
        .gmt-badges{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px}
        .gmt-badge{display:inline-flex;align-items:center;gap:6px;font-size:11px;font-weight:600;border-radius:50px;padding:4px 12px;background:var(--amber-light);color:var(--amber-dark);border:1px solid rgba(232,160,32,.3)}
        .gmt-fil{display:flex;flex-wrap:wrap;align-items:center;gap:6px 10px;list-style:none;margin:0 0 14px;padding:0;font-size:13px}
        .gmt-fil li{display:inline-flex;align-items:center;gap:10px}
        .gmt-fil li+li:before{content:"\f054";font-family:"Font Awesome 6 Free";font-weight:900;font-size:9px;opacity:.5}
        .gmt-fil a{color:var(--ink);text-decoration:none;font-weight:500}
        .gmt-fil a:hover{color:var(--amber-dark);text-decoration:underline}
        .gmt-badge.est-sombre{background:var(--ink);color:#fff;border-color:var(--ink)}
        .gmt-info h1{font-family:var(--font-display);font-size:clamp(23px,3vw,34px);font-weight:800;line-height:1.15;margin:0 0 12px;color:var(--ink)}
        .gmt-info p.gmt-desc{font-size:15px;line-height:1.7;color:var(--ink-soft);margin:0 0 20px;max-width:760px}
        .gmt-owner{display:flex;align-items:center;gap:12px;flex-wrap:wrap;padding:16px 0;border-top:1px solid var(--border);border-bottom:1px solid var(--border)}
        .gmt-owner-avatar{width:40px;height:40px;border-radius:50%;background:var(--amber);color:#fff;display:grid;place-items:center;font-family:var(--font-display);font-weight:700;font-size:14px;flex-shrink:0}
        .gmt-owner-text{min-width:0;flex:1}
        .gmt-owner-text strong{display:block;font-size:14px;font-weight:600}
        .gmt-owner-text span{display:block;font-size:12px;color:var(--ink-muted)}
        .gmt-wrap .gmt-link{display:inline-flex;align-items:center;gap:8px;border-radius:50px;padding:10px 20px;font-size:14px;font-weight:500;background:var(--ink);color:#fff;transition:.2s}
        .gmt-link:hover{background:#2A2920;transform:translateY(-1px)}
        .gmt-wrap .gmt-link.est-clair{background:transparent;color:var(--ink-soft);border:1px solid var(--border-md)}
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
        {{-- L'en-tete de l'accueil, sur fond plein : il apporte lui-meme ses
             feuilles et ses scripts. --}}
        @include('welcome-home.partials.platform-header')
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

            {{-- Affiche seulement si le navigateur a refuse le son au depart. --}}
            <button class="gmt-invite" type="button" id="gmtInviteSon" hidden><i class="fa-solid fa-volume-high"></i> Activer le son</button>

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
                <nav aria-label="Fil d'Ariane">
                    <ol class="gmt-fil">
                        <li><a href="{{ $videoChannelUrl }}">Go My Tube</a></li>
                        @if($categorieVideo)
                            <li><a href="{{ $lienExploration(['categorie' => $categorieVideo['slug']]) }}">{{ $categorieVideo['nom'] }}</a></li>
                        @endif
                        @foreach($filLieux as $cle => $lieu)
                            <li><a href="{{ $lienExploration(array_filter(['categorie' => $categorieVideo['slug'] ?? null, 'lieu' => str_replace(':', '-', $cle)])) }}" title="{{ $lieu['libelle'] }}">{{ $lieu['nom'] }}</a></li>
                        @endforeach
                    </ol>
                </nav>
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
                            <a class="gmt-card" href="{{ route('cms.videos.show', ['video' => data_get($suite, 'slug') ?: data_get($suite, 'id')]) }}">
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
               La video doit parler des l'ouverture. Or un navigateur peut
               refuser une lecture sonore que le visiteur n'a pas demandee, et
               il met alors la video EN PAUSE. On demarre donc muet, on rend le
               son des que l'image tourne ; si le navigateur refuse, on relance
               en muet et le premier clic (ou la premiere touche) sur la page
               rend le son. Venu d'une autre page du site par un clic, le
               visiteur a en general le son tout de suite. */
            var coupe = true;
            var source = boutonSon ? boutonSon.dataset.source : 'local';
            var invite = document.getElementById('gmtInviteSon');
            var estVideo = !!lecteur && lecteur.tagName === 'VIDEO';
            /* 'depart' : pas encore essaye ; 'essai' : son demande, on regarde
               si la lecture tient ; 'attente' : refuse, on attend un geste ;
               'fini' : le visiteur a la main. */
            var etape = 'depart';
            var minuterie = null;

            function commander(func, args) {
                if (!lecteur || lecteur.tagName !== 'IFRAME' || !lecteur.contentWindow) { return; }
                var message = null;
                if (source === 'youtube') {
                    message = { event: 'command', func: func, args: args || [] };
                } else if (source === 'vimeo') {
                    message = {
                        mute: { method: 'setMuted', value: true },
                        unMute: { method: 'setMuted', value: false },
                        setVolume: { method: 'setVolume', value: 1 },
                        playVideo: { method: 'play' }
                    }[func];
                }
                if (message) {
                    try { lecteur.contentWindow.postMessage(JSON.stringify(message), '*'); } catch (e) {}
                }
            }

            function montrerSon() {
                if (boutonSon) {
                    boutonSon.innerHTML = '<i class="fa-solid ' + (coupe ? 'fa-volume-xmark' : 'fa-volume-high') + '"></i>';
                    boutonSon.setAttribute('aria-label', coupe ? 'Activer le son' : 'Couper le son');
                    boutonSon.setAttribute('title', coupe ? 'Activer le son' : 'Couper le son');
                }
                if (invite) { invite.hidden = !(coupe && etape === 'attente'); }
            }

            function reglerSon(muet) {
                coupe = muet;
                if (estVideo) {
                    lecteur.muted = muet;
                } else {
                    commander(muet ? 'mute' : 'unMute');
                    if (!muet) { commander('setVolume', [100]); }
                }
                montrerSon();
            }

            function sonRefuse() {
                window.clearTimeout(minuterie);
                etape = 'attente';
                reglerSon(true);
                if (estVideo) { lecteur.play().catch(function () {}); } else { commander('playVideo'); }
            }

            /* L'image tourne : on demande le son, et on surveille une pause. */
            function lectureLancee() {
                if (etape !== 'depart') { return; }
                etape = 'essai';
                reglerSon(false);
                minuterie = window.setTimeout(function () {
                    if (etape === 'essai') { etape = 'fini'; }
                }, 1500);
            }

            function lectureEnPause() {
                if (etape === 'essai') { sonRefuse(); }
            }

            /* Le geste du visiteur : le navigateur accepte alors le son. */
            function parGeste() {
                window.clearTimeout(minuterie);
                etape = 'fini';
                reglerSon(false);
                if (estVideo) { lecteur.play().catch(function () {}); } else { commander('playVideo'); }
            }

            if (boutonSon) {
                boutonSon.addEventListener('click', function () {
                    if (coupe) { parGeste(); return; }
                    window.clearTimeout(minuterie);
                    etape = 'fini';
                    reglerSon(true);
                });
            }

            function premierGeste(e) {
                if (etape !== 'attente') { return; }
                if (boutonSon && boutonSon.contains(e.target)) { return; }   // il s'en charge
                parGeste();
            }
            document.addEventListener('click', premierGeste, true);
            document.addEventListener('keydown', premierGeste, true);

            if (estVideo) {
                /* Un fichier local repond directement : accepte ou refuse. */
                etape = 'essai';
                reglerSon(false);
                var essai = lecteur.play();
                if (essai && typeof essai.then === 'function') {
                    essai.then(function () { etape = 'fini'; }).catch(sonRefuse);
                }
            } else if (lecteur && (source === 'youtube' || source === 'vimeo')) {
                window.addEventListener('message', function (e) {
                    if (e.source !== lecteur.contentWindow) { return; }
                    var data = e.data;
                    if (typeof data === 'string') {
                        try { data = JSON.parse(data); } catch (err) { return; }
                    }
                    if (!data) { return; }

                    if (source === 'youtube') {
                        ecoute = true;
                        var etat = data.event === 'onStateChange' ? data.info : (data.info && data.info.playerState);
                        if (etat === 1) { lectureLancee(); }
                        if (etat === 2) { lectureEnPause(); }
                        return;
                    }

                    if (data.event === 'ready') {
                        ['play', 'pause'].forEach(function (nom) {
                            lecteur.contentWindow.postMessage(JSON.stringify({ method: 'addEventListener', value: nom }), '*');
                        });
                    }
                    if (data.event === 'play') { lectureLancee(); }
                    if (data.event === 'pause') { lectureEnPause(); }
                });

                /* YouTube ne parle qu'a qui s'annonce, et seulement une fois
                   charge : on s'annonce jusqu'a sa premiere reponse. */
                var ecoute = false;
                var annonces = 0;
                var annonce = window.setInterval(function () {
                    if (ecoute || source !== 'youtube' || ++annonces > 60) { window.clearInterval(annonce); return; }
                    try {
                        lecteur.contentWindow.postMessage(JSON.stringify({ event: 'listening', id: 'gmtPlayer', channel: 'widget' }), '*');
                    } catch (err) {}
                }, 250);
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
        var entete = document.querySelector('.gx-platform-header .header-v2');
        if (!entete) { return; }

        /* L'en-tete de l'accueil est fixe et sa hauteur change avec la largeur
           de l'ecran. En mobile sa barre sort du flux et l'element tombe a
           0px : on prend le plus bas des deux. Mesure en haut de page
           seulement, sinon la page sauterait pendant le defilement. */
        function caler() {
            if (window.scrollY > 20) { return; }
            var bas = entete.getBoundingClientRect().bottom;
            var barre = entete.querySelector('.header-nav');
            if (barre) { bas = Math.max(bas, barre.getBoundingClientRect().bottom); }
            if (bas > 0) {
                document.documentElement.style.setProperty('--gmt-entete', Math.round(bas) + 'px');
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
