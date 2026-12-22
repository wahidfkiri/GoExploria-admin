<?php

namespace App\Support;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Les pages du site, pour la barre de recherche.
 *
 * Chercher « my tube » ou « panier » ne donnait rien : la recherche ne
 * connaissait que les destinations, les établissements, les activités et
 * les catégories. Les pages du site lui-même n'étaient nulle part.
 *
 * ⚠ La liste est écrite à la main, PAS déduite de la table de routage.
 * Celle-ci contient aussi des pages de test, des sitemaps, des points
 * d'entrée d'authentification et des écrans internes : les proposer à un
 * visiteur n'aurait aucun sens. Chaque entrée est en revanche vérifiée par
 * `Route::has`, donc une route renommée ou retirée fait disparaître la
 * ligne au lieu de produire un lien mort.
 */
class PagesDuSite
{
    /**
     * nom    : ce que le visiteur lit.
     * route  : le nom de route, seule source de l'adresse.
     * mots   : synonymes et mots-clés, pour être trouvé sans le nom exact.
     * resume : la ligne sous le nom.
     */
    protected const PAGES = [
        ['route' => 'accueil',               'nom' => 'Accueil',                     'mots' => 'accueil home page principale demarrage',        'resume' => "Page d'accueil du site"],
        ['route' => 'cms.videos.channel',    'nom' => 'Go Exploria My Tube',         'mots' => 'my tube mytube chaine videos video youtube',     'resume' => 'Toutes les vidéos des établissements et des destinations'],
        ['route' => 'destinations.index',    'nom' => 'Destinations',                'mots' => 'destinations voyage lieux villes pays regions',  'resume' => 'Toutes les destinations'],
        ['route' => 'categories.index',      'nom' => 'Catégories',                  'mots' => 'categories rubriques themes',                   'resume' => 'Les catégories d’activités'],
        ['route' => 'geo-map.index',         'nom' => 'Carte interactive',           'mots' => 'carte map geo plan interactive localisation',   'resume' => 'Explorer la carte'],
        ['route' => 'forfaits-voyages',      'nom' => 'Forfaits voyages',            'mots' => 'forfaits voyages sejours packages offres',      'resume' => 'Les forfaits et séjours'],
        ['route' => 'business-tourism',      'nom' => 'Business Tourisme',           'mots' => 'business tourisme entreprise affaires',          'resume' => 'Le tourisme d’affaires'],
        ['route' => 'evenement-vedette',     'nom' => 'Événements en vedette',       'mots' => 'evenements evenement vedette agenda sorties',   'resume' => 'Les événements mis en avant'],
        ['route' => 'espace-photos',         'nom' => 'Espace photos',               'mots' => 'photos images galerie espace medias',            'resume' => 'La galerie de photos'],
        ['route' => 'avis-clients',          'nom' => 'Avis clients',                'mots' => 'avis clients temoignages notes commentaires',   'resume' => 'Ce que disent les clients'],
        ['route' => 'devis',                 'nom' => 'Plans partenaires',           'mots' => 'plans partenaires devis tarifs abonnement prix', 'resume' => 'Devenir partenaire'],
        ['route' => 'valeurs',               'nom' => 'Nos valeurs',                 'mots' => 'valeurs info go a propos qui sommes nous',       'resume' => 'Qui nous sommes'],
        ['route' => 'contact',               'nom' => 'Contact',                     'mots' => 'contact nous ecrire message joindre support',   'resume' => 'Nous écrire'],
        ['route' => 'mon-compte',            'nom' => 'Mon compte',                  'mots' => 'compte connexion inscription activer profil',   'resume' => 'Activer ou gérer son compte'],
        ['route' => 'favoris',               'nom' => 'Mes favoris',                 'mots' => 'favoris coups de coeur enregistres',             'resume' => 'Ce que vous avez mis de côté'],
        ['route' => 'panier',                'nom' => 'Panier',                      'mots' => 'panier achats commande caddie',                 'resume' => 'Votre panier'],
        ['route' => 'privacy.policy',        'nom' => 'Politique de confidentialité','mots' => 'confidentialite vie privee donnees rgpd',        'resume' => 'Comment vos données sont traitées'],
        ['route' => 'terms.conditions',      'nom' => 'Termes et conditions',        'mots' => 'termes conditions cgu cgv mentions legales',     'resume' => 'Les conditions d’utilisation'],
    ];

    /**
     * Les pages retenues pour un terme de recherche.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function chercher(?string $terme, int $limite = 5): array
    {
        $terme = trim((string) $terme);

        if ($terme === '') {
            return [];
        }

        $aiguille = static::normaliser($terme);

        if ($aiguille === '') {
            return [];
        }

        $trouvees = [];

        foreach (static::PAGES as $page) {
            /* Une route absente ou renommée fait disparaître la ligne : mieux
               vaut une page de moins qu'un lien mort. */
            if (! Route::has($page['route'])) {
                continue;
            }

            try {
                $adresse = route($page['route'], [], false);
            } catch (\Throwable $e) {
                continue;
            }

            $botte = static::normaliser(implode(' ', [
                $page['nom'],
                $page['mots'],
                $page['resume'],
                $adresse,
            ]));

            if (! str_contains($botte, $aiguille)) {
                continue;
            }

            $slug = trim((string) $adresse, '/');

            $trouvees[] = [
                'id' => 'page-' . ($slug !== '' ? $slug : 'accueil'),
                'type' => 'page',
                'name' => $page['nom'],
                'slug' => $slug,
                'path' => $slug,
                'url' => $adresse !== '' ? $adresse : '/',
                'description' => $page['resume'],
                /* Le script du navigateur écarte tout ce qui n'est pas
                   explicitement actif : sans ce drapeau, aucune page ne
                   s'afficherait. */
                'is_active' => true,
                'image_url' => null,
            ];

            if (count($trouvees) >= $limite) {
                break;
            }
        }

        return $trouvees;
    }

    /** Sans accents, en minuscules — « Catégories » doit sortir sur « categ ». */
    protected static function normaliser(string $valeur): string
    {
        return Str::lower(Str::ascii($valeur));
    }
}
