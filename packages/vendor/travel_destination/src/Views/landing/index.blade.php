{{-- ==========================================================================
     PAGE DE DESTINATION — template « Carnet d'Atlas »

     Gabarit par défaut de toutes les destinations (continent, pays, province,
     région, secteur, ville, arrondissement, quartier). Le design vient de la
     maquette fournie (Templates/index.html + destination.css) ; la feuille et
     le script sont générés dans public/vendor/travel-destination/ par
     admin/scripts/build_destination_template.py — c'est la MÊME feuille que
     celle du template VvvebJS côté admin, d'où un rendu identique entre
     l'éditeur et le site.

     ⚠ Exigence client : la CARTE est toujours la première section de contenu,
     juste sous la bannière.

     L'ancienne page reste disponible via ?template=classic
     (landing/classic.blade.php).
     ========================================================================== --}}
@php
    use Illuminate\Support\Str;

    // Type des entités enfants selon la chaîne :
    // Continent → Pays → Provinces → Régions → Secteurs → Villes → Arrondissements → Quartiers
    $childType = match ($normalizedType) {
        'continent' => 'country',
        'country' => 'province',
        'province' => 'region',
        'region' => 'city',
        'secteur' => 'city',
        'city' => 'arrondissement',
        'arrondissement' => 'quartier',
        default => 'city',
    };

    $typeLabels = [
        'continent' => 'Continent', 'country' => 'Pays', 'province' => 'Province',
        'region' => 'Région', 'secteur' => 'Secteur', 'city' => 'Ville',
        'arrondissement' => 'Arrondissement', 'quartier' => 'Quartier',
    ];
    $childLabel = $typeLabels[$childType] ?? 'Destination';

    $heroTitle = $heroSlide?->title ?: $entity->name;
    $heroEyebrow = $heroSlide?->meta_title ?: ($typeLabels[$normalizedType] ?? 'Destination');
    $heroDesc = $heroSlide?->content
        ?: ($aboutContents->first()?->content
            ? Str::limit(strip_tags($aboutContents->first()->content), 220)
            : 'Découvrez ' . $entity->name . ' : lieux à voir, activités, adresses et bons plans.');
    $heroBg = $heroImage
        ?? $entity->image
        ?? 'https://images.unsplash.com/photo-1488646953014-85cb44e25828?q=80&w=1920&auto=format&fit=crop';

    $lat = is_numeric($entity->latitude ?? null) ? (float) $entity->latitude : null;
    $lng = is_numeric($entity->longitude ?? null) ? (float) $entity->longitude : null;

    // Images de galerie : un contenu « gallery » porte soit un tableau
    // extra_data.gallery, soit une image unique.
    $galleryImages = collect();
    foreach ($galleryItems as $item) {
        $title = is_string($item->title) ? $item->title : 'Galerie';
        if (! empty($item->extra_data['gallery']) && is_array($item->extra_data['gallery'])) {
            foreach ($item->extra_data['gallery'] as $imgUrl) {
                if (is_string($imgUrl)) {
                    $galleryImages->push(['url' => $imgUrl, 'title' => $title]);
                }
            }
        } elseif (is_string($item->image_url)) {
            $galleryImages->push(['url' => $item->image_url, 'title' => $title]);
        }
    }

    // Contenus composés dans l'éditeur visuel. Leur première section est
    // l'emplacement de la carte : la vraie carte étant rendue en tête de page,
    // on retire cet emplacement pour ne pas l'afficher deux fois.
    $stripMapPlaceholder = fn ($html) => preg_replace(
        '/<section\b[^>]*data-gx-destination-map\b[^>]*>.*?<\/section>/is',
        '',
        (string) $html
    );

    /* ----------------------------------------------------------------------
       CARTE POSÉE PAR LE GABARIT (`data-gx-map data-gx-map-moteur="activite"`)

       Un gabarit peut demander la carte CHEZ LUI plutôt qu'en tête de page.
       Elle est alors rendue à l'emplacement prévu, avec le même moteur et le
       même balisage que la carte d'une page d'activité, et la page cesse
       d'ajouter la sienne.

       ⚠ Le balisage inclut lui-même `map-scripts` et `map-filter` : les
       inclusions de bas de page sont coupées par le même drapeau, sinon le
       moteur démarrerait DEUX FOIS sur le même `#travel-map`.

       ⚠ Les gabarits qui gardent `data-gx-destination-map` ne sont pas
       touchés : rien ne change pour les pages déjà enregistrées.
       ---------------------------------------------------------------------- */
    $carteDansGabarit = false;

    $contexteCarte = [
        'entity' => $entity,
        'normalizedType' => $normalizedType,
        'slug' => $slug,
        'childEntities' => $childEntities ?? collect(),
        'mapCategories' => $mapCategories ?? collect(),
        'mapPoints' => $mapPoints ?? collect(),
        'mapFilterChain' => $mapFilterChain ?? [],
        'typeLabels' => \Vendor\TravelDestination\Support\CarteDansGabarit::LIBELLES_NIVEAUX,
    ];

    /* Méga-menu des activités (repère `data-gx-destmenu-corps`) : la barre des
       destinations et, sous chacune, ses catégories et leurs activités. Sans
       activité rattachée, la démonstration du gabarit reste affichée. */
    $poserMegaMenu = fn ($html) => \Vendor\TravelDestination\Support\MegaMenuActivites::injecter(
        $html,
        $activitesParDestination ?? null
    );

    $poserCarte = function ($html) use (&$carteDansGabarit, $contexteCarte) {
        // Une seule carte par page : au-delà de la première, l'emplacement
        // est simplement retiré (deux moteurs sur un même identifiant).
        if ($carteDansGabarit) {
            return \Vendor\TravelDestination\Support\CarteDansGabarit::present($html)
                ? preg_replace('/<section\b(?=[^>]*\bdata-gx-map(?![\w-]))[^>]*>.*?<\/section>/is', '', (string) $html)
                : $html;
        }

        if (! \Vendor\TravelDestination\Support\CarteDansGabarit::present($html)) {
            return $html;
        }

        $carteDansGabarit = true;

        return \Vendor\TravelDestination\Support\CarteDansGabarit::injecter($html, $contexteCarte);
    };

    $builderBlocks = collect();

    // D'abord LA page de destination : chaque destination en possède une, issue
    // du template « Carnet d'Atlas ». $defaultPage vaut null si l'administrateur
    // l'a masquée ; sinon il porte soit la version personnalisée enregistrée,
    // soit le gabarit rendu à la volée (aucune ligne en base).
    if (! empty($defaultPage)) {
        $builderBlocks->push([
            'slug' => $defaultPage['slug'],
            'css'  => $defaultPage['css'],
            // Mur vidéo proposé aux pages enregistrées avant son arrivée.
            'html' => $poserMegaMenu($poserCarte($stripMapPlaceholder(
                \Vendor\TravelDestination\Support\DestinationDefaultPage::avecMurVideo($defaultPage['html'])
            ))),
        ]);
    }

    // Puis les pages visuelles ajoutées à côté.
    foreach ($builderPages ?? [] as $page) {
        $builderBlocks->push([
            'slug' => $page->slug,
            'css'  => \Vendor\TravelDestination\Support\DestinationDefaultPage::stripEditorCss($page->css_content),
            'html' => $poserMegaMenu($poserCarte($stripMapPlaceholder($page->html_content))),
        ]);
    }

    // Bannière composée dans l'éditeur visuel (section « héros en diaporama »,
    // repère data-gx-destination-hero) : quand une page en porte une, elle
    // REMPLACE la bannière statique ci-dessous et se rend à sa place, avant la
    // carte. On la retire donc du bloc de la page, dont le CSS (scopé sur
    // .gx-dest-tpl) est alors émis une seule fois, avec la bannière.
    $vvvebHero = null;
    $builderBlocks = $builderBlocks->map(function (array $block) use (&$vvvebHero) {
        if ($vvvebHero !== null
            || ! preg_match('/<section\b[^>]*data-gx-destination-hero\b[^>]*>.*?<\/section>/is', $block['html'], $m)) {
            return $block;
        }

        // Des vidéos seulement : les diapositives image d'une page pas encore
        // ré-enregistrée ne sont pas affichées.
        $vvvebHero = [
            'html' => \Vendor\TravelDestination\Support\DestinationDefaultPage::sansDiapositivesImage($m[0]),
            'css'  => $block['css'],
        ];
        $block['html'] = str_replace($m[0], '', $block['html']);
        $block['css_emis'] = true;

        return $block;
    });

    // Aucune page ne porte de héros — enregistrée avant son arrivée (cas du
    // Canada, niveau pays) : on affiche celui du gabarit plutôt que l'ancienne
    // bannière statique, pour que TOUTES les destinations, à tous les niveaux,
    // ouvrent sur le même héros vidéo. Ses styles sont dans
    // destination-atlas.css : pas de feuille à émettre.
    if ($vvvebHero === null) {
        $herosGabarit = \Vendor\TravelDestination\Support\DestinationDefaultPage::heroSection($entity);
        if ($herosGabarit !== null) {
            $vvvebHero = ['html' => $herosGabarit, 'css' => ''];
        }
    }

    // Le fil d'Ariane de la bannière composée est un emplacement : on y pose le
    // vrai, ou on le retire à la racine du guide.
    if ($vvvebHero !== null) {
        // Fil d'Ariane agrandi, avec un menu déroulant par niveau (frères).
        $filAriane = view('travel-destination::landing.partials.destination-breadcrumb', [
            'breadcrumb'       => $breadcrumb,
            'filArianeNiveaux' => $filArianeNiveaux ?? [],
        ])->render();
        $vvvebHero['html'] = preg_replace(
            '/<div\b[^>]*data-gx-destination-breadcrumb\b[^>]*>.*?<\/div>/is',
            $filAriane,
            $vvvebHero['html'],
            1
        );
    }

    // Ancres des sections réellement rendues — listées dans le pied de page
    // (l'en-tête est désormais celui de la plateforme).
    $navSections = [['id' => 'map', 'label' => 'Carte']];
    if ($aboutContents->count() > 0) $navSections[] = ['id' => 'a-propos', 'label' => 'À propos'];
    if ($childEntities->count() > 0 || $destinations->count() > 0) $navSections[] = ['id' => 'destinations', 'label' => 'Destinations'];
    if ($destinationActivities->count() > 0) $navSections[] = ['id' => 'activites', 'label' => 'Activités'];
    if ($galleryImages->count() > 0) $navSections[] = ['id' => 'galerie', 'label' => 'Galerie'];
    if ($events->count() > 0) $navSections[] = ['id' => 'evenements', 'label' => 'Événements'];
    if ($blogs->count() > 0) $navSections[] = ['id' => 'blog', 'label' => 'Blog'];
    if ($faqs->count() > 0) $navSections[] = ['id' => 'faq', 'label' => 'FAQ'];
    $navSections[] = ['id' => 'contact', 'label' => 'Contact'];

    $childUrl = fn ($child) => \Vendor\TravelDestination\Support\UrlDestination::pour($childType, $child);

    // Bloc contact : utilisé par l'appel à l'action final ET par le pied de page.
    $contact = $contactInfo->first();

    $atlasCss = public_path('vendor/travel-destination/css/destination-atlas.css');
    $atlasJs  = public_path('vendor/travel-destination/js/destination-atlas.js');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>{{ $entity->name }} — Guide de destination | GoExploria</title>
  <meta name="description" content="{{ $heroSlide?->meta_description ?? Str::limit(strip_tags($heroDesc), 160) }}">

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
  <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
  <link rel="stylesheet" href="/css/gx-carte-popup.css">
  <link rel="stylesheet" href="/css/gx-carte-cadre.css">
  <link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.css">
  <link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.Default.css">
  <link rel="stylesheet" href="{{ asset('vendor/travel-destination/css/destination-atlas.css') }}?v={{ @filemtime($atlasCss) ?: '1' }}">
  @if(! empty($meteo))
    {{-- Widget météo (activé dans l'onglet Météo de l'espace destination). --}}
    <link rel="stylesheet" href="{{ asset('vendor/travel-destination/css/meteo-destination.css') }}?v={{ @filemtime(public_path('vendor/travel-destination/css/meteo-destination.css')) ?: '1' }}">
  @endif

  @if($lat !== null && $lng !== null)
    <script type="application/ld+json">
      {!! json_encode([
        '@context' => 'https://schema.org',
        '@type' => 'TouristDestination',
        'name' => $entity->name,
        'description' => Str::limit(strip_tags($heroDesc), 300),
        'geo' => ['@type' => 'GeoCoordinates', 'latitude' => $lat, 'longitude' => $lng],
      ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
    </script>
  @endif
</head>
<body>

{{-- ==========================================================================
     EN-TÊTE — celui de la page d'accueil (`/`), à l'identique
     ==========================================================================
     Demande du 2026-09-16 : l'en-tête propre au gabarit « Carnet d'Atlas »
     (liens vers les sections, méga-menu Activités, bouton de thème, menu
     mobile) est REMPLACÉ par celui de la plateforme. Le partiel apporte ses
     feuilles, ses scripts et sa palette isolée ; c'est le même que sur les
     pages d'activité.

     destination-atlas.js cherche encore `.site-header`, `.hamburger` et
     `.mobile-nav` : il sort sans rien faire quand ils sont absents. --}}
{{-- `gxHeaderActivitesMenu` : le Header affiche le lien « ACTIVITÉS », qui
     ouvre le méga-menu pleine largeur inclus juste après. --}}
{{-- `gxHeaderTransparentHero` : en-tête transparent tant que la page est en
     haut, pour que la vidéo / le diaporama du héros occupe tout l'écran. --}}
@include('welcome-home.partials.platform-header', ['gxHeaderActivitesMenu' => true, 'gxHeaderTransparentHero' => true])
@include('travel-destination::landing.partials.activities-mega-menu')

{{-- ── COHABITATION AVEC LA FEUILLE DU GABARIT ──────────────────────────────
     Les feuilles de l'en-tête arrivent APRÈS destination-atlas.css. Trois de
     leurs règles globales débordent sur la page, on les corrige ici, APRÈS
     elles :

     1. `body` (styles.css) impose Montserrat, un texte gris et un fond blanc :
        la page perdait sa typographie et son fond papier (et le thème
        sombre). On rend au corps ses valeurs, et on donne à l'en-tête SA
        police — sur `/`, il l'hérite du corps.
     2. Les titres des menus (h2/h3) prenaient la police d'affichage des
        titres du gabarit (`h1, h2, h3, h4`). Sélecteur de spécificité
        (0,0,2) : juste au-dessus de celui du gabarit (0,0,1), en dessous des
        classes des menus (0,1,0), qui gardent la main sur leurs propres
        réglages.
     3. L'en-tête est en z-index 10060 (l'ancien, 100) : les fenêtres de la
        page — fiche d'un point de la carte, visionneuse, vidéo — passeraient
        dessous, bouton de fermeture compris. Elles le repassent.

     L'en-tête est `position: fixed` : les ancres (#map, #activites…)
     s'arrêteraient sous lui. Sa hauteur varie avec la largeur et le
     défilement, on la mesure (même méthode que les pages d'activité). --}}
<style>
  body {
    font-family: var(--font-body);
    color: var(--fg);
    background: var(--bg);
  }
  /* height: 0 — Header.blade.php commence par un BOM (U+FEFF) : ce caractère
     invisible ouvre une ligne de texte dans le conteneur, qui poussait toute
     la page de 26 px (une ligne à l'interlignage du gabarit). Le conteneur ne
     porte que la palette ; ses enfants visibles sont tous `fixed`. On ne
     retire pas le BOM à la source : le composant sert à 17 pages. */
  .gx-platform-header {
    height: 0;
    font-family: 'Montserrat', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
    color: #333333;
  }
  :where(.gx-platform-header) :is(h1, h2, h3, h4):not(p) {
    font-family: inherit;
    font-weight: bold;
    line-height: normal;
    letter-spacing: normal;
  }
  .map-modal,
  .lightbox,
  .video-modal { z-index: 10200; }

  html { scroll-padding-top: var(--gx-entete-plateforme, 96px); }
</style>
<script>
  (function () {
    var mesurer = function () {
      var entete = document.querySelector('.gx-platform-header .header-v2');
      if (!entete) return;
      // En mobile, la barre interne sort du flux et `.header-v2` retombe à
      // 0 px : on prend le plus bas des deux (l'en-tête est fixé en haut).
      var barre = entete.querySelector('.header-nav');
      var bas = entete.getBoundingClientRect().bottom;
      if (barre) { bas = Math.max(bas, barre.getBoundingClientRect().bottom); }
      if (bas > 0) {
        document.documentElement.style.setProperty('--gx-entete-plateforme', Math.round(bas) + 'px');
      }
    };
    mesurer();
    document.addEventListener('DOMContentLoaded', mesurer);
    window.addEventListener('load', mesurer);
    window.addEventListener('resize', mesurer, { passive: true });
    window.addEventListener('scroll', mesurer, { passive: true });
  })();
</script>

<main>

{{-- ==========================================================================
     BANNIÈRE
     ========================================================================== --}}
@if($vvvebHero !== null)
{{-- Bannière composée dans l'éditeur visuel : diaporama, vidéo d'abord. --}}
@if(filled($vvvebHero['css']))
  <style>{!! $vvvebHero['css'] !!}</style>
@endif
{{-- Titre YouTube masqué : YouTube ne permet plus de le cacher par
     paramètre (showinfo est abandonné). L'iframe est rallongée de 80 px en
     haut et en bas ; la vidéo, qui s'y loge en largeur, garde sa taille et
     son cadrage, et la barre du titre tombe dans la bande haute, rognée par
     le `overflow: hidden` de la diapositive. Même calcul de « cover » que
     destination-atlas.css (règle recopiée du gabarit), + 160 px. Sélecteur
     plus spécifique que celui du gabarit, qui arrive aussi par la base. --}}
<style>
  .gx-dest-tpl.builder-hero .hero-slideshow .hero-slides .hero-slide [data-gx-video] iframe[src*="youtube"] {
    height: calc(max(calc(56.25cqw / var(--gx-utile-l)), calc(100cqh / var(--gx-utile-h))) + 160px) !important;
  }
</style>
<div class="gx-dest-tpl builder-hero" data-theme="light">
  {!! $vvvebHero['html'] !!}
</div>
@else
<section class="hero destination-hero" id="hero">
  <div class="hero-media">
    <img src="{{ $heroBg }}" alt="{{ $entity->name }}" loading="eager">
  </div>
  <svg class="hero-contour" viewBox="0 0 1440 90" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg">
    <path d="M0 60 C 200 20, 400 90, 620 40 S 1000 70, 1200 30 S 1440 55, 1440 55 V90 H0 Z" fill="none" stroke="currentColor" stroke-width="1"/>
    <path d="M0 75 C 220 35, 420 90, 660 55 S 1020 85, 1220 45 S 1440 70, 1440 70" fill="none" stroke="currentColor" stroke-width="1" opacity=".6"/>
  </svg>
  <div class="hero-inner">
    @include('travel-destination::landing.partials.destination-breadcrumb', [
        'breadcrumb'       => $breadcrumb,
        'filArianeNiveaux' => $filArianeNiveaux ?? [],
    ])
    <div class="hero-grid">
      <div>
        <h1 class="hero-title">{{ $heroTitle }}</h1>
        <p class="hero-sub">{!! strip_tags($heroDesc, '<em><strong><br>') !!}</p>
        @if($lat !== null && $lng !== null)
          <div class="hero-locate">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 22s7-7.4 7-13a7 7 0 1 0-14 0c0 5.6 7 13 7 13z"/><circle cx="12" cy="9" r="2.4"/></svg>
            {{ number_format(abs($lat), 4) }}° {{ $lat >= 0 ? 'N' : 'S' }},
            {{ number_format(abs($lng), 4) }}° {{ $lng >= 0 ? 'E' : 'O' }}
          </div>
        @endif
        <div class="hero-actions">
          <a href="#map" class="btn btn-primary">
            Voir la carte
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
          </a>
          @if($destinationActivities->count() > 0)
            <a href="#activites" class="btn btn-ghost-light">Voir les activités</a>
          @elseif($childEntities->count() > 0)
            <a href="#destinations" class="btn btn-ghost-light">Explorer {{ $entity->name }}</a>
          @endif
        </div>
      </div>
      @if(count($stats) > 0)
        <div class="hero-meta-panel">
          @foreach($stats as $stat)
            <div class="item"><span>{{ $stat['label'] }}</span><span>{{ $stat['value'] }}</span></div>
          @endforeach
        </div>
      @endif
    </div>
  </div>
  <div class="hero-scroll"><span>Défiler</span><span class="line"></span></div>
</section>
@endif

{{-- MÉTÉO — position « sous la bannière » (voir l'onglet Météo de l'admin). --}}
@if(! empty($meteo) && $meteo['position'] === 'banniere')
  @include('travel-destination::landing.partials.meteo-destination')
@endif

{{-- ==========================================================================
     CARTE — EN PREMIÈRE POSITION, SAUF SI LE GABARIT LA PLACE LUI-MÊME
     Un gabarit porteur de `data-gx-map data-gx-map-moteur="activite"` l'a déjà
     reçue à l'endroit qu'il a choisi ($poserCarte plus haut) : la rendre ici
     en plus donnerait deux cartes et deux moteurs sur le même identifiant.
     ========================================================================== --}}
@if(! $carteDansGabarit)
  @include('travel-destination::landing.partials.map-section')
@endif

{{-- Carrousel d'annonces (cards) sous la carte --}}
@include('components.ads-cards', ['adContext' => $normalizedType])

@if(! empty($meteo) && $meteo['position'] === 'apres_carte')
  @include('travel-destination::landing.partials.meteo-destination')
@endif

{{-- ==========================================================================
     PAGES COMPOSÉES DANS L'ÉDITEUR VISUEL (admin → destination → Éditeur)
     Elles arrivent avec leur CSS, déjà scopé sur .gx-dest-tpl.
     ========================================================================== --}}
@foreach($builderBlocks as $block)
  {{-- CSS déjà émis avec la bannière composée : ne pas le répéter. --}}
  @if(filled($block['css']) && empty($block['css_emis']))
    <style>{!! $block['css'] !!}</style>
  @endif
  <section class="builder-page-section" id="page-{{ $block['slug'] }}">
    {!! $block['html'] !!}
  </section>
@endforeach

{{-- ==========================================================================
     À PROPOS
     ========================================================================== --}}
@if($aboutContents->count() > 0)
  @php $about = $aboutContents->first(); @endphp
  <section class="intro destination-intro" id="a-propos">
    <div class="container">
      <div class="intro-media reveal">
        <img src="{{ $about->image_url ?? $heroBg }}" alt="{{ $about->title ?? $entity->name }}" loading="lazy">
        <div class="intro-media-tag">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 22s7-7.4 7-13a7 7 0 1 0-14 0c0 5.6 7 13 7 13z"/><circle cx="12" cy="9" r="2.4"/></svg>
          {{ $entity->name }}
        </div>
      </div>
      <div class="intro-content reveal">
        <span class="eyebrow">{{ $about->meta_title ?? 'L\'essentiel' }}</span>
        <h2>{{ $about->title ?? 'À propos de ' . $entity->name }}</h2>
        {!! $about->content !!}
        @if(count($stats) > 0)
          <div class="intro-stat">
            @foreach(array_slice($stats, 0, 2) as $stat)
              <div>
                <div class="num">{{ $stat['value'] }}</div>
                <div class="label">{{ $stat['label'] }}</div>
              </div>
            @endforeach
          </div>
        @endif
        @if($childEntities->count() > 0)
          <a href="#destinations" class="btn btn-outline">
            Explorer {{ $entity->name }}
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
          </a>
        @endif
      </div>
    </div>
  </section>
@endif

{{-- ==========================================================================
     INFORMATIONS CLÉS
     ========================================================================== --}}
@if(count($stats) > 0)
  <section class="info-strip destination-info">
    <div class="container">
      <div class="info-grid">
        @foreach($stats as $stat)
          <div class="info-card reveal">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><circle cx="12" cy="12" r="9"/><path d="M12 3a15 15 0 0 1 0 18M3 12h18"/></svg>
            <div class="val">{{ $stat['value'] }}</div>
            <div class="lbl">{{ $stat['label'] }}</div>
          </div>
        @endforeach
      </div>
    </div>
  </section>
@endif

{{-- ==========================================================================
     DESTINATIONS ENFANTS
     ========================================================================== --}}
@if($childEntities->count() > 0 || $destinations->count() > 0)
  <section class="highlights destination-must-see" id="destinations">
    <div class="container">
      <div class="section-head reveal">
        <span class="eyebrow">Explorer</span>
        <h2>{{ $destinations->first()->title ?? ($childEntities->count() > 0 ? $childLabel . 's de ' . $entity->name : 'Destinations à découvrir') }}</h2>
        @if($destinations->first()?->content)
          <p>{{ Str::limit(strip_tags($destinations->first()->content), 200) }}</p>
        @endif
      </div>
      <div class="card-grid cols-4 reveal-stagger child-grid">
        @foreach($childEntities as $child)
          <article class="poi-card reveal">
            <div class="poi-media">
              <img src="{{ $child->image ?: 'https://images.unsplash.com/photo-1488646953014-85cb44e25828?q=80&w=700&auto=format&fit=crop' }}" alt="{{ $child->name }}" loading="lazy">
              <span class="poi-badge">{{ $childLabel }}</span>
            </div>
            <div class="poi-body">
              <h3>{{ $child->name }}</h3>
              <div class="poi-loc">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 22s7-7.4 7-13a7 7 0 1 0-14 0c0 5.6 7 13 7 13z"/></svg>
                {{ $entity->name }}
              </div>
              <div class="poi-foot">
                <span class="poi-price">{{ $child->population ? number_format($child->population) . ' hab.' : '' }}</span>
                <a href="{{ $childUrl($child) }}">Explorer <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12h14M13 6l6 6-6 6"/></svg></a>
              </div>
            </div>
          </article>
        @endforeach
        @foreach($destinations as $dest)
          <article class="poi-card reveal">
            <div class="poi-media">
              <img src="{{ $dest->image_url ?: 'https://images.unsplash.com/photo-1488646953014-85cb44e25828?q=80&w=700&auto=format&fit=crop' }}" alt="{{ $dest->title }}" loading="lazy">
              <span class="poi-badge">Destination</span>
            </div>
            <div class="poi-body">
              <h3>{{ $dest->title }}</h3>
              <p class="poi-desc">{{ Str::limit(strip_tags($dest->content ?? ''), 110) }}</p>
            </div>
          </article>
        @endforeach
      </div>
    </div>
  </section>
@endif

{{-- ==========================================================================
     ACTIVITÉS
     ========================================================================== --}}
@if($destinationActivities->count() > 0)
  <section class="highlights destination-activities" id="activites">
    <div class="container">
      <div class="section-head reveal">
        <span class="eyebrow">À faire sur place</span>
        <h2>Activités à découvrir</h2>
        <p>Des expériences pour tous les rythmes, sélectionnées à {{ $entity->name }}.</p>
      </div>
      <div class="card-grid cols-4 reveal-stagger">
        @foreach($destinationActivities as $activity)
          <article class="poi-card reveal">
            <div class="poi-media">
              <img src="{{ $activity->image_url ?: 'https://images.unsplash.com/photo-1500534623283-312aade485b7?q=80&w=700&auto=format&fit=crop' }}" alt="{{ $activity->name }}" loading="lazy">
              @if($activity->category?->name ?? null)
                <span class="poi-badge">{{ $activity->category->name }}</span>
              @endif
            </div>
            <div class="poi-body">
              <h3>{{ $activity->name }}</h3>
              <div class="poi-loc">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 22s7-7.4 7-13a7 7 0 1 0-14 0c0 5.6 7 13 7 13z"/></svg>
                {{ $entity->name }}
              </div>
              @if($activity->description ?? null)
                <p class="poi-desc">{{ Str::limit(strip_tags($activity->description), 110) }}</p>
              @endif
              <div class="poi-foot">
                <span class="poi-price">{{ isset($activity->price) && $activity->price ? number_format($activity->price, 2) . ' €' : '' }}</span>
                <a href="{{ route('activity.show', ['slug' => $activity->slug]) }}">Découvrir <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12h14M13 6l6 6-6 6"/></svg></a>
              </div>
            </div>
          </article>
        @endforeach
      </div>
    </div>
  </section>
@endif

{{-- ==========================================================================
     GALERIE
     ========================================================================== --}}
@if($galleryImages->count() > 0)
  <section class="gallery destination-gallery-masonry" id="galerie">
    <div class="container">
      <div class="section-head reveal">
        <span class="eyebrow">En images</span>
        <h2>{{ $entity->name }} en photos</h2>
      </div>
      <div class="masonry-gallery reveal">
        @foreach($galleryImages as $img)
          <div class="m-item" data-lightbox-src="{{ $img['url'] }}" data-lightbox-alt="{{ $img['title'] }}">
            <img src="{{ $img['url'] }}" alt="{{ $img['title'] }}" loading="lazy">
          </div>
        @endforeach
      </div>
    </div>
  </section>

  {{-- Visionneuse partagée par toutes les galeries de la page --}}
  <div class="lightbox">
    <button class="lightbox-close" aria-label="Fermer"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M6 6l12 12M18 6L6 18"/></svg></button>
    <button class="lightbox-prev" aria-label="Image précédente"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M15 18l-6-6 6-6"/></svg></button>
    <img src="" alt="">
    <button class="lightbox-next" aria-label="Image suivante"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M9 6l6 6-6 6"/></svg></button>
    <div class="lightbox-counter">1 / 1</div>
  </div>
@endif

{{-- ==========================================================================
     VIDÉOS
     ========================================================================== --}}
@if($videos->count() > 0)
  @php $video = $videos->first(); @endphp
  <section class="video-section destination-video" id="video">
    <div class="container">
      <div class="section-head reveal">
        <span class="eyebrow">Immersion</span>
        <h2>{{ $video->title ?? $entity->name . ' en vidéo' }}</h2>
      </div>
      {{-- Lecture EN PLACE : la maquette ouvrait une modale YouTube depuis une
           photo cliquable, le lecteur est désormais directement dans la page. --}}
      @php
        preg_match('/(?:youtube\.com\/(?:watch\?v=|shorts\/|embed\/)|youtu\.be\/)([a-zA-Z0-9_-]{11})/', (string) $video->video_url, $ytMatch);
        preg_match('#vimeo\.com/(?:video/)?(\d+)#', (string) $video->video_url, $vmMatch);
        $videoBox = 'position:relative;width:100%;padding-top:56.25%;background:#0f172a;border-radius:var(--radius-lg);overflow:hidden;';
        $videoFrame = 'position:absolute;top:0;left:0;width:100%;height:100%;border:0;';
      @endphp
      <div class="video-frame reveal">
        <div style="{{ $videoBox }}">
          @if(isset($ytMatch[1]))
            <iframe style="{{ $videoFrame }}"
                    src="https://www.youtube.com/embed/{{ $ytMatch[1] }}?rel=0&modestbranding=1&playsinline=1"
                    title="{{ $video->title ?? $entity->name }}"
                    allow="accelerometer; autoplay; encrypted-media; picture-in-picture"
                    allowfullscreen loading="lazy"></iframe>
          @elseif(isset($vmMatch[1]))
            <iframe style="{{ $videoFrame }}"
                    src="https://player.vimeo.com/video/{{ $vmMatch[1] }}"
                    title="{{ $video->title ?? $entity->name }}"
                    allow="autoplay; fullscreen; picture-in-picture"
                    allowfullscreen loading="lazy"></iframe>
          @else
            <video style="{{ $videoFrame }}object-fit:cover" controls playsinline preload="metadata"
                   @if($video->image_url ?? null) poster="{{ $video->image_url }}" @endif>
              <source src="{{ $video->video_url }}">
            </video>
          @endif
        </div>
      </div>
      @if($video->content)
        <div class="video-caption reveal">
          <h3>{{ $video->title ?? $entity->name }}</h3>
          <p>{{ Str::limit(strip_tags($video->content), 140) }}</p>
        </div>
      @endif
    </div>
  </section>
@endif

{{-- ==========================================================================
     ÉVÉNEMENTS
     ========================================================================== --}}
@if($events->count() > 0)
  <section class="highlights destination-events" id="evenements">
    <div class="container">
      <div class="section-head reveal">
        <span class="eyebrow">Agenda</span>
        <h2>Événements à venir</h2>
      </div>
      <div class="card-grid cols-4 reveal-stagger">
        @foreach($events as $event)
          <article class="poi-card reveal">
            <div class="poi-media">
              <img src="{{ $event->image_url ?: 'https://images.unsplash.com/photo-1533105079780-92b9be482077?q=80&w=700&auto=format&fit=crop' }}" alt="{{ $event->title }}" loading="lazy">
              @if($event->event_start_date)
                <span class="poi-badge">
                  {{ \Carbon\Carbon::parse($event->event_start_date)->translatedFormat('d M') }}
                  @if($event->event_end_date && $event->event_end_date !== $event->event_start_date)
                    – {{ \Carbon\Carbon::parse($event->event_end_date)->translatedFormat('d M') }}
                  @endif
                </span>
              @endif
            </div>
            <div class="poi-body">
              <h3>{{ $event->title ?? 'Événement' }}</h3>
              @if($event->event_location)
                <div class="poi-loc">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 22s7-7.4 7-13a7 7 0 1 0-14 0c0 5.6 7 13 7 13z"/></svg>
                  {{ $event->event_location }}
                </div>
              @endif
              <p class="poi-desc">{{ Str::limit(strip_tags($event->content ?? ''), 110) }}</p>
              <div class="poi-foot">
                <span class="poi-price">
                  {{ $event->event_is_free ? 'Gratuit' : ($event->event_price ? number_format($event->event_price, 2) . ' €' : '') }}
                </span>
              </div>
            </div>
          </article>
        @endforeach
      </div>
    </div>
  </section>
@endif

{{-- ==========================================================================
     TÉMOIGNAGES
     ========================================================================== --}}
@if($testimonials->count() > 0)
  <section class="slider-section destination-testimonials" id="temoignages">
    <div class="container">
      <div class="gallery-head reveal">
        <div class="section-head" style="margin-bottom:0;">
          <span class="eyebrow">Avis voyageurs</span>
          <h2>Ce que disent nos visiteurs</h2>
        </div>
        <div class="slider-controls">
          <button class="slider-btn slider-prev" aria-label="Précédent"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M15 18l-6-6 6-6"/></svg></button>
          <button class="slider-btn slider-next" aria-label="Suivant"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M9 6l6 6-6 6"/></svg></button>
        </div>
      </div>
      <div class="slider-viewport reveal" data-slider>
        <div class="slider-track">
          @foreach($testimonials as $test)
            <div class="testimonial-slide">
              <div class="testimonial-stars">
                @for($i = 0; $i < ($test->testimonial_rating ?? 5); $i++)
                  <svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 2l3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21l1.2-6.8-5-4.9 6.9-1z"/></svg>
                @endfor
              </div>
              <p>{{ strip_tags($test->testimonial_content ?? $test->content ?? '') }}</p>
              <div class="testimonial-person">
                <img src="{{ $test->image_url ?? 'https://i.pravatar.cc/96?img=' . ($loop->index + 1) }}" alt="{{ $test->testimonial_name ?? 'Voyageur' }}" loading="lazy">
                <div>
                  <div class="name">{{ $test->testimonial_name ?? 'Anonyme' }}</div>
                  <div class="loc">{{ $test->testimonial_role ?? 'Voyageur' }}</div>
                </div>
              </div>
            </div>
          @endforeach
        </div>
      </div>
    </div>
  </section>
@endif

{{-- ==========================================================================
     BLOG
     ========================================================================== --}}
@if($blogs->count() > 0)
  <section class="highlights destination-blog" id="blog">
    <div class="container">
      <div class="section-head reveal">
        <span class="eyebrow">Carnet de route</span>
        <h2>Derniers articles</h2>
      </div>
      <div class="card-grid reveal-stagger">
        @foreach($blogs as $post)
          <article class="poi-card reveal">
            <div class="poi-media">
              <img src="{{ $post->image_url ?: 'https://images.unsplash.com/photo-1488646953014-85cb44e25828?q=80&w=700&auto=format&fit=crop' }}" alt="{{ $post->title }}" loading="lazy">
              <span class="poi-badge">{{ $post->blog_category ?? 'Voyage' }}</span>
            </div>
            <div class="poi-body">
              <h3>{{ $post->title }}</h3>
              <p class="poi-desc">{{ $post->blog_excerpt ?? Str::limit(strip_tags($post->content ?? ''), 130) }}</p>
              <div class="poi-foot">
                <span class="poi-price">{{ $post->blog_author ?? 'GoExploria' }}</span>
                <span class="coord">{{ $post->published_at ? \Carbon\Carbon::parse($post->published_at)->translatedFormat('d M Y') : '' }}</span>
              </div>
            </div>
          </article>
        @endforeach
      </div>
    </div>
  </section>
@endif

{{-- ==========================================================================
     PUBLICITÉS
     ========================================================================== --}}
@if(isset($ads) && $ads->count() > 0)
  <section class="ads-strip" id="ads">
    <div class="container">
      <div class="section-head reveal">
        <span class="eyebrow">Sponsorisé</span>
        <h2>Nos partenaires</h2>
      </div>
      <div class="ads-grid reveal-stagger">
        @foreach($ads as $ad)
          <article class="poi-card reveal">
            @if($ad->image_url ?? null)
              <div class="poi-media"><img src="{{ $ad->image_url }}" alt="{{ $ad->title ?? '' }}" loading="lazy"></div>
            @endif
            <div class="poi-body">
              <h3>{{ $ad->title ?? 'Annonce' }}</h3>
              @if($ad->description ?? null)
                <p class="poi-desc">{{ Str::limit(strip_tags($ad->description), 120) }}</p>
              @endif
              @if($ad->target_url ?? null)
                <div class="poi-foot">
                  <a href="{{ $ad->target_url }}" target="_blank" rel="noopener sponsored">
                    En savoir plus <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                  </a>
                </div>
              @endif
            </div>
          </article>
        @endforeach
      </div>
    </div>
  </section>
@endif

{{-- ==========================================================================
     FAQ
     ========================================================================== --}}
@if($faqs->count() > 0)
  <section class="faq destination-faq" id="faq">
    <div class="container">
      <div class="section-head center reveal">
        <span class="eyebrow">Questions fréquentes</span>
        <h2>Tout savoir avant de partir</h2>
      </div>
      <div class="faq-list reveal">
        @foreach($faqs as $faq)
          <div class="faq-item @if($loop->first) is-open @endif">
            <button class="faq-q"><span>{{ $faq->faq_question ?? $faq->title }}</span><span class="plus"></span></button>
            <div class="faq-a"><div class="faq-a-inner">{!! $faq->content !!}</div></div>
          </div>
        @endforeach
      </div>
    </div>
  </section>
@endif

{{-- ==========================================================================
     CONTACT / APPEL À L'ACTION FINAL
     ========================================================================== --}}
@if(! empty($meteo) && $meteo['position'] === 'fin')
  @include('travel-destination::landing.partials.meteo-destination')
@endif

{{-- Tous les établissements situés ici, sous-destinations comprises. --}}
{!! \Vendor\Cms\Support\EtablissementsLies::section($normalizedType, (int) $entity->id, (string) $entity->name) !!}

<section class="final-cta destination-final-cta" id="contact">
  <div class="hero-media">
    <img src="{{ $heroBg }}" alt="{{ $entity->name }}" loading="lazy">
  </div>
  <div class="final-cta-inner">
    <span class="eyebrow" style="justify-content:center;color:var(--accent-light);">Prêt pour l'aventure</span>
    <h2>Prêt à découvrir {{ $entity->name }} ?</h2>
    <p>{{ $contact?->contact_message ? strip_tags($contact->contact_message) : 'Composez votre séjour sur mesure : nature, culture, gastronomie et rencontres.' }}</p>
    @if($contact)
      <div class="hero-meta-panel" style="border:0;padding:0;margin-top:1.6em;flex-direction:row;flex-wrap:wrap;justify-content:center;gap:24px;">
        @if($contact->contact_email)<div class="item"><span>Courriel</span><span>{{ $contact->contact_email }}</span></div>@endif
        @if($contact->contact_phone)<div class="item"><span>Téléphone</span><span>{{ $contact->contact_phone }}</span></div>@endif
        @if($contact->contact_address)<div class="item"><span>Adresse</span><span>{{ $contact->contact_address }}</span></div>@endif
        @if($contact->contact_hours)<div class="item"><span>Horaires</span><span>{{ $contact->contact_hours }}</span></div>@endif
      </div>
    @endif
    <div class="final-cta-actions">
      <a href="#map" class="btn btn-primary">
        Explorer la carte
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
      </a>
      <a href="{{ url('/contact') }}" class="btn btn-ghost-light">Nous écrire</a>
    </div>
  </div>
</section>

</main>

{{-- ==========================================================================
     PIED DE PAGE
     ========================================================================== --}}
<footer class="site-footer">
  <div class="container">
    <div class="footer-top">
      <div class="footer-brand">
        <a href="{{ url('/') }}" class="logo" aria-label="{{ __('home-v2.brand.name_upper') }}">
          <img src="{{ asset('logo-business-tourisme.png') }}" alt="GoExploria Business-Tourisme">
        </a>
        <p>Le guide de référence pour explorer les plus belles destinations, une région à la fois.</p>
      </div>
      <div class="footer-col">
        <h4>Cette page</h4>
        <ul>
          @foreach($navSections as $ns)
            <li><a href="#{{ $ns['id'] }}">{{ $ns['label'] }}</a></li>
          @endforeach
        </ul>
      </div>
      <div class="footer-col">
        <h4>{{ $childLabel }}s</h4>
        <ul>
          @foreach($childEntities->take(5) as $child)
            <li><a href="{{ $childUrl($child) }}">{{ $child->name }}</a></li>
          @endforeach
        </ul>
      </div>
      <div class="footer-col">
        <h4>Fil d'Ariane</h4>
        <ul>
          @foreach($breadcrumb as $crumb)
            <li>
              @if($crumb['url'])<a href="{{ $crumb['url'] }}">{{ $crumb['label'] }}</a>
              @else<span>{{ $crumb['label'] }}</span>@endif
            </li>
          @endforeach
        </ul>
      </div>
      <div class="footer-col footer-contact">
        <h4>Contact</h4>
        <ul>
          @if($contact?->contact_address)
            <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M12 22s7-7.4 7-13a7 7 0 1 0-14 0c0 5.6 7 13 7 13z"/></svg>{{ $contact->contact_address }}</li>
          @endif
          @if($contact?->contact_phone)
            <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3 19.5 19.5 0 0 1-6-6 19.8 19.8 0 0 1-3-8.7A2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.3 1.8.6 2.7a2 2 0 0 1-.5 2.1L8 9.7a16 16 0 0 0 6 6l1.2-1.2a2 2 0 0 1 2.1-.5c.9.3 1.8.5 2.7.6a2 2 0 0 1 1.7 2z"/></svg>{{ $contact->contact_phone }}</li>
          @endif
          <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 4h16v16H4z"/><path d="m22 6-10 7L2 6"/></svg>{{ $contact?->contact_email ?? 'bonjour@goexploria.com' }}</li>
        </ul>
      </div>
    </div>
    <div class="footer-bottom">
      <span>&copy; {{ date('Y') }} GoExploria. Tous droits réservés.</span>
      <div class="footer-legal">
        <a href="{{ url('/') }}">Accueil</a>
        <a href="{{ url('/destination') }}">Destinations</a>
      </div>
    </div>
  </div>
</footer>

<script src="{{ asset('vendor/travel-destination/js/destination-atlas.js') }}?v={{ @filemtime($atlasJs) ?: '1' }}"></script>

{{-- Moteur de la carte (Leaflet + OpenStreetMap + grappes) --}}
{{-- Méga-menu des activités de CETTE destination, ouvert par le bouton
     « Voir les activités » de la bannière. Rendu après le contenu : ses
     éléments sont `fixed`. --}}
@include('travel-destination::landing.partials.destination-activities-menu', [
    'entity'                => $entity,
    'destinationActivities' => $destinationActivities,
    'filArianeNiveaux'      => $filArianeNiveaux ?? [],
])

{{-- Déjà inclus par le balisage de la carte quand le gabarit la porte. --}}
@if(! $carteDansGabarit)
  @include('travel-destination::landing.partials.map-scripts')
@endif

{{-- Filtre hiérarchique posé au-dessus de la carte. Chargé APRÈS le moteur :
     il s'appuie sur le contrat window.GX_DEST_MAP que celui-ci publie. --}}
@if(! $carteDansGabarit)
  @include('travel-destination::landing.partials.map-filter')
@endif

{{-- Popup publicitaire rotatif (Ads Manager) --}}
@include('components.ads-popup', ['adContext' => $normalizedType])

{{-- Bouton « retour en haut » : le composant commun du site public, deja
     rendu par le shell des etablissements et les pages video. Pose en
     DERNIER — il est `fixed`, et son z-index (9998) doit rester au-dessus
     du contenu du gabarit, dont le plus haut monte a 20. --}}
@include('cms::web.fallback.partials.landing-back-to-top')

</body>
</html>
