<?php

/*
|--------------------------------------------------------------------------
| Espace « particulier » — réglages
|--------------------------------------------------------------------------
| Tout ce qui est listé ici est lu par le paquet ; rien n'est codé en dur
| dans les contrôleurs ou les vues.
*/

return [

    // Disque de stockage des fichiers envoyés (photos, couvertures, vidéos).
    'disk' => env('INDIVIDUALS_DISK', 'public'),

    // Durée de validité du lien de vérification d'e-mail (minutes).
    'verification_expire' => (int) env('INDIVIDUALS_VERIFY_EXPIRE', 60),

    /*
    | Types de compte. Seuls ceux marqués `available` peuvent être choisis ;
    | les autres sont affichés « bientôt » et refusés par la validation.
    | `role` = rôle spatie qui porte le type de compte (aucune permission).
    */
    'account_types' => [
        'individual' => [
            'label' => 'Particulier',
            'description' => 'Votre espace personnel : profil public, blog, photos et vidéos.',
            'icon' => 'fa-user',
            'available' => true,
            'role' => 'individual',
        ],
        'business' => [
            'label' => 'Entreprise',
            'description' => 'Site, carte, boutique et outils marketing pour votre établissement.',
            'icon' => 'fa-store',
            'available' => true,
            'role' => 'business',
        ],
        'organization' => [
            'label' => 'Organisation',
            'description' => 'Office de tourisme, association, collectivité.',
            'icon' => 'fa-landmark',
            'available' => false,
            'role' => null,
        ],
        'professional' => [
            'label' => 'Professionnel',
            'description' => 'Guide, photographe, créateur de contenu.',
            'icon' => 'fa-briefcase',
            'available' => false,
            'role' => null,
        ],
    ],

    // « Comment avez-vous connu Go Exploria ? »
    'discovery_sources' => [
        'social_media' => 'Réseaux sociaux (Facebook, Instagram, TikTok, LinkedIn…)',
        'search_engine' => 'Moteur de recherche (Google, Bing…)',
        'youtube' => 'YouTube',
        'friends_family' => 'Amis ou famille',
        'recommendation' => 'Quelqu\'un m\'a recommandé Go Exploria',
        'website_blog' => 'Site web ou blog',
        'advertisement' => 'Publicité',
        'other' => 'Autre',
    ],

    // Paramètres de campagne conservés depuis la première visite.
    'utm_keys' => ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'ref'],

    // Catégories des articles (et filtres de l'annuaire).
    'categories' => [
        'voyage' => 'Voyage',
        'destinations' => 'Destinations',
        'nature' => 'Nature & plein air',
        'gastronomie' => 'Gastronomie',
        'culture' => 'Culture & patrimoine',
        'photographie' => 'Photographie',
        'aventure' => 'Aventure',
        'conseils' => 'Conseils pratiques',
        'evenements' => 'Événements',
        'autre' => 'Autre',
    ],

    'social_networks' => [
        'facebook' => 'Facebook',
        'instagram' => 'Instagram',
        'tiktok' => 'TikTok',
        'youtube' => 'YouTube',
        'linkedin' => 'LinkedIn',
        'x' => 'X (Twitter)',
    ],

    'notification_defaults' => [
        'contact_messages' => true,
        'platform_news' => false,
        'monthly_stats' => false,
    ],

    // Limites d'envoi (kilo-octets).
    'limits' => [
        'image_kb' => 8192,
        'avatar_kb' => 4096,
        'video_kb' => 102400,
        'images_per_upload' => 20,
    ],

    'per_page' => [
        'directory' => 12,
        'dashboard' => 15,
        'public' => 9,
    ],
];
