<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Tests\TestCase;
use Vendor\Individuals\Mail\ContactMessageReceived;
use Vendor\Individuals\Mail\VerifyIndividualEmail;
use Vendor\Individuals\Models\IndividualMedia;
use Vendor\Individuals\Models\IndividualPost;
use Vendor\Individuals\Models\IndividualProfile;

/**
 * Parcours complet d'un particulier : inscription → vérification → /app →
 * publication → profil public → annuaire, plus les garde-fous (accès au
 * contenu d'autrui, profil privé, suspension, Google, suppression).
 *
 * Banc SQLite jetable partagé entre les connexions par défaut et `cms`
 * (MySQL n'est pas nécessaire). Les migrations RÉELLES du paquet sont jouées
 * (dossier admin) par-dessus un socle minimal recopié des tables existantes.
 */
class IndividualsJourneyTest extends TestCase
{
    private string $fichier;
    private ?SocialiteUser $googleUser = null;
    private bool $googleMocked = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fichier = sys_get_temp_dir() . '/individuals_' . getmypid() . '_' . uniqid() . '.sqlite';
        touch($this->fichier);
        $sqlite = ['driver' => 'sqlite', 'database' => $this->fichier, 'prefix' => '', 'foreign_key_constraints' => true];
        config([
            'database.default' => 'banc',
            'database.connections.banc' => $sqlite,
            'database.connections.cms' => $sqlite,
            'services.google' => ['client_id' => 'test', 'client_secret' => 'test', 'redirect' => 'http://localhost/auth/google/callback'],
        ]);
        DB::purge('banc');
        DB::purge('cms');

        $this->socle();
        $this->jouerMigrationsDuPaquet();

        Storage::fake('public');
        Mail::fake();

