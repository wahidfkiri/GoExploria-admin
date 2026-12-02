@php
    $landingMapLocations = $landingMapLocations ?? [$landingMapLocation ?? 'home'];
    $landingMapLocations = array_values(array_unique(array_filter((array) $landingMapLocations)));
    $landingMapPoints = is_maps_enabled($etablissement->id)
        ? collect($landingMapLocations)
            ->flatMap(fn ($location) => get_map_video_points($etablissement->id, ['location' => $location]))
            ->unique('id')
            ->values()
        : collect();

    $landingMapVariant = $landingMapVariant ?? 'section';
    $landingMapIsInline = $landingMapVariant === 'inline';
    $landingMapSectionTitle = method_exists($etablissement, 'getSetting')
        ? $etablissement->getSetting('map_section_title', null, 'general')
        : null;
    $landingMapSectionTitle = trim((string) $landingMapSectionTitle) !== ''
        ? $landingMapSectionTitle
        : (function_exists('get_maps_section_title')
        ? get_maps_section_title($etablissement->id)
        : null);
    $landingMapSectionTitle = trim((string) $landingMapSectionTitle) !== ''
        ? $landingMapSectionTitle
        : (($siteName ?? $etablissement->name ?? 'Carte interactive') . ' sur la carte');

    // Config de la section carte (logo client + position/taille + couleurs), éditée côté admin.
    $landingMapCfg = function_exists('get_maps_section_config') ? get_maps_section_config($etablissement->id) : [];
    $landingMapLogoHtml = function_exists('client_section_logo_html') ? client_section_logo_html($landingMapCfg) : '';
    $landingMapLogoPos = $landingMapCfg['logo_position'] ?? 'left';
    $landingMapSubtitle = trim((string) ($landingMapCfg['subtitle'] ?? '')) !== ''
        ? $landingMapCfg['subtitle']
        : 'Cliquez sur les marqueurs pour en savoir plus';
    $landingMapTitleColor = $landingMapCfg['title_color'] ?? '#000000';
    $landingMapSubtitleColor = $landingMapCfg['subtitle_color'] ?? '#000000';
    // Bannière (variante « section ») sur fond noir : une couleur admin trop
    // sombre y serait invisible → blanc. Couleur non lisible (nom, rgb…) : idem.
    $landingMapOnDark = static function ($color, $fallback) {
        $hex = ltrim(trim((string) $color), '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }
        if (!preg_match('/^[0-9a-f]{6}$/i', $hex)) {
            return $fallback;
        }
        [$r, $g, $b] = array_map('hexdec', str_split($hex, 2));
        return (0.2126 * $r + 0.7152 * $g + 0.0722 * $b) / 255 < 0.55 ? $fallback : '#'.$hex;
    };
    $landingMapBannerTitleColor = $landingMapOnDark($landingMapTitleColor, '#ffffff');
    $landingMapBannerSubtitleColor = $landingMapOnDark($landingMapSubtitleColor, 'rgba(255,255,255,.78)');
    // Image de fond du bandeau (admin → Géo Vidéos maps → configuration de la
    // section). Stockée par l'ADMIN : URL absolue vers son domaine ; un chemin
    // relatif (ancienne écriture) est rattaché au storage de l'admin, comme
    // les médias des points ci-dessous. Voile sombre réglable : le titre du
    // bandeau est clair, il doit rester lisible sur une photo claire.
    // Deux calques derrière le contenu (opacity ne s'applique pas à un seul
    // background-image) : l'image, dont l'opacité laisse voir le fond noir
    // d'origine du bandeau, puis le voile sombre.
    $landingMapBgImageStyle = '';
    $landingMapBgVoileStyle = '';
    $landingMapBg = trim((string) ($landingMapCfg['bg_image'] ?? ''));
    if ($landingMapBg !== '') {
        if (! preg_match('#^(https?:)?//#i', $landingMapBg)) {
            $landingMapBg = rtrim((string) config('ads.admin_url', ''), '/') . '/storage/' . ltrim(preg_replace('#^/?storage/#', '', $landingMapBg), '/');
        }
        // Caractères qui fermeraient url("…") ou l'attribute style.
        $landingMapBg = str_replace(['"', "'", '(', ')', ' ', '<', '>'], ['%22', '%27', '%28', '%29', '%20', '%3C', '%3E'], $landingMapBg);
        $landingMapVoile = max(0, min(90, (int) ($landingMapCfg['bg_overlay'] ?? 55))) / 100;
        $landingMapOpacite = max(10, min(100, (int) ($landingMapCfg['bg_opacity'] ?? 100))) / 100;
        $landingMapCadrage = $landingMapCfg['bg_position'] ?? 'center';
        if (! in_array($landingMapCadrage, ['top', 'center', 'bottom'], true)) {
            $landingMapCadrage = 'center';
        }
        $landingMapBgImageStyle = "background-image:url(\"{$landingMapBg}\");background-position:center {$landingMapCadrage};opacity:{$landingMapOpacite};";
        $landingMapBgVoileStyle = "background:rgba(0,0,0,{$landingMapVoile});";
    }

    // Le titre configuré côté admin (config carte) est prioritaire — corrige le
    // cas où seul le sous-titre s'affichait (titre issu d'une autre clé/vide).
    if (trim((string) ($landingMapCfg['title'] ?? '')) !== '') {
        $landingMapSectionTitle = $landingMapCfg['title'];
    }

    /*
     | ⚠ LES MÉDIAS DES POINTS SONT STOCKÉS PAR L'ADMIN, PAS PAR LE FRONT.
     |
     | `MapVideoController` / `MapPointController` enregistrent le fichier avec
     | ->store('map-points/'.date('Y/m/d'), 'public') : la base ne garde qu'un
     | chemin RELATIF (« map-points/2026/07/14/xxx.png ») et le fichier vit dans
     | le storage de l'ADMIN, servi par admin.goexploriabusiness.com.
     |
     | Le front résolvait ce chemin avec son propre asset() — donc
     | goexploriabusiness.com/storage/… — où le fichier n'existe pas : 404, et
     | une image cassée dans la fiche d'un point. Le logo de la section, lui,
     | s'affichait : il est enregistré en URL ABSOLUE, ce qui masquait le
     | défaut. Vérifié sur /company/9659 : même fichier, 404 sur le front,
     | 475 × 421 sur l'admin.
     |
     | On résout donc les chemins relatifs contre la base de l'admin (clé déjà
     | en place pour le JSON des publicités), en retombant sur asset() si elle
     | n'est pas configurée.
     */
    $landingMapBaseAdmin = rtrim((string) config('ads.admin_url', ''), '/');

    $landingMapMediaUrl = static function ($path) use ($landingMapBaseAdmin) {
        if (empty($path)) {
            return null;
        }

        if (is_array($path)) {
            $path = data_get($path, 'url') ?: data_get($path, 'thumbnail') ?: data_get($path, 'image') ?: data_get($path, 'path') ?: data_get($path, 0);
        }

        $path = trim((string) $path);
        if ($path === '') {
            return null;
        }

        if (\Illuminate\Support\Str::startsWith($path, ['http://', 'https://', '//'])) {
            return $path;
        }

        // Chemin déjà préfixé « storage/ » : il désigne le disque public de
        // l'admin, qui a téléversé le fichier.
        if (\Illuminate\Support\Str::startsWith($path, ['/storage/', 'storage/'])) {
            $relatif = ltrim($path, '/');

            return $landingMapBaseAdmin !== ''
                ? $landingMapBaseAdmin . '/' . $relatif
                : asset($relatif);
        }

        if (\Illuminate\Support\Str::startsWith($path, ['/'])) {
            return asset(ltrim($path, '/'));
        }

        return $landingMapBaseAdmin !== ''
            ? $landingMapBaseAdmin . '/storage/' . ltrim($path, '/')
            : asset('storage/' . ltrim($path, '/'));
    };

    $landingMapGallerySource = collect($allGalleryMedia ?? []);
    if ($landingMapGallerySource->isEmpty()) {
        $landingMapGallerySource = collect($mainGalleryMedia ?? []);
    }
    if ($landingMapGallerySource->isEmpty()) {
        $landingMapGallerySource = collect($galleryMedia ?? []);
    }

    $landingMapFallbackGallery = $landingMapGallerySource
        ->map(function ($item) use ($landingMapMediaUrl) {
            $type = strtolower((string) data_get($item, 'type', 'image'));
            $src = $landingMapMediaUrl(data_get($item, 'url') ?: data_get($item, 'path') ?: data_get($item, 'image'));
            $thumb = $landingMapMediaUrl(data_get($item, 'thumbnail') ?: data_get($item, 'thumb') ?: $src);

            if (!$thumb || str_contains($type, 'video') || str_contains((string) $src, 'youtube.com') || str_contains((string) $src, 'youtu.be')) {
                return null;
            }

            return [
                'src' => $src ?: $thumb,
                'thumb' => $thumb,
                'caption' => data_get($item, 'name') ?: data_get($item, 'title') ?: 'Galerie',
            ];
        })
        ->filter()
        ->unique('thumb')
        ->take(8)
        ->values();

    $landingMapNormalizeSocialUrl = static function ($url) {
        $url = trim((string) $url);
        if ($url === '' || $url === '#' || in_array(strtolower($url), ['null', 'undefined', 'none', 'n/a'], true)) {
            return null;
        }

        if (!preg_match('#^(https?:)?//#i', $url) && !preg_match('#^(mailto:|tel:)#i', $url)) {
            $url = 'https://' . ltrim($url, '/');
        }

        return $url;
    };

    $landingMapSocialLinks = collect(function_exists('get_establishment_social_links') ? get_establishment_social_links($etablissement) : ($socialLinks ?? []))
        ->map(function ($link, $key) use ($landingMapNormalizeSocialUrl) {
            $url = $landingMapNormalizeSocialUrl(data_get($link, 'url') ?: (is_string($link) ? $link : null));
            if (!$url) {
                return null;
            }

            return [
                'key' => is_string($key) ? $key : (data_get($link, 'key') ?: data_get($link, 'name') ?: 'link'),
                'url' => $url,
                'label' => data_get($link, 'label') ?: data_get($link, 'name') ?: ucfirst((string) $key),
                'icon' => data_get($link, 'icon') ?: 'fas fa-link',
            ];
        })
        ->filter()
        ->values();
    static $landingMapRenderCount = 0;
    $landingMapRenderCount++;
    $landingMapId = 'landingVideoMap' . substr(md5((string) ($etablissement->id ?? 'global')), 0, 8) . '-' . $landingMapRenderCount;

    // Les catégories de marqueur viennent de la même table que le formulaire
    // admin. La relation map_category_id reste prioritaire; le nom/slug couvre
    // aussi les anciens points qui n'ont pas encore de clé étrangère.
    $landingMapCategoryStyles = collect();
    try {
        if (\Illuminate\Support\Facades\Schema::hasTable('map_categories')) {
            $landingMapCategoryStyles = \App\Models\MapCategory::query()
                ->orderBy('sort_order')->orderBy('name')
                ->get(['id', 'name', 'slug', 'icon_class', 'color', 'image']);
        }
    } catch (\Throwable $e) {
        \Illuminate\Support\Facades\Log::warning('Catégories d’icônes Maps indisponibles', ['message' => $e->getMessage()]);
    }

    $landingMapEstablishmentWebsite = $etablissement->website ?? ($etablissement->site_web ?? null);
    $landingMapPayload = $landingMapPoints->map(function ($point) use ($landingMapMediaUrl, $landingMapFallbackGallery, $landingMapSocialLinks, $landingMapNormalizeSocialUrl, $landingMapEstablishmentWebsite, $landingMapCategoryStyles) {
        $region = trim((string) ($point->ville ?: $point->adresse ?: 'Autre region'));
        $details = $point->relationLoaded('details') ? $point->details : null;
        $pointImages = collect();

        if (!empty($point->main_image)) {
            $mainImageUrl = $landingMapMediaUrl($point->main_image);
            if ($mainImageUrl) {
                $pointImages->push([
                    'src' => $mainImageUrl,
                    'thumb' => $mainImageUrl,
                    'caption' => $point->title ?: 'Image principale',
                ]);
            }
        }

        if ($point->relationLoaded('mainImage') && $point->mainImage) {
            $mainImageUrl = $landingMapMediaUrl($point->mainImage->image ?? null);
            $mainThumbUrl = $landingMapMediaUrl($point->mainImage->thumbnail ?? null) ?: $mainImageUrl;
            if ($mainThumbUrl) {
                $pointImages->push([
                    'src' => $mainImageUrl ?: $mainThumbUrl,
                    'thumb' => $mainThumbUrl,
                    'caption' => $point->mainImage->caption ?: ($point->title ?: 'Image principale'),
                ]);
            }
        }

        if ($point->relationLoaded('images')) {
            collect($point->images)->each(function ($image) use ($pointImages, $landingMapMediaUrl) {
                $imageUrl = $landingMapMediaUrl($image->image ?? null);
                $thumbUrl = $landingMapMediaUrl($image->thumbnail ?? null) ?: $imageUrl;
                if ($thumbUrl) {
                    $pointImages->push([
                        'src' => $imageUrl ?: $thumbUrl,
                        'thumb' => $thumbUrl,
                        'caption' => $image->caption ?: 'Galerie',
                    ]);
                }
            });
        }

        $pointImages = $pointImages
            ->filter(fn ($item) => !empty($item['thumb']))
            ->unique('thumb')
            ->take(8)
            ->values();

        $pointSocialLinks = collect($details?->social_networks ?? [])
            ->map(function ($link, $key) use ($landingMapNormalizeSocialUrl) {
                $url = $landingMapNormalizeSocialUrl(data_get($link, 'url') ?: (is_string($link) ? $link : null));
                if (!$url) {
                    return null;
                }

                return [
                    'key' => is_string($key) ? $key : 'link',
                    'url' => $url,
                    'label' => data_get($link, 'label') ?: ucfirst((string) $key),
                    'icon' => data_get($link, 'icon') ?: 'fas fa-link',
                ];
            })
            ->filter()
            ->values();

        $mapCategory = $point->relationLoaded('mapCategory') ? $point->mapCategory : null;
        if (!$mapCategory && $landingMapCategoryStyles->isNotEmpty()) {
            $categoryName = \Illuminate\Support\Str::slug((string) $point->category);
            $mapCategory = $landingMapCategoryStyles->first(function ($category) use ($point, $categoryName) {
                return ($point->map_category_id && (int) $category->id === (int) $point->map_category_id)
                    || ($categoryName !== '' && in_array($categoryName, [
                        \Illuminate\Support\Str::slug((string) $category->name),
                        \Illuminate\Support\Str::slug((string) $category->slug),
                    ], true));
            });
        }

        return [
            'id' => $point->id,
            'title' => $point->title ?: ($point->video_title ?? 'Point video'),
            'description' => $details?->long_description ?: $point->description,
            'category' => $point->category ?: 'Autre',
            'contact_phone' => trim((string) ($details?->phone ?? '')),
            'contact_email' => trim((string) ($details?->email ?? '')),
            'contact_person' => trim((string) ($details?->contact_person ?? '')),
            'map_category_id' => $point->map_category_id,
            'category_icon_class' => $mapCategory?->icon_class,
            'category_color' => $mapCategory?->color,
            'category_image' => $landingMapMediaUrl($mapCategory?->image),
            'region' => $region !== '' ? $region : 'Autre region',
            'latitude' => (float) $point->latitude,
            'longitude' => (float) $point->longitude,
            'adresse' => trim(collect([$point->adresse, $point->ville, $point->code_postal])->filter()->implode(', ')),
            'youtube_id' => $point->youtube_id,
            'embed_url' => $point->embed_url,
            // Provenance de la vidéo : 'youtube' ou 'file'. Sans elle, la
            // page devrait redeviner la source depuis l'adresse.
            'video_type' => method_exists($point, 'estVideoFichier') && $point->estVideoFichier() ? 'file' : 'youtube',
            'gallery' => $pointImages->isNotEmpty() ? $pointImages : $landingMapFallbackGallery,
            'socials' => $pointSocialLinks->isNotEmpty() ? $pointSocialLinks : $landingMapSocialLinks,
            'website' => $landingMapNormalizeSocialUrl($details?->website ?: ($point->has_details_page ? $point->details_url : null) ?: $landingMapEstablishmentWebsite),
        ];
    })->values();

    /* ═══════════════════════════════════════════════════════════════════════
       BIENS IMMOBILIERS SUR LA CARTE DE L'ÉTABLISSEMENT

       Un bien placé côté admin (onglet Immobilier → « Position sur la carte »)
       rejoint ici les points de la carte, dans la MÊME liste : il hérite donc
       du filtre par catégorie, du popup et de la modale de détail existants,
       sans dupliquer une seconde carte.

       Le bien reste la source de vérité : rien n'est recopié dans map_points,
       une modification côté admin se voit immédiatement.

       Seuls les biens VISIBLES et POSITIONNÉS entrent : sans coordonnées, un
       bien n'a pas de place sur une carte.
       ═══════════════════════════════════════════════════════════════════════ */
    try {
        if (isset($etablissement)
            && class_exists(\Vendor\Cms\Models\Property::class)
            && \Illuminate\Support\Facades\Schema::connection('cms')->hasTable('cms_properties')) {

            $landingMapBiens = \Vendor\Cms\Models\Property::forEtablissement($etablissement->id)
                ->visible()
                ->whereNotNull('latitude')
                ->whereNotNull('longitude')
                ->orderBy('position')
                ->orderByDesc('id')
                ->limit(200)
                ->get();

            $landingMapBiensPayload = $landingMapBiens->map(function ($bien) use ($landingMapMediaUrl) {
                // Galerie : la couverture d'abord, puis les photos du bien.
                $images = collect([$bien->vignette()])
                    ->merge((array) $bien->gallery)
                    ->filter()
                    ->unique()
                    ->take(12)
                    ->map(fn ($url) => [
                        'src'     => $url,
                        'thumb'   => $url,
                        'caption' => (string) $bien->title,
                    ])
                    ->values();

                $prix = $bien->price > 0
                    ? trim(number_format((float) $bien->price, 0, ',', ' ') . ' ' . ($bien->currency ?: 'USD')
                        . ' ' . (string) $bien->price_label)
                    : null;

                return [
                    'id'          => 'immo-' . $bien->id,
                    'title'       => (string) $bien->title,
                    'description' => (string) $bien->description,
                    // Sa propre catégorie : le filtre de la carte la propose
                    // alors comme n'importe quelle autre.
                    'category'    => 'Immobilier',
                    'region'      => trim((string) ($bien->city ?: $bien->area)) ?: 'Autre region',
                    'latitude'    => (float) $bien->latitude,
                    'longitude'   => (float) $bien->longitude,
                    'adresse'     => trim(collect([$bien->address, $bien->area, $bien->city])->filter()->implode(', ')),
                    // Un bien peut porter une vidéo ; sinon le popup montre sa photo.
                    'youtube_id'  => null,
                    'embed_url'   => $bien->estVideo() ? $bien->urlLectureVideo() : null,
                    'video_type'  => 'youtube',
                    'gallery'     => $images,
                    'socials'     => [],
                    'website'     => null,
                    // Laissez-passer : la carte n'affiche que des points vidéo,
                    // un bien doit pouvoir y figurer sans vidéo.
                    'is_property' => true,
                    'immo'        => [
                        'price'     => $prix,
                        'type'      => $bien->type ?: null,
                        'intent'    => \Vendor\Cms\Models\Property::INTENTS[$bien->intent] ?? null,
                        'surface'   => $bien->surface ? $bien->surface . ' m²' : null,
                        'bedrooms'  => $bien->bedrooms !== null ? (int) $bien->bedrooms : null,
                        'bathrooms' => $bien->bathrooms !== null ? (int) $bien->bathrooms : null,
                        'reference' => $bien->reference ?: null,
                        'cover'     => $bien->vignette(),
                        // Compléments repris de la fiche du gabarit.
                        'standing'  => $bien->standing ?: null,
                        'city'      => $bien->city ?: null,
                        'area'      => $bien->area ?: null,
                        'parking'   => $bien->parking !== null ? (int) $bien->parking : null,
                        'capacity'  => $bien->capacity !== null ? (int) $bien->capacity : null,
                        'nightly'   => $bien->nightly_price !== null
                            ? number_format((float) $bien->nightly_price, 0, ',', ' ') . ' ' . ($bien->currency ?: 'USD') . ' / nuit'
                            : null,
                        'amenities' => array_values(array_filter((array) $bien->amenities)),
                    ],
                ];
            });

            if ($landingMapBiensPayload->isNotEmpty()) {
                $landingMapPayload = $landingMapPayload->concat($landingMapBiensPayload)->values();
            }
        }
    } catch (\Throwable $e) {
        // Les biens sont un complément : leur indisponibilité ne doit jamais
        // empêcher la carte de s'afficher.
        report($e);
    }

    $landingMapRegions = $landingMapPayload
        ->pluck('region')
        ->filter()
        ->unique()
        ->sort()
        ->values();
@endphp

{{-- On teste le PAYLOAD, pas les seuls points vidéo : depuis que les biens
     immobiliers rejoignent la carte, un établissement peut n'avoir aucun point
     vidéo et pourtant des biens à situer. Le payload est l'union des deux. --}}
@if($landingMapPayload->isNotEmpty())
    @once
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
        <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="">
        <link rel="stylesheet" href="/css/gx-carte-popup.css">
        <link rel="stylesheet" href="/css/gx-carte-cadre.css">
        <script defer src="/js/gx-carte-cadre.js"></script>
        <style>
            :root {
              --td-navy: #0A0E1A; --td-navy-2: #111827; --td-amber: #F5A623; --td-amber-dark: #D4891A;
              --td-sand: #E8D5B0; --td-text-muted: #8A95A8; --td-border: rgba(232,213,176,0.12);
              --td-glass-bg: rgba(255,255,255,0.06); --td-glass-border: rgba(255,255,255,0.12);
              --td-card-bg: #111827; --td-section-alt: #0F1522; --td-shadow: 0 8px 32px rgba(0,0,0,0.4);
              --td-radius-sm: 8px; --td-radius-md: 16px;
              --td-transition: 0.35s cubic-bezier(0.4,0,0.2,1);
            }
            /* ⚠ PORTÉE : toutes ces règles visent la section de la carte, jamais
               la page. Elles étaient globales, et cette feuille est injectée dans
               des gabarits qui ont LEURS `.container`, `.section`, `.eyebrow`,
               `.btn`… (le gabarit immobilier : 14 `.container`, 5 `.eyebrow`) :
               elles s'appliquaient à tout le site hôte.
               `:where()` garde la spécificité d'ORIGINE (une classe) : sans lui,
               `.map-section.section` battait `.map-section{padding:64px 24px}`
               déclaré plus bas, et les marges négatives du bandeau — calées sur
               ces 64/24 px — ne touchaient plus les bords. */
            :where(.map-section) .container{width:min(1280px,92vw);margin-inline:auto}
            :where(.map-section).section{padding:100px 0}
            :where(.map-section) .section-header{text-align:center;margin-bottom:56px}
            :where(.map-section) .eyebrow{display:inline-block;font-size:0.75rem;font-weight:600;letter-spacing:0.16em;text-transform:uppercase;color:var(--td-amber);margin-bottom:0.75rem}
            :where(.map-section) .section-title{font-family:'Italiana',serif;color:black;font-size:clamp(28px,4vw,46px);line-height:1.05;font-weight:900}
            :where(.map-section) .section-subtitle{margin-top:12px;font-size:1rem;color:black}
            .map-section{position:relative;overflow:hidden;padding:64px 24px}
            .map-section.is-inline{padding:0;background:transparent;height:100%;min-height:420px}
            .map-section.is-inline:before{display:none}
            .map-section.is-inline .container{width:100%;max-width:none}
            .map-section:before{content:'';position:absolute;top:0;left:0;right:0;height:4px;z-index:3;background:linear-gradient(90deg,var(--td-amber),var(--td-amber-dark))}
            /* ══ VARIANTE « GABARIT » — carte posée dans un gabarit CMS ═════════
               Sous le bandeau noir, la carte repose sur le fond CLAIR du gabarit.
               Or ses commandes suivent la palette sombre du site : le sélecteur de
               région était en sable (#E8D5B0) sur blanc, illisible, et les filtres
               gris pâle sans fond. On les passe en thème clair ICI SEULEMENT — les
               pages de repli, sur fond sombre, gardent leur apparence.
               ⚠ On ne redéfinit PAS les jetons --td-* sur la section : les popups
               des marqueurs y vivent aussi et restent sombres. */
            .map-section.is-gabarit .map-region-select{background:#fff;color:#1b1b18;border-color:rgba(27,27,24,.2);box-shadow:0 2px 10px rgba(0,0,0,.06)}
            .map-section.is-gabarit .map-region-select:hover,.map-section.is-gabarit .map-region-select:focus{border-color:var(--td-amber-dark)}
            .map-section.is-gabarit .map-filter-btn:not(.active){background:#fff;color:#374151;border-color:rgba(27,27,24,.16)}
            .map-section.is-gabarit .map-filter-btn:not(.active):hover{border-color:var(--td-amber-dark);color:#8a5a00}
            .map-section.is-gabarit .map-wrapper{background:#e5e3df;box-shadow:0 18px 44px rgba(0,0,0,.14)}
            /* Bandeau vertical pleine largeur au-dessus de la carte (variante
               « section » seulement). Ses marges négatives annulent le padding
               de .map-section pour toucher les deux bords de la page. */
            .map-banner{position:relative;isolation:isolate;margin:-64px -24px 40px;padding:clamp(40px,5vw,60px) 24px clamp(32px,4vw,48px);display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;overflow:hidden;background:radial-gradient(110% 80% at 50% 0%,rgba(245,166,35,.2) 0%,rgba(245,166,35,0) 60%),linear-gradient(180deg,#0c0c0e 0%,#000 100%);border-bottom:1px solid rgba(255,255,255,.08)}
            .map-banner:before{content:'';position:absolute;inset:0;z-index:-1;background-image:radial-gradient(rgba(255,255,255,.16) 1px,transparent 1.5px);background-size:22px 22px;-webkit-mask-image:radial-gradient(ellipse 55% 65% at 50% 50%,transparent 35%,#000 100%);mask-image:radial-gradient(ellipse 55% 65% at 50% 50%,transparent 35%,#000 100%);opacity:.5}
            .map-banner__inner{width:min(920px,100%);display:flex;flex-direction:column;align-items:center}
            /* Image de fond choisie dans l'admin : elle remplace le dégradé
               (posée en style en ligne) ; la trame de points s'efface presque
               pour ne pas brouiller la photo. */
            .map-banner.has-bg:before{opacity:.12}
            /* Ordre dans le bandeau (isolation:isolate) : fond noir d'origine,
               image (-3, son opacité laisse voir ce noir), voile (-2), trame
               de points (-1), contenu. */
            .map-banner__bg,.map-banner__voile{position:absolute;inset:0;pointer-events:none}
            .map-banner__bg{z-index:-3;background-size:cover;background-repeat:no-repeat}
            .map-banner__voile{z-index:-2}
            .map-banner.has-bg .section-title,.map-banner.has-bg .section-subtitle{text-shadow:0 2px 14px rgba(0,0,0,.45)}
            .map-banner__logo{display:inline-flex;align-items:center;justify-content:center;max-width:100%;margin-bottom:18px;padding:10px 20px;background:#fff;border-radius:18px;box-shadow:0 14px 36px rgba(0,0,0,.55)}
            /* Le logo arrive avec height:96px en ligne (config admin) : on le plafonne ici. */
            .map-banner__logo img{max-width:100%;max-height:72px;width:auto}
            .map-banner__eyebrow{display:inline-flex;align-items:center;gap:8px;margin-bottom:12px;padding:6px 15px;border-radius:999px;background:rgba(245,166,35,.16);border:1px solid rgba(245,166,35,.28);color:#f5b94a;font-size:.7rem;font-weight:700;letter-spacing:.18em;text-transform:uppercase}
            .map-banner .section-title{margin:0;font-size:clamp(28px,4.4vw,50px);line-height:1.08;letter-spacing:-.01em;text-wrap:balance}
            .map-banner__divider{display:flex;align-items:center;gap:12px;margin:16px 0 12px;color:var(--td-amber);font-size:13px}
            .map-banner__divider:before,.map-banner__divider:after{content:'';width:64px;height:1px;background:linear-gradient(90deg,transparent,currentColor)}
            .map-banner__divider:after{transform:scaleX(-1)}
            .map-banner .section-subtitle{margin:0;max-width:660px;font-size:clamp(.95rem,1.4vw,1.1rem);line-height:1.6;letter-spacing:.06em;text-wrap:balance}
            .map-banner__cue{margin-top:20px;display:inline-flex;flex-direction:row;align-items:center;gap:10px;padding:0;background:none;border:0;cursor:pointer;font:inherit;color:rgba(255,255,255,.62);font-size:.7rem;font-weight:600;letter-spacing:.2em;text-transform:uppercase;transition:color var(--td-transition)}
            .map-banner__cue:hover,.map-banner__cue:focus-visible{color:var(--td-amber)}
            .map-banner__cue-dot{width:30px;height:30px;border-radius:50%;border:1px solid currentColor;display:grid;place-items:center;font-size:11px}
            .map-banner__cue-dot i{animation:mapBannerCue 1.8s ease-in-out infinite}
            @keyframes mapBannerCue{0%,100%{transform:translateY(-2px)}50%{transform:translateY(3px)}}
            @media(prefers-reduced-motion:reduce){.map-banner__cue-dot i{animation:none}}
            @media(max-width:640px){.map-banner{margin-bottom:28px;padding:40px 18px 32px}.map-banner__logo{padding:8px 14px;margin-bottom:14px}.map-banner__logo img{max-height:56px}.map-banner__divider:before,.map-banner__divider:after{width:40px}}
            .map-wrapper{border-radius:var(--td-radius-md);overflow:hidden;box-shadow:var(--td-shadow)}
            .travel-map{width:100%;height:500px;z-index:1}
            .travel-map .leaflet-container{font-family:'DM Sans',sans-serif;background:var(--td-navy)}
            .travel-map .leaflet-control-zoom a{background:var(--td-glass-bg);color:var(--td-sand);border-color:var(--td-border)}
            .travel-map .leaflet-control-zoom a:hover{background:var(--td-amber);color:#000}
            .travel-map .leaflet-control-attribution{background:transparent;color:var(--td-text-muted);font-size:0.65rem}
            .travel-map .leaflet-control-attribution a{color:var(--td-amber)}
            .map-marker{background:transparent!important;border:none!important}
            .map-popup-wrapper .leaflet-popup-content-wrapper{background:var(--td-card-bg);color:var(--td-sand);border-radius:var(--td-radius-sm);box-shadow:var(--td-shadow);border:1px solid var(--td-glass-border);padding:0;overflow:hidden}
            .map-popup-wrapper .leaflet-popup-tip{background:var(--td-card-bg);border:1px solid var(--td-glass-border)}
            .map-popup-wrapper .leaflet-popup-content{margin:0;width:280px!important}
            /* Le bouton de fermeture est style par /css/gx-carte-popup.css
               (pastille rouge, x blanc) : ne pas le repeindre ici. */
            .map-popup__body{padding:14px 16px}
            .map-popup__title{font-size:0.95rem;font-weight:600;margin-bottom:6px;color:var(--td-sand)}
            .map-popup__desc{font-size:0.8rem;color:var(--td-text-muted);line-height:1.5;margin-bottom:10px}
            .map-popup__price{font-size:0.95rem;font-weight:700;color:var(--td-amber);margin-bottom:6px}
            .map-popup__detail-btn{display:block;width:100%;padding:10px 16px;background:var(--td-amber);color:#000;border-radius:var(--td-radius-sm);font-size:0.82rem;font-weight:600;text-align:center;transition:all var(--td-transition);cursor:pointer;border:0}
            .map-popup__detail-btn:hover{background:var(--td-amber-dark)}
            .map-popup__video{height:160px;overflow:hidden;background:#000}
            .map-popup__video .gxmap-swiper{width:100%;height:100%}
            /* Dans les DEUX boîtes média (popup et modale), le conteneur est
               étiré par positionnement absolu : la hauteur doit être propagée
               jusqu'aux diapositives, sinon Swiper les calcule à 0 et rien ne
               s'affiche alors même que les images sont chargées. */
            .map-popup__video .gxmap-swiper .swiper,.map-popup__video .gxmap-swiper .swiper-wrapper,
            .map-popup__video .gxmap-swiper .swiper-slide,
            .map-modal__video .gxmap-swiper .swiper,.map-modal__video .gxmap-swiper .swiper-wrapper,
            .map-modal__video .gxmap-swiper .swiper-slide{height:100%}
            .map-popup__video iframe,.map-popup__video video{width:100%;height:100%;border:0;object-fit:cover;background:#000}
            .map-region-filter{text-align:center;margin-bottom:16px}
            .map-region-select{padding:10px 20px;border:1px solid var(--td-border);border-radius:50px;font-size:0.85rem;font-weight:600;color:var(--td-sand);background:var(--td-glass-bg);cursor:pointer;min-width:220px;max-width:100%;outline:none;transition:border-color var(--td-transition);appearance:auto}
            .map-region-select:hover,.map-region-select:focus{border-color:var(--td-amber)}
            .map-filters{display:flex;flex-wrap:wrap;gap:8px;justify-content:center;margin-bottom:24px}
            .map-filter-btn{padding:8px 20px;border:1px solid var(--td-border);border-radius:50px;font-size:0.82rem;font-weight:600;color:var(--td-text-muted);transition:all var(--td-transition);cursor:pointer;background:transparent;display:inline-flex;align-items:center;gap:6px}
            .map-filter-btn:hover{border-color:var(--td-amber);color:var(--td-amber)}
            .map-filter-btn.active{background:var(--td-amber);color:#000;border-color:var(--td-amber)}
            .map-filter-btn__icon{display:inline-flex;align-items:center;justify-content:center;width:20px;height:20px;font-size:1rem;flex-shrink:0}
            .map-filter-btn__label{white-space:nowrap}
            /* Au-dessus de toute la charte globale : header (10060) et
               méga-menus (jusqu'à 9999999). Le modal est déplacé sous <body>
               à l'ouverture, ce z-index se compare donc bien à eux. */
            /* ══════════════════════════════════════════════════════════════
               MODALE EN THÈME CLAIR

               Le reste de la carte suit la palette sombre du site (jetons
               --td-*). La modale, elle, est un panneau de lecture : on y
               REDÉFINIT LOCALEMENT ces mêmes jetons en clair, plutôt que de
               réécrire chaque règle. Tout ce qu'elle contient suit — y compris
               le bloc de réservation emprunté au gabarit, dont les champs
               héritent de la couleur du texte.

               Le voile de fond reste sombre : c'est lui qui détache le panneau.
               ══════════════════════════════════════════════════════════════ */
            .map-modal{
                --td-card-bg:#ffffff;
                --td-sand:#1b1b18;
                --td-text-muted:#5b6472;
                --td-glass-bg:rgba(27,27,24,.05);
                --td-glass-border:rgba(27,27,24,.12);
                /* L'ambre de la marque tombe à 2:1 sur blanc : illisible pour
                   du texte. On garde la teinte, assombrie (≈6:1), et l'ambre
                   d'origine reste réservé aux aplats et aux bordures. */
                --td-amber-texte:#8a5a00;
                display:none;position:fixed;inset:0;z-index:10000000;
                background:rgba(0,0,0,0.8);overflow-y:auto;
                color:#1b1b18;
                /* Le script ouvre en `display:flex` (voir showPlaceModal) : la
                   mise en page PEUT donc s'appuyer sur flex, à condition que
                   TOUS les points d'ouverture s'accordent — d'où le test
                   d'ouverture centralisé plutôt qu'un `=== 'block'` disséminé. */
                align-items:flex-start;justify-content:center;
            }
            .map-modal__backdrop{position:fixed;inset:0;z-index:-1}
            /* ⚠ `margin:auto` et NON `align-items:center` : centré quand il y a
               de la place, mais sans rogner le haut quand le panneau dépasse —
               un enfant flex centré par `align-items` devient inatteignable par
               le haut dès qu'il est plus grand que son conteneur.

               Et `max-height` en % du conteneur, plus en vh : une fois la page
               embarquée, le pont donne à la modale la hauteur de la BANDE
               VISIBLE, tandis que `vh` mesurerait l'iframe entière — soit,
               ici, plus de trois fois trop haut. */
            .map-modal__content{position:relative;width:min(1140px,96vw);max-height:calc(100% - 48px);background:var(--td-card-bg);border-radius:var(--td-radius-md);overflow-y:auto;margin:auto;animation:modalSlideIn .3s ease}
            .map-modal__socials{display:none;flex-wrap:wrap;gap:10px;margin:14px 0 4px}
            .map-modal__social{width:40px;height:40px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;background:var(--td-glass-bg,rgba(255,255,255,.08));border:1px solid var(--td-glass-border,rgba(255,255,255,.15));color:var(--td-sand,#e9dcc3);font-size:16px;text-decoration:none;transition:all .2s ease}
            .map-modal__social:hover{transform:translateY(-2px);background:var(--td-amber,#d4af37);color:#0a1628}
            @keyframes modalSlideIn{from{transform:translateY(-50px);opacity:0}to{transform:translateY(0);opacity:1}}
            /* ⚠ Swiper pose lui-même `z-index:1` sur `.swiper` : à valeur égale
               c'est l'ordre du DOM qui tranche, et le média vient APRÈS ce
               bouton — il le recouvrait. D'où un cran plus haut, et un fond
               assez opaque pour rester lisible sur n'importe quelle photo. */
            .map-modal__close{position:absolute;top:16px;right:16px;z-index:6;width:40px;height:40px;display:flex;align-items:center;justify-content:center;font-size:1.6rem;line-height:1;color:#fff;background:rgba(0,0,0,0.55);backdrop-filter:blur(2px);border-radius:50%;transition:all var(--td-transition);cursor:pointer;border:0;box-shadow:0 2px 10px rgba(0,0,0,.35)}
            .map-modal__close:hover{color:#000;background:var(--td-amber,#d4af37)}
            .map-modal__body{padding:0 32px 32px}
            .map-modal__video{width:100%;height:0;padding-bottom:56.25%;position:relative;background:#000;border-radius:var(--td-radius-sm) var(--td-radius-sm) 0 0;overflow:hidden}
            .map-modal__video iframe,.map-modal__video video,
            .map-modal__video img,.map-modal__video .gxmap-swiper{position:absolute;inset:0;width:100%;height:100%;border:0;object-fit:contain;background:#000}
            .map-modal__video:empty{display:none}
            .map-modal__gallery{display:flex;gap:8px;overflow-x:auto;margin-bottom:24px;padding-bottom:8px}
            .map-modal__gallery img{width:160px;height:100px;object-fit:cover;border-radius:var(--td-radius-sm);flex-shrink:0}
            /* Carrousel : le conteneur reprend la main sur le repli en défilement. */
            .map-modal__gallery:has(.gxmap-swiper){display:block;overflow:visible;padding-bottom:0}
            .map-modal__gallery .gxmap-swiper{width:100%;border-radius:var(--td-radius-sm);overflow:hidden}
            /* Quatre vignettes de front : la diapositive n'occupe plus toute
               la largeur, elle est donc bien plus basse qu'en vue unique. */
            .map-modal__gallery .gxmap-swiper{overflow:visible}
            .map-modal__gallery .gxmap-swiper .swiper{overflow:hidden;border-radius:var(--td-radius-sm)}
            .map-modal__gallery .gxmap-swiper .swiper-slide{height:170px;border-radius:var(--td-radius-sm);overflow:hidden}
            .map-modal__gallery .gxmap-swiper img{width:100%;height:100%;object-fit:cover;border-radius:0;flex-shrink:1}

            /* Carrousel commun popup + modale */
            .gxmap-swiper{position:relative;background:#000}
            .gxmap-swiper .swiper-slide{display:flex;align-items:center;justify-content:center;background:#000}
            .gxmap-swiper .swiper-slide img{width:100%;height:100%;object-fit:cover;display:block}
            .gxmap-swiper .swiper-button-prev,.gxmap-swiper .swiper-button-next{width:30px;height:30px;border-radius:50%;background:rgba(0,0,0,.45);color:var(--td-sand,#e9dcc3);transition:background .2s ease}
            .gxmap-swiper .swiper-button-prev:after,.gxmap-swiper .swiper-button-next:after{font-size:12px;font-weight:800}
            .gxmap-swiper .swiper-button-prev:hover,.gxmap-swiper .swiper-button-next:hover{background:var(--td-amber,#d4af37);color:#000}
            .gxmap-swiper .swiper-pagination-bullet{background:var(--td-sand,#e9dcc3);opacity:.55}
            .gxmap-swiper .swiper-pagination-bullet-active{background:var(--td-amber,#d4af37);opacity:1}
            /* Compteur : utile dès que la galerie dépasse quelques photos. */
            .gxmap-swiper__compte{position:absolute;right:8px;top:8px;z-index:2;padding:2px 8px;border-radius:999px;background:rgba(0,0,0,.55);color:#fff;font-size:11px;font-weight:700;letter-spacing:.02em}
            .map-modal__title{font-family:'Italiana',serif;font-size:1.6rem;margin-bottom:12px;color:var(--td-sand)}
            .map-modal__description{font-size:0.92rem;color:var(--td-text-muted);line-height:1.7;margin-bottom:16px}
            .map-modal__meta{display:flex;flex-wrap:wrap;gap:8px 16px;margin-bottom:20px}
            .map-modal__tag{padding:4px 12px;background:rgba(245,166,35,0.12);color:var(--td-amber);border-radius:50px;font-size:0.75rem;font-weight:600}
            .map-modal__meta-item{font-size:0.82rem;color:var(--td-text-muted)}
            .map-modal a.map-modal__meta-item{color:var(--td-text-muted);text-decoration:underline;text-decoration-color:rgba(148,163,184,.45);text-underline-offset:3px}
            .map-modal a.map-modal__meta-item:hover{color:var(--td-amber,#d4af37)}
            .map-modal__actions{margin-top:24px}
            .map-modal__immo{margin-bottom:20px}
            .map-modal__immo-titre{font-size:0.78rem;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:var(--td-amber,#d4af37);margin:18px 0 10px}
            .map-modal__specs{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:10px}
            .map-modal__spec{display:flex;flex-direction:column;gap:2px;padding:10px 12px;border:1px solid var(--td-glass-border,rgba(255,255,255,.15));border-radius:var(--td-radius-sm)}
            .map-modal__spec-lbl{font-size:0.68rem;letter-spacing:.06em;text-transform:uppercase;color:var(--td-text-muted)}
            .map-modal__spec-val{font-size:0.95rem;font-weight:700;color:var(--td-sand,#e9dcc3)}
            .map-modal__equip{display:flex;flex-wrap:wrap;gap:8px}
            .map-modal__equip span{padding:5px 12px;border-radius:999px;font-size:0.78rem;color:var(--td-sand,#e9dcc3);background:var(--td-glass-bg,rgba(255,255,255,.08));border:1px solid var(--td-glass-border,rgba(255,255,255,.15))}
            /* Le bloc réservation est emprunté au gabarit : on lui donne
               un cadre, sans toucher à ses styles d'origine. */
            .map-modal__reservation:not(:empty){margin-top:22px;padding-top:20px;border-top:1px solid var(--td-glass-border,rgba(255,255,255,.15))}

            /* ══════════════════════════════════════════════════════════════
               STYLES DU BLOC DE RÉSERVATION EMPRUNTÉ

               ⚠ La feuille du gabarit immobilier est scopée sous `.immo-tpl`
               (règle des templates : chaque sélecteur porte ce préfixe). Une
               fois le bloc déplacé dans la modale — qui vit sous <body>, hors
               du gabarit — `.im-btn`, `.im-detail-section` et consorts ne
               correspondent plus à rien : le bouton redevenait un bouton
               système nu et la section perdait ses marges.

               On redonne donc ici l'essentiel de leur apparence, en reprenant
               la palette du gabarit (--im-blue #1F3A5C).
               ══════════════════════════════════════════════════════════════ */
            /* Accents ambrés : version lisible sur le fond clair. */
            .map-modal .map-modal__tag{color:var(--td-amber-texte);background:rgba(245,166,35,.16)}
            .map-modal .map-modal__immo-titre{color:var(--td-amber-texte)}

            .map-modal .im-detail-section{padding:0;border-top:0}
            .map-modal .im-detail-section h4{font-size:1.15rem;font-weight:700;margin:0 0 14px;color:var(--td-sand)}

            .map-modal .im-btn{
                display:inline-flex;align-items:center;justify-content:center;gap:8px;
                padding:13px 22px;border:0;border-radius:10px;cursor:pointer;
                font:inherit;font-size:.92rem;font-weight:700;line-height:1;
                transition:background .2s ease,transform .2s ease,box-shadow .2s ease;
            }
            .map-modal .im-btn--primary{background:#1F3A5C;color:#fff}
            .map-modal .im-btn--primary:hover{background:#16283F;transform:translateY(-1px);box-shadow:0 6px 18px rgba(31,58,92,.28)}
            .map-modal .im-btn--block{width:100%}
            .map-modal .im-btn:disabled{opacity:.55;cursor:not-allowed;transform:none;box-shadow:none}

            /* Champs : le fond translucide du gabarit était pensé pour un
               panneau sombre — sur fond blanc il disparaissait. */
            .map-modal .gxir-field label{color:var(--td-text-muted)}
            .map-modal .gxir-field input,
            .map-modal .gxir-field textarea{
                background:#fff;border-color:rgba(27,27,24,.18);color:#1b1b18;
            }
            .map-modal .gxir-field input:focus,
            .map-modal .gxir-field textarea:focus{
                border-color:#1F3A5C;box-shadow:0 0 0 3px rgba(31,58,92,.12);outline:none;
            }
            .map-modal .gxir-field input::placeholder,
            .map-modal .gxir-field textarea::placeholder{color:rgba(27,27,24,.42)}
            .map-modal .gxir-note{color:var(--td-text-muted);opacity:1}
            /* ⚠ L'ACCUSÉ DE RÉCEPTION EST MASQUÉ PAR DÉFAUT — et c'est le
               gabarit qui le masquait.

               Les deux gabarits immobiliers déclarent le même mécanisme, mais
               sous leur enveloppe : `.immo-tpl [data-form-success]{display:none}`
               et `form.is-sent` qui échange les deux blocs. Le formulaire
               emprunté vit sous `.map-modal`, hors de cette enveloppe : plus
               rien ne le masquait, et « Votre demande a bien été envoyée »
               s'affichait dès l'OUVERTURE de la fiche, avant tout envoi.

               On redéclare donc ici les trois règles, en visant l'attribut
               plutôt que la classe du formulaire : la greffe peut construire
               le sien de toutes pièces. */
            .map-modal [data-form-success]{display:none;color:#15803d;font-weight:600;text-align:center;padding:12px 0}
            .map-modal .is-sent [data-form-fields]{display:none}
            .map-modal .is-sent [data-form-success]{display:block}

            /* ⚠ LE FORMULAIRE EMPRUNTÉ MÊLE DEUX ORIGINES

               La greffe ajoute ses champs en `.gxir-field`, mais elle DÉPLACE
               le formulaire du gabarit, dont les champs restent en
               `.im-field`. Or seule la feuille du gabarit les habille, et elle
               est scopée `.immo-tpl` / `.resid-tpl` : une fois le bloc sous
               <body>, ces champs redevenaient des contrôles bruts du
               navigateur — mesuré 177 × 21 px, Arial 13 px, bordure `inset`,
               à côté de champs de 554 × 47 px dans le MÊME formulaire.

               On leur donne donc ici la même apparence qu'aux `.gxir-field`.
               Toute règle ajoutée pour `.gxir-field` doit l'être aussi ici. */
            .map-modal .im-field{margin-bottom:10px}
            .map-modal .im-field input,
            .map-modal .im-field textarea,
            .map-modal .im-field select{
                width:100%;padding:11px 13px;border-radius:10px;
                border:1px solid rgba(27,27,24,.18);
                background:#fff;color:#1b1b18;font:inherit;line-height:1.3;
            }
            .map-modal .im-field textarea{min-height:96px;resize:vertical}
            .map-modal .im-field input:focus,
            .map-modal .im-field textarea:focus{
                border-color:#1F3A5C;box-shadow:0 0 0 3px rgba(31,58,92,.12);outline:none;
            }
            .map-modal .im-field input::placeholder,
            .map-modal .im-field textarea::placeholder{color:rgba(27,27,24,.42)}
            /* La note du gabarit et celle de la greffe se suivent : sans
               cela, l'une était en 16 px encre et l'autre en 12 px grise. */
            .map-modal .im-form-note{
                margin-top:10px;font-size:12px;color:var(--td-text-muted);text-align:center;
            }

            /* Calendrier : neutre par construction (color:inherit, gris), il
               suit le thème clair. Seules ces deux nuances méritent un cran
               de contraste sur fond blanc. */
            .map-modal .gxcal__resume,
            .map-modal .gxcal__total{background:rgba(27,27,24,.05)}
            .map-modal .gxcal__jour:hover:not(:disabled){background:rgba(31,58,92,.1)}
            :where(.map-modal) .btn{display:inline-flex;align-items:center;gap:8px;padding:14px 28px;border-radius:50px;font-size:0.9rem;font-weight:600;text-decoration:none;transition:all var(--td-transition)}
            :where(.map-modal) .btn--primary{background:var(--td-amber);color:#000;border:1px solid var(--td-amber)}
            :where(.map-modal) .btn--primary:hover{background:var(--td-amber-dark);border-color:var(--td-amber-dark);transform:translateY(-2px);box-shadow:0 8px 24px rgba(245,166,35,0.4)}
            @media(max-width:600px){.map-popup-wrapper .leaflet-popup-content{width:220px!important}.map-popup__video{height:120px}.map-popup__body{padding:10px 12px}.map-popup__title{font-size:0.85rem}.map-popup__desc{font-size:0.75rem}.map-popup__detail-btn{padding:8px 12px;font-size:0.78rem}}
            @media(max-width:640px){.travel-map{height:380px}}
        </style>
    @endonce

    {{-- Bannière publicitaire 1920×200 (Ads Manager, zone banner_before_map).
         Variante « section » seulement : la variante inline vit dans une
         colonne de gabarit, où une bannière pleine largeur n'a pas sa place. --}}
    @unless($landingMapIsInline)
        @include('cms::web.fallback.partials.gx-ads-map-banner')
    @endunless

    <section class="map-section section{{ $landingMapIsInline ? ' is-inline' : '' }}{{ $landingMapVariant === 'gabarit' ? ' is-gabarit' : '' }}" id="map" aria-labelledby="map-heading">
        @unless($landingMapIsInline)
            <header class="section-header map-banner reveal-up{{ $landingMapBgImageStyle !== '' ? ' has-bg' : '' }}">
                @if($landingMapBgImageStyle !== '')
                    <span class="map-banner__bg" style="{{ $landingMapBgImageStyle }}" aria-hidden="true"></span>
                    <span class="map-banner__voile" style="{{ $landingMapBgVoileStyle }}" aria-hidden="true"></span>
                @endif
                <div class="map-banner__inner">
                    @if($landingMapLogoHtml !== '')
                        <div class="section-logo map-banner__logo">{!! $landingMapLogoHtml !!}</div>
                    @endif
                    <span class="map-banner__eyebrow"><i class="fa-solid fa-map-location-dot" aria-hidden="true"></i> Carte interactive</span>
                    <h2 class="section-title" id="map-heading" style="color:{{ $landingMapBannerTitleColor }};">{{ $landingMapSectionTitle }}</h2>
                    <div class="map-banner__divider" aria-hidden="true"><i class="fa-solid fa-location-dot"></i></div>
                    <p class="section-subtitle" style="color:{{ $landingMapBannerSubtitleColor }};">{{ $landingMapSubtitle }}</p>
                    <button type="button" class="map-banner__cue" onclick="var m=document.getElementById(@js($landingMapId));if(m){m.scrollIntoView({behavior:'smooth',block:'center'});}">
                        <span class="map-banner__cue-dot"><i class="fa-solid fa-chevron-down" aria-hidden="true"></i></span>
                        Explorer la carte
                    </button>
                </div>
            </header>
        @endunless
        <div class="container">
            @if($landingMapIsInline)
            <div class="section-header reveal-up">
                @if($landingMapLogoHtml !== '' && $landingMapLogoPos === 'center')
                    <div class="section-logo section-logo--center" style="margin-bottom:14px;">{!! $landingMapLogoHtml !!}</div>
                @endif
                <div class="section-head-row section-head-row--{{ $landingMapLogoPos }}"
                     @if($landingMapLogoHtml !== '' && $landingMapLogoPos !== 'center') style="display:flex;align-items:center;gap:18px;justify-content:{{ $landingMapLogoPos === 'right' ? 'flex-end' : 'flex-start' }};text-align:{{ $landingMapLogoPos === 'right' ? 'right' : 'left' }};" @endif>
                    @if($landingMapLogoHtml !== '' && $landingMapLogoPos === 'left')
                        <div class="section-logo">{!! $landingMapLogoHtml !!}</div>
                    @endif
                    <div>
                        <h2 class="section-title" id="map-heading" style="color:{{ $landingMapTitleColor }};">{{ $landingMapSectionTitle }}</h2>
                        <p class="section-subtitle" style="color:{{ $landingMapSubtitleColor }};">{{ $landingMapSubtitle }}</p>
                    </div>
                    @if($landingMapLogoHtml !== '' && $landingMapLogoPos === 'right')
                        <div class="section-logo">{!! $landingMapLogoHtml !!}</div>
                    @endif
                </div>
            </div>
            @endif
            <div class="map-region-filter">
                <select id="mapRegionSelect" class="map-region-select">
                    <option value="all">Toutes les régions</option>
                    @foreach($landingMapRegions as $region)
                        <option value="{{ $region }}">{{ $region }}</option>
                    @endforeach
                </select>
            </div>
            <div class="map-filters" id="mapFilters">
                <button class="map-filter-btn active" data-filter="all">Tous</button>
            </div>
            <div class="map-wrapper">
                <div id="{{ $landingMapId }}" class="travel-map"></div>
            </div>
        </div>
    </section>
    <div class="map-modal" id="mapDetailModal">
        <div class="map-modal__backdrop" id="mapModalBackdrop"></div>
        <div class="map-modal__content">
            <button class="map-modal__close" id="mapModalClose">&times;</button>
            <div class="map-modal__body">
                <div class="map-modal__video" id="mapModalVideo"></div>
                <div class="map-modal__gallery" id="mapModalGallery"></div>
                <div class="map-modal__info">
                    <h3 class="map-modal__title" id="map-modal-title"></h3>
                    <div class="map-modal__description"></div>
                    <div class="map-modal__meta" id="mapModalMeta"></div>
                    {{-- Complément propre aux biens : équipements et
                         caractéristiques que la fiche du gabarit affiche. --}}
                    <div class="map-modal__immo" id="mapModalImmo"></div>
                    {{-- Accueille le bloc « demande de réservation » du gabarit :
                         il y est DÉPLACÉ à l'ouverture, puis rendu à sa place. --}}
                    <div class="map-modal__reservation" id="mapModalReservation"></div>
                    <div class="map-modal__socials" id="mapModalSocials"></div>
                    <div class="map-modal__actions">
                        <a href="#" class="btn btn--primary" id="mapModalWebsite" target="_blank" rel="noopener">Visiter le site</a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @once
        <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
    @endonce
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        var mapEl = document.getElementById('{{ $landingMapId }}');
        if (!mapEl) return;

        var pointsRaw = @json($landingMapPayload);
        var points = [];
        var uniqueCategories = {};
        pointsRaw.forEach(function (p) {
            if (!Number.isFinite(Number(p.latitude)) || !Number.isFinite(Number(p.longitude))) return;
            var estFichier = p.video_type === 'file';
            // La carte est celle des points VIDÉO : un point sans vidéo n'a
            // rien à y montrer. Un bien immobilier fait exception — c'est sa
            // photo et sa fiche qui font le contenu.
            if (!p.youtube_id && !p.embed_url && !p.is_property) return;
            var cat = (p.category || 'Autre').trim();
            if (cat) uniqueCategories[cat] = true;
            points.push({
                id: p.id,
                title: p.title || 'Point',
                description: p.description || '',
                latitude: Number(p.latitude),
                longitude: Number(p.longitude),
                category: cat || 'Autre',
                contact_phone: p.contact_phone || '',
                contact_email: p.contact_email || '',
                contact_person: p.contact_person || '',
                map_category_id: p.map_category_id || null,
                category_icon_class: p.category_icon_class || '',
                category_color: p.category_color || '',
                category_image: p.category_image || '',
                region: p.region || 'Autre region',
                adresse: p.adresse || '',
                youtube_id: estFichier ? '' : (p.youtube_id || ''),
                video_type: estFichier ? 'file' : 'youtube',
                embed_url: estFichier
                    ? (p.embed_url || '')
                    : (p.embed_url || (p.youtube_id ? 'https://www.youtube.com/embed/' + p.youtube_id + '?autoplay=0&rel=0&playsinline=1' : '')),
                gallery: Array.isArray(p.gallery) ? p.gallery : [],
                socials: Array.isArray(p.socials) ? p.socials : [],
                website: p.website || '',
                is_property: !!p.is_property,
                immo: p.immo || null
            });
        });
        if (!points.length) return;

        var categoryStyle = {
            'Tourisme': { icon: 'fas fa-route', color: '#2a5bd7' },
            'Culture': { icon: 'fas fa-masks-theater', color: '#805ad5' },
            'Histoire': { icon: 'fas fa-landmark', color: '#7c3aed' },
            'Nature': { icon: 'fas fa-tree', color: '#16a34a' },
            'Aventure': { icon: 'fas fa-person-hiking', color: '#ea580c' },
            'Shopping': { icon: 'fas fa-bag-shopping', color: '#ca8a04' },
            'Plage': { icon: 'fas fa-umbrella-beach', color: '#0ea5e9' },
            'Famille': { icon: 'fas fa-people-roof', color: '#db2777' },
            'Restaurant': { icon: 'fas fa-utensils', color: '#e53e3e' },
            'Hôtel': { icon: 'fas fa-bed', color: '#38a169' },
            'Santé': { icon: 'fas fa-heart-pulse', color: '#dc2626' },
            'Sport': { icon: 'fas fa-dumbbell', color: '#059669' },
            'Loisirs': { icon: 'fas fa-gamepad', color: '#9333ea' },
            'Transport': { icon: 'fas fa-car', color: '#ea580c' },
            'Immobilier': { icon: 'fas fa-building', color: '#475569' },
            'Service': { icon: 'fas fa-handshake', color: '#0f766e' },
            'Autre': { icon: 'fas fa-map-marker-alt', color: '#f2b705' }
        };
        var defaultStyle = { icon: 'fas fa-map-marker-alt', color: '#f2b705' };

        function getCategoryStyle(cat, point) {
            var cl = (cat || '').toLowerCase();
            var fallback = defaultStyle;
            for (var k in categoryStyle) { if (k.toLowerCase() === cl) { fallback = categoryStyle[k]; break; } }
            if (!point) return fallback;

            var dbColor = String(point.category_color || '').trim();
            if (!/^#[0-9a-f]{3,8}$/i.test(dbColor)) dbColor = fallback.color;
            return {
                icon: point.category_icon_class || fallback.icon,
                color: dbColor,
                image: point.category_image || null
            };
        }

        var lats = points.map(function (p) { return p.latitude; });
        var lngs = points.map(function (p) { return p.longitude; });

        /* ------------------------------------------------------------------
           CARROUSELS

           Plutôt que de s'accrocher à « popupopen », un observateur réveille
           tout carrousel dès qu'il entre dans le document (popup ou modale).
        ------------------------------------------------------------------ */
        function imagesDe(p) {
            return (p.gallery || [])
                .map(function (img) { return (img && (img.src || img.thumb)) || ''; })
                .filter(Boolean);
        }

        /* Un carrousel n'a de sens qu'à partir de deux images : au-dessous on
           renvoie une simple photo, qui se charge plus vite et ne montre ni
           flèches ni puces inutiles. */
        function galerieHtml(p, options) {
            options = options || {};
            var images = imagesDe(p);
            if (!images.length) { return ''; }

            var alt = escapeAttr(p.title || '');

            /* ⚠ PAS de loading="lazy" ici : popup et modale ne sont construits
               QU'À l'ouverture, et leur conteneur vient d'être révélé. Le
               chargement paresseux n'y gagne rien et laisse la vue blanche —
               le navigateur ne juge jamais ces images « visibles ». */
            if (images.length === 1) {
                return '<img src="' + escapeAttr(images[0]) + '" alt="' + alt + '">';
            }

            var slides = images.map(function (src) {
                return '<div class="swiper-slide"><img src="' + escapeAttr(src) + '" alt="' + alt + '"></div>';
            }).join('');

            // La variante voyage sur l'attribut : `initSwipers` est générique et
            // ne connaît pas l'appelant, c'est le balisage qui la renseigne.
            var variante = options.variante === 'galerie' ? 'galerie' : 'media';

            return '<div class="gxmap-swiper" data-gxmap-swiper="' + variante + '">'
                 + '<span class="gxmap-swiper__compte">' + images.length + ' photos</span>'
                 + '<div class="swiper"><div class="swiper-wrapper">' + slides + '</div>'
                 + (options.puces === false ? '' : '<div class="swiper-pagination"></div>')
                 + '<div class="swiper-button-prev"></div><div class="swiper-button-next"></div>'
                 + '</div></div>';
        }

        var swipersVivants = [];

        function detruireSwipers() {
            swipersVivants.forEach(function (s) {
                try { s.destroy(true, true); } catch (e) {}
            });
            swipersVivants = [];
        }

        function initSwipers(racine) {
            if (typeof Swiper === 'undefined') { return; }   // page sans Swiper : le repli suffit

            (racine || document).querySelectorAll('[data-gxmap-swiper]').forEach(function (bloc) {
                if (bloc.__gxPret) { return; }
                var piste = bloc.querySelector('.swiper');
                if (!piste) { return; }
                bloc.__gxPret = true;

                var nb = bloc.querySelectorAll('.swiper-slide').length;
                var estGalerie = bloc.getAttribute('data-gxmap-swiper') === 'galerie';

                var reglages = {
                    pagination: { el: bloc.querySelector('.swiper-pagination'), clickable: true },
                    navigation: {
                        prevEl: bloc.querySelector('.swiper-button-prev'),
                        nextEl: bloc.querySelector('.swiper-button-next')
                    },
                    keyboard: { enabled: true }
                };

                if (estGalerie) {
                    // Quatre vignettes de front sur grand écran, moins à mesure
                    // que la place manque.
                    reglages.slidesPerView = 2;
                    reglages.spaceBetween = 8;
                    reglages.breakpoints = {
                        480:  { slidesPerView: 2, spaceBetween: 8 },
                        768:  { slidesPerView: 3, spaceBetween: 8 },
                        1024: { slidesPerView: 4, spaceBetween: 10 }
                    };
                    // Pas de boucle : Swiper exige au moins deux fois plus de
                    // diapositives que de vues simultanées, ce qu'une galerie de
                    // 5 photos n'atteint pas — elle sauterait à l'affichage.
                    reglages.loop = false;
                    reglages.slidesPerGroup = 1;
                } else {
                    reglages.slidesPerView = 1;
                    reglages.spaceBetween = 0;
                    reglages.loop = nb > 2;
                }

                swipersVivants.push(new Swiper(piste, reglages));
            });
        }

        // Popups et modale passent par le document : un seul observateur.
        if (typeof MutationObserver !== 'undefined') {
            new MutationObserver(function () { initSwipers(document); })
                .observe(document.body, { childList: true, subtree: true });
        }

        /* Carte OpenStreetMap via Leaflet (gratuit, open source, sans clé).
           Les DÉCLARATIONS de fonctions restent au niveau du gestionnaire ;
           seules les instructions de démarrage entrent dans cette fonction. */
        var map = null, markersLayer = null;

        function ouvrirPopupAuSurvol(marker) {
            /* Un seul survol déclenche jusqu'à trois ouvertures (« mouseover »
               de Leaflet, « mouseenter » et « pointerenter » du DOM). Rouvrir
               un popup déjà ouvert le fait reconstruire pour rien : on s'en
               tient là. */
            var ouvrir = function () {
                if (marker.isPopupOpen && marker.isPopupOpen()) { return; }
                marker.openPopup();
            };
            marker.on('mouseover', ouvrir);
            function brancherElement() {
                var element = marker.getElement();
                if (!element || element.dataset.gxHoverPopup === '1') return;
                element.dataset.gxHoverPopup = '1';
                element.addEventListener('mouseenter', ouvrir);
                element.addEventListener('pointerenter', ouvrir);
            }
            marker.on('add', brancherElement);
            brancherElement();
        }

        function demarrerLeaflet() {
            if (map) { return; }   // déjà en place

            // On repart d'un conteneur vide.
            mapEl.innerHTML = '';
            try { delete mapEl._leaflet_id; } catch (e) { mapEl._leaflet_id = undefined; }

            map = L.map(mapEl, {
                center: [(Math.min.apply(null, lats) + Math.max.apply(null, lats)) / 2, (Math.min.apply(null, lngs) + Math.max.apply(null, lngs)) / 2],
                zoom: 8, zoomControl: true, scrollWheelZoom: true
            });
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; <a href="https://openstreetmap.org/copyright">OpenStreetMap</a>' }).addTo(map);
            map.whenReady(function () { map.invalidateSize(); });

            markersLayer = L.layerGroup().addTo(map);
            renderFilteredPoints();

            map.on('popupopen', function (e) {
                var c = e.popup.getElement();
                if (!c) return;
                initSwipers(c);
            });

            /* ── « Voir détails » ────────────────────────────────────────
               Un SEUL écouteur, posé sur le document en capture, plutôt qu'un
               écouteur par bouton à l'ouverture de chaque fiche.

               Pourquoi : Leaflet réécrit le contenu de la fiche à chaque
               `openPopup()`, y compris sur une fiche déjà ouverte
               (`_prepareOpen` → `update` → `_updateContent`). Le survol d'un
               marqueur en déclenchait un second juste après l'ouverture : le
               bouton attaché pendant « popupopen » se retrouvait détaché du
               document, remplacé par une copie neuve sans écouteur. La fiche
               paraissait normale, mais « Voir détails » ne répondait plus.

               La délégation ne dépend plus du cycle de vie de la fiche : le
               bouton affiché est forcément celui qui est cliqué. Même choix
               que la carte des destinations (travel_destination). */
            document.addEventListener('click', function (event) {
                var btn = event.target && event.target.closest
                    ? event.target.closest('.map-popup__detail-btn') : null;
                if (!btn) { return; }

                // Leaflet intercepte les clics dans la fiche : on écoute en
                // capture pour passer avant cette interception.
                event.preventDefault();
                event.stopPropagation();

                var pt = pointsData[parseInt(btn.getAttribute('data-index'), 10)];
                if (pt) { showPlaceModal(pt); }
            }, true);
        }
        var allPoints = points;
        var pointsData = [];
        var activeCategory = 'all';
        var activeRegion = document.getElementById('mapRegionSelect')?.value || 'all';

        function escapeHtml(str) { if (!str) return ''; var d = document.createElement('div'); d.appendChild(document.createTextNode(str)); return d.innerHTML; }
        // Décode les entités (descriptions parfois double-encodées : &lt;p&gt;…)
        function decodeHtml(str) { if (!str) return ''; var t = document.createElement('textarea'); t.innerHTML = str; return t.value; }
        // Texte brut sans balises (pour les aperçus / popups)
        function plainText(str) { if (!str) return ''; var d = document.createElement('div'); d.innerHTML = decodeHtml(str); return (d.textContent || d.innerText || '').replace(/\s+/g, ' ').trim(); }

        function getFilteredPoints() {
            return allPoints.filter(function (p) {
                var catMatch = activeCategory === 'all' || (p.category || 'Autre') === activeCategory;
                var regionMatch = activeRegion === 'all' || (p.region || 'Autre region') === activeRegion;
                return catMatch && regionMatch;
            });
        }

        /* Un point vidéo vient soit de YouTube, soit d'un fichier servi en
           direct. Les deux passent par ce lecteur unique : sans lui, chaque
           endroit qui affiche une vidéo devrait connaître les deux cas. */
        function buildVideoPlayer(p, autoplay) {
            if (!p) return '';

            if (p.video_type === 'file') {
                if (!p.embed_url) return '';
                // playsinline : sans lui, iOS ouvre la vidéo en plein écran
                // et quitte la carte.
                return '<video src="' + escapeAttr(p.embed_url) + '" controls preload="metadata" '
                     + 'playsinline' + (autoplay ? ' autoplay muted' : '')
                     + ' style="width:100%;height:100%;object-fit:cover;background:#000;border:0"></video>';
            }

            var eu = p.embed_url || (p.youtube_id
                ? 'https://www.youtube.com/embed/' + p.youtube_id + (autoplay ? '?autoplay=1' : '?autoplay=0&rel=0')
                : '');
            if (!eu) return '';

            return '<iframe src="' + escapeAttr(eu) + '" frameborder="0" allowfullscreen></iframe>';
        }

        function escapeAttr(v) {
            return String(v == null ? '' : v)
                .replace(/&/g, '&amp;').replace(/"/g, '&quot;')
                .replace(/</g, '&lt;').replace(/>/g, '&gt;');
        }


        /* Média de tête : la vidéo du point, sinon ses photos. Un bien sans
           vidéo montre ainsi toute sa galerie au lieu de sa seule couverture. */
        function buildMediaHtml(p, autoplay) {
            var lecteur = buildVideoPlayer(p, autoplay);
            if (lecteur) return lecteur;

            var galerie = galerieHtml(p, { puces: true });
            if (galerie) { return galerie; }

            if (p.is_property && p.immo && p.immo.cover) {
                return '<img src="' + escapeAttr(p.immo.cover) + '" alt="' + escapeAttr(p.title || '') + '">';
            }
            return '';
        }

        /* Chiffres cles d'un bien, repris a l'identique dans le popup et la
           modale pour que les deux racontent la meme chose. */
        function immoFacts(p) {
            if (!p.is_property || !p.immo) return [];
            var i = p.immo;
            return [
                i.intent, i.type, i.surface,
                i.bedrooms ? i.bedrooms + ' ch.' : null,
                i.bathrooms ? i.bathrooms + ' sdb' : null
            ].filter(Boolean);
        }

        /* Caractéristiques et équipements, comme sur la fiche du gabarit. */
        function immoDetailsHtml(p) {
            if (!p.is_property || !p.immo) { return ''; }
            var i = p.immo;

            var specs = [
                ['Type', i.type], ['Transaction', i.intent], ['Standing', i.standing],
                ['Surface', i.surface], ['Chambres', i.bedrooms], ['Salles de bain', i.bathrooms],
                ['Stationnement', i.parking], ['Capacité', i.capacity ? i.capacity + ' pers.' : null],
                ['Nuitée', i.nightly], ['Quartier', i.area], ['Ville', i.city],
                ['Référence', i.reference]
            ].filter(function (c) { return c[1] !== null && c[1] !== undefined && c[1] !== ''; });

            var h = '';
            if (specs.length) {
                h += '<div class="map-modal__immo-titre">Caractéristiques</div><div class="map-modal__specs">';
                specs.forEach(function (c) {
                    h += '<div class="map-modal__spec"><span class="map-modal__spec-lbl">' + escapeHtml(c[0]) + '</span>'
                       + '<span class="map-modal__spec-val">' + escapeHtml(String(c[1])) + '</span></div>';
                });
                h += '</div>';
            }

            var equip = (i.amenities || []).filter(Boolean);
            if (equip.length) {
                h += '<div class="map-modal__immo-titre">Équipements</div><div class="map-modal__equip">';
                equip.forEach(function (e) { h += '<span>' + escapeHtml(String(e)) + '</span>'; });
                h += '</div>';
            }
            return h;
        }

        /* ------------------------------------------------------------------
           BLOC « DEMANDE DE RÉSERVATION » — EMPRUNTÉ, PAS DUPLIQUÉ

           Le gabarit possède déjà ce bloc (formulaire + calendrier des
           disponibilités), posé dans sa fiche par gx-immo-request et
           gx-immo-calendar. Le recopier ici obligerait à maintenir deux
           formulaires et deux calendriers.

           On DÉPLACE donc le nœud dans la modale à l'ouverture, puis on le
           rend à sa place à la fermeture : le déplacement préserve les
           écouteurs, et le calendrier garde ses périodes.

           Le formulaire lit l'identité du bien sur le panneau du gabarit :
           on l'y inscrit avant, exactement comme le fait un clic sur une carte.
        ------------------------------------------------------------------ */
        var reservationEmpruntee = null;   // { noeud, parent, suivant }

        function emprunterReservation(point) {
            rendreReservation();

            var accueil = document.getElementById('mapModalReservation');
            if (!accueil || !point.is_property) { return; }

            var section = document.querySelector('[data-gxir-section]');
            if (!section) { return; }   // gabarit sans formulaire : rien à emprunter

            var id = String(point.id || '').replace(/^immo-/, '');
            if (!id) { return; }

            // Identité lue par le formulaire ET par le calendrier.
            window.__gxImmoBienCourant = id;
            var panneau = document.querySelector('[data-im-detail]');
            if (panneau) { panneau.setAttribute('data-im-detail-id', id); }

            /* Un formulaire par bien : on repart d'une ardoise propre.
               Sans cela, une demande envoyée pour un bien laissait son accusé
               de réception à la place du formulaire pour TOUS les suivants —
               le visiteur ne pouvait plus rien demander sans recharger. */
            var envoye = section.querySelector('.is-sent') || (section.classList.contains('is-sent') ? section : null);
            if (envoye) { envoye.classList.remove('is-sent'); }
            var erreur = section.querySelector('[data-gxir-erreur]');
            if (erreur) { erreur.classList.remove('is-visible'); }

            reservationEmpruntee = {
                noeud: section,
                parent: section.parentNode,
                suivant: section.nextSibling
            };
            accueil.appendChild(section);
        }

        function rendreReservation() {
            if (!reservationEmpruntee) { return; }
            var e = reservationEmpruntee;
            reservationEmpruntee = null;
            if (e.parent) { e.parent.insertBefore(e.noeud, e.suivant); }
        }

        function buildPopupHtml(p, idx) {
            var media = buildMediaHtml(p, true);
            var h = '<div class="map-popup">';
            if (media) h += '<div class="map-popup__video">' + media + '</div>';
            h += '<div class="map-popup__body"><h4 class="map-popup__title">' + escapeHtml(p.title) + '</h4>';

            if (p.is_property && p.immo) {
                if (p.immo.price) h += '<p class="map-popup__price">' + escapeHtml(p.immo.price) + '</p>';
                var facts = immoFacts(p);
                if (facts.length) h += '<p class="map-popup__desc">' + escapeHtml(facts.join(' \u00b7 ')) + '</p>';
            } else if (p.description) {
                var _pd = plainText(p.description);
                if (_pd) h += '<p class="map-popup__desc">' + escapeHtml(_pd.substring(0, 120)) + (_pd.length > 120 ? '\u2026' : '') + '</p>';
            }

            h += '<button class="map-popup__detail-btn" data-index="' + idx + '">Voir d\u00e9tails</button></div></div>';
            return h;
        }

        function getMarkerIcon(cat, featured, point) {
            var s = getCategoryStyle(cat, point);
            // Points « Mis en avant » : plus grands, anneau doré + étoile
            var size = featured ? 40 : 32;
            var ring = featured ? 'box-shadow:0 0 0 4px rgba(255,193,7,0.45),0 3px 12px rgba(0,0,0,0.5);border:3px solid #FFC107' : 'box-shadow:0 2px 8px rgba(0,0,0,0.4);border:2px solid #fff';
            var star = featured ? '<span style="position:absolute;top:-7px;right:-7px;width:18px;height:18px;border-radius:50%;background:#FFC107;display:flex;align-items:center;justify-content:center;box-shadow:0 1px 4px rgba(0,0,0,0.4);z-index:2"><i class="fas fa-star" style="font-size:9px;color:#fff"></i></span>' : '';
            var categoryIcon = s.image
                ? '<img src="' + escapeHtml(s.image) + '" alt="" style="width:' + Math.round(size * 0.58) + 'px;height:' + Math.round(size * 0.58) + 'px;object-fit:contain">'
                : '<i class="' + escapeHtml(s.icon) + '" style="font-size:' + Math.round(size * 0.44) + 'px;color:#fff"></i>';
            return L.divIcon({
                className: 'map-marker',
                html: '<div style="position:relative;width:' + size + 'px;height:' + size + 'px;border-radius:50%;background:' + s.color + ';display:flex;align-items:center;justify-content:center;' + ring + '">' + star + categoryIcon + '</div>',
                iconSize: [size + 4, size + 4], iconAnchor: [(size + 4) / 2, size + 4]
            });
        }

        function renderFilteredPoints() {
            // Carte pas encore démarrée : rien à redessiner.
            if (!map || !markersLayer) { return; }
            var data = getFilteredPoints();
            markersLayer.clearLayers();
            pointsData = [];
            var bounds = [];
            data.forEach(function (p, idx) {
                pointsData.push(p);
                var m = L.marker([p.latitude, p.longitude], { icon: getMarkerIcon(p.category, p.is_featured, p), zIndexOffset: p.is_featured ? 1000 : 0 }).addTo(markersLayer).bindPopup(buildPopupHtml(p, idx), { maxWidth: 320, className: 'map-popup-wrapper' });
                ouvrirPopupAuSurvol(m);
                m._pointIndex = idx;
                bounds.push([p.latitude, p.longitude]);
            });
            if (bounds.length) map.fitBounds(bounds, { padding: [40, 40], maxZoom: 14 });
            rebuildCategoryFilters();
        }

        function rebuildCategoryFilters() {
            var el = document.getElementById('mapFilters');
            if (!el) return;
            var h = '<button class="map-filter-btn' + (activeCategory === 'all' ? ' active' : '') + '" data-filter="all">Tous</button>';
            var seen = {};
            allPoints.forEach(function (p) {
                var c = p.category || 'Autre';
                if (seen[c]) return;
                seen[c] = true;
                var s = getCategoryStyle(c, p);
                var symbol = s.image
                    ? '<img src="' + escapeHtml(s.image) + '" alt="" style="width:18px;height:18px;object-fit:contain">'
                    : '<i class="' + escapeHtml(s.icon) + '" style="color:' + s.color + '"></i>';
                h += '<button class="map-filter-btn' + (activeCategory === c ? ' active' : '') + '" data-filter="' + escapeHtml(c) + '"><span class="map-filter-btn__icon">' + symbol + '</span><span class="map-filter-btn__label">' + escapeHtml(c) + '</span></button>';
            });
            el.innerHTML = h;
            el.querySelectorAll('.map-filter-btn').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    activeCategory = btn.getAttribute('data-filter');
                    renderFilteredPoints();
                });
            });
        }

        var regionSelect = document.getElementById('mapRegionSelect');
        if (regionSelect) {
            regionSelect.addEventListener('change', function () {
                activeRegion = this.value;
                activeCategory = 'all';
                renderFilteredPoints();
            });
        }

        /* Marqueurs et popups : posés par `demarrerLeaflet`. */

        /* Ouverte ou non : un seul test, parce que l'affichage vaut « flex »
           et non « block ». Trois endroits le demandaient, chacun avec sa
           propre comparaison — l'un d'eux serait resté sur « block ». */
        function modaleOuverte(m) {
            return !!m && m.style.display !== '' && m.style.display !== 'none';
        }

        /* ------------------------------------------------------------------
           LE SITE EST AFFICHÉ DANS UNE IFRAME SANS DÉFILEMENT PROPRE

           Sa hauteur suit celle du contenu : `position:fixed` s'ancre donc au
           DOCUMENT entier, pas à l'écran. La modale se centrait au milieu de
           toute la page — mesuré à -1 440 px après 1 500 px de défilement,
           c'est-à-dire nulle part.

           Le pont parent-enfant (embed/partials/child-bridge) sait replacer un
           calque sur la bande réellement visible ; encore faut-il l'en
           informer. Hors iframe, personne n'écoute et le `position:fixed`
           d'origine s'applique tel quel.
        ------------------------------------------------------------------ */
        function signalerCalque(nom, element) {
            try {
                window.dispatchEvent(new CustomEvent(nom, { detail: { element: element } }));
            } catch (e) { /* sans CustomEvent : la modale reste utilisable */ }
        }

        function showPlaceModal(point) {
            var modal = document.getElementById('mapDetailModal');
            var mc = document.getElementById('mapModalMeta');
            if (!modal || !mc) return;

            /* ------------------------------------------------------------------
               LE MODAL DOIT VIVRE À LA RACINE DU DOCUMENT

               Les sections du site sont animées : un ancêtre porte un
               `transform`, ce qui a DEUX conséquences pour un enfant en
               `position:fixed` —
                 • il crée un contexte d'empilement, donc le z-index du modal
                   (99999) ne se compare plus au header global (10060) mais
                   reste prisonnier de la section ;
                 • le `fixed` se cale sur cet ancêtre au lieu de la fenêtre,
                   et le contenu remonte sous le header (mesuré à -10 px).

               Le déplacer une fois sous <body> règle les deux d'un coup, sans
               dépendre du z-index de la charte globale.
            ------------------------------------------------------------------ */
            if (modal.parentElement !== document.body) {
                document.body.appendChild(modal);
            }

            // Les carrousels de la fiche précédente partent AVANT toute
            // reconstruction : les détruire en cours de route emporterait ceux
            // qu'on vient de créer (le média principal, posé juste après).
            detruireSwipers();

            document.getElementById('map-modal-title').textContent = point.title || 'D\u00e9tails';
            var ve = document.getElementById('mapModalVideo');
            if (ve) { ve.innerHTML = buildMediaHtml(point, false); }
            var de = modal.querySelector('.map-modal__description');
            // Rendu HTML décodé (jamais de balises visibles type "<p>…</p>")
            de.innerHTML = decodeHtml(point.description || '');
            var mh = '';
            // Un bien met en avant son prix et ses caracteristiques ; le
            // reste (categorie, adresse, region) suit comme tout point.
            if (point.is_property && point.immo) {
                if (point.immo.price) mh += '<span class="map-modal__tag">' + escapeHtml(point.immo.price) + '</span>';
                immoFacts(point).forEach(function (f) {
                    mh += '<span class="map-modal__meta-item">' + escapeHtml(f) + '</span>';
                });
                if (point.immo.reference) mh += '<span class="map-modal__meta-item">R\u00e9f. ' + escapeHtml(point.immo.reference) + '</span>';
            }
            if (point.category) mh += '<span class="map-modal__tag">' + escapeHtml(point.category) + '</span>';
            if (point.adresse) mh += '<span class="map-modal__tag">' + escapeHtml(point.adresse) + '</span>';
            if (point.region) mh += '<span class="map-modal__meta-item">&#9906; ' + escapeHtml(point.region) + '</span>';
            if (point.contact_person) mh += '<span class="map-modal__meta-item"><i class="fas fa-user me-1" aria-hidden="true"></i>' + escapeHtml(point.contact_person) + '</span>';
            if (point.contact_phone) {
                var phoneHref = point.contact_phone.replace(/[^0-9+().,;*#]/g, '');
                mh += '<a class="map-modal__meta-item" href="tel:' + escapeHtml(phoneHref) + '"><i class="fas fa-phone me-1" aria-hidden="true"></i>' + escapeHtml(point.contact_phone) + '</a>';
            }
            if (point.contact_email) mh += '<a class="map-modal__meta-item" href="mailto:' + encodeURIComponent(point.contact_email) + '"><i class="fas fa-envelope me-1" aria-hidden="true"></i>' + escapeHtml(point.contact_email) + '</a>';
            mc.innerHTML = mh;
            var ie = document.getElementById('mapModalImmo');
            if (ie) { ie.innerHTML = immoDetailsHtml(point); }
            emprunterReservation(point);

            var ge = document.getElementById('mapModalGallery');
            ge.innerHTML = galerieHtml(point, { puces: true, variante: 'galerie' });
            // Réseaux sociaux (affichés seulement s'ils existent)
            var se = document.getElementById('mapModalSocials');
            if (se) {
                se.innerHTML = '';
                if (point.socials && point.socials.length) {
                    point.socials.forEach(function (s) {
                        if (!s || !s.url) return;
                        var a = document.createElement('a');
                        a.href = s.url; a.target = '_blank'; a.rel = 'noopener';
                        a.className = 'map-modal__social';
                        a.title = s.label || '';
                        a.setAttribute('aria-label', s.label || 'Lien');
                        a.innerHTML = '<i class="' + (s.icon || 'fas fa-link') + '"></i>';
                        se.appendChild(a);
                    });
                    se.style.display = se.children.length ? 'flex' : 'none';
                } else {
                    se.style.display = 'none';
                }
            }
            var wl = document.getElementById('mapModalWebsite');
            if (point.website) { wl.href = point.website; wl.style.display = 'inline-flex'; } else { wl.style.display = 'none'; }
            modal.style.display = 'flex';
            document.body.style.overflow = 'hidden';

            /* APRÈS l'affichage : le pont lit `offsetParent` pour convertir
               l'offset de la bande visible dans le repère de l'enveloppe, et
               un élément encore en `display:none` n'en a pas — le panneau se
               poserait alors la hauteur de l'en-tête trop bas. */
            signalerCalque('gx:overlay-open', modal);

            // ⚠ APRÈS l'affichage seulement : initialisé pendant que la modale
            // est encore masquée, Swiper mesure 0 et n'applique jamais ses
            // classes d'état ni ses positions — les photos restent figées.
            initSwipers(modal);
        }

        function closePlaceModal() {
            var modal = document.getElementById('mapDetailModal');
            if (!modal) return;
            // Le bloc réservation appartient à la fiche du gabarit : il doit y
            // retourner, sinon celle-ci se retrouverait sans formulaire.
            rendreReservation();

            /* ⚠ AVANT de masquer, et l'ordre n'est pas indifférent : à la
               fermeture, le pont REND l'attribut style capturé à l'ouverture —
               c'est-à-dire « display: flex ». Masquer d'abord, signaler
               ensuite, et la modale se rouvrait toute seule. */
            signalerCalque('gx:overlay-close', modal);

            modal.style.display = 'none';
            document.body.style.overflow = '';
        }

        // Carte OpenStreetMap (Leaflet) d'emblée.
        demarrerLeaflet();

        document.getElementById('mapModalClose').addEventListener('click', closePlaceModal);
        document.getElementById('mapModalBackdrop').addEventListener('click', closePlaceModal);
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && modaleOuverte(document.getElementById('mapDetailModal'))) { closePlaceModal(); }
        });
    });
    </script>
@endif
