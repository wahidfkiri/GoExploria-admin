<?php

namespace Tests\Feature;

use App\Models\PaymentGateway;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Inscriptions fermées, commandes « payées » seulement si PayPal le confirme,
 * fichiers de thèmes limités à leur dossier. Base SQLite jetable.
 */
class SecuriteSitePublicTest extends TestCase
{
    private string $fichier;

    private const REFERENCE = '5O190127TN364715T';

    protected function setUp(): void
    {
        parent::setUp();
        $this->fichier = sys_get_temp_dir() . '/banc_site_' . getmypid() . '_' . uniqid() . '.sqlite';
        touch($this->fichier);
        $sqlite = ['driver' => 'sqlite', 'database' => $this->fichier, 'prefix' => '', 'foreign_key_constraints' => false];
        config([
            'database.default' => 'banc', 'database.connections.banc' => $sqlite, 'database.connections.cms' => $sqlite,
            'database.connections.mysql' => $sqlite, 'cache.default' => 'array', 'session.driver' => 'array',
            'mail.default' => 'array', 'queue.default' => 'sync', 'logging.default' => 'null',
        ]);
        foreach (['banc', 'cms', 'mysql'] as $connexion) {
            DB::purge($connexion);
        }

        $table = fn (string $nom, array $textes, array $nombres = []) => Schema::create($nom, function (Blueprint $t) use ($textes, $nombres) {
            $t->id();
            foreach ($textes as $colonne) {
                $t->text($colonne)->nullable();
            }
            foreach ($nombres as $colonne) {
                $t->decimal($colonne, 12, 2)->nullable();
            }
            $t->timestamps();
            $t->softDeletes();
        });

        $table('users', ['name', 'email', 'password', 'remember_token'], ['is_active']);
        $table('etablissements', ['name', 'email_contact', 'phone'], ['user_id', 'is_active']);
        $table('product_categories', ['name']);
        $table('product_families', ['name']);
        $table('products', ['name', 'reference'], ['etablissement_id', 'product_category_id', 'product_family_id', 'price_ttc', 'price_ht', 'tax_rate', 'is_available_for_sale', 'is_public', 'sales_count']);
        $table('customers', ['type', 'prenom', 'nom', 'email', 'telephone', 'entreprise_nom'], ['etablissement_id', 'user_id']);
        $table('cms_themes', ['name', 'slug'], ['is_active', 'is_default']);
        $table('cms_etablissement_theme', ['config', 'activated_at'], ['etablissement_id', 'theme_id', 'is_active']);
        $table('cms_settings', ['key', 'value', 'group', 'type'], ['etablissement_id']);
        $table('online_orders', ['order_number', 'status', 'payment_status', 'currency', 'payment_gateway_code', 'billing_address', 'shipping_address', 'metadata', 'notes', 'ordered_at', 'paid_at', 'shipped_at', 'delivered_at', 'cancelled_at'],
            ['etablissement_id', 'customer_id', 'invoice_id', 'subtotal_ht', 'subtotal_ttc', 'tax_total', 'shipping_amount', 'discount_amount', 'total']);
        $table('online_order_items', ['product_name', 'product_reference', 'metadata'],
            ['online_order_id', 'product_id', 'quantity', 'unit_price_ht', 'unit_price_ttc', 'tax_rate', 'tax_amount', 'line_subtotal_ht', 'line_subtotal_ttc', 'line_total']);
        $table('payment_gateways', ['name', 'code', 'type', 'mode', 'paypal_client_id', 'paypal_client_secret', 'paypal_webhook_id', 'supported_currencies'], ['etablissement_id', 'is_active', 'is_default']);

        DB::table('etablissements')->insert(['id' => 1, 'name' => 'Boutique', 'is_active' => 1]);
        DB::table('products')->insert(['id' => 1, 'etablissement_id' => 1, 'name' => 'Produit', 'price_ttc' => 500, 'price_ht' => 500, 'is_public' => 1, 'is_available_for_sale' => 1, 'sales_count' => 0]);
        PaymentGateway::forceCreate(['id' => 1, 'code' => 'paypal', 'type' => 'paypal', 'name' => 'PayPal', 'mode' => 'sandbox', 'is_active' => 1, 'is_default' => 1,
            'paypal_client_id' => 'client-test', 'paypal_client_secret' => 'secret-test', 'supported_currencies' => ['CAD']]);
    }