        // Middlewares globaux sans rapport (GA4, bannière pub, traduction de l'accueil).
        $this->withoutMiddleware([
            \App\Http\Middleware\InjectGoogleAnalytics::class,
            \App\Http\Middleware\InjectAdsBottomBanner::class,
            \App\Http\Middleware\TranslateHomeV2Components::class,
        ]);
        $this->withHeader('User-Agent', 'Mozilla/5.0 (Windows NT 10.0) Chrome/120 Safari/537.36');
    }

    protected function tearDown(): void
    {
        DB::disconnect('banc');
        DB::disconnect('cms');
        parent::tearDown();
        @unlink($this->fichier);
    }

    private function socle(): void
    {
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('email')->unique();
            $t->timestamp('email_verified_at')->nullable();
            $t->string('password');
            $t->rememberToken();
            $t->boolean('is_active')->default(true);
            $t->string('avatar')->nullable();
            $t->string('phone')->nullable();
            $t->string('position')->nullable();
            $t->string('department')->nullable();
            $t->string('location')->nullable();
            $t->text('bio')->nullable();
            $t->timestamps();
        });
        Schema::create('countries', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('code', 3)->unique();
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('guard_name');
            $t->timestamps();
        });
        Schema::create('permissions', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('guard_name');
            $t->timestamps();
        });
        Schema::create('model_has_roles', function (Blueprint $t) {
            $t->unsignedBigInteger('role_id');
            $t->string('model_type');
            $t->unsignedBigInteger('model_id');
        });
        Schema::create('model_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id');
            $t->string('model_type');
            $t->unsignedBigInteger('model_id');
        });
        Schema::create('role_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id');
            $t->unsignedBigInteger('role_id');
        });

        // Tables CMS existantes (colonnes utiles recopiées des migrations admin).
        Schema::create('cms_blog_posts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('etablissement_id')->index();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('title');
            $t->string('slug');
            $t->text('excerpt')->nullable();
            $t->longText('content')->nullable();
            $t->string('featured_image')->nullable();
            $t->json('tags')->nullable();
            $t->string('status')->default('draft');
            $t->boolean('is_featured')->default(false);
            $t->boolean('allow_comments')->default(true);
            $t->timestamp('published_at')->nullable();
            $t->string('seo_title')->nullable();
            $t->text('seo_description')->nullable();
            $t->string('seo_keywords')->nullable();
            $t->string('canonical_url')->nullable();
            $t->string('og_image_url')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('cms_media', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('etablissement_id')->nullable()->index();
            $t->unsignedBigInteger('user_id')->nullable()->index();
            $t->string('name');
            $t->string('original_name');
            $t->string('filename');
            $t->text('path');
            $t->unsignedBigInteger('size')->default(0);
            $t->string('mime_type');
            $t->string('extension', 10);
            $t->string('type', 20)->default('other');
            $t->string('video_url')->nullable();
            $t->string('alt')->nullable();
            $t->string('title')->nullable();
            $t->text('description')->nullable();
            $t->unsignedInteger('width')->nullable();
            $t->unsignedInteger('height')->nullable();
            $t->string('folder')->default('/');
            $t->boolean('is_public')->default(true);
            $t->json('metadata')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });

        // Établissements : colonnes obligatoires comme en base réelle.
        Schema::create('etablissements', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('slug')->nullable();
            $t->string('lname')->nullable();
            $t->string('ville');
            $t->unsignedBigInteger('user_id')->nullable();
            $t->text('adresse');
            $t->string('zip_code');
            $t->string('phone')->nullable();
            $t->string('email_contact')->nullable();
            $t->string('website')->nullable();
            $t->unsignedBigInteger('country_id')->nullable();
            $t->boolean('is_active')->default(true);
            $t->string('statut_client', 20)->nullable();
            $t->boolean('site_interne')->default(false);
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('etablissement_user', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('etablissement_id');
            $t->unsignedBigInteger('user_id');
            $t->string('role')->nullable();
            $t->json('modules')->nullable();
            $t->timestamps();
        });

        DB::table('countries')->insert(['name' => 'Canada', 'code' => 'CAN', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function jouerMigrationsDuPaquet(): void
    {
        $admin = dirname(base_path(), 2) . '/admin.goexploriabusiness.com';
        foreach ([
            $admin . '/database/migrations/2026_11_30_100000_create_individual_accounts_tables.php',
            $admin . '/packages/vendor/cms/src/Database/Migrations/2026_11_30_000001_open_blog_and_media_to_individuals.php',
            $admin . '/database/migrations/2026_12_28_000001_ouvrir_les_comptes_entreprise.php',
        ] as $migration) {
            $this->assertFileExists($migration);
            (require $migration)->up();
        }
        $this->assertTrue(DB::table('roles')->where('name', 'individual')->exists(), 'Rôle individual posé par la migration');
    }

    /* ------------------------------------------------------------------ */

    private function inscrire(string $email = 'marie@example.com', string $prenom = 'Marie', string $nom = 'Tremblay'): User
    {
        $this->post('/register', [
            'first_name' => $prenom, 'last_name' => $nom, 'email' => $email,
            'password' => 'Secret123', 'password_confirmation' => 'Secret123',
        ])->assertRedirect(route('individuals.register.step', 2));

        $user = User::where('email', $email)->firstOrFail();
        $pays = DB::table('countries')->value('id');

        $this->post(route('individuals.register.save', 2), [
            'country_id' => $pays, 'city' => 'Québec', 'bio' => 'Passionnée de randonnée.',
            'website' => 'https://exemple.ca', 'social' => ['instagram' => 'https://instagram.com/marie'],
        ])->assertRedirect(route('individuals.register.step', 3));
        $this->post(route('individuals.register.save', 3), ['account_type' => 'individual'])->assertRedirect(route('individuals.register.step', 4));
        $this->post(route('individuals.register.save', 4), ['discovery_source' => 'youtube'])->assertRedirect(route('individuals.register.step', 5));
        $this->post(route('individuals.register.save', 5), ['accept_terms' => '1', 'accept_privacy' => '1'])->assertRedirect(route('individuals.register.step', 6));

        $url = null;
        Mail::assertSent(VerifyIndividualEmail::class, function ($m) use ($email, &$url) {
            $url = $m->url;

            return $m->hasTo($email);
        });
        $this->get($url)->assertRedirect(route('individuals.register.step', 7));

        return $user->fresh();
    }

    /* ------------------------------------------------------------------ */

    public function test_parcours_complet_inscription_publication_decouverte(): void
    {
        // Étape 1 + UTM conservés
        $this->get('/register?utm_source=facebook&utm_campaign=printemps')->assertOk()->assertSee('Créez votre compte');
        $this->post('/register', ['first_name' => 'Marie', 'last_name' => 'Tremblay', 'email' => 'marie@example.com',
            'password' => 'Secret123', 'password_confirmation' => 'Autre1234'])->assertSessionHasErrors('password');

        $this->post('/register', ['first_name' => 'Marie', 'last_name' => 'Tremblay', 'email' => 'marie@example.com',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123'])->assertRedirect(route('individuals.register.step', 2));

        $user = User::where('email', 'marie@example.com')->firstOrFail();
        $this->assertTrue($user->hasRole('individual'));
        $this->assertNull($user->email_verified_at);
        $profil = IndividualProfile::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('marie-tremblay', $profil->username);
        $this->assertSame('facebook', $profil->utm['utm_source'] ?? null);

        // /app fermé tant que l'inscription n'est pas terminée ; pas de saut d'étape
        $this->get('/app')->assertRedirect(route('individuals.register.step', 2));
        $this->get(route('individuals.register.step', 4))->assertRedirect(route('individuals.register.step', 2));

        // Étape 2 : avatar ré-encodé
        $pays = DB::table('countries')->value('id');
        $this->post(route('individuals.register.save', 2), ['country_id' => $pays, 'city' => ''])->assertSessionHasErrors('city');
        $this->post(route('individuals.register.save', 2), [
            'country_id' => $pays, 'city' => 'Québec', 'bio' => 'Passionnée de randonnée.',
            'avatar' => UploadedFile::fake()->image('moi.jpg', 400, 400),
        ])->assertRedirect(route('individuals.register.step', 3));
        $profil->refresh();
        $this->assertSame('Canada', $profil->country_name);
        $this->assertNotNull($profil->avatar_path);
        Storage::disk('public')->assertExists($profil->avatar_path);

        // Retour en arrière autorisé
        $this->get(route('individuals.register.step', 1))->assertOk()->assertSee('Marie');

        // Étape 3 : type non disponible refusé
        $this->post(route('individuals.register.save', 3), ['account_type' => 'organization'])->assertSessionHasErrors('account_type');
        $this->post(route('individuals.register.save', 3), ['account_type' => 'individual'])->assertRedirect(route('individuals.register.step', 4));

        // Étape 4 : « Autre » exige une précision
        $this->post(route('individuals.register.save', 4), ['discovery_source' => 'other'])->assertSessionHasErrors('discovery_other');
        $this->post(route('individuals.register.save', 4), ['discovery_source' => 'other', 'discovery_other' => 'Salon du voyage'])
            ->assertRedirect(route('individuals.register.step', 5));

        // Étape 5 : conditions obligatoires, puis e-mail de vérification
        $this->post(route('individuals.register.save', 5), [])->assertSessionHasErrors(['accept_terms', 'accept_privacy']);
        $this->post(route('individuals.register.save', 5), ['accept_terms' => '1', 'accept_privacy' => '1'])
            ->assertRedirect(route('individuals.register.step', 6));
        $this->get('/app')->assertRedirect(route('individuals.register.step', 6));

        $url = null;
        Mail::assertSent(VerifyIndividualEmail::class, function ($m) use (&$url) { $url = $m->url; return true; });

        // Lien falsifié refusé, lien signé accepté
        $this->get(preg_replace('/signature=[^&]+/', 'signature=faux', $url))->assertForbidden();
        $this->get($url)->assertRedirect(route('individuals.register.step', 7));
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->get(route('individuals.register.step', 7))->assertOk()->assertSee('Votre espace personnel d\'exploration est prêt.', false);

        // /app ouvert
        $this->get('/app')->assertOk()->assertSee('Profil complété');

        // Article publié : HTML nettoyé
        $this->post(route('app.blogs.store'), [
            'title' => 'Randonnée au Mont-Tremblant',
            'excerpt' => 'Une journée magnifique.',
            'content' => '<p onclick="alert(1)">Superbe <strong>vue</strong></p><script>alert("x")</script><a href="javascript:alert(1)">piège</a><img src="x" onerror="alert(2)">',
            'category' => 'nature', 'tags' => 'québec, randonnée', 'status' => 'published',
            'featured_image' => UploadedFile::fake()->image('une.jpg', 1200, 675),
        ])->assertRedirect();
        $post = IndividualPost::where('user_id', $user->id)->firstOrFail();
        $this->assertNull($post->etablissement_id);
        $this->assertStringNotContainsString('<script', $post->content);
        $this->assertStringNotContainsString('onclick', $post->content);
        $this->assertStringNotContainsString('javascript:', $post->content);
        $this->assertStringNotContainsString('onerror', $post->content);
        $this->assertStringContainsString('<strong>vue</strong>', $post->content);
        $this->assertSame(['québec', 'randonnée'], $post->tags);

        // Brouillon
        $this->post(route('app.blogs.store'), ['title' => 'Brouillon secret', 'content' => '<p>Pas encore</p>', 'status' => 'draft'])->assertRedirect();
        $brouillon = IndividualPost::where('title', 'Brouillon secret')->firstOrFail();

        // Vidéo YouTube + lien refusé
        $this->post(route('app.videos.store'), ['source' => 'link', 'video_url' => 'https://example.com/video', 'title' => 'X', 'status' => 'published', 'is_public' => '1'])
            ->assertSessionHasErrors('video_url');
        $this->post(route('app.videos.store'), ['source' => 'link', 'video_url' => 'https://youtu.be/dQw4w9WgXcQ', 'title' => 'Aurores boréales', 'status' => 'published', 'is_public' => '1'])
            ->assertRedirect(route('app.videos.index'));
        $video = IndividualMedia::videos()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?rel=0', $video->embed_url);

        // Photos : une publique, une dans un album privé
        $this->post(route('app.collections.store'), ['name' => 'Perso', 'visibility' => 'private'])->assertRedirect();
        $album = DB::table('cms_media_collections')->where('user_id', $user->id)->first();
        $this->post(route('app.media.store'), ['files' => [UploadedFile::fake()->image('lac.jpg', 800, 600)], 'is_public' => '1'])->assertRedirect();
        $this->post(route('app.media.store'), ['files' => [UploadedFile::fake()->image('intime.jpg', 800, 600)], 'is_public' => '1', 'collection_id' => $album->id])->assertRedirect();
        $this->post(route('app.media.store'), ['files' => [UploadedFile::fake()->create('virus.php', 10, 'application/x-php')]])->assertSessionHasErrors('files.0');
        $this->assertSame(2, IndividualMedia::images()->where('user_id', $user->id)->count());

        $this->get('/app')->assertOk();
        foreach (['app.profile.edit', 'app.blogs.index', 'app.blogs.create', 'app.media.index', 'app.videos.index', 'app.videos.create', 'app.public-page', 'app.messages.index', 'app.settings'] as $route) {
            $this->get(route($route))->assertOk();
        }
        $this->get(route('app.blogs.edit', $post->id))->assertOk();
        $this->get(route('app.blogs.preview', $brouillon->id))->assertOk()->assertSee('Brouillon secret');

        // --- Visiteur anonyme ---
        $this->post(route('logout'));
        $this->assertGuest();

        $page = $this->get('/individuals/marie-tremblay')->assertOk()
            ->assertSee('Marie Tremblay')->assertSee('Randonnée au Mont-Tremblant')->assertSee('Aurores boréales')
            ->assertDontSee('Brouillon secret')->assertDontSee('marie@example.com')
            ->assertSee('og:title', false);
        $privee = IndividualMedia::images()->where('user_id', $user->id)->whereNotNull('collection_id')->value('path');
        $publique = IndividualMedia::images()->where('user_id', $user->id)->whereNull('collection_id')->value('path');
        $this->assertStringContainsString($publique, $page->getContent());
        $this->assertStringNotContainsString($privee, $page->getContent(), 'La photo d\'un album privé reste cachée');
        $this->get('/individuals/discover?type=photos')->assertOk()->assertSee($publique)->assertDontSee($privee);
        $this->assertSame(1, (int) $profil->fresh()->profile_views);

        $this->get(route('individuals.post', ['marie-tremblay', $post->slug]))->assertOk()
            ->assertSee('<strong>vue</strong>', false)->assertDontSee('alert("x")', false);
        $this->assertSame(1, (int) $post->fresh()->views_count);
        $this->get(route('individuals.post', ['marie-tremblay', $brouillon->slug]))->assertNotFound();
        $this->get(route('app.blogs.preview', $brouillon->id))->assertRedirect(route('login'));

        $this->get('/individuals')->assertOk()->assertSee('Marie Tremblay');
        $this->get('/individuals?q=marie+tremblay&category=nature')->assertOk()->assertSee('Marie Tremblay');
        $this->get('/individuals?category=gastronomie')->assertOk()->assertDontSee('Marie Tremblay');
        $this->get('/individuals/discover?q=Tremblant')->assertOk()->assertSee('Randonnée au Mont-Tremblant');
        $this->get('/individuals/discover?tag=randonnée')->assertOk()->assertSee('Randonnée au Mont-Tremblant');
        $this->get('/individuals/discover?type=videos')->assertOk()->assertSee('Aurores boréales');
        $this->get('/sitemaps/individuals.xml')->assertOk()->assertSee('/individuals/marie-tremblay/blog/' . $post->slug, false);

        // Contact : message stocké, membre prévenu, adresse jamais exposée
        $this->post(route('individuals.contact', 'marie-tremblay'), ['sender_name' => 'Paul', 'sender_email' => 'paul@example.com', 'message' => 'Bonjour, superbe article !'])
            ->assertRedirect();
        $this->assertSame(1, DB::table('individual_contact_messages')->where('recipient_user_id', $user->id)->count());
        Mail::assertSent(ContactMessageReceived::class, fn ($m) => $m->hasTo('marie@example.com'));

        // Profil privé : 404 pour le public
        $profil->refresh();
        $profil->visibility = 'private';
        $profil->save();
        $this->get('/individuals/marie-tremblay')->assertNotFound();
        $this->get('/individuals')->assertDontSee('Marie Tremblay');
        $profil->visibility = 'public';
        $profil->save();
    }

    public function test_un_membre_ne_peut_pas_toucher_au_contenu_d_un_autre(): void
    {
        $marie = $this->inscrire();
        $this->post(route('app.blogs.store'), ['title' => 'À Marie', 'content' => '<p>x</p>', 'status' => 'published'])->assertRedirect();
        $post = IndividualPost::where('user_id', $marie->id)->firstOrFail();
        $this->post(route('logout'));

        $this->inscrire('jean@example.com', 'Jean', 'Roy');
        $this->get(route('app.blogs.edit', $post->id))->assertNotFound();
        $this->put(route('app.blogs.update', $post->id), ['title' => 'Piraté', 'content' => '<p>x</p>', 'status' => 'published'])->assertNotFound();
        $this->delete(route('app.blogs.destroy', $post->id))->assertNotFound();
        $this->assertSame('À Marie', $post->fresh()->title);

        // Un article d'établissement n'est jamais lu par le modèle des particuliers
        DB::table('cms_blog_posts')->insert(['etablissement_id' => 16, 'user_id' => $marie->id, 'title' => 'Article hôtel', 'slug' => 'hotel', 'status' => 'published', 'published_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame(0, IndividualPost::where('title', 'Article hôtel')->count());
    }

    public function test_suspension_et_compte_non_particulier(): void
    {
        $marie = $this->inscrire();
        IndividualProfile::where('user_id', $marie->id)->update(['moderation_status' => 'suspended']);
        $this->get('/app')->assertRedirect(route('login'));
        $this->assertGuest();
        $this->get('/individuals/marie-tremblay')->assertNotFound();

        $pro = User::forceCreate(['name' => 'Pro', 'email' => 'pro@example.com', 'password' => bcrypt('Secret123'), 'is_active' => true, 'email_verified_at' => now()]);
        $this->actingAs($pro)->get('/app')->assertForbidden();
    }

    public function test_google_cree_un_compte_ou_lie_seulement_apres_preuve_du_mot_de_passe(): void
    {
        $this->simulerGoogle('g-1', 'nouveau@example.com', true, 'Léa', 'Gagnon');
        $this->get('/auth/google/callback')->assertRedirect(route('individuals.register.step', 1));
        $lea = User::where('email', 'nouveau@example.com')->firstOrFail();
        $this->assertSame('g-1', $lea->google_id);
        $this->assertNotNull($lea->email_verified_at, 'E-mail confirmé par Google');
        $this->assertFalse((bool) IndividualProfile::where('user_id', $lea->id)->value('has_password'));
        $this->post(route('logout'));

        // E-mail déjà inscrit : pas de connexion, liaison en attente
        $marie = $this->inscrire();
        $this->post(route('logout'));
        $this->simulerGoogle('g-2', 'marie@example.com', true, 'Marie', 'Tremblay');
        $this->get('/auth/google/callback')->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertNull($marie->fresh()->google_id);

        // Preuve par mot de passe → liaison appliquée
        $this->post('/ajax-login', ['email' => 'marie@example.com', 'password' => 'Secret123'])
            ->assertOk()->assertJson(['redirect' => route('app.home')]);
        $this->assertSame('g-2', $marie->fresh()->google_id);
        $this->post(route('logout'));

        // Ensuite Google connecte directement
        $this->simulerGoogle('g-2', 'marie@example.com', true, 'Marie', 'Tremblay');
        $this->get('/auth/google/callback')->assertRedirect(route('app.home'));
        $this->assertAuthenticatedAs($marie->fresh());
    }

    public function test_lien_mon_compte(): void
    {
        $this->get('/mon-compte')->assertRedirect(route('individuals.register'));
        $this->inscrire();
        $this->get('/mon-compte')->assertRedirect(route('app.home'));
    }

    public function test_suppression_du_compte(): void
    {
        $marie = $this->inscrire();
        $this->post(route('app.blogs.store'), ['title' => 'Adieu', 'content' => '<p>x</p>', 'status' => 'published']);
        $this->post(route('app.media.store'), ['files' => [UploadedFile::fake()->image('a.jpg', 300, 300)]]);

        $this->delete(route('app.settings.destroy'), ['current_password' => 'mauvais'])->assertSessionHasErrors('current_password');
        $this->delete(route('app.settings.destroy'), ['current_password' => 'Secret123'])->assertRedirect('/');

        $this->assertGuest();
        $this->assertNull(User::find($marie->id));
        $this->assertSame(0, IndividualProfile::where('user_id', $marie->id)->count());
        $this->assertSame(0, DB::table('cms_blog_posts')->where('user_id', $marie->id)->count());
        $this->assertSame(0, DB::table('cms_media')->where('user_id', $marie->id)->count());
        $this->assertSame([], Storage::disk('public')->allFiles('individuals/' . $marie->id));
    }

    private function simulerGoogle(string $id, string $email, bool $verifie, string $prenom, string $nom): void
    {
        $gUser = (new SocialiteUser())->setRaw([
            'sub' => $id, 'email' => $email, 'email_verified' => $verifie, 'given_name' => $prenom, 'family_name' => $nom,
        ])->map(['id' => $id, 'name' => "$prenom $nom", 'email' => $email, 'avatar' => 'https://lh3.googleusercontent.com/a/photo']);

        // Un seul double, qui rend l'utilisateur Google courant.
        $this->googleUser = $gUser;
        if (! $this->googleMocked) {
            $provider = \Mockery::mock(\Laravel\Socialite\Two\GoogleProvider::class);
            $provider->shouldReceive('user')->andReturnUsing(fn () => $this->googleUser);
            Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
            $this->googleMocked = true;
        }
    }

    /* ------------------------------------------------------- Entreprises */

    /** Étapes 1 à 5 d'une entreprise ; rend le lien de vérification. */
    private function inscrireEntreprise(string $email = 'boutique@example.com'): string
    {
        config(['ads.admin_url' => 'https://admin.test']);
        $this->post('/register', ['first_name' => 'Paul', 'last_name' => 'Roy', 'email' => $email,
            'password' => 'Secret123', 'password_confirmation' => 'Secret123']);
        $this->post(route('individuals.register.save', 2), ['country_id' => DB::table('countries')->value('id'), 'city' => 'Québec']);
        $this->get(route('individuals.register.step', 3))->assertOk()->assertSee('name="entreprise[nom]"', false);
        $this->post(route('individuals.register.save', 3), ['account_type' => 'business'])->assertSessionHasErrors('entreprise.nom');
        $this->post(route('individuals.register.save', 3), ['account_type' => 'business',
            'entreprise' => ['nom' => 'Café du Port', 'telephone' => '418 555-0100']])->assertRedirect(route('individuals.register.step', 4));
        $this->get(route('individuals.register.step', 3))->assertOk()->assertSee('Café du Port');
        $this->post(route('individuals.register.save', 4), ['discovery_source' => 'youtube']);
        $this->post(route('individuals.register.save', 5), ['accept_terms' => '1', 'accept_privacy' => '1'])->assertRedirect(route('individuals.register.step', 6));

        $url = null;
        Mail::assertSent(VerifyIndividualEmail::class, function ($m) use ($email, &$url) {
            return $m->hasTo($email) && ($url = $m->url);
        });

        return $url;
    }

    private function versAdmin($reponse, string $chemin = ''): string
    {
        $adresse = $reponse->assertRedirect()->headers->get('Location');
        $this->assertMatchesRegularExpression('#^https://admin\.test/acces-entreprise/' . $chemin . '[A-Za-z0-9]{64}$#', $adresse);

        return hash('sha256', substr($adresse, -64));
    }

    public function test_inscription_entreprise_jusqu_a_son_espace(): void
    {
        DB::table('etablissements')->insert(['name' => 'Autre', 'slug' => 'cafe-du-port', 'ville' => 'X', 'adresse' => '', 'zip_code' => '', 'deleted_at' => now()]);
        $lien = $this->inscrireEntreprise();
        $user = User::where('email', 'boutique@example.com')->firstOrFail();

        // Rien n'est ouvert avant la vérification de l'e-mail.
        $this->assertSame(0, DB::table('etablissements')->where('user_id', $user->id)->count());
        $this->assertTrue($user->hasRole('individual'));
        $this->get('/espace-entreprise')->assertRedirect(route('app.home'));

        $this->get($lien)->assertRedirect(route('individuals.register.step', 7));
        $this->get(route('individuals.register.step', 7))->assertOk()->assertSee('Accéder à mon espace entreprise')->assertDontSee('Votre profil public');

        $fiche = DB::table('etablissements')->where('user_id', $user->id)->get();
        $this->assertCount(1, $fiche);
        $this->assertSame(['Café du Port', 'cafe-du-port-2', 'Québec', '418 555-0100', 'boutique@example.com', 1, 'prospect'],
            [$fiche[0]->name, $fiche[0]->slug, $fiche[0]->ville, $fiche[0]->phone, $fiche[0]->email_contact, (int) $fiche[0]->site_interne, $fiche[0]->statut_client]);
        $this->assertTrue($user->hasRole('business'));
        $this->assertFalse($user->hasRole('individual'));
        $this->get('/individuals')->assertOk()->assertDontSee('Paul Roy');

        // Le jeton n'est gardé que sous forme d'empreinte.
        $empreinte = $this->versAdmin($this->get('/espace-entreprise'));
        $this->assertDatabaseHas('passages_entreprise', ['empreinte' => $empreinte, 'user_id' => $user->id, 'sens' => 'entree']);

        // L'espace des particuliers, /register et le tableau de bord y renvoient.
        foreach (['/app', '/register', '/dashboard', '/register/step/3'] as $page) {
            $this->get($page)->assertRedirect(route('espace-entreprise'));
        }

        // Déconnexion : la session de l'administration est fermée aussi.
        $this->versAdmin($this->post('/logout'), 'sortie/');
        $this->assertGuest();

        $this->postJson('/ajax-login', ['email' => 'boutique@example.com', 'password' => 'Secret123'])
            ->assertOk()->assertJson(['redirect' => route('espace-entreprise')]);
    }

    /** Lien ouvert sur un autre appareil : l'espace s'ouvre à la connexion suivante. */
    public function test_entreprise_verifiee_ailleurs(): void
    {
        $lien = $this->inscrireEntreprise();
        $this->post('/logout')->assertRedirect('/login');
        $this->get($lien)->assertRedirect(route('login'));
        $this->assertSame(0, DB::table('etablissements')->count());

        $this->postJson('/ajax-login', ['email' => 'boutique@example.com', 'password' => 'Secret123'])->assertJson(['redirect' => route('app.home')]);
        $this->get('/app')->assertRedirect(route('individuals.register.step', 7));
        $this->assertSame(1, DB::table('etablissements')->count());
        $this->versAdmin($this->get('/espace-entreprise'));
    }

    public function test_entreprise_redevenue_particulier_avant_la_fin(): void
    {
        $lien = $this->inscrireEntreprise();
        $this->post(route('individuals.register.save', 3), ['account_type' => 'individual']);
        $this->get($lien);

        $this->assertSame(0, DB::table('etablissements')->count());
        $this->get('/app')->assertOk();
    }

    public function test_seuls_les_comptes_entreprise_passent_dans_l_administration(): void
    {
        config(['ads.admin_url' => 'https://admin.test']);
        $compte = function (string $email, ?string $role = null, bool $proprietaire = false, bool $actif = true) {
            $user = User::forceCreate(['name' => $email, 'email' => $email, 'password' => bcrypt('Secret123'), 'is_active' => $actif]);
            if ($role) {
                \Spatie\Permission\Models\Role::findOrCreate($role, 'web');
                $user->assignRole($role);
            }
            if ($proprietaire) {
                DB::table('etablissements')->insert(['name' => $email, 'ville' => 'X', 'adresse' => '', 'zip_code' => '', 'user_id' => $user->id]);
            }

            return $user;
        };

        // Propriétaire et employé existants, créés depuis l'administration.
        $this->versAdmin($this->actingAs($compte('proprio@example.com', 'client', true))->get('/espace-entreprise'));
        $employe = $compte('employe@example.com');
        DB::table('etablissement_user')->insert(['etablissement_id' => 1, 'user_id' => $employe->id, 'role' => 'employee']);
        $this->versAdmin($this->actingAs($employe)->get('/espace-entreprise'));
        DB::table('passages_entreprise')->delete();

        foreach ([$compte('chef@example.com', 'admin', true), $compte('super@example.com', 'super-admin', true), $compte('rien@example.com'),
            $compte('ferme@example.com', 'business', true, false)] as $user) {
            $this->actingAs($user)->get('/espace-entreprise')->assertRedirect(route('dashboard'));
        }
        $this->assertDatabaseCount('passages_entreprise', 0);

        \Illuminate\Support\Facades\Auth::logout();
        $this->get('/espace-entreprise')->assertRedirect(route('login'));
    }

    public function test_la_deconnexion_demandee_par_l_administration(): void
    {
        $user = User::forceCreate(['name' => 'A', 'email' => 'a@example.com', 'password' => bcrypt('x'), 'is_active' => true]);
        $jeton = \App\Support\PassageEntreprise::deposer($user, 'sortie');

        $this->actingAs($user)->get('/espace-entreprise/sortie/' . str_repeat('a', 64))->assertRedirect('/login');
        $this->assertAuthenticatedAs($user);
        $this->get('/espace-entreprise/sortie/' . $jeton)->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_sans_la_migration_l_entreprise_reste_a_venir(): void
    {
        $this->post('/register', ['first_name' => 'Paul', 'last_name' => 'Roy', 'email' => 'p@example.com', 'password' => 'Secret123', 'password_confirmation' => 'Secret123']);
        $this->post(route('individuals.register.save', 2), ['country_id' => DB::table('countries')->value('id'), 'city' => 'Québec']);
        Schema::drop('passages_entreprise');

        $this->get(route('individuals.register.step', 3))->assertOk()->assertDontSee('entreprise[nom]', false);
        $this->post(route('individuals.register.save', 3), ['account_type' => 'business', 'entreprise' => ['nom' => 'X']])->assertSessionHasErrors('account_type');
        $this->post(route('individuals.register.save', 3), ['account_type' => 'individual'])->assertRedirect(route('individuals.register.step', 4));
    }
}
