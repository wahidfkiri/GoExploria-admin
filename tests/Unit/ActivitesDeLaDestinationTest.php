<?php

namespace Tests\Unit;

use Tests\TestCase;
use Vendor\Cms\Support\TemplateActivities;
use Vendor\TravelDestination\Support\DestinationDefaultPage;

/**
 * La section « Activités à découvrir » d'une page de destination.
 *
 * ─────────────────────────────────────────────────────────────────────────
 * CE QUI SE JOUE ICI : UNE SECTION QUI MENTAIT
 * ─────────────────────────────────────────────────────────────────────────
 * Elle annonçait « Activités à découvrir » et montrait les six activités de
 * la maquette — « Randonnée au Massif », à Petite-Rivière-Saint-François —
 * sur TOUTES les destinations, Gaspésie comprise.
 *
 * Le gabarit porte maintenant les repères que TemplateActivities sait
 * remplir, et les pages enregistrées avant eux les reçoivent au rendu
 * (DestinationDefaultPage::avecActivites). Ces tests tiennent le balisage ;
 * le remplissage, lui, passe par les pivots `activity_<niveau>` et demande
 * la base.
 */
class ActivitesDeLaDestinationTest extends TestCase
{
    private function page(string $grille = '<div class="card-grid cols-4 reveal-stagger">'): string
    {
        return '<div class="gx-dest-tpl"><section class="highlights destination-activities" id="activites">'
            . '<div class="container">' . $grille
            . '<article class="poi-card reveal">'
            . '<div class="poi-media"><img src="https://exemple.test/1.jpg" alt="Randonnée" loading="lazy">'
            . '<span class="poi-badge">Plein air</span></div>'
            . '<div class="poi-body"><h3>Randonnée au Massif</h3>'
            . '<p class="poi-desc">Sentiers panoramiques.</p>'
            . '<div class="poi-foot"><a href="#">Découvrir</a></div></div>'
            . '</article></div></section></div>';
    }

    public function test_la_grille_recoit_ses_reperes_au_rendu(): void
    {
        $marquee = DestinationDefaultPage::avecActivites($this->page());

        $this->assertStringContainsString('data-gx-activities data-gx-activities-limit="8"', $marquee);
        $this->assertStringContainsString('<article class="poi-card reveal" data-gx-activity>', $marquee);
        $this->assertStringContainsString('<img data-gx-field="image"', $marquee);
        $this->assertStringContainsString('<span class="poi-badge" data-gx-field="category">', $marquee);
        $this->assertStringContainsString('<h3 data-gx-field="name">', $marquee);
        $this->assertStringContainsString('<p class="poi-desc" data-gx-field="desc">', $marquee);
        $this->assertStringContainsString('<a href="#" data-gx-field="link">', $marquee);
    }

    public function test_une_page_deja_marquee_n_est_pas_retouchee(): void
    {
        $page = DestinationDefaultPage::avecActivites($this->page());

        $this->assertSame($page, DestinationDefaultPage::avecActivites($page));
    }

    public function test_une_section_remaniee_est_laissee_entiere(): void
    {
        /* ⚠ Des cartes balisées dans une grille qui ne l'est pas, le
           remplissage ne saurait qu'en faire : on préfère la section
           d'exemple entière à une section à moitié balisée. */
        $page = $this->page('<div class="ma-grille-a-moi">');

        $this->assertSame($page, DestinationDefaultPage::avecActivites($page));
    }

    public function test_le_gabarit_livre_porte_deja_les_reperes(): void
    {
        // Une page neuve doit naître dynamique : rien à rattraper pour elle.
        $gabarit = (string) @file_get_contents(DestinationDefaultPage::stubPath());

        $this->assertNotSame('', $gabarit);
        $this->assertStringContainsString('data-gx-activities data-gx-activities-limit="8"', $gabarit);
        $this->assertStringContainsString('data-gx-activity>', $gabarit);
    }

    /* ─────────────── L'hydratation, ses sorties immédiates ─────────────── */

    public function test_une_page_sans_grille_n_est_pas_lue(): void
    {
        /* ⚠ La plupart des pages n'ont pas la grille : elles ne doivent
           coûter ni requête ni analyse. La sortie est prise avant toute
           lecture de la base — ce test tourne sans connexion. */
        $html = '<div class="gx-dest-tpl"><section id="hebergements"></section></div>';

        $this->assertSame($html, TemplateActivities::hydrateDestination($html, 'ville', 12));
    }

    public function test_un_niveau_inconnu_laisse_la_page_telle_quelle(): void
    {
        $html = '<div data-gx-activities><div data-gx-activity></div></div>';

        $this->assertSame($html, TemplateActivities::hydrateDestination($html, 'galaxie', 12));
        $this->assertSame($html, TemplateActivities::hydrateDestination($html, 'ville', null));
    }

    public function test_le_site_nomme_les_villes_city(): void
    {
        /* Le site public écrit « city » dans ses URL, la table dit « villes »
           et le pivot `activity_city` / `ville_id`. Sans cette traduction,
           la page d'une ville sortait par « niveau inconnu » et gardait sa
           maquette. */
        $this->assertSame('ville', (new \ReflectionClass(TemplateActivities::class))
            ->getConstant('TYPES_SITE')['city']);
    }
}