    protected function tearDown(): void
    {
        foreach (['banc', 'cms', 'mysql'] as $connexion) {
            DB::disconnect($connexion);
        }
        @unlink($this->fichier);
        parent::tearDown();
    }

    private function paypalConnait(array $encaissement = [], string $statut = 'COMPLETED', string $marchand = 'MARCHAND1'): void
    {
        Http::preventStrayRequests();
        Http::fake([
            '*/v1/oauth2/token' => Http::response(['access_token' => 'jeton']),
            '*/v2/checkout/orders/' . self::REFERENCE => Http::response(['id' => self::REFERENCE, 'status' => $statut, 'purchase_units' => [[
                'payee' => ['merchant_id' => $marchand],
                'payments' => ['captures' => [array_replace_recursive(['status' => 'COMPLETED', 'amount' => ['value' => '500.00', 'currency_code' => 'CAD']], $encaissement)]],
            ]]]),
            '*/v2/checkout/orders' => Http::response(['id' => 'X', 'purchase_units' => [['payee' => ['merchant_id' => 'MARCHAND1']]]], 201),
            '*' => Http::response([], 404),
        ]);
    }

    private function commander(?string $reference = self::REFERENCE, string $mode = 'paypal')
    {
        return $this->postJson('/achat', [
            'first_name' => 'Test', 'email' => 'test@example.com', 'consent' => '1',
            'cart_payload' => json_encode(['items' => [['id' => 1, 'quantity' => 1]]]),
            'payment_method' => $mode, 'payment_reference' => $reference,
        ])->assertOk()->assertJson(['success' => true]);
    }

    private function derniereCommande(): object
    {
        return DB::table('online_orders')->orderByDesc('id')->first();
    }

    private function assertAVerifier(string $motif): void
    {
        $commande = $this->derniereCommande();
        $this->assertSame(['pending_payment', 'pending', null], [$commande->status, $commande->payment_status, $commande->paid_at]);
        $this->assertSame($motif, json_decode($commande->metadata, true)['payment_doubt']);
    }

    public function test_un_paiement_confirme_par_paypal_est_paye(): void
    {
        $this->paypalConnait();
        $this->commander();

        $this->assertSame('paid', $this->derniereCommande()->payment_status);
        $this->assertNotNull($this->derniereCommande()->paid_at);
    }

    #[DataProvider('faussesReferences')]
    public function test_une_reference_inventee_ne_paie_rien(?string $reference, string $motif): void
    {
        $this->paypalConnait();
        $this->commander($reference);
        $this->assertAVerifier($motif);
    }

    public static function faussesReferences(): array
    {
        return [
            ['FAUSSE-REFERENCE', 'reference_invalide'],
            ['../../v1/autre', 'reference_invalide'],
            ['ABCDEFGHIJ1234567', 'commande_introuvable'],
            [null, 'reference_absente'],
        ];
    }

    #[DataProvider('paiementsTrompeurs')]
    public function test_un_paiement_trompeur_ne_paie_rien(array $encaissement, string $statut, string $marchand, string $motif): void
    {
        $this->paypalConnait($encaissement, $statut, $marchand);
        $this->commander();
        $this->assertAVerifier($motif);
    }

    public static function paiementsTrompeurs(): array
    {
        return [
            'un dollar au lieu de 500' => [['amount' => ['value' => '1.00']], 'COMPLETED', 'MARCHAND1', 'montant_insuffisant'],
            'autre devise' => [['amount' => ['currency_code' => 'JPY']], 'COMPLETED', 'MARCHAND1', 'devise_differente'],
            'approuvé, jamais encaissé' => [[], 'APPROVED', 'MARCHAND1', 'paiement_non_termine'],
            'encaissement en attente' => [['status' => 'PENDING'], 'COMPLETED', 'MARCHAND1', 'encaissement_non_termine'],
            'versé à quelqu’un d’autre' => [[], 'COMPLETED', 'PIRATE', 'beneficiaire_different'],
        ];
    }

