<?php

use Illuminate\Support\Facades\Route;
use Vendor\Cms\Controllers\Web\PublicPageController;
use Vendor\Cms\Controllers\Web\GalleryController;
use Vendor\Cms\Controllers\Web\WebThemeController;

/*
|--------------------------------------------------------------------------
| Routes publiques (frontend) avec préfixe /company/{etablissementId}
|--------------------------------------------------------------------------
*/
Route::middleware(['web'])->group(function () {
    /* « Go Exploria My Tube » — anciennement /chaine-videos.
       Les NOMS de route ne changent pas : tout le site passe par
       route('cms.videos.channel'), rien d'autre n'est à reprendre.
       L'ancienne adresse est indexée (robots: index, follow) : elle est
       conservée en redirection permanente plutôt que supprimée. */
    Route::get('/go-my-tube', [WebThemeController::class, 'globalVideoChannel'])->name('cms.videos.channel');
    Route::get('/go-my-tube/search', [WebThemeController::class, 'globalVideoSearch'])->name('cms.videos.search');
    /* Page d'une vidéo. Déclarée APRÈS /go-my-tube/search, que ce motif
       avalerait sinon ; la contrainte le garantit en plus de l'ordre. */
    Route::get('/go-my-tube/{video}', [WebThemeController::class, 'globalVideoShow'])
        ->where('video', '(?!search$)[A-Za-z0-9_-]+')
        ->name('cms.videos.show');
    Route::permanentRedirect('/chaine-videos', '/go-my-tube');

    // Section « Établissements liés » des pages d'activité et de destination :
    // recherche, filtre et suite de la liste.
    Route::get('/etablissements-lies/{contexte}/{id}', \Vendor\Cms\Controllers\Web\EtablissementsLiesController::class)
        ->whereNumber('id')->where('contexte', '[a-z]+')
        ->middleware('throttle:120,1')->name('cms.etablissements-lies');
    Route::permanentRedirect('/chaine-videos/search', '/go-my-tube/search');
    Route::get('/achat', [PublicPageController::class, 'checkout'])->name('cms.checkout');
    Route::post('/achat', [PublicPageController::class, 'submitCheckout'])->middleware('throttle:formulaires-publics')->name('cms.checkout.submit');
    // Confirmation d'achat. La référence est celle du PANIER : elle est commune
    // aux commandes créées pour chaque établissement représenté dans le panier.
    Route::get('/achat/confirmation/{reference}', [PublicPageController::class, 'checkoutSuccess'])
        ->where('reference', 'CMD-[A-Za-z0-9\-]+')
        ->name('cms.checkout.success');

    // Redirection de la racine vers le premier établissement
    // Route::get('/', function () {
    //     $etablissement = \App\Models\Etablissement::first();
    //     if ($etablissement) {
    //         return redirect()->route('cms.company.home', ['etablissementId' => $etablissement->id]);
    //     }
    //     abort(404, 'Aucun établissement trouvé');
    // });
    
    // ============================================
    // Routes avec préfixe /company/{etablissementId}
    // ============================================
    // SiteEtablissementActif : site désactivé dans l'admin ⇒ « indisponible ».
    Route::prefix('/company/{etablissementId}')->name('cms.company.')
        ->middleware(\Vendor\Cms\Middleware\SiteEtablissementActif::class)
        ->group(function () {

        // ── Sites multilingues (étape 1) : /company/{id}/{langue}/... ──
        // Même rendu que les adresses sans préfixe (langue principale).
        // Déclaré EN TÊTE : `/{slug}` (accueil SEO, plus bas) avalerait `/en`.
        // LangueSite retire le paramètre `langue` : les actions gardent leur
        // signature. Langue principale préfixée → 301 ; non publiée → 302
        // vers la langue principale.
        Route::prefix('/{langue}')->name('langue.')
            ->where(['langue' => \Vendor\Cms\Support\LanguesSite::motif()])
            ->middleware(\Vendor\Cms\Middleware\LangueSite::class)
            ->group(function () {
                Route::get('/', [WebThemeController::class, 'home'])->name('home');
                Route::get('/site', [WebThemeController::class, 'platformSite'])->name('site');
                Route::get('/embed', [WebThemeController::class, 'embed'])->name('embed');
                Route::get('/page/{slug}', [WebThemeController::class, 'showPage'])->name('page');
                Route::get('/page/{slug}/embed', [WebThemeController::class, 'embedPage'])->name('page.embed');
                Route::get('/page/{slug}/{siteSlug}', [WebThemeController::class, 'showPage'])
                    ->where('siteSlug', '[A-Za-z0-9\-]+')
                    ->name('page.slug');
                // Accueil à l'adresse SEO : /company/{id}/en/{slug-entreprise}.
                // En DERNIER dans le groupe ; les segments réservés (produits,
                // contact…) n'ont pas d'adresse par langue.
                Route::get('/{slug}', [WebThemeController::class, 'home'])
                    ->where('slug', '(?!(?:' . \Vendor\Cms\Support\LanguesSite::ROUTES_INTERNES . ')$)[A-Za-z0-9\-]+')
                    ->name('home.slug');
            });

        // Page d'accueil - ACCEPTE LE PARAMETRE GET preview_theme
        Route::get('/', [WebThemeController::class, 'home'])->name('home');

        // ── Affichage du site établissement DANS GoExploria Business ──
        // Shell plateforme : Header GoExploria + iframe (site isolé) + Footer.
        Route::get('/site', [WebThemeController::class, 'platformSite'])->name('site');
        // Contenu de l'iframe : le site rendu en mode « embarqué » (sans chrome
        // plateforme, avec pont de hauteur). Sert de `src` à l'iframe du shell.
        Route::get('/embed', [WebThemeController::class, 'embed'])->name('embed');

        // Pages dynamiques - ACCEPTE LE PARAMETRE GET preview_theme
        Route::get('/page/{slug}', [WebThemeController::class, 'showPage'])->name('page');
        // Contenu de l'iframe du shell pour une page personnalisée.
        Route::get('/page/{slug}/embed', [WebThemeController::class, 'embedPage'])->name('page.embed');
        // URL SEO d'une page : /company/{id}/page/{slug}/{slug-entreprise}.
        // Le slug de l'entreprise est informatif (comme /company/{id}/{slug}) ;
        // à déclarer APRÈS /embed, qui doit garder la priorité.
        Route::get('/page/{slug}/{siteSlug}', [WebThemeController::class, 'showPage'])
            ->where('siteSlug', '[A-Za-z0-9\-]+')
            ->name('page.slug');

        // Details des articles de blog publics
        Route::get('/blog/{slug}', [WebThemeController::class, 'showBlogPost'])->name('blog.show');
        
        // Sitemap et robots
        Route::get('/sitemap.xml', [WebThemeController::class, 'sitemap'])->name('sitemap');
        Route::get('/robots.txt', [WebThemeController::class, 'robots'])->name('robots');
        
        // Routes de prévisualisation
        Route::get('/preview/theme/{id}', [WebThemeController::class, 'publicPreview'])->name('preview.theme');
        Route::get('/preview/theme/{themeId}/page/{pageId}', [WebThemeController::class, 'previewPage'])->name('preview.page');
        Route::get('/preview/theme/{id}/quick', [WebThemeController::class, 'quickPreview'])->name('preview.quick');
        Route::get('/preview', [WebThemeController::class, 'preview'])->name('preview');
        
        // Routes des thèmes
        Route::get('/themes', [WebThemeController::class, 'index'])->name('themes.index');
        Route::get('/themes/{id}', [WebThemeController::class, 'show'])->name('themes.show');

        Route::get('/themes/{id}/download', [WebThemeController::class, 'download'])->name('themes.download');
        
        // API
        Route::get('/api/pages', [PublicPageController::class, 'getPages'])->name('api.pages');
        Route::get('/api/pages/{slug}', [PublicPageController::class, 'getPageBySlug'])->name('api.page');
        
        // Recherche
        Route::get('/search', [PublicPageController::class, 'search'])->name('search');
        Route::get('/search/ajax', [PublicPageController::class, 'searchAjax'])->name('search.ajax');
        Route::get('/videos/search', [PublicPageController::class, 'videoSearch'])->name('videos.search');
        
        // Contact
        Route::get('/contact', [PublicPageController::class, 'contact'])->name('contact');
        Route::post('/contact/send', [PublicPageController::class, 'sendContact'])->middleware('throttle:formulaires-publics')->name('contact.send');
        // Demande de reservation ou de visite envoyee depuis la fiche d'un
        // bien du template immobilier. Recue par le site, suivie dans
        // l'onglet « Immobilier » de l'espace entreprise.
        Route::post('/immobilier/demande', [PublicPageController::class, 'submitPropertyRequest'])->middleware('throttle:formulaires-publics')
            ->name('immobilier.demande');

        // Nuits deja prises d'un bien : le calendrier de la fiche les grise.
        Route::get('/immobilier/disponibilites/{propertyId}', [PublicPageController::class, 'propertyAvailability'])
            ->name('immobilier.disponibilites');

        // Page specifique Chaine videos
        Route::get('/chaine-videos', [WebThemeController::class, 'videoChannel'])->name('videos.channel');
        
        // Newsletter
        Route::post('/newsletter/subscribe', [PublicPageController::class, 'subscribeNewsletter'])->name('newsletter.subscribe');
        Route::get('/newsletter/unsubscribe/{token}', [PublicPageController::class, 'unsubscribeNewsletter'])->name('newsletter.unsubscribe');
        // Infolettre des gabarits (data-gx-newsletter) : abonné du Mail
        // marketing de l'établissement. Appelé par le pont gx-newsletter.
        Route::post('/infolettre', [PublicPageController::class, 'subscribeTemplateNewsletter'])->middleware('throttle:formulaires-publics')->name('infolettre');
        
        // Mot de passe
        Route::post('/page/check-password', [PublicPageController::class, 'checkPassword'])->name('page.check-password');
        
        // Nettoyer la prévisualisation
        Route::get('/clear-preview', [WebThemeController::class, 'clearPreview'])->name('clear-preview');

        // Boutique. À déclarer AVANT la route fourre-tout `/{slug}` ci-dessous,
        // qui avalerait sinon « /produits ».
        Route::get('/produits', [PublicPageController::class, 'products'])->name('products');
        // JSON des outils de boutique des gabarits (gx-shop-tools) :
        // suggestions de la recherche et fiches des favoris.
        Route::get('/produits/suggestions', [PublicPageController::class, 'productsSuggest'])
            ->name('products.suggest');
        Route::get('/produits/lot', [PublicPageController::class, 'productsBatch'])
            ->name('products.batch');
        Route::get('/produits/{productId}', [PublicPageController::class, 'productShow'])
            ->where('productId', '[0-9]+')
            ->name('products.show');

        // Achat isolé par établissement (panier session ss établissement)
        Route::get('/achat', [PublicPageController::class, 'companyCheckout'])->name('checkout');
        Route::post('/achat', [PublicPageController::class, 'submitCheckout'])->middleware('throttle:formulaires-publics')->name('checkout.submit');

        // URL SEO: /company/{etablissementId}/{slug}
        // Le slug est informatif; le rendu reste celui de la page d'accueil.
        Route::get('/{slug}', [WebThemeController::class, 'home'])->name('home.slug');

        // Route pour l'affichage du thème en iframe (sans layout parent)
        // Route::get('/preview/iframe/{themeId?}/{slug?}', [App\Http\Controllers\ThemeIframeController::class, 'show'])
        //  ->name('cms.company.theme.iframe');
    });
    
    // Route pour les assets des thèmes (en dehors du préfixe company)
    Route::get('/themes/{etablissementId}/{themeSlug}/assets/{path}', [WebThemeController::class, 'asset'])
    ->where('path', '.*')
    ->name('cms.theme.asset');
    

// Routes API
Route::prefix('api/cms')->middleware(['web'])->group(function () {

    Route::prefix('company/{etablissementId}')->name('cms.api.')
        ->middleware(\Vendor\Cms\Middleware\SiteEtablissementActif::class)
        ->group(function () {
        Route::get('/pages', [PublicPageController::class, 'getPagesApi'])->name('pages');
        Route::get('/pages/{slug}', [PublicPageController::class, 'getPageApi'])->name('page');
        Route::get('/search', [PublicPageController::class, 'searchApi'])->name('search');

        // Galeries photos/videos filtrables (Lot 2/5).
        Route::get('/galleries/media', [GalleryController::class, 'media'])->name('galleries.media');
        Route::get('/galleries/filters', [GalleryController::class, 'filters'])->name('galleries.filters');

        Route::post('/newsletter/subscribe', [PublicPageController::class, 'subscribeApi'])->middleware('throttle:formulaires-publics')->name('newsletter.subscribe');
        Route::post('/contact', [PublicPageController::class, 'contactApi'])->middleware('throttle:formulaires-publics')->name('contact');
    });

    Route::post('/subscribe', [PublicPageController::class, 'subscribeApi'])->middleware('throttle:formulaires-publics')->name('cms.newsletter.subscribe');
});


// routes/web.php
Route::get('/theme-iframe/{etablissementId}/{slug?}', function($etablissementId, $slug = 'home') {
    $etablissement = App\Models\Etablissement::findOrFail($etablissementId);
    
    // Récupérer le thème actif
    $theme = $etablissement->themes()
        ->wherePivot('is_active', true)
        ->first();
    
    if (!$theme) {
        return "Aucun thème actif";
    }
    
    // Chemin du thème
    $themePath = storage_path("app/public/cms/themes/{$theme->slug}");
    
    // Récupérer la page
    $page = Vendor\Cms\Models\Page::where('etablissement_id', $etablissement->id)
        ->where('slug', $slug)
        ->where('status', 'published')
        ->first();
    
    // Enregistrer le namespace du thème
    Illuminate\Support\Facades\View::addNamespace('theme', $themePath);
    
    // Rendre le thème
    return view('theme::layout', [
        'page' => $page,
        'content' => $page->content ?? '',
        'etablissement' => $etablissement,
        'settings' => [],
        'menu' => []
    ]);
})->name('theme.iframe');



});



// Webhook
Route::post('/webhook/cms/{token}', [PublicPageController::class, 'webhook'])->name('cms.webhook');


