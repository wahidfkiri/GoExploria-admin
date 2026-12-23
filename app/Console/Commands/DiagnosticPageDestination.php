<?php

namespace App\Console\Commands;

use App\Models\Page;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Pourquoi la page d'une destination n'est-elle pas la même dans l'admin et
 * sur le site ? Diagnostic PAR IDENTIFIANT de destination.
 *
 *   php artisan destinations:diagnostic-page regions 53
 *
 * ⚠ Le même fichier existe dans les DEUX projets (admin et front). Lancez la
 * commande dans chacun et comparez les empreintes « lue » : si elles
 * diffèrent, les deux applications ne lisent pas le même contenu (le plus
 * souvent : dépôt de fichiers différent, CONTENUS_RACINE absent d'un .env).
 * Lecture seule : rien n'est modifié.
 */
class DiagnosticPageDestination extends Command
{
    protected $signature = 'destinations:diagnostic-page
        {type : continents|countries|provinces|regions|secteurs|villes|arrondissements|quartiers (singulier et « city » acceptés)}
        {id : identifiant de la destination}';

    protected $description = "Compare ce que l'admin et le site lisent pour la page d'une destination (par id).";

    private const CLASSES = [
        'continent' => \App\Models\Continent::class, 'country' => \App\Models\Country::class,
        'province' => \App\Models\Province::class, 'region' => \App\Models\Region::class,
        'secteur' => \App\Models\Secteur::class, 'ville' => \App\Models\Ville::class,
        'arrondissement' => \App\Models\Arrondissement::class, 'quartier' => \App\Models\Quartier::class,
    ];

    private const ALIAS = [
        'continents' => 'continent', 'countries' => 'country', 'pays' => 'country', 'provinces' => 'province',
        'regions' => 'region', 'secteurs' => 'secteur', 'villes' => 'ville', 'city' => 'ville', 'cities' => 'ville',
        'arrondissements' => 'arrondissement', 'quartiers' => 'quartier',
    ];

    public function handle(): int
    {
        $type = strtolower((string) $this->argument('type'));
        $type = self::ALIAS[$type] ?? $type;
        $classe = self::CLASSES[$type] ?? null;
        $id = (int) $this->argument('id');

        if (! $classe || ! class_exists($classe)) {
            $this->error('Type inconnu : ' . $this->argument('type'));

            return self::INVALID;
        }

        $this->line('<options=bold>Application :</> ' . config('app.name') . ' — ' . config('app.url') . ' (' . base_path() . ')');
        $this->afficherDepot();

        $destination = $classe::query()->find($id);
        if (! $destination) {
            $this->error("Aucune destination {$classe} #{$id}.");

            return self::FAILURE;
        }
        $this->line("<options=bold>Destination :</> {$classe} #{$id} « {$destination->name} »");

        $pages = Page::where('pageable_type', $classe)->where('pageable_id', $id)->orderBy('id')->get();
        $defaut = $pages->where('is_default', true)->values();

        if ($pages->isEmpty()) {
            $this->warn("Aucune page en base : le site affiche le gabarit par défaut (Carnet d'Atlas), personnalisé au nom de la destination.");
        }

        $lignes = $pages->map(function (Page $p) {
            $brut = (string) $p->getRawOriginal('html_content');
            $lu = (string) $p->html_content;
            $meta = $this->meta($p);

            return [
                $p->id,
                $p->is_default ? 'oui' : 'non',
                $p->is_active ? 'oui' : 'NON',
                optional($p->updated_at)->format('Y-m-d H:i'),
                $meta['modele'] ?? '—',
                strlen($brut) . ' o / ' . substr(md5($brut), 0, 10),
                strlen($lu) . ' o / ' . substr(md5($lu), 0, 10),
                $this->gabaritDe($lu),
            ];
        })->all();

        if ($lignes) {
            $this->table(
                ['page', 'défaut', 'active', 'modifiée', 'modèle (meta)', 'colonne en base', 'contenu LU', 'gabarit détecté'],
                $lignes
            );
        }

        if ($defaut->count() > 1) {
            $this->error('PLUSIEURS pages par défaut (' . $defaut->pluck('id')->implode(', ') . ') : la plus ancienne (id le plus petit) doit être la seule.');
        }

        $this->afficherStockage($classe, $id, $defaut->first());
        $this->afficherModele($defaut->first());

        $this->newLine();
        $this->line('Comparez la colonne « contenu LU » de la page par défaut entre l\'admin et le site : elle doit être IDENTIQUE.');

        return self::SUCCESS;
    }

    private function afficherDepot(): void
    {
        $racine = (string) config('cms.contenus.racine');
        $etat = $racine === '' ? 'NON CONFIGURÉE'
            : (is_dir($racine) ? (is_readable($racine) ? 'présente, lisible' : 'présente, ILLISIBLE') : 'ABSENTE');

        $this->line('<options=bold>Dépôt de contenus :</> ' . ($racine ?: '—') . " ({$etat}) — écriture : "
            . (config('cms.contenus.ecriture', true) ? 'oui' : 'non') . ' — CONTENUS_RACINE '
            . ($racine !== storage_path('app/contenus') ? 'défini' : 'NON défini dans .env (dossier propre à cette application !)'));
    }

    private function afficherStockage(string $classe, int $id, ?Page $defaut): void
    {
        if (! class_exists(\Vendor\Cms\Models\ContenuStockage::class) || ! Schema::hasTable('contenu_stockages')) {
            $this->line('Stockage : tables absentes, tout est lu en base.');

            return;
        }

        $mode = \Vendor\Cms\Models\ContenuStockage::where('proprietaire_type', $classe)->where('proprietaire_id', $id)->first();
        $this->line('<options=bold>Mode de stockage :</> ' . ($mode->mode ?? 'base (aucune ligne)')
            . ($mode && $mode->base_liberee_le ? ' — base LIBÉRÉE le ' . $mode->base_liberee_le->format('Y-m-d') : ''));

        if (! $defaut || ($mode->mode ?? null) !== \Vendor\Cms\Models\ContenuStockage::FICHIERS) {
            return;
        }

        $revision = \Vendor\Cms\Models\ContenuRevision::where('proprietaire_type', $classe)->where('proprietaire_id', $id)
            ->where('ressource_type', $defaut->getTable())->where('ressource_id', $defaut->id)->where('champ', 'html_content')
            ->orderByDesc('id')->first();

        if (! $revision) {
            $this->warn('Aucune révision « html_content » pour la page par défaut : la colonne en base est lue.');

            return;
        }

        try {
            $valeur = (string) \Vendor\Cms\Contenus\StockageContenus::instance()->valeurRevision($revision);
            $this->info("Révision #{$revision->id} du " . optional($revision->created_at)->format('Y-m-d H:i')
                . ' LISIBLE ici : ' . strlen($valeur) . ' o / ' . substr(md5($valeur), 0, 10));
        } catch (\Throwable $e) {
            $this->error("Révision #{$revision->id} ILLISIBLE ici (" . $e->getMessage() . ') : cette application affiche la copie en base, pas la dernière version.');
        }
    }

    private function afficherModele(?Page $defaut): void
    {
        if (! $defaut || ! class_exists(\Vendor\Cms\Models\CmsTemplate::class)) {
            return;
        }

        $cle = $this->meta($defaut)['modele'] ?? null;
        if (! $cle || ! preg_match('/^cms-(\d+)$/', (string) $cle, $m)) {
            return;
        }

        $modele = \Vendor\Cms\Models\CmsTemplate::find((int) $m[1]);
        if ($modele && $modele->updated_at && $defaut->updated_at && $modele->updated_at->gt($defaut->updated_at)) {
            $this->warn("Le modèle « {$modele->name} » a été modifié le {$modele->updated_at->format('Y-m-d H:i')}, APRÈS la page de la destination : "
                . "une page déjà créée ne suit pas les modifications du modèle (réappliquez le template, ou éditez la page elle-même).");
        }
    }

    /** `meta` est un tableau côté admin (cast) et une chaîne JSON côté front. */
    private function meta(Page $page): array
    {
        $meta = $page->meta ?? null;

        return is_array($meta) ? $meta : (json_decode((string) $meta, true) ?: []);
    }

    private function gabaritDe(string $html): string
    {
        if ($html === '') {
            return 'VIDE';
        }
        if (preg_match('/class="([a-z0-9-]+-tpl)\b/i', $html, $m)) {
            return $m[1];
        }

        return '?';
    }
}