    public function test_un_meme_paiement_ne_regle_qu_une_commande(): void
    {
        $this->paypalConnait();
        $this->commander();
        $this->commander();
        $this->assertAVerifier('reference_deja_utilisee');

        // Même une fois le cache vidé.
        cache()->flush();
        $this->commander();
        $this->assertAVerifier('reference_deja_utilisee');
    }

    public function test_paypal_injoignable_garde_la_commande_a_verifier(): void
    {
        Http::fake(['*' => Http::response('panne', 503)]);
        $this->commander();
        $this->assertAVerifier('verification_impossible');
    }

    public function test_cle_chiffree_par_l_administration(): void
    {
        // Secret chiffré avec une autre clé d'application, comme en local.
        $autre = new \Illuminate\Encryption\Encrypter(random_bytes(32), 'AES-256-CBC');
        DB::table('payment_gateways')->update(['paypal_client_secret' => $autre->encryptString('secret-test')]);
        $this->paypalConnait();

        config(['paypal.sandbox' => ['client_id' => 'une-autre-app', 'client_secret' => 'x']]);
        $this->commander();
        $this->assertAVerifier('identifiants_indisponibles');

        // Même application PayPal dans la configuration du site : utilisable.
        config(['paypal.sandbox' => ['client_id' => 'client-test', 'client_secret' => 'secret-test']]);
        $this->commander();
        $this->assertSame('paid', $this->derniereCommande()->payment_status);
    }

    public function test_app_previous_keys_permet_de_lire_la_cle_de_l_administration(): void
    {
        $cleAdmin = random_bytes(32);
        $chiffre = (new \Illuminate\Encryption\Encrypter($cleAdmin, 'AES-256-CBC'))->encryptString('secret-test');

        config(['app.previous_keys' => ['base64:' . base64_encode($cleAdmin)]]);
        $this->app->forgetInstance('encrypter');
        Crypt::clearResolvedInstances();

        $this->assertSame('secret-test', Crypt::decryptString($chiffre));
    }

    public function test_le_paiement_a_la_livraison_ne_change_pas(): void
    {
        Http::preventStrayRequests();
        $this->commander('', 'cod');

        $commande = $this->derniereCommande();
        $this->assertSame(['pending_payment', 'pending', null], [$commande->status, $commande->payment_status, $commande->payment_gateway_code]);
    }

    public function test_les_anciennes_inscriptions_sont_fermees(): void
    {
        $compte = ['name' => 'x', 'email' => 'x@example.com', 'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'terms' => '1', 'device_name' => 'd'];

        foreach (['/ajax/register', '/ajax-register', '/api/auth/register', '/api/v1/auth/register'] as $adresse) {
            $this->assertContains($this->postJson($adresse, $compte)->status(), [302, 404, 405], $adresse);
        }
        $this->assertDatabaseCount('users', 0);

        $this->get('/ajax-register')->assertRedirect('/register');
        $this->assertSame(url('/ajax-register'), route('register'));
    }

    public function test_un_theme_ne_sert_que_ses_propres_fichiers(): void
    {
        DB::table('cms_themes')->insert(['id' => 1, 'slug' => 'demo', 'is_active' => 1]);
        $stockage = str_replace('\\', '/', sys_get_temp_dir()) . '/banc_stockage_site_' . uniqid();
        $themes = "{$stockage}/app/public/cms/themes";
        File::ensureDirectoryExists("{$themes}/1/demo/assets");
        File::ensureDirectoryExists("{$themes}/demo/assets");
        File::put("{$themes}/1/demo/assets/a.css", 'PROPRE');
        File::put("{$themes}/demo/assets/b.css", 'COMMUN');
        File::put("{$stockage}/secret.txt", 'SECRET-TEMOIN');
        $this->app->useStoragePath($stockage);

        try {
            $this->get('/themes/1/1/assets/a.css')->assertOk()->assertSee('PROPRE');
            $this->get('/themes/1/1/assets/b.css')->assertOk()->assertSee('COMMUN');

            foreach ([6, 7] as $niveaux) {
                foreach (['%2e%2e/', '..%2F'] as $motif) {
                    $this->get('/themes/1/1/assets/' . str_repeat($motif, $niveaux) . 'secret.txt')
                        ->assertNotFound()->assertDontSee('SECRET-TEMOIN');
                }
            }
        } finally {
            File::deleteDirectory($stockage);
        }
    }
}
