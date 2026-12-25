@php
    $siteName = trim((string) ($siteName ?? 'GoExploria Chaine videos'));
    $siteDescription = trim((string) ($siteDescription ?? ''));
    $videoSearchUrl = $videoSearchUrl ?? (\Illuminate\Support\Facades\Route::has('cms.videos.search') ? route('cms.videos.search') : url('/go-my-tube/search'));
    $videos = collect($videoChannelVideos ?? [])->values();
    $exploration = ($exploration ?? []) + ['categories' => [], 'activites' => [], 'noeuds' => [], 'destinations' => []];
    $featuredVideo = $videos->first();
    $channels = $videos
        ->groupBy(fn ($video) => data_get($video, 'channel') ?: 'Videos')
        ->map(fn ($items, $name) => ['name' => $name, 'count' => $items->count()])
        ->values();
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $siteName }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Syne:wght@400;600;700;800&family=DM+Sans:ital,wght@0,300;0,400;0,500;1,300&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .vh-video-channel-page{--cream:#FAF8F4;--warm-white:#fff;--ink:#0F0E0C;--ink-soft:#3A3832;--ink-muted:#8A8880;--amber:#E8A020;--amber-light:#FDF3E0;--amber-dark:#B87A10;--border:rgba(15,14,12,.08);--border-md:rgba(15,14,12,.14);--shadow-sm:0 1px 3px rgba(15,14,12,.06),0 1px 2px rgba(15,14,12,.04);--shadow-md:0 4px 16px rgba(15,14,12,.08),0 2px 6px rgba(15,14,12,.05);--shadow-lg:0 12px 40px rgba(15,14,12,.12),0 4px 12px rgba(15,14,12,.06);--r-lg:20px;--r-xl:28px;--font-display:'Syne',sans-serif;--font-body:'DM Sans',sans-serif;margin:0;font-family:var(--font-body);background:radial-gradient(circle at top left,rgba(232,160,32,.18),transparent 34%),var(--cream);color:var(--ink);min-height:100vh;overflow-x:hidden;-webkit-font-smoothing:antialiased}
        .vh-video-channel-page *{box-sizing:border-box}
        .vh-video-channel-page .vh-page{padding-top:var(--gmt-entete,96px)}
        .vh-video-channel-page .vh-page a{color:inherit;text-decoration:none}
        .vh-video-channel-page .vh-page img,.vh-video-channel-page .vh-page video,.vh-video-channel-page .vh-page iframe,.vh-video-channel-page .modal-video-frame iframe,.vh-video-channel-page .modal-video-frame video{max-width:100%}
        /* La feuille de l'accueil anime aussi une classe `.hero-text`. */
        .vh-video-channel-page .hero-text{animation:none}
        .vh-video-channel-page .vh-container{max-width:1200px;margin:0 auto;padding:0 40px}
        .vh-video-channel-page .hero{padding:48px 40px 60px;display:grid;grid-template-columns:1fr 1fr;gap:28px 60px;align-items:center;max-width:1200px;margin:0 auto}
        .vh-video-channel-page .hero-label{display:inline-flex;align-items:center;gap:6px;background:var(--amber-light);color:var(--amber-dark);border:1px solid rgba(232,160,32,.3);border-radius:50px;padding:4px 12px 4px 6px;font-size:12px;font-weight:500;margin-bottom:20px}
        .vh-video-channel-page .hero-label span{width:6px;height:6px;border-radius:50%;background:var(--amber);display:block}
        .vh-video-channel-page .hero h1{font-family:var(--font-display);font-size:clamp(38px,4.5vw,58px);font-weight:800;line-height:1.05;letter-spacing:0;color:var(--ink);margin:0 0 20px}
        /* La bannière porte le titre : toute la largeur, sous l'en-tête. */
        .vh-video-channel-page .hero-brand{margin:0;line-height:0;background:#071a38}
        .vh-video-channel-page .hero-brand img{width:100%;height:auto;display:block}
        .vh-video-channel-page .hero h1 em{font-style:normal;color:var(--amber)}
        .vh-video-channel-page .hero p{font-size:16px;line-height:1.7;color:var(--ink-soft);max-width:460px;margin:0 0 34px}
        .vh-video-channel-page .hero-actions{display:flex;align-items:center;gap:14px;flex-wrap:wrap}
        .vh-video-channel-page .vh-btn-primary,.vh-video-channel-page .vh-btn-ghost{border-radius:50px;padding:13px 24px;font-size:15px;font-weight:500;font-family:var(--font-body);cursor:pointer;transition:.2s;border:1px solid transparent}
        .vh-video-channel-page .vh-btn-primary{background:var(--ink);color:#fff;box-shadow:0 4px 14px rgba(15,14,12,.25)}
        .vh-video-channel-page .vh-btn-primary:hover{background:#2A2920;transform:translateY(-2px)}
        .vh-video-channel-page .vh-btn-ghost{background:transparent;color:var(--ink-soft);border-color:var(--border-md)}
        .vh-video-channel-page .vh-btn-ghost:hover{background:var(--warm-white)}
        .vh-video-channel-page .hero-stats{display:flex;gap:28px;margin-top:40px;padding-top:32px;border-top:1px solid var(--border)}
        .vh-video-channel-page .stat{display:flex;flex-direction:column;gap:2px}
        .vh-video-channel-page .stat-num{font-family:var(--font-display);font-size:24px;font-weight:700;color:var(--ink)}
        .vh-video-channel-page .stat-label{font-size:12px;color:var(--ink-muted)}
        .vh-video-channel-page .hero-visual{position:relative;display:flex;justify-content:center;align-items:center}
        .vh-video-channel-page .hero-card-stack{position:relative;width:100%;max-width:460px}
        .vh-video-channel-page .hero-card-bg,.vh-video-channel-page .hero-card-mid{position:absolute;background:var(--warm-white);border:1px solid var(--border);border-radius:var(--r-xl);box-shadow:var(--shadow-sm)}
        .vh-video-channel-page .hero-card-bg{width:88%;height:88%;top:6%;right:-4%;transform:rotate(3deg)}
        .vh-video-channel-page .hero-card-mid{width:92%;height:92%;top:3%;left:-3%;transform:rotate(-2deg)}
        .vh-video-channel-page .hero-card-main{position:relative;z-index:3;display:block;width:100%;background:var(--warm-white);border:1px solid var(--border-md);border-radius:var(--r-xl);overflow:hidden;box-shadow:var(--shadow-lg)}
        .vh-video-channel-page .hero-video-thumb{width:100%;aspect-ratio:16/9;background:linear-gradient(135deg,#1A1814 0%,#2C2920 50%,#1A1814 100%);position:relative;overflow:hidden;display:grid;place-items:center}
        .vh-video-channel-page .hero-video-thumb img,.vh-video-channel-page .hero-video-thumb video,.vh-video-channel-page .hero-video-thumb iframe{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;border:0;display:block}
        .vh-video-channel-page .hero-video-thumb iframe{transform:scale(1.08);transform-origin:center;pointer-events:none}
        .vh-video-channel-page .hero-video-thumb:after{content:"";position:absolute;inset:0;background:rgba(15,14,12,.22)}
        .vh-video-channel-page .play-btn-hero{position:relative;z-index:1;width:56px;height:56px;border-radius:50%;background:rgba(255,255,255,.18);backdrop-filter:blur(8px);border:1.5px solid rgba(255,255,255,.3);display:grid;place-items:center;color:#fff}
        .vh-video-channel-page .hero-card-info{padding:16px 18px 18px}
        .vh-video-channel-page .hero-card-info h3{font-family:var(--font-display);font-size:15px;font-weight:700;color:var(--ink);margin:0 0 6px}
        .vh-video-channel-page .hero-card-meta{display:flex;align-items:center;gap:10px}
        .vh-video-channel-page .channel-avatar{width:22px;height:22px;border-radius:50%;background:var(--amber);display:grid;place-items:center;font-size:10px;font-weight:700;color:var(--warm-white);font-family:var(--font-display);flex:0 0 auto}
        .vh-video-channel-page .meta-text{font-size:12px;color:var(--ink-muted);min-width:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .vh-video-channel-page .hero-video-controls{position:relative;z-index:4;display:flex;align-items:center;justify-content:space-between;gap:12px;margin-top:14px;padding:10px 12px;background:rgba(255,255,255,.86);border:1px solid var(--border);border-radius:999px;box-shadow:var(--shadow-sm);backdrop-filter:blur(10px)}
        .vh-video-channel-page .hero-nav-btn{width:36px;height:36px;border-radius:50%;border:1px solid var(--border-md);background:var(--warm-white);color:var(--ink);display:grid;place-items:center;cursor:pointer;transition:.2s;flex:0 0 auto}
        .vh-video-channel-page .hero-nav-btn:hover{background:var(--ink);color:#fff;transform:translateY(-1px)}
        .vh-video-channel-page .hero-video-count{font-size:12px;font-weight:700;color:var(--ink-soft)}
        .vh-video-channel-page .hero-thumbs{position:relative;z-index:4;display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:8px;margin-top:12px}
        .vh-video-channel-page .hero-thumb-btn{position:relative;aspect-ratio:16/10;border:2px solid transparent;border-radius:10px;background:#E8E4DC;overflow:hidden;cursor:pointer;padding:0;transition:.2s}
        .vh-video-channel-page .hero-thumb-btn img,.vh-video-channel-page .hero-thumb-btn video,.vh-video-channel-page .hero-thumb-btn iframe{width:100%;height:100%;object-fit:cover;border:0;display:block}
        .vh-video-channel-page .hero-thumb-btn iframe{pointer-events:none}
        .vh-video-channel-page .hero-thumb-btn:after{content:"";position:absolute;inset:0;background:rgba(15,14,12,.28);transition:.2s}
        .vh-video-channel-page .hero-thumb-btn.is-active{border-color:var(--amber);box-shadow:0 0 0 3px rgba(232,160,32,.18)}
        .vh-video-channel-page .hero-thumb-btn.is-active:after,.vh-video-channel-page .hero-thumb-btn:hover:after{background:rgba(15,14,12,.04)}
        .vh-video-channel-page .hero-thumb-placeholder{width:100%;height:100%;display:grid;place-items:center;color:#fff;background:linear-gradient(135deg,#2A2720 0%,#3C3830 65%,#1E1C18 100%)}
        .vh-video-channel-page .floating-badge{position:absolute;z-index:10;background:var(--warm-white);border:1px solid var(--border-md);border-radius:12px;padding:8px 12px;box-shadow:var(--shadow-md);display:flex;align-items:center;gap:8px}
        .vh-video-channel-page .floating-badge.top-right{top:-16px;right:-20px}
        .vh-video-channel-page .floating-badge.bottom-left{bottom:20px;left:-24px}
        .vh-video-channel-page .badge-icon{width:28px;height:28px;border-radius:8px;display:grid;place-items:center;font-size:14px}
        .vh-video-channel-page .badge-text{font-size:12px}
        .vh-video-channel-page .badge-text strong{display:block;font-weight:600;color:var(--ink);font-size:13px}
        .vh-video-channel-page .badge-text span{color:var(--ink-muted)}
        .vh-video-channel-page .search-section{padding:12px 0 34px}
        .vh-video-channel-page .search-panel{background:var(--warm-white);border:1px solid var(--border-md);border-radius:var(--r-xl);box-shadow:var(--shadow-md);padding:18px;display:grid;gap:12px;position:relative}
        .vh-video-channel-page .search-line{display:grid;grid-template-columns:1fr auto;gap:12px;align-items:center}
        .vh-video-channel-page .search-box{display:flex;align-items:center;gap:10px;background:var(--cream);border:1px solid var(--border-md);border-radius:999px;padding:12px 16px;min-width:0}
        .vh-video-channel-page .search-box:focus-within{border-color:var(--amber);box-shadow:0 0 0 3px rgba(232,160,32,.18)}
        .vh-video-channel-page .search-box i{color:var(--ink-muted);flex:0 0 auto}
        .vh-video-channel-page .search-box input{width:100%;min-width:0;border:0;background:transparent;outline:0;font:inherit;color:var(--ink)}
        .vh-video-channel-page .search-suggestions{position:absolute;top:78px;left:18px;right:18px;z-index:20;max-height:min(58vh,380px);overflow-y:auto;overscroll-behavior:contain;background:var(--warm-white);border:1px solid var(--border-md);border-radius:18px;box-shadow:var(--shadow-lg);padding:6px;display:none}
        .vh-video-channel-page .search-suggestions.is-open{display:grid;gap:1px;animation:vh-suggestions .14s ease-out}
        @keyframes vh-suggestions{from{opacity:0;transform:translateY(-6px)}to{opacity:1;transform:none}}
        .vh-video-channel-page .search-suggestions::-webkit-scrollbar{width:8px}
        .vh-video-channel-page .search-suggestions::-webkit-scrollbar-track{background:transparent}
        .vh-video-channel-page .search-suggestions::-webkit-scrollbar-thumb{background:var(--border-md);border-radius:50px;border:2px solid var(--warm-white)}
        .vh-video-channel-page .search-suggestions::-webkit-scrollbar-thumb:hover{background:var(--ink-muted)}
        .vh-video-channel-page .suggestion-label{padding:9px 10px 5px;color:var(--ink-muted);font-size:10px;font-weight:800;letter-spacing:.08em;text-transform:uppercase}
        /* Un trait separe les deux sections, jamais au-dessus de la premiere. */
        .vh-video-channel-page .suggestion-label + * ~ .suggestion-label,.vh-video-channel-page .suggestion-label:not(:first-child){margin-top:5px;padding-top:11px;border-top:1px solid var(--border)}
        .vh-video-channel-page .suggestion{display:flex;align-items:center;gap:9px;border:0;background:transparent;text-align:left;border-radius:12px;padding:9px 12px;font:inherit;font-size:13px;cursor:pointer;color:var(--ink-soft);transition:background .15s}
        .vh-video-channel-page .suggestion:before{content:"\f002";font-family:"Font Awesome 6 Free";font-weight:900;font-size:10px;color:var(--ink-muted);flex-shrink:0}
        .vh-video-channel-page .suggestion:hover{background:var(--amber-light);color:var(--ink)}
        .vh-video-channel-page .video-suggestion{display:grid;grid-template-columns:72px minmax(0,1fr) auto;align-items:center;gap:12px;width:100%;border:0;background:transparent;text-align:left;border-radius:13px;padding:7px 8px;cursor:pointer;color:var(--ink);transition:background .15s}
        .vh-video-channel-page .video-suggestion:hover,.vh-video-channel-page .video-suggestion:focus-visible{background:var(--amber-light);outline:none}
        .vh-video-channel-page .video-suggestion:hover .video-suggestion-play{background:var(--amber);transform:scale(1.06)}
        .vh-video-channel-page .video-suggestion-thumb{width:72px;aspect-ratio:16/9;border-radius:10px;overflow:hidden;background:#E8E4DC;display:grid;place-items:center;color:#fff}
        .vh-video-channel-page .video-suggestion-thumb img,.vh-video-channel-page .video-suggestion-thumb video{width:100%;height:100%;object-fit:cover;display:block}
        .vh-video-channel-page .video-suggestion-title{display:block;font-family:var(--font-display);font-size:13px;font-weight:700;line-height:1.3;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .vh-video-channel-page .video-suggestion-meta{display:block;margin-top:3px;font-size:11px;color:var(--ink-muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .vh-video-channel-page .video-suggestion-play{width:28px;height:28px;border-radius:50%;display:grid;place-items:center;background:var(--ink);color:#fff;font-size:10px;flex-shrink:0;transition:.15s}
        .vh-video-channel-page .section-head{display:flex;align-items:flex-end;justify-content:space-between;margin-bottom:24px}
        .vh-video-channel-page .section-head h2{font-family:var(--font-display);font-size:22px;font-weight:700;color:var(--ink);margin:0}
        .vh-video-channel-page .section-head p{font-size:13px;color:var(--ink-muted);margin:4px 0 0}
        .vh-video-channel-page .channels-section{padding:28px 0 24px}
        .vh-video-channel-page .channels-row{display:flex;gap:12px;overflow-x:auto;padding-bottom:8px;scrollbar-width:none}
        .vh-video-channel-page .channels-row::-webkit-scrollbar{display:none}
        .vh-video-channel-page .channel-pill{display:flex;align-items:center;gap:10px;background:var(--warm-white);border:1.5px solid var(--border);border-radius:50px;padding:8px 16px 8px 8px;cursor:pointer;flex-shrink:0;transition:.2s;color:inherit}
        .vh-video-channel-page .channel-pill:hover{border-color:var(--border-md);box-shadow:var(--shadow-sm);transform:translateY(-1px)}
        .vh-video-channel-page .channel-pill.active{border-color:var(--ink);background:var(--ink);color:#fff}
        .vh-video-channel-page .channel-pill-avatar{width:32px;height:32px;border-radius:50%;display:grid;place-items:center;font-size:13px;font-weight:700;flex-shrink:0;font-family:var(--font-display)}
        .vh-video-channel-page .channel-pill-info .name{font-size:13px;font-weight:500;display:block;line-height:1.2}
        .vh-video-channel-page .channel-pill-info .count{font-size:11px;color:var(--ink-muted);display:block}
        .vh-video-channel-page .channel-pill.active .count{color:rgba(255,255,255,.6)}
        .vh-video-channel-page .kinds-row{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:18px}
        .vh-video-channel-page .kind-pill{display:inline-flex;align-items:center;gap:8px;background:var(--warm-white);border:1.5px solid var(--border);border-radius:50px;padding:8px 16px;font-size:13px;font-weight:500;font-family:var(--font-body);color:var(--ink-soft);cursor:pointer;transition:.2s}
        .vh-video-channel-page .kind-pill:hover{border-color:var(--border-md);box-shadow:var(--shadow-sm)}
        .vh-video-channel-page .kind-pill.active{border-color:var(--ink);background:var(--ink);color:#fff}
        .vh-video-channel-page .kind-pill .kind-count{font-size:11px;background:var(--amber-light);color:var(--amber-dark);border-radius:50px;padding:1px 8px;font-weight:600}
        .vh-video-channel-page .kind-pill.active .kind-count{background:rgba(255,255,255,.18);color:#fff}
        .vh-video-channel-page .kind-pill[disabled]{opacity:.45;cursor:not-allowed;box-shadow:none;transform:none}
        .vh-video-channel-page .explorer-section{padding:14px 0 6px;scroll-margin-top:var(--gmt-entete,96px)}
        .vh-video-channel-page #videosAnchor{scroll-margin-top:calc(var(--gmt-entete,96px) + 16px)}
        .vh-video-channel-page .explorer-etapes{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:26px 32px;align-items:start;margin-bottom:26px}
        .vh-video-channel-page .explorer-etape{min-width:0}
        .vh-video-channel-page .explorer-titre{display:flex;align-items:center;gap:12px;margin:0 0 14px}
        .vh-video-channel-page .explorer-numero{width:30px;height:30px;border-radius:50%;background:var(--ink);color:#fff;display:grid;place-items:center;font-family:var(--font-display);font-weight:700;font-size:14px;flex-shrink:0}
        .vh-video-channel-page .explorer-titre h2{font-family:var(--font-display);font-size:20px;font-weight:700;margin:0;color:var(--ink)}
        .vh-video-channel-page .explorer-titre p{margin:2px 0 0;font-size:13px;color:var(--ink-muted)}
        .vh-video-channel-page .cat-recherche{padding:10px 16px;margin-bottom:12px;background:var(--warm-white)}
        .vh-video-channel-page .cat-toutes{padding:0 14px 12px 0}
        .vh-video-channel-page .cat-toutes .cat-carte{width:100%}
        /* Dix catégories visibles (hauteur posée par ajusterCategories), le
           reste se fait défiler. */
        .vh-video-channel-page .cat-grille{position:relative;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;padding:2px 8px 2px 0;overflow-y:auto;scrollbar-gutter:stable;scrollbar-width:thin;scrollbar-color:var(--ink-muted) var(--border)}
        .vh-video-channel-page .cat-carte[hidden]{display:none}
        .vh-video-channel-page .cat-vide{margin:0;padding:14px 4px;font-size:13px;color:var(--ink-muted)}
        .vh-video-channel-page .cat-carte{display:flex;align-items:center;gap:12px;min-width:0;background:var(--warm-white);border:1.5px solid var(--border);border-radius:16px;padding:12px;font:inherit;text-align:left;color:var(--ink);cursor:pointer;transition:.2s}
        .vh-video-channel-page .cat-carte:hover{border-color:var(--border-md);box-shadow:var(--shadow-md);transform:translateY(-2px)}
        .vh-video-channel-page .cat-carte.active{background:var(--ink);border-color:var(--ink);color:#fff}
        .vh-video-channel-page .cat-carte.est-ailleurs{background:transparent;border-style:dashed}
        .vh-video-channel-page .cat-icone{width:42px;height:42px;border-radius:12px;display:grid;place-items:center;font-size:17px;flex-shrink:0;overflow:hidden}
        .vh-video-channel-page .cat-icone img{width:100%;height:100%;object-fit:contain}
        .vh-video-channel-page .cat-texte{min-width:0}
        .vh-video-channel-page .cat-nom{display:block;font-size:14px;font-weight:600;line-height:1.25;hyphens:auto;overflow-wrap:break-word}
        .vh-video-channel-page .cat-compte{display:block;font-size:12px;color:var(--ink-muted);margin-top:2px}
        .vh-video-channel-page .cat-carte.active .cat-compte{color:rgba(255,255,255,.7)}
        .vh-video-channel-page .lieu-boite{background:var(--warm-white);border:1px solid var(--border-md);border-radius:var(--r-lg);padding:16px 18px;box-shadow:var(--shadow-sm)}
        .vh-video-channel-page .lieu-fil{display:flex;flex-wrap:wrap;align-items:center;gap:6px;list-style:none;margin:0;padding:0}
        .vh-video-channel-page .lieu-fil li{display:inline-flex;align-items:center;gap:6px}
        .vh-video-channel-page .lieu-fil li+li:before{content:"\f054";font-family:"Font Awesome 6 Free";font-weight:900;font-size:9px;color:var(--ink-muted)}
        .vh-video-channel-page .lieu-pas{display:inline-flex;flex-direction:column;border:0;background:transparent;border-radius:10px;padding:5px 10px;font:inherit;text-align:left;color:var(--ink);cursor:pointer;transition:.15s}
        .vh-video-channel-page .lieu-pas:hover{background:var(--amber-light)}
        .vh-video-channel-page .lieu-pas small{font-size:10px;font-weight:700;letter-spacing:.05em;text-transform:uppercase;color:var(--ink-muted)}
        .vh-video-channel-page .lieu-pas span{font-size:14px;font-weight:600;line-height:1.3}
        .vh-video-channel-page .lieu-pas[aria-current]{background:var(--amber-light);box-shadow:inset 0 0 0 1.5px var(--amber)}
        .vh-video-channel-page .lieu-choix{border-top:1px solid var(--border);margin-top:14px;padding-top:14px}
        .vh-video-channel-page .lieu-invite{font-size:13px;color:var(--ink-soft);margin:0 0 10px}
        .vh-video-channel-page .lieu-puces{display:flex;flex-wrap:wrap;gap:8px}
        .vh-video-channel-page .lieu-puce{display:inline-flex;align-items:center;gap:8px;max-width:100%;border:1.5px solid var(--border);background:var(--cream);border-radius:50px;padding:7px 8px 7px 14px;font:inherit;font-size:13px;font-weight:500;color:var(--ink);cursor:pointer;transition:.15s}
        .vh-video-channel-page .lieu-puce:hover{border-color:var(--amber);background:var(--amber-light)}
        .vh-video-channel-page .activites-boite{margin-top:16px}
        .vh-video-channel-page .lieu-puce.active{border-color:var(--amber);background:var(--amber-light)}
        .vh-video-channel-page .lieu-puce small{font-size:11px;color:var(--ink-muted)}
        .vh-video-channel-page .lieu-puce b{font-size:11px;background:var(--ink);color:#fff;border-radius:50px;padding:2px 8px}
        .vh-video-channel-page .lieu-puce.est-plus{padding-right:14px;background:transparent;border-style:dashed}
        .vh-video-channel-page .liees{margin:0 0 30px}
        .vh-video-channel-page .liees h3{font-family:var(--font-display);font-size:16px;margin:0 0 12px;color:var(--ink)}
        .vh-video-channel-page .liees-grille{display:flex;flex-wrap:wrap;gap:10px}
        .vh-video-channel-page .liee{display:inline-flex;align-items:center;gap:10px;background:var(--warm-white);border:1px solid var(--border-md);border-radius:14px;padding:10px 14px;transition:.2s}
        .vh-video-channel-page .liee:hover{border-color:var(--amber);box-shadow:var(--shadow-sm)}
        .vh-video-channel-page .liee i{color:var(--amber-dark)}
        .vh-video-channel-page .liee strong{display:block;font-size:13px}
        .vh-video-channel-page .liee small{display:block;font-size:11px;color:var(--ink-muted)}
        .vh-video-channel-page .group-tout{border:0;background:transparent;font:inherit;font-size:12px;font-weight:600;color:var(--amber-dark);cursor:pointer;padding:4px 0}
        .vh-video-channel-page .group-tout:hover{text-decoration:underline}
        .vh-video-channel-page .filtre-raz{border:1.5px solid var(--border-md);background:var(--warm-white);border-radius:50px;padding:8px 16px;font:inherit;font-size:13px;font-weight:500;color:var(--ink-soft);cursor:pointer;flex-shrink:0}
        .vh-video-channel-page .filtre-raz:hover{border-color:var(--ink);color:var(--ink)}
        .vh-video-channel-page .explorer-section button:focus-visible,.vh-video-channel-page .videos-section button:focus-visible{outline:2px solid var(--amber);outline-offset:2px}
        .vh-video-channel-page .videos-section{padding:12px 0 56px}
        .vh-video-channel-page .video-groups{display:block}
        .vh-video-channel-page .video-group{margin:0 0 40px}
        .vh-video-channel-page .video-group:last-child{margin-bottom:0}
        .vh-video-channel-page .video-group-head{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin:0 0 16px;padding-bottom:10px;border-bottom:1px solid var(--border)}
        .vh-video-channel-page .video-group-head h3{font-family:var(--font-display);font-size:17px;font-weight:700;color:var(--ink);margin:0}
        .vh-video-channel-page .video-group-chip{display:inline-flex;align-items:center;gap:5px;font-size:11px;font-weight:600;border-radius:50px;padding:3px 10px;background:var(--amber-light);color:var(--amber-dark);border:1px solid rgba(232,160,32,.3)}
        .vh-video-channel-page .video-group-chip.est-etab{background:#F1EFE8;color:var(--ink-soft);border-color:var(--border-md)}
        .vh-video-channel-page .video-group-count{font-size:12px;color:var(--ink-muted);margin-left:auto}
        .vh-video-channel-page .voir-plus-ligne{display:flex;justify-content:center;padding:14px 0 6px}
        .vh-video-channel-page .voir-plus-ligne .vh-btn-primary{gap:10px;padding:13px 26px}
        .vh-video-channel-page .voir-plus-reste{font-size:12px;font-weight:600;opacity:.75;padding-left:10px;margin-left:2px;border-left:1px solid rgba(255,255,255,.3)}
        .vh-video-channel-page .video-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:20px}
        .vh-video-channel-page .video-card{background:var(--warm-white);border:1px solid var(--border);border-radius:var(--r-lg);overflow:hidden;cursor:pointer;transition:.25s;position:relative}
        .vh-video-channel-page .video-card:hover{box-shadow:var(--shadow-md);transform:translateY(-3px)}
        .vh-video-channel-page .video-thumb-wrap{position:relative;aspect-ratio:16/9;overflow:hidden;background:#E8E4DC}
        .vh-video-channel-page .video-thumb-wrap img,.vh-video-channel-page .video-thumb-wrap video,.vh-video-channel-page .video-thumb-wrap iframe{width:100%;height:100%;object-fit:cover;border:0;display:block}
        /* Fichier sans vignette : un fond sombre plutot qu un rectangle vide. */
        .vh-video-channel-page .video-thumb-wrap video{background:linear-gradient(135deg,#2A2720 0%,#4A443A 60%,#1E1C18 100%)}
        .vh-video-channel-page .video-thumb-wrap iframe{pointer-events:none}
        .vh-video-channel-page .video-thumb-placeholder{width:100%;height:100%;background:linear-gradient(135deg,#2A2720 0%,#3C3830 60%,#1E1C18 100%);display:grid;place-items:center;color:#fff;font-size:34px}
        .vh-video-channel-page .play-overlay{position:absolute;inset:0;background:rgba(15,14,12,.35);display:grid;place-items:center;opacity:0;transition:.25s}
        .vh-video-channel-page .video-card:hover .play-overlay{opacity:1}
        .vh-video-channel-page .play-circle{width:48px;height:48px;border-radius:50%;background:rgba(255,255,255,.92);display:grid;place-items:center;color:var(--ink);box-shadow:0 4px 16px rgba(0,0,0,.3)}
        .vh-video-channel-page .thumb-bar{position:absolute;bottom:0;left:0;right:0;height:3px;background:var(--amber);transform:scaleX(0);transform-origin:left;transition:.3s}
        .vh-video-channel-page .video-card:hover .thumb-bar{transform:scaleX(1)}
        .vh-video-channel-page .video-source-badge{position:absolute;top:8px;left:8px;border-radius:6px;padding:3px 8px;font-size:10px;font-weight:700;letter-spacing:.03em;backdrop-filter:blur(8px);color:#fff}
        .vh-video-channel-page .badge-youtube{background:rgba(255,0,0,.85)}
        .vh-video-channel-page .badge-vimeo{background:rgba(26,183,234,.85)}
        .vh-video-channel-page .badge-dailymotion{background:rgba(0,88,255,.85)}
        .vh-video-channel-page .badge-local{background:rgba(15,14,12,.75)}
        .vh-video-channel-page .video-page-link{position:absolute;top:8px;right:8px;z-index:2;width:30px;height:30px;border-radius:50%;background:rgba(15,14,12,.72);color:#fff;display:grid;place-items:center;font-size:11px;opacity:0;transition:.2s;backdrop-filter:blur(6px)}
        .vh-video-channel-page .video-card:hover .video-page-link,.vh-video-channel-page .video-page-link:focus-visible{opacity:1}
        .vh-video-channel-page .video-page-link:hover{background:var(--ink);transform:scale(1.08)}
        .vh-video-channel-page .modal-footer .modal-actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:14px}
        .vh-video-channel-page .modal-footer .modal-page-link,.vh-video-channel-page .modal-footer .modal-site-link{display:inline-flex;align-items:center;gap:8px;border-radius:50px;padding:9px 18px;font-size:13px;font-weight:500;text-decoration:none;transition:.2s}
        .vh-video-channel-page .modal-footer .modal-page-link{background:var(--ink);color:#fff}
        .vh-video-channel-page .modal-footer .modal-page-link:hover{background:#2A2920}
        .vh-video-channel-page .modal-footer .modal-site-link{background:var(--amber-light);color:var(--amber-dark);border:1px solid rgba(232,160,32,.35)}
        .vh-video-channel-page .modal-footer .modal-site-link:hover{background:var(--amber);color:#fff;border-color:var(--amber)}
        .vh-video-channel-page .video-origin-badge{position:absolute;bottom:8px;right:8px;max-width:calc(100% - 16px);background:rgba(15,14,12,.75);color:#fff;border-radius:4px;padding:2px 6px;font-size:11px;font-weight:500;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .vh-video-channel-page .video-info{padding:14px 16px 16px}
        .vh-video-channel-page .video-info h3{font-family:var(--font-display);font-size:14px;font-weight:700;color:var(--ink);line-height:1.35;margin:0 0 8px;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
        .vh-video-channel-page .video-meta{display:flex;align-items:center;gap:8px;min-width:0}
        .vh-video-channel-page .ch-avatar{width:22px;height:22px;border-radius:50%;display:grid;place-items:center;font-size:9px;font-weight:700;flex-shrink:0;font-family:var(--font-display)}
        .vh-video-channel-page .ch-name,.vh-video-channel-page .views{min-width:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .vh-video-channel-page .ch-name{font-size:12px;color:var(--ink-soft);font-weight:500}
        .vh-video-channel-page .sep,.vh-video-channel-page .views{font-size:11px;color:var(--ink-muted)}
        .vh-video-channel-page .empty-state{text-align:center;padding:80px 20px;background:rgba(255,255,255,.6);border:1px dashed var(--border-md);border-radius:var(--r-xl)}
        .vh-video-channel-page .modal-overlay{position:fixed;inset:var(--gmt-entete,96px) 0 0;z-index:20000;background:rgba(15,14,12,.7);backdrop-filter:blur(12px);display:flex;align-items:center;justify-content:center;padding:24px;opacity:0;pointer-events:none;transition:.25s;overflow-y:auto}
        .vh-video-channel-page .modal-overlay.open{opacity:1;pointer-events:auto}
        .vh-video-channel-page .modal-box{background:var(--warm-white);border-radius:var(--r-xl);overflow:hidden;width:100%;max-width:880px;max-height:calc(100vh - var(--gmt-entete,96px) - 48px);box-shadow:0 24px 80px rgba(15,14,12,.35);transform:scale(.94) translateY(20px);transition:.3s;display:flex;flex-direction:column}
        .vh-video-channel-page .modal-overlay.open .modal-box{transform:scale(1) translateY(0)}
        .vh-video-channel-page .modal-header{display:flex;align-items:center;justify-content:space-between;padding:16px 20px;border-bottom:1px solid var(--border)}
        .vh-video-channel-page .modal-title{font-family:var(--font-display);font-size:16px;font-weight:700;color:var(--ink)}
        .vh-video-channel-page .modal-close{width:34px;height:34px;border-radius:50%;background:var(--cream);border:1px solid var(--border);display:grid;place-items:center;cursor:pointer}
        .vh-video-channel-page .modal-video-frame{position:relative;width:100%;aspect-ratio:16/9;background:#0F0E0C;flex:0 1 auto;min-height:0}
        .vh-video-channel-page .modal-video-frame iframe,.vh-video-channel-page .modal-video-frame video{position:absolute;inset:0;width:100%;height:100%;border:0;display:block}
        .vh-video-channel-page .modal-footer{padding:16px 20px}
        .vh-video-channel-page .modal-footer h4{font-family:var(--font-display);font-size:15px;font-weight:700;color:var(--ink);margin:0 0 4px}
        .vh-video-channel-page .modal-footer p{font-size:13px;color:var(--ink-muted);margin:0}
        .vh-video-channel-page .vh-footer{border-top:1px solid var(--border);padding:32px 40px;display:flex;align-items:center;justify-content:space-between;max-width:1200px;margin:0 auto;color:var(--ink-muted);font-size:13px}
        @media(max-width:900px){.vh-video-channel-page .vh-container{padding:0 20px}.vh-video-channel-page .hero{grid-template-columns:1fr;gap:28px;padding:30px 20px 40px}.vh-video-channel-page .hero-visual{order:-1}.vh-video-channel-page .explorer-etapes{grid-template-columns:minmax(0,1fr)}.vh-video-channel-page .search-line{grid-template-columns:1fr}.vh-video-channel-page .search-suggestions{top:132px}.vh-video-channel-page .modal-box{max-height:calc(100vh - var(--gmt-entete,96px) - 28px)}.vh-video-channel-page .vh-footer{padding:24px 20px;flex-direction:column;gap:12px;text-align:center}}
        @media(max-width:600px){.vh-video-channel-page .vh-container{padding:0 16px}.vh-video-channel-page .video-grid{grid-template-columns:1fr}.vh-video-channel-page .hero{padding:36px 16px 34px}.vh-video-channel-page .hero h1{font-size:34px}.vh-video-channel-page .hero-stats{gap:18px;flex-wrap:wrap}.vh-video-channel-page .floating-badge{display:none}.vh-video-channel-page .cat-grille{gap:8px}.vh-video-channel-page .cat-carte{padding:10px;gap:9px}.vh-video-channel-page .cat-icone{width:34px;height:34px;font-size:14px;border-radius:10px}.vh-video-channel-page .cat-nom{font-size:13px}.vh-video-channel-page .videos-section .section-head{align-items:flex-start;gap:12px}.vh-video-channel-page .hero-thumbs{grid-template-columns:repeat(4,minmax(0,1fr))}.vh-video-channel-page .search-panel{padding:14px;border-radius:20px}.vh-video-channel-page .search-suggestions{left:14px;right:14px}.vh-video-channel-page .vh-btn-primary,.vh-video-channel-page .vh-btn-ghost{width:100%;justify-content:center}.vh-video-channel-page .section-head{display:block}.vh-video-channel-page .modal-overlay{padding:14px}}
    </style>
</head>
<body class="vh-video-channel-page">
    @unless($embedInPlatform ?? false)
        {{-- L'en-tete de l'accueil, sur fond plein : il apporte lui-meme ses
             feuilles et ses scripts. --}}
        @include('welcome-home.partials.platform-header')
    @endunless

    <main class="vh-page">
    @include('cms::web.fallback.partials.landing-cms-header')
        {{-- La bannière EST le titre : une image dans le h1, avec son texte de
             remplacement. Au téléphone, une version recadrée sur le logo :
             la grande y serait haute de 90 px, donc illisible. --}}
        <h1 class="hero-brand">
            <picture>
                <source media="(max-width:700px)" srcset="{{ $banniereMyTubeMobile ?? asset('go-exploria-my-tube-banniere-mobile.webp') }}" width="1200" height="720">
                <img src="{{ $banniereMyTube ?? asset('go-exploria-my-tube-banniere-large.webp') }}"
                     alt="{{ $siteName }}" width="2000" height="500"
                     fetchpriority="high" decoding="async">
            </picture>
        </h1>
        <section class="hero">
            <div class="hero-text">
                @if($siteDescription)
                    <p>{{ $siteDescription }}</p>
                @else
                    <p>Retrouvez automatiquement les videos publiees par les etablissements (sliders, sliders CMS, medias videos) et par les destinations (onglet Geo Maps Videos de leur espace).</p>
                @endif
                <div class="hero-actions">
                    <button class="vh-btn-primary" type="button" data-scroll-videos>Voir les videos</button>
                    <button class="vh-btn-ghost" type="button" data-focus-search>Rechercher</button>
                </div>
                <div class="hero-stats">
                    <div class="stat"><span class="stat-num" id="statVideos">{{ $videos->count() }}</span><span class="stat-label">Videos</span></div>
                    <div class="stat"><span class="stat-num" id="statChannels">{{ $channels->count() }}</span><span class="stat-label">Chaines</span></div>
                    <div class="stat"><span class="stat-num">4</span><span class="stat-label">Sources</span></div>
                </div>
            </div>
            <div class="hero-visual">
                <div class="hero-card-stack">
                    <div class="hero-card-bg"></div>
                    <div class="hero-card-mid"></div>
                    <button class="hero-card-main" type="button" data-featured-video style="border:0;text-align:left;padding:0;cursor:pointer">
                        <div class="hero-video-thumb" id="heroVideoThumb">
                            @if($featuredVideo && data_get($featuredVideo, 'thumbnail'))
                                <img src="{{ data_get($featuredVideo, 'thumbnail') }}" alt="{{ data_get($featuredVideo, 'title') }}">
                            @elseif($featuredVideo && !data_get($featuredVideo, 'is_iframe'))
                                <video src="{{ data_get($featuredVideo, 'play_url') }}" muted playsinline></video>
                            @endif
                            <div class="play-btn-hero"><i class="fa-solid fa-play"></i></div>
                        </div>
                        <div class="hero-card-info">
                            <h3 id="heroVideoTitle">{{ data_get($featuredVideo, 'title') ?: 'Aucune video publiee' }}</h3>
                            <div class="hero-card-meta">
                                <div class="channel-avatar" id="heroVideoAvatar">{{ mb_substr((string) (data_get($featuredVideo, 'channel') ?: 'VD'), 0, 2, 'UTF-8') }}</div>
                                <span class="meta-text" id="heroVideoMeta">{{ data_get($featuredVideo, 'channel') ?: 'Chaine videos' }} @if($featuredVideo) - {{ data_get($featuredVideo, 'source_label') }} @endif</span>
                            </div>
                        </div>
                    </button>
                    <div class="hero-video-controls" aria-label="Navigation videos en vedette">
                        <button class="hero-nav-btn" type="button" id="heroPrevVideo" aria-label="Video precedente"><i class="fa-solid fa-chevron-left"></i></button>
                        <span class="hero-video-count" id="heroVideoCount">1 / {{ max($videos->count(), 1) }}</span>
                        <button class="hero-nav-btn" type="button" id="heroNextVideo" aria-label="Video suivante"><i class="fa-solid fa-chevron-right"></i></button>
                    </div>
                    <div class="hero-thumbs" id="heroVideoThumbs" aria-label="Selection videos"></div>
                    <div class="floating-badge top-right"><div class="badge-icon" style="background:#FDEAEC"><i class="fa-solid fa-film"></i></div><div class="badge-text"><strong>{{ $videos->count() }} videos</strong><span>Disponibles</span></div></div>
                    <div class="floating-badge bottom-left"><div class="badge-icon" style="background:#E0F5F0"><i class="fa-solid fa-layer-group"></i></div><div class="badge-text"><strong>{{ $channels->count() }} etablissements</strong><span>Avec videos</span></div></div>
                </div>
            </div>
        </section>

        <section class="search-section" id="videoSearch">
            <div class="vh-container">
                <div class="search-panel">
                    <div class="search-line">
                        <div class="search-box">
                            <i class="fa-solid fa-magnifying-glass"></i>
                            <input type="search" id="videoSearchInput" autocomplete="off" placeholder="Chercher une video, un etablissement, une source...">
                        </div>
                        <button class="vh-btn-primary" type="button" id="videoSearchButton">Rechercher</button>
                    </div>
                    <div class="search-suggestions" id="videoSuggestions"></div>
                </div>
            </div>
        </section>

        {{-- Le parcours du voyageur : une catégorie, puis un lieu. Rempli par
             renderExplorer() ; un choix sans vidéo n'est jamais proposé. --}}
        <section class="explorer-section" id="explorer">
            <div class="vh-container explorer-etapes">
                <div class="explorer-etape">
                    <div class="explorer-titre">
                        <span class="explorer-numero" aria-hidden="true">1</span>
                        <div><h2>Que voulez-vous découvrir ?</h2><p>Choisissez une catégorie de vidéos</p></div>
                    </div>
                    <div class="search-box cat-recherche">
                        <i class="fa-solid fa-magnifying-glass"></i>
                        <input type="search" id="categorieRecherche" autocomplete="off" placeholder="Filtrer les catégories..." aria-label="Filtrer les catégories" aria-controls="categoriesGrille">
                    </div>
                    <div class="cat-toutes" id="categorieToutes"></div>
                    <div class="cat-grille" id="categoriesGrille" role="group" aria-label="Catégories de vidéos"></div>
                    <p class="cat-vide" id="categoriesVide" role="status" hidden>Aucune catégorie ne correspond.</p>
                    <div class="lieu-boite activites-boite" id="activitesBoite" hidden></div>
                </div>
                <div class="explorer-etape">
                    <div class="explorer-titre">
                        <span class="explorer-numero" aria-hidden="true">2</span>
                        <div><h2>À quel endroit ?</h2><p>Du continent jusqu'au quartier, précisez votre destination</p></div>
                    </div>
                    <div class="lieu-boite">
                        <nav aria-label="Destination choisie"><ol class="lieu-fil" id="lieuFil"></ol></nav>
                        <div class="lieu-choix" id="lieuChoix"></div>
                    </div>
                </div>
            </div>
        </section>

        <section class="videos-section">
            <div class="vh-container">
                <div id="videosAnchor"></div>
                <div class="section-head">
                    <div><h2 id="gridTitle" aria-live="polite">Toutes les vidéos</h2><p id="gridMeta">{{ $videos->count() }} vidéo(s)</p></div>
                    <button type="button" class="filtre-raz" id="filtreRaz" hidden><i class="fa-solid fa-rotate-left"></i> Tout afficher</button>
                </div>
                <div class="liees" id="destinationsLiees" hidden></div>
                <div class="video-groups" id="videoGrid"></div>
                <div id="emptyState" class="empty-state" style="display:none">
                    <div style="font-size:48px;margin-bottom:16px"><i class="fa-solid fa-video-slash"></i></div>
                    <h3 style="font-family:var(--font-display);font-size:20px;color:var(--ink);margin:0 0 8px">Aucune vidéo trouvée</h3>
                    <p style="color:var(--ink-muted);font-size:14px;margin:0">Essayez un autre mot, une autre catégorie ou une destination plus large.</p>
                </div>
            </div>
        </section>

        <section class="channels-section">
            <div class="vh-container">
                <div class="section-head">
                    <div><h2>Chaines</h2><p>Filtrer par nature, puis par etablissement ou par destination</p></div>
                </div>
                <div class="kinds-row" id="kindsRow" role="group" aria-label="Filtrer par nature"></div>
                <div class="channels-row" id="channelsRow"></div>
            </div>
        </section>

    </main>

    @include('cms::web.fallback.partials.landing-cms-footer')

    <footer class="vh-footer">
        <span>&copy; {{ date('Y') }} {{ $siteName }}</span>
        <span style="color:var(--amber)"><i class="fa-solid fa-star"></i></span>
    </footer>

    <div class="modal-overlay" id="playerModal" role="dialog" aria-modal="true" aria-labelledby="modalVideoTitle">
        <div class="modal-box">
            <div class="modal-header">
                <span class="modal-title" id="modalVideoTitle">Lecture</span>
                <button class="modal-close" type="button" id="modalClose" aria-label="Fermer"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <div class="modal-video-frame" id="modalFrame"></div>
            <div class="modal-footer">
                <h4 id="modalVideoName"></h4>
                <p id="modalVideoCh"></p>
                <div class="modal-actions">
                    <a class="modal-page-link" id="modalVideoPage" href="#" target="_blank" rel="noopener"><i class="fa-solid fa-circle-info"></i> En savoir plus</a>
                    <a class="modal-site-link" id="modalVideoSite" href="#" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square"></i> <span id="modalVideoSiteLabel">Visiter le site</span></a>
                </div>
            </div>
        </div>
    </div>

    <script>
        const initialVideos = @json($videos);
        const searchUrl = @json($videoSearchUrl);
        const videoPageBase = @json($videoPageBase ?? '/go-my-tube');

        /* L'adresse d'une vidéo porte son titre (`slug`, calculé par le
           serveur). L'identifiant ne sert plus que de repli. */
        /* Le site d'où vient la vidéo : la page de la destination, ou
           celle de l'établissement. Une vidéo de destination porte les
           deux adresses, la sienne faisant foi. */
        function videoSiteUrl(video) {
            if (!video) { return ''; }
            return (video.owner_kind === 'destination'
                ? (video.destination_url || video.establishment_url)
                : video.establishment_url) || '';
        }

        function videoPageUrl(video) {
            const cle = (video && (video.slug || video.id || video.display_id)) || '';
            return videoPageBase + '/' + encodeURIComponent(cle);
        }
        /* Toutes les vidéos sont dans la page (une seule fois chacune) : les
           filtres et leurs compteurs se calculent ici, sans aller-retour. */
        const exploration = @json($exploration);
        const toutesVideos = Array.isArray(initialVideos) ? initialVideos : [];
        let videos = toutesVideos;
        let activeCategorie = '';
        /* Une activité de la catégorie choisie ; vide = toutes. */
        let activeActivite = '';
        let toutesActivites = false;
        /* Clé d'un lieu (« ville:12 ») ; vide = le monde entier. */
        let activeLieu = '';
        let tousLesLieux = false;
        let activeFilter = 'all';
        /* Nature du proprietaire : all | etablissement | destination. */
        let activeKind = 'all';
        /* Toutes les chaines de la nature courante, pastilles comprises
           celles qu'un filtre vient d'ecarter : sans cette liste, choisir
           une chaine ferait disparaitre toutes les autres pastilles. */
        let allChannels = [];
        let kindCounts = { all: 0, etablissement: 0, destination: 0 };
        let searchQuery = '';
        let debounceTimer = null;
        /* Pagination : la chaine compte plus d'un millier de videos.
           Tout poser d'un coup donnait une page de 471 000 px, que le
           navigateur peinait a tenir. On en montre une tranche, et le
           bouton « Voir plus » en ajoute une autre. */
        const PAS_AFFICHAGE = 60;
        let nbAffichees = PAS_AFFICHAGE;
        let featuredIndex = 0;

        const channelColors = ['#E8A020','#0D9B80','#E03040','#2060D8','#9B4DCA','#0DA86E','#E05020','#2090B8'];

        function esc(value) {
            const div = document.createElement('div');
            div.textContent = value || '';
            return div.innerHTML.replace(/"/g, '&quot;');
        }

        function channelColor(name) {
            let hash = 0;
            String(name || '').split('').forEach(c => hash = (hash * 31 + c.charCodeAt(0)) % channelColors.length);
            return channelColors[Math.abs(hash) % channelColors.length];
        }

        function initials(name) {
            return String(name || 'VD').trim().slice(0, 2).toUpperCase();
        }

        function sourceClass(source) {
            return 'badge-' + (source || 'local');
        }

        /* Une carte montre la VIGNETTE, jamais un lecteur.

           Chrome ne dessine qu'un millier d'iframes par page. Avec 1418
           videos, les cartes epuisaient ce quota a elles seules : l'iframe
           de la fenetre de lecture, creee en dernier, n'obtenait plus
           aucune boite. Elle mesurait 0x0 et restait insensible au CSS —
           d'ou le cadre noir. Le lecteur n'est donc cree qu'au moment ou
           l'on regarde. */
        function apercuVideoHtml(video) {
            if (video.thumbnail) {
                return `<img src="${esc(video.thumbnail)}" alt="${esc(video.title || 'Video')}" loading="lazy" decoding="async">`;
            }

            /* Sans vignette, seule une video locale peut en tenir lieu —
               et sans rien precharger. */
            if (video.play_url && !video.is_iframe) {
                return `<video src="${esc(video.play_url)}" muted playsinline preload="none"></video>`;
            }

            return '';
        }

        function cardVideoPreviewHtml(video) {
            if (!video) {
                return `<div class="video-thumb-placeholder"><i class="fa-solid fa-video-slash"></i></div>`;
            }

            return apercuVideoHtml(video)
                || `<div class="video-thumb-placeholder"><i class="fa-solid fa-play"></i></div>`;
        }

        function videoThumbHtml(video, iconClass = 'fa-play') {
            if (!video) {
                return `<div class="video-thumb-placeholder"><i class="fa-solid fa-video-slash"></i></div>`;
            }

            return apercuVideoHtml(video)
                || `<div class="hero-thumb-placeholder"><i class="fa-solid ${iconClass}"></i></div>`;
        }

        function setFeaturedVideo(index) {
            if (!videos.length) {
                featuredIndex = 0;
                renderHeroVideo();
                return;
            }

            featuredIndex = ((index % videos.length) + videos.length) % videos.length;
            renderHeroVideo();
        }

        function renderHeroVideo() {
            const video = videos[featuredIndex] || null;
            const thumb = document.getElementById('heroVideoThumb');
            const title = document.getElementById('heroVideoTitle');
            const avatar = document.getElementById('heroVideoAvatar');
            const meta = document.getElementById('heroVideoMeta');
            const count = document.getElementById('heroVideoCount');
            const thumbs = document.getElementById('heroVideoThumbs');

            if (!thumb || !title || !avatar || !meta || !count || !thumbs) return;

            thumb.innerHTML = `${videoThumbHtml(video)}<div class="play-btn-hero"><i class="fa-solid fa-play"></i></div>`;
            title.textContent = video?.title || 'Aucune video publiee';
            avatar.textContent = initials(video?.channel || 'VD');
            meta.textContent = video ? [video.channel, video.source_label, video.origin_label].filter(Boolean).join(' - ') : 'Chaine videos';
            count.textContent = videos.length ? `${featuredIndex + 1} / ${videos.length}` : '0 / 0';

            const start = Math.max(0, Math.min(featuredIndex - 2, Math.max(videos.length - 5, 0)));
            const visibleThumbs = videos.slice(start, start + 5);
            thumbs.innerHTML = visibleThumbs.map((item, offset) => {
                const index = start + offset;
                return `
                <button class="hero-thumb-btn ${index === featuredIndex ? 'is-active' : ''}" type="button" data-hero-video-index="${index}" aria-label="Afficher ${esc(item.title)}">
                    ${videoThumbHtml(item, 'fa-play')}
                </button>
            `;
            }).join('');

            thumbs.querySelectorAll('[data-hero-video-index]').forEach(button => {
                button.addEventListener('click', () => setFeaturedVideo(Number(button.dataset.heroVideoIndex || 0)));
            });
        }

        /* Chaines deduites des videos en main : point de depart au premier
           rendu, et repli si la recherche serveur echoue. */
        function chainesDesVideos() {
            const map = new Map();
            videosFiltrees({ chaine: false }).forEach(video => {
                const name = video.channel || 'Videos';
                const kind = video.owner_kind || 'etablissement';
                const ligne = map.get(name) || { name: name, count: 0, kind: kind };
                ligne.count += 1;
                map.set(name, ligne);
            });
            return Array.from(map.values());
        }

        function compterNatures(liste) {
            return {
                all: liste.length,
                etablissement: liste.filter(v => (v.owner_kind || 'etablissement') === 'etablissement').length,
                destination: liste.filter(v => v.owner_kind === 'destination').length,
            };
        }

        const NATURES = [
            { key: 'all', label: 'Toutes', icon: 'fa-film' },
            { key: 'etablissement', label: 'Etablissements', icon: 'fa-store' },
            { key: 'destination', label: 'Destinations', icon: 'fa-location-dot' },
        ];

        function renderKinds() {
            const row = document.getElementById('kindsRow');
            if (!row) return;

            row.innerHTML = NATURES.map(nature => {
                const count = kindCounts[nature.key] || 0;
                const active = activeKind === nature.key;
                const vide = nature.key !== 'all' && count === 0;
                return `
                    <button class="kind-pill ${active ? 'active' : ''}" type="button" data-kind="${nature.key}" aria-pressed="${active}" ${vide ? 'disabled' : ''}>
                        <i class="fa-solid ${nature.icon}"></i>${esc(nature.label)}<span class="kind-count">${count}</span>
                    </button>`;
            }).join('');

            row.querySelectorAll('[data-kind]').forEach(button => {
                button.addEventListener('click', () => {
                    if (button.hasAttribute('disabled')) return;
                    activeKind = button.dataset.kind || 'all';
                    allChannels = [];
                    /* La chaine retenue n'existe pas forcement dans l'autre
                       nature : on repart de toutes. */
                    activeFilter = 'all';
                    runSearch(document.getElementById('videoSearchInput').value);
                });
            });
        }

        function renderChannels() {
            const row = document.getElementById('channelsRow');
            const channels = (allChannels.length ? allChannels : chainesDesVideos())
                .filter(c => activeKind === 'all' || (c.kind || 'etablissement') === activeKind);
            const totalNature = channels.reduce((n, c) => n + (c.count || 0), 0) || videos.length;
            let html = `
                <button class="channel-pill ${activeFilter === 'all' ? 'active' : ''}" type="button" data-channel="all">
                    <div class="channel-pill-avatar" style="background:${activeFilter === 'all' ? 'rgba(255,255,255,.2)' : '#F1EFE8'};color:${activeFilter === 'all' ? '#fff' : '#3A3832'}"><i class="fa-solid fa-film"></i></div>
                    <div class="channel-pill-info"><span class="name">Toutes</span><span class="count">${totalNature} videos</span></div>
                </button>`;

            channels.forEach(({ name, count }) => {
                const active = activeFilter === name;
                const color = channelColor(name);
                html += `
                    <button class="channel-pill ${active ? 'active' : ''}" type="button" data-channel="${esc(name)}">
                        <div class="channel-pill-avatar" style="background:${active ? 'rgba(255,255,255,.2)' : color + '22'};color:${active ? '#fff' : color}">${esc(initials(name))}</div>
                        <div class="channel-pill-info"><span class="name">${esc(name)}</span><span class="count">${count} video${count > 1 ? 's' : ''}</span></div>
                    </button>`;
            });
            row.innerHTML = html;
            row.querySelectorAll('[data-channel]').forEach(button => {
                button.addEventListener('click', () => {
                    activeFilter = button.dataset.channel || 'all';
                    runSearch(document.getElementById('videoSearchInput').value);
                });
            });
        }

        function normaliser(texte) {
            return String(texte || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()
                .replace(/[^a-z0-9]+/g, ' ').replace(/\bst(?= )/g, 'saint').replace(/\bste(?= )/g, 'sainte').trim();
        }

        const categorieDe = slug => exploration.categories.find(c => c.slug === slug) || null;
        const activiteDe = slug => exploration.activites.find(a => a.slug === slug) || null;
        const noeudDe = cle => exploration.noeuds[cle] || null;

        /* D'un lieu jusqu'au continent, du plus précis au plus large. */
        function remonter(cle) {
            const chaine = [];
            while (cle && noeudDe(cle) && !chaine.includes(cle)) {
                chaine.push(cle);
                cle = noeudDe(cle).parent;
            }
            return chaine;
        }

        /* Ce que les filtres lisent, calculé une fois par vidéo : tous ses
           lieux, ancêtres compris, et son texte de recherche. */
        const fiches = new Map();
        let reponseServeur = { q: '', cles: new Set() };
        toutesVideos.forEach(video => {
            const lieux = new Set((video.lieux || []).flatMap(remonter));
            const categories = video.categories || [];
            fiches.set(video, {
                lieux: lieux,
                categories: categories,
                activites: video.activites || [],
                texte: normaliser([video.title, video.description, video.channel, video.source_label, video.origin_label, video.destination_name, video.destination_level_label]
                    .concat(categories.map(c => (categorieDe(c) || {}).nom))
                    .concat((video.activites || []).map(a => (activiteDe(a) || {}).nom))
                    .concat(Array.from(lieux, l => noeudDe(l).nom)).join(' ')),
            });
        });

        /* Un compteur ignore son propre filtre : les catégories se comptent
           pour le lieu choisi, les lieux pour la catégorie choisie. */
        function videosFiltrees({ categorie = true, activite = true, lieu = true, chaine = true, nature = true } = {}) {
            const mots = normaliser(searchQuery).split(' ').filter(Boolean);
            /* Le serveur a lu la recherche avec ses synonymes et corrections. */
            const trouvees = searchQuery.trim() === reponseServeur.q ? reponseServeur.cles : null;
            return toutesVideos.filter(video => {
                const fiche = fiches.get(video);
                return (!nature || activeKind === 'all' || (video.owner_kind || 'etablissement') === activeKind)
                    && (!chaine || activeFilter === 'all' || video.channel === activeFilter)
                    && (!categorie || !activeCategorie || fiche.categories.includes(activeCategorie))
                    && (!categorie || !activite || !activeActivite || fiche.activites.includes(activeActivite))
                    && (!lieu || !activeLieu || fiche.lieux.has(activeLieu))
                    && (!searchQuery.trim() || (mots.length > 0 && mots.every(m => fiche.texte.includes(m)))
                        || (trouvees && trouvees.has(video.slug || video.id)));
            });
        }

        /* Le lieu juste sous le lieu choisi, sur la chaîne d'une vidéo. */
        function lieuxSuivants(video) {
            return Array.from(fiches.get(video).lieux).filter(cle => (noeudDe(cle).parent || '') === activeLieu);
        }

        /* Les vidéos à afficher, rangées par groupe : par catégorie tant
           qu'aucune n'est choisie, par lieu ensuite. */
        function groupeDe(video) {
            if (!activeCategorie) { return fiches.get(video).categories[0] || ''; }
            return lieuxSuivants(video)[0] || '';
        }

        function filteredVideos() {
            const liste = videosFiltrees();
            const tailles = new Map();
            liste.forEach(v => { const g = groupeDe(v); tailles.set(g, (tailles.get(g) || 0) + 1); });
            const ordre = activeCategorie
                ? Array.from(tailles.keys()).sort((a, b) => (a ? 1 : 0) - (b ? 1 : 0) || tailles.get(b) - tailles.get(a))
                : exploration.categories.map(c => c.slug);
            return liste
                .map(v => ({ v: v, rang: ordre.indexOf(groupeDe(v)) }))
                .sort((a, b) => a.rang - b.rang)
                .map(e => e.v);
        }

        const pluriel = n => `${n} vidéo${n > 1 ? 's' : ''}`;

        function iconeCategorieHtml(c) {
            const contenu = c.image
                ? `<img src="${esc(c.image)}" alt="" loading="lazy">`
                : `<i class="${esc(c.icone)}"></i>`;
            return `<span class="cat-icone" style="background:${esc(c.couleur)}22;color:${esc(c.couleur)}">${contenu}</span>`;
        }

        function renderCategories() {
            const base = videosFiltrees({ categorie: false });
            const cartes = [{ slug: '', nom: 'Toutes les vidéos', icone: 'fa-solid fa-film', couleur: '#E8A020', nombre: base.length }]
                .concat(exploration.categories.map(c => ({ ...c, nombre: base.filter(v => fiches.get(v).categories.includes(c.slug)).length })))
                /* Sans vidéo ici mais ailleurs : la catégorie reste proposée,
                   et la choisir élargit le lieu (voir explorer). */
                .filter(c => c.slug === '' || c.nombre > 0 || c.slug === activeCategorie || !searchQuery.trim());

            const grille = document.getElementById('categoriesGrille');
            const toutes = document.getElementById('categorieToutes');
            const carte = c => {
                const active = c.slug === activeCategorie;
                return `
                    <button type="button" class="cat-carte ${active ? 'active' : ''} ${c.nombre || active ? '' : 'est-ailleurs'}" data-categorie="${esc(c.slug)}" aria-pressed="${active}">
                        ${iconeCategorieHtml(c)}
                        <span class="cat-texte"><span class="cat-nom">${esc(c.nom)}</span><span class="cat-compte">${c.nombre ? pluriel(c.nombre) : (activeLieu ? 'Ailleurs' : 'Destinations à voir')}</span></span>
                    </button>`;
            };
            /* « Toutes les vidéos » reste au-dessus de la liste : on revient en
               arrière sans avoir à remonter le défilement. */
            const defilement = grille.scrollTop;
            toutes.innerHTML = carte(cartes[0]);
            grille.innerHTML = cartes.slice(1).map(carte).join('');
            [toutes, grille].forEach(z => z.querySelectorAll('[data-categorie]').forEach(b => b.addEventListener('click', () => explorer({ categorie: b.dataset.categorie }))));
            filtrerCategories();
            grille.scrollTop = defilement;

            /* Catégorie venue de l'adresse : la montrer, sans bouger la page. */
            const choisie = grille.querySelector('.cat-carte.active:not([hidden])');
            if (choisie && (choisie.offsetTop < grille.scrollTop || choisie.offsetTop + choisie.offsetHeight > grille.scrollTop + grille.clientHeight)) {
                grille.scrollTop = choisie.offsetTop - 2;
            }
        }

        /* Le champ au-dessus des catégories ne filtre que leur liste, pas les
           vidéos. */
        function filtrerCategories() {
            const grille = document.getElementById('categoriesGrille');
            const mots = normaliser(document.getElementById('categorieRecherche').value).split(' ').filter(Boolean);
            let visibles = 0;
            grille.querySelectorAll('.cat-carte').forEach(c => {
                const nom = normaliser(c.querySelector('.cat-nom').textContent);
                c.hidden = !mots.every(m => nom.includes(m));
                visibles += c.hidden ? 0 : 1;
            });
            document.getElementById('categoriesVide').hidden = visibles > 0;
            ajusterCategories();
        }

        /* La liste s'arrête sous la dixième catégorie : les noms tiennent sur
           une ou deux lignes, sa hauteur se mesure donc au lieu de s'écrire. */
        const CATEGORIES_VISIBLES = 10;
        function ajusterCategories() {
            const grille = document.getElementById('categoriesGrille');
            const visibles = grille.querySelectorAll('.cat-carte:not([hidden])');
            const derniere = visibles[CATEGORIES_VISIBLES - 1];
            const avant = visibles[CATEGORIES_VISIBLES - 2];
            grille.style.maxHeight = visibles.length > CATEGORIES_VISIBLES
                ? Math.ceil(Math.max(derniere.offsetTop + derniere.offsetHeight, avant.offsetTop + avant.offsetHeight) + 2) + 'px'
                : '';
        }

        /* Les activités de la catégorie choisie, du catalogue du site. */
        function renderActivites() {
            const boite = document.getElementById('activitesBoite');
            const base = activeCategorie ? videosFiltrees({ activite: false }) : [];
            const comptes = new Map();
            base.forEach(v => fiches.get(v).activites.forEach(a => comptes.set(a, (comptes.get(a) || 0) + 1)));
            exploration.destinations.filter(d => activeCategorie && d.categories.includes(activeCategorie))
                .forEach(d => d.activites.forEach(a => comptes.has(a) || comptes.set(a, 0)));
            const liste = exploration.activites.filter(a => comptes.has(a.slug) && a.categories.includes(activeCategorie))
                .sort((a, b) => comptes.get(b.slug) - comptes.get(a.slug));
            const montrees = toutesActivites ? liste : liste.filter((a, i) => i < 24 || a.slug === activeActivite);

            boite.hidden = !liste.length;
            boite.innerHTML = liste.length ? `
                <p class="lieu-invite">Quelle activité dans <strong>${esc(categorieDe(activeCategorie).nom)}</strong> ?</p>
                <div class="lieu-puces">${[{ slug: '', nom: 'Toutes' }].concat(montrees).map(a => `
                    <button type="button" class="lieu-puce ${a.slug === activeActivite ? 'active' : ''}" data-activite="${esc(a.slug)}" aria-pressed="${a.slug === activeActivite}">${esc(a.nom)}<b>${a.slug ? comptes.get(a.slug) : base.length}</b></button>`).join('')}
                    ${liste.length > montrees.length ? `<button type="button" class="lieu-puce est-plus" id="activitesPlus">Voir les ${liste.length - montrees.length} autres</button>` : ''}
                </div>` : '';
            boite.querySelector('#activitesPlus')?.addEventListener('click', () => { toutesActivites = true; renderActivites(); });
            boite.querySelectorAll('[data-activite]').forEach(b => b.addEventListener('click', () => explorer({ activite: b.dataset.activite })));
        }

        function renderLieux() {
            const fil = document.getElementById('lieuFil');
            const choix = document.getElementById('lieuChoix');
            const chaine = remonter(activeLieu).reverse();
            fil.innerHTML = [''].concat(chaine).map(cle => {
                const n = cle ? noeudDe(cle) : { nom: 'Le monde entier', libelle: 'Partout' };
                return `<li><button type="button" class="lieu-pas" data-lieu="${esc(cle)}" ${cle === activeLieu ? 'aria-current="location"' : ''}><small>${esc(n.libelle)}</small><span>${esc(n.nom)}</span></button></li>`;
            }).join('');

            const comptes = new Map();
            videosFiltrees().forEach(v => lieuxSuivants(v).forEach(cle => comptes.set(cle, (comptes.get(cle) || 0) + 1)));
            const suivants = Array.from(comptes.keys()).sort((a, b) => comptes.get(b) - comptes.get(a) || noeudDe(a).nom.localeCompare(noeudDe(b).nom, 'fr'));
            const montres = tousLesLieux ? suivants : suivants.slice(0, 24);
            const niveaux = new Set(suivants.map(cle => noeudDe(cle).niveau));

            choix.hidden = !suivants.length;
            choix.innerHTML = `
                <p class="lieu-invite">${activeLieu ? `Précisez votre destination dans <strong>${esc(noeudDe(activeLieu).nom)}</strong> :` : 'Commencez par un continent :'}</p>
                <div class="lieu-puces">${montres.map(cle => `
                    <button type="button" class="lieu-puce" data-lieu="${esc(cle)}">${esc(noeudDe(cle).nom)}${niveaux.size > 1 ? ` <small>${esc(noeudDe(cle).libelle)}</small>` : ''}<b>${comptes.get(cle)}</b></button>`).join('')}
                    ${suivants.length > montres.length ? `<button type="button" class="lieu-puce est-plus" id="lieuxPlus">Voir les ${suivants.length - montres.length} autres</button>` : ''}
                </div>`;
            choix.querySelector('#lieuxPlus')?.addEventListener('click', () => { tousLesLieux = true; renderLieux(); });
            [fil, choix].forEach(z => z.querySelectorAll('[data-lieu]').forEach(b => b.addEventListener('click', () => explorer({ lieu: b.dataset.lieu }))));
        }

        /* Destinations reliées à la catégorie dans l'administration : elles
           mènent à leur page, même quand elles n'ont pas encore de vidéo. */
        function renderLiees() {
            const zone = document.getElementById('destinationsLiees');
            const liste = activeCategorie && !searchQuery.trim() && activeKind !== 'etablissement' && activeFilter === 'all'
                ? exploration.destinations.filter(d => d.categories.includes(activeCategorie) && (!activeActivite || d.activites.includes(activeActivite)) && (!activeLieu || remonter(d.noeud).includes(activeLieu)))
                : [];
            zone.hidden = !liste.length;
            zone.innerHTML = liste.length ? `<h3>Destinations à visiter pour « ${esc((activiteDe(activeActivite) || categorieDe(activeCategorie)).nom)} »</h3><div class="liees-grille">${liste.slice(0, 24).map(d => {
                const n = noeudDe(d.noeud);
                const parent = noeudDe(n.parent);
                return `<a class="liee" href="${esc(n.url)}"><i class="fa-solid fa-location-dot"></i><span><strong>${esc(n.nom)}</strong><small>${esc([n.libelle, parent && parent.nom].filter(Boolean).join(' · '))}</small></span></a>`;
            }).join('')}</div>` : '';
        }

        /* L'adresse suit les choix : une sélection se partage, et le bouton
           Précédent du navigateur revient au choix d'avant. */
        function adresseExploration() {
            const url = new URL(window.location.href);
            activeCategorie ? url.searchParams.set('categorie', activeCategorie) : url.searchParams.delete('categorie');
            activeActivite ? url.searchParams.set('activite', activeActivite) : url.searchParams.delete('activite');
            activeLieu ? url.searchParams.set('lieu', activeLieu.replace(':', '-')) : url.searchParams.delete('lieu');
            return url;
        }

        function lireAdresse() {
            const p = new URLSearchParams(window.location.search);
            const lieu = (p.get('lieu') || '').replace('-', ':');
            activeCategorie = categorieDe(p.get('categorie')) ? p.get('categorie') : '';
            const activite = activiteDe(p.get('activite'));
            activeActivite = activite && activite.categories.includes(activeCategorie) ? activite.slug : '';
            activeLieu = noeudDe(lieu) ? lieu : '';
        }

        function explorer({ categorie = activeCategorie, activite = categorie === activeCategorie ? activeActivite : '', lieu = activeLieu }) {
            if (categorie !== activeCategorie) { toutesActivites = false; }
            activeActivite = activite;
            activeCategorie = categorie;
            activeLieu = lieu;
            tousLesLieux = false;
            /* La nouvelle catégorie peut n'avoir aucune vidéo à cet endroit :
               on remonte alors jusqu'à un lieu qui en a. */
            if (activeFilter !== 'all' && !videosFiltrees().length) { activeFilter = 'all'; }
            while (activeLieu && !videosFiltrees().length) { activeLieu = noeudDe(activeLieu).parent || ''; }
            window.history.pushState({}, '', adresseExploration());
            toutRendre();
        }

        function toutRendre() {
            videos = filteredVideos();
            featuredIndex = 0;
            allChannels = chainesDesVideos();
            kindCounts = compterNatures(videosFiltrees({ nature: false, chaine: false }));
            renderHeroVideo();
            renderCategories();
            renderActivites();
            renderLieux();
            renderLiees();
            renderKinds();
            renderChannels();
            renderGrid();
        }

        /* Le HTML d'une carte. `index` est le rang de la video dans la
           liste affichee : il sert au clic pour la retrouver, et doit
           donc rester continu d'un groupe a l'autre. */
        function lieuCourt(video) {
            const n = noeudDe((video.lieux || [])[0]);
            return n && n.nom !== video.channel ? n.nom : video.source_label;
        }

        function carteVideoHtml(video, index) {
                const color = channelColor(video.channel);
                const thumb = cardVideoPreviewHtml(video);
                return `
                    <article class="video-card" tabindex="0" role="button" data-video-index="${index}" aria-label="Lire ${esc(video.title)}">
                        <div class="video-thumb-wrap">
                            ${thumb}
                            <div class="play-overlay"><div class="play-circle"><i class="fa-solid fa-play"></i></div></div>
                            <span class="video-source-badge ${sourceClass(video.source)}">${esc(video.source_label || 'Video')}</span>
                            <span class="video-origin-badge">${esc(video.origin_label || '')}</span>
                            <a class="video-page-link" href="${esc(videoPageUrl(video))}" title="Page de la video" aria-label="Ouvrir la page de ${esc(video.title)}"><i class="fa-solid fa-up-right-and-down-left-from-center"></i></a>
                            <div class="thumb-bar"></div>
                        </div>
                        <div class="video-info">
                            <h3>${esc(video.title)}</h3>
                            <div class="video-meta">
                                <div class="ch-avatar" style="background:${color}22;color:${color}">${esc(initials(video.channel))}</div>
                                <span class="ch-name">${esc(video.channel)}</span>
                                <span class="sep">-</span>
                                <span class="views">${esc(lieuCourt(video))}</span>
                            </div>
                        </div>
                    </article>`;
                    }

        /* Une carte dit de quelle catégorie et de quel lieu il s'agit. */
        function etiquetteGroupe(cle) {
            if (!activeCategorie) {
                const c = categorieDe(cle) || { nom: 'Autres vidéos', icone: 'fa-solid fa-film', couleur: '#8A8880' };
                return { titre: c.nom, puce: '', categorie: cle };
            }
            const n = noeudDe(cle);
            if (n) { return { titre: n.nom, puce: n.libelle, lieu: cle }; }
            return { titre: activeLieu ? noeudDe(activeLieu).nom : 'Sans destination précise', puce: activeLieu ? noeudDe(activeLieu).libelle : '' };
        }

        /* Groupe en conservant l'ordre d'arrivée : filteredVideos() a déjà
           rangé les vidéos par groupe. Chaque carte garde son rang. */
        function grouper(list) {
            const groupes = [];
            const vus = new Map();
            list.forEach((video, rang) => {
                const cle = groupeDe(video);
                if (!vus.has(cle)) {
                    vus.set(cle, groupes.length);
                    groupes.push({ cle: cle, cartes: [] });
                }
                groupes[vus.get(cle)].cartes.push({ video: video, rang: rang });
            });
            return groupes;
        }

        /**
         * Pose la grille.
         *
         * @param garderLaTranche  true depuis « Voir plus » seulement.
         *   Tout autre appel (filtre, recherche) repart de la premiere
         *   tranche : sinon on garderait l'etendue d'une liste qui n'est
         *   plus la meme.
         */
        function renderGrid(garderLaTranche = false) {
            const grid = document.getElementById('videoGrid');
            const empty = document.getElementById('emptyState');
            const title = document.getElementById('gridTitle');
            const meta = document.getElementById('gridMeta');
            const list = filteredVideos();
            if (!garderLaTranche) {
                nbAffichees = PAS_AFFICHAGE;
            }
            title.textContent = [
                activeCategorie ? categorieDe(activeCategorie).nom : 'Toutes les vidéos',
                activeActivite ? activiteDe(activeActivite).nom : '',
                activeLieu ? noeudDe(activeLieu).nom : '',
                activeFilter === 'all' ? '' : activeFilter,
                searchQuery.trim() ? `« ${searchQuery.trim()} »` : '',
            ].filter(Boolean).join(' · ');
            document.getElementById('filtreRaz').hidden = !(activeCategorie || activeLieu || activeFilter !== 'all' || activeKind !== 'all' || searchQuery.trim());
            const totaux = new Map();
            list.forEach(v => { const g = groupeDe(v); totaux.set(g, (totaux.get(g) || 0) + 1); });

            if (!list.length) {
                meta.textContent = '0 vidéo';
                grid.style.display = 'none';
                empty.style.display = 'block';
                return;
            }

            const tranche = list.slice(0, nbAffichees);
            const reste = list.length - tranche.length;
            meta.textContent = reste > 0
                ? `${tranche.length} sur ${list.length} vidéos`
                : pluriel(list.length);

            /* Le conteneur empile des groupes ; ce sont eux qui portent
               une grille. */
            grid.style.display = 'block';
            empty.style.display = 'none';
            grid.innerHTML = grouper(tranche).map(groupe => {
                const e = etiquetteGroupe(groupe.cle);
                const cible = e.categorie !== undefined ? `data-voir-categorie="${esc(e.categorie)}"` : (e.lieu ? `data-voir-lieu="${esc(e.lieu)}"` : '');
                return `
                    <section class="video-group">
                        <div class="video-group-head">
                            <h3>${esc(e.titre)}</h3>
                            ${e.puce ? `<span class="video-group-chip"><i class="fa-solid fa-location-dot"></i>${esc(e.puce)}</span>` : ''}
                            ${cible ? `<button type="button" class="group-tout" ${cible}>Voir seulement</button>` : ''}
                            <span class="video-group-count">${pluriel(totaux.get(groupe.cle))}</span>
                        </div>
                        <div class="video-grid">${groupe.cartes.map(c => carteVideoHtml(c.video, c.rang)).join('')}</div>
                    </section>`;
            }).join('') + (reste > 0 ? `
                    <div class="voir-plus-ligne">
                        <button type="button" class="vh-btn-primary" id="voirPlus">
                            <i class="fa-solid fa-circle-chevron-down"></i>
                            Voir plus
                            <span class="voir-plus-reste">${reste} restante${reste > 1 ? 's' : ''}</span>
                        </button>
                    </div>` : '');

            grid.querySelectorAll('[data-voir-categorie],[data-voir-lieu]').forEach(b => b.addEventListener('click', () => {
                explorer(b.dataset.voirCategorie !== undefined ? { categorie: b.dataset.voirCategorie } : { lieu: b.dataset.voirLieu });
                document.getElementById('explorer').scrollIntoView({ behavior: 'smooth' });
            }));

            const bouton = grid.querySelector('#voirPlus');
            if (bouton) {
                bouton.addEventListener('click', () => {
                    /* La grille est refaite en entier : sans cela, un
                       groupe coupe par la tranche precedente se
                       retrouverait en double. On rend la page ou elle
                       etait, sinon le clic renverrait tout en haut. */
                    const position = window.scrollY;
                    nbAffichees += PAS_AFFICHAGE;
                    renderGrid(true);
                    window.scrollTo({ top: position });
                });
            }

            /* Le lien ouvre la page ; sans cela le clic remonterait a la
               carte, qui ouvrirait la fenetre par-dessus la navigation. */
            grid.querySelectorAll('.video-page-link').forEach(lien => {
                lien.addEventListener('click', event => event.stopPropagation());
            });

            grid.querySelectorAll('.video-card').forEach(card => {
                card.addEventListener('click', () => openPlayer(list[Number(card.dataset.videoIndex)]));
                card.addEventListener('keydown', event => {
                    if (event.key === 'Enter' || event.key === ' ') {
                        event.preventDefault();
                        card.click();
                    }
                });
            });
        }

        /**
         * Adresse de lecture de la fenetre.
         *
         * Elle vient du serveur, qui la construit pour chaque
         * hebergeur. Ajouter « autoplay=1 » ici ne suffisait pas :
         * sans « mute=1 » le navigateur refuse de demarrer et la
         * fenetre restait NOIRE, alors que la vignette de la carte,
         * qui n'ajoute rien, jouait tres bien.
         */
        function modalSrc(video) {
            if (video && video.autoplay_url) return video.autoplay_url;

            /* Repli : une video servie par un cache anterieur a cette
               correction n'a pas encore le champ. */
            const url = (video && video.play_url) || '';
            if (!url) return '';
            return url + (url.includes('?') ? '&' : '?') + 'autoplay=1&mute=1&playsinline=1';
        }

        function openPlayer(video) {
            if (!video) return;
            document.getElementById('modalVideoTitle').textContent = video.title || 'Lecture';
            document.getElementById('modalVideoName').textContent = video.title || '';
            document.getElementById('modalVideoCh').textContent = [video.channel, video.source_label, video.origin_label].filter(Boolean).join(' - ');
            document.getElementById('modalFrame').innerHTML = video.is_iframe
                ? `<iframe src="${esc(modalSrc(video))}" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen title="${esc(video.title)}"></iframe>`
                : `<video src="${esc(video.play_url)}" controls autoplay playsinline></video>`;
            const lienPage = document.getElementById('modalVideoPage');
            if (lienPage) { lienPage.href = videoPageUrl(video); }

            /* Toutes les vidéos n'ont pas de site : sliders globaux,
               destination sans adresse publique. Le bouton disparaît
               alors, plutôt que de mener nulle part. */
            const lienSite = document.getElementById('modalVideoSite');
            if (lienSite) {
                const adresse = videoSiteUrl(video);
                lienSite.style.display = adresse ? '' : 'none';
                lienSite.href = adresse || '#';
                const etiquette = document.getElementById('modalVideoSiteLabel');
                if (etiquette) {
                    etiquette.textContent = video.owner_kind === 'destination'
                        ? 'Visiter la destination'
                        : 'Visiter le site';
                }
            }
            document.getElementById('playerModal').classList.add('open');
            document.body.style.overflow = 'hidden';
        }

        function closeModal() {
            document.getElementById('playerModal').classList.remove('open');
            document.getElementById('modalFrame').innerHTML = '';
            document.body.style.overflow = '';
        }

        function suggestionVideoThumbHtml(video) {
            if (video?.thumbnail) {
                return `<img src="${esc(video.thumbnail)}" alt="${esc(video.title)}">`;
            }

            if (video && !video.is_iframe && video.play_url) {
                return `<video src="${esc(video.play_url)}" muted playsinline></video>`;
            }

            return `<i class="fa-solid fa-play"></i>`;
        }

        function sameVideo(a, b) {
            if (!a || !b) return false;
            const aKey = String(a.display_id || a.id || a.play_url || '');
            const bKey = String(b.display_id || b.id || b.play_url || '');
            return (aKey && aKey === bKey) || (a.play_url && a.play_url === b.play_url);
        }

        function selectSuggestedVideo(video) {
            if (!video) return;
            const input = document.getElementById('videoSearchInput');
            const box = document.getElementById('videoSuggestions');
            if (input) input.value = video.title || '';
            if (box) box.classList.remove('is-open');

            const index = videos.findIndex(item => sameVideo(item, video));
            if (index < 0) {
                openPlayer(video);
                return;
            }

            setFeaturedVideo(index);
            openPlayer(videos[index]);
        }

        function fermerSuggestions() {
            const box = document.getElementById('videoSuggestions');
            if (!box) { return; }
            box.classList.remove('is-open');
            box.innerHTML = '';
        }

        function setSuggestions(items, videoItems = []) {
            const box = document.getElementById('videoSuggestions');
            if ((!items || !items.length) && (!videoItems || !videoItems.length)) {
                box.classList.remove('is-open');
                box.innerHTML = '';
                return;
            }

            const videoHtml = (videoItems || []).length ? `
                <div class="suggestion-label">Videos</div>
                ${(videoItems || []).map((video, index) => `
                    <button type="button" class="video-suggestion" data-video-suggestion-index="${index}">
                        <span class="video-suggestion-thumb">${suggestionVideoThumbHtml(video)}</span>
                        <span>
                            <span class="video-suggestion-title">${esc(video.title || 'Video')}</span>
                            <span class="video-suggestion-meta">${esc([video.channel, video.source_label, video.origin_label].filter(Boolean).join(' - '))}</span>
                        </span>
                        <span class="video-suggestion-play"><i class="fa-solid fa-play"></i></span>
                    </button>
                `).join('')}
            ` : '';

            const textHtml = (items || []).length ? `
                <div class="suggestion-label">Recherches</div>
                ${(items || []).map(item => `<button type="button" class="suggestion">${esc(item)}</button>`).join('')}
            ` : '';

            box.innerHTML = videoHtml + textHtml;
            box.classList.add('is-open');
            box.querySelectorAll('[data-video-suggestion-index]').forEach(button => {
                button.addEventListener('click', () => {
                    selectSuggestedVideo(videoItems[Number(button.dataset.videoSuggestionIndex || 0)]);
                });
            });
            box.querySelectorAll('.suggestion').forEach(button => {
                button.addEventListener('click', () => {
                    const input = document.getElementById('videoSearchInput');
                    input.value = button.textContent;
                    box.classList.remove('is-open');
                    runSearch(button.textContent);
                });
            });
        }

        /**
         * `avecSuggestions` : le panneau de suggestions n'a de sens que
         * pendant la saisie. Les filtres (nature, chaine) relancent la
         * meme recherche, et la reponse porte toujours des suggestions —
         * sans ce drapeau, cliquer « Destinations » faisait surgir la
         * liste par-dessus la page.
         */
        async function runSearch(value, avecSuggestions = false) {
            searchQuery = value || '';
            toutRendre();

            if (!avecSuggestions) {
                fermerSuggestions();
                return;
            }

            const url = new URL(searchUrl, window.location.origin);
            if (searchQuery) url.searchParams.set('q', searchQuery);
            url.searchParams.set('limit', '90');
            try {
                const response = await fetch(url.toString(), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                if (!response.ok) throw new Error('search failed');
                const payload = await response.json();
                /* Une réponse tardive ne doit pas recouvrir une saisie plus récente. */
                if (url.searchParams.get('q') === (searchQuery || null)) {
                    reponseServeur = { q: searchQuery.trim(), cles: new Set(searchQuery.trim() ? (payload.videos || []).map(v => v.slug || v.id) : []) };
                    toutRendre();
                    setSuggestions(payload.suggestions || [], payload.video_suggestions || []);
                }
            } catch (error) {
                fermerSuggestions();
            }
        }

        document.getElementById('videoSearchInput').addEventListener('input', event => {
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(() => runSearch(event.target.value, true), 240);
        });
        document.getElementById('videoSearchButton').addEventListener('click', () => runSearch(document.getElementById('videoSearchInput').value, true));
        /* Cliquer ailleurs referme les suggestions. */
        document.addEventListener('click', event => {
            const panneau = document.getElementById('videoSuggestions');
            const champ = document.getElementById('videoSearchInput');
            if (!panneau || !panneau.classList.contains('is-open')) { return; }
            if (panneau.contains(event.target) || event.target === champ) { return; }
            fermerSuggestions();
        });
        document.addEventListener('keydown', event => { if (event.key === 'Escape') { fermerSuggestions(); } });

        document.getElementById('modalClose').addEventListener('click', closeModal);
        document.getElementById('playerModal').addEventListener('click', event => { if (event.target.id === 'playerModal') closeModal(); });
        document.addEventListener('keydown', event => { if (event.key === 'Escape') closeModal(); });
        document.querySelector('[data-scroll-videos]')?.addEventListener('click', () => document.getElementById('videosAnchor').scrollIntoView({ behavior: 'smooth' }));
        document.querySelector('[data-focus-search]')?.addEventListener('click', () => document.getElementById('videoSearchInput').focus());
        document.querySelector('[data-featured-video]')?.addEventListener('click', () => openPlayer(videos[featuredIndex] || videos[0]));
        document.getElementById('heroPrevVideo')?.addEventListener('click', () => setFeaturedVideo(featuredIndex - 1));
        document.getElementById('heroNextVideo')?.addEventListener('click', () => setFeaturedVideo(featuredIndex + 1));

        document.getElementById('filtreRaz').addEventListener('click', () => {
            document.getElementById('videoSearchInput').value = '';
            searchQuery = '';
            activeFilter = 'all';
            activeKind = 'all';
            explorer({ categorie: '', lieu: '' });
        });
        window.addEventListener('popstate', () => { lireAdresse(); toutRendre(); });
        document.getElementById('categorieRecherche').addEventListener('input', () => {
            filtrerCategories();
            document.getElementById('categoriesGrille').scrollTop = 0;
        });
        window.addEventListener('resize', ajusterCategories);
        document.fonts?.ready.then(ajusterCategories);

        lireAdresse();
        toutRendre();
    </script>
    <script>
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
        window.addEventListener('load', caler);
        window.addEventListener('resize', caler, { passive: true });
        if (window.ResizeObserver) { new ResizeObserver(caler).observe(entete); }
    })();
    </script>

    @include('cms::web.fallback.partials.landing-cart-drawer')
    @include('cms::web.fallback.partials.landing-back-to-top')
</body>
</html>
