<?php

namespace Tests\Feature;

use App\Http\Controllers\DevisController;
use App\Support\PieceJointePublique;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use ReflectionMethod;
use Tests\TestCase;

/** Fichiers envoyés par les visiteurs : jamais publics, jamais ouverts dans le navigateur. */
class PiecesJointesPubliquesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['session.driver' => 'array', 'cache.default' => 'array', 'logging.default' => 'null']);
        Storage::fake('local');
        Storage::fake('public');
    }

    private function fichier(string $nom, string $contenu): UploadedFile
    {
        // Pas UploadedFile::fake() : il déduit le type du nom, ce que l'on veut vérifier.
        $temporaire = tempnam(sys_get_temp_dir(), 'pj');
        file_put_contents($temporaire, $contenu);

        return new UploadedFile($temporaire, $nom, null, null, true);
    }

    private function chemin(string $lien): string
    {
        return substr($lien, strlen(url('/')));
    }

    public function test_le_fichier_est_range_hors_du_dossier_public(): void
    {
        $piece = PieceJointePublique::ranger($this->fichier('Mon devis été.txt', 'bonjour'), 'devis/2026/12');

        $this->assertMatchesRegularExpression('~^pieces-jointes/devis/2026/12/mon-devis-ete-\w{12}\.txt$~', $piece['chemin']);
        Storage::disk('local')->assertExists($piece['chemin']);
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertFileExists(PieceJointePublique::cheminAbsolu($piece['chemin']));
    }

    public function test_l_extension_vient_du_contenu_et_non_du_nom(): void
    {
        $page = PieceJointePublique::ranger($this->fichier('photo.jpg', '<!DOCTYPE html><html><body><script>alert(1)</script></body></html>'), 'contact/1');
        $script = PieceJointePublique::ranger($this->fichier('../../cv.php', "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n"), 'contact/1');

        $this->assertStringEndsWith('.html', $page['chemin']);
        $this->assertStringEndsWith('.pdf', $script['chemin']);
        $this->assertStringStartsWith('pieces-jointes/contact/1/', $script['chemin']);
    }

    public function test_seul_le_lien_signe_telecharge(): void
    {
        $piece = PieceJointePublique::ranger($this->fichier('note.txt', 'bonjour'), 'contact/1');
        $chemin = $this->chemin($piece['lien']);

        foreach (['', 'https://autre-domaine.example'] as $domaine) {
            $reponse = $this->get($domaine . $chemin)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->assertStringStartsWith('attachment', $reponse->headers->get('Content-Disposition'));
            $this->assertSame('bonjour', $reponse->streamedContent());
        }

        $this->get(strtok($chemin, '?'))->assertForbidden();
        $this->get(str_replace('contact/1', 'contact/2', $chemin))->assertForbidden();

        Storage::disk('local')->delete($piece['chemin']);
        $this->get($chemin)->assertNotFound();
    }

    /** La colonne attachment_path compte 191 caractères. */
    public function test_le_lien_tient_en_base(): void
    {
        config(['app.url' => 'https://www.goexploriabusiness.com']);
        \Illuminate\Support\Facades\URL::forceRootUrl('https://www.goexploriabusiness.com');

        $piece = PieceJointePublique::ranger($this->fichier(str_repeat('nom-tres-long-', 14) . '.txt', 'bonjour'), 'contact/999999');
        $this->assertLessThanOrEqual(191, strlen($piece['lien']));
    }

    public function test_le_devis_range_ses_fichiers_au_meme_endroit(): void
    {
        $requete = Request::create('/confirm/devis', 'POST', files: ['media_files' => [$this->fichier('plan.txt', 'bonjour')]]);
        $medias = (new ReflectionMethod(DevisController::class, 'handleMediaFiles'))->invoke(app(DevisController::class), $requete);

        $this->assertCount(1, $medias);
        $this->assertSame('plan.txt', $medias[0]['original_name']);
        $this->assertSame('txt', $medias[0]['extension']);
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->get($this->chemin($medias[0]['url']))->assertOk();
    }

    public function test_le_devis_refuse_le_svg(): void
    {
        $svg = $this->fichier('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');

        $this->post('/confirm/devis', ['media_files' => [$svg]])->assertSessionHasErrors('media_files.0');
    }
}
