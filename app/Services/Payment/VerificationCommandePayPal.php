<?php

namespace App\Services\Payment;

use App\Models\PaymentGateway;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Demande à PayPal si une commande a réellement été payée.
 *
 * La page de commande paie dans le navigateur puis nous transmet une référence :
 * n'importe qui peut en inventer une. Rien n'est « payé » tant que PayPal ne l'a
 * pas confirmé ici, de serveur à serveur.
 *
 * Sont vérifiés : l'encaissement (terminé, pas seulement approuvé), le montant,
 * la devise, et le BÉNÉFICIAIRE. L'identifiant client PayPal est public : sans ce
 * dernier contrôle, on pourrait se payer à soi-même et présenter la référence.
 */
class VerificationCommandePayPal
{
    private const API = [
        'live' => 'https://api-m.paypal.com',
        'sandbox' => 'https://api-m.sandbox.paypal.com',
    ];

    /**
     * @return string|null null si le paiement est confirmé, sinon le motif du doute.
     */
    public function motifDeDoute(PaymentGateway $passerelle, string $reference, float $montant, string $devise): ?string
    {
        // La référence entre dans une adresse : forme stricte exigée.
        if (! preg_match('/^[A-Z0-9]{8,40}$/D', $reference)) {
            return 'reference_invalide';
        }

        try {
            $identifiants = $this->identifiants($passerelle);
            if ($identifiants === null) {
                Log::error('Commande PayPal non vérifiable : clé secrète illisible ou absente côté site.', [
                    'passerelle' => $passerelle->id,
                    'aide' => "Renseigner les identifiants PayPal du site, ou ajouter l'APP_KEY de l'administration à APP_PREVIOUS_KEYS.",
                ]);

                return 'identifiants_indisponibles';
            }

            $client = $this->client($passerelle, $identifiants);
            $reponse = $client->get("/v2/checkout/orders/{$reference}");
            if (! $reponse->successful()) {
                return 'commande_introuvable';
            }

            $commande = (array) $reponse->json();
            $unites = collect($commande['purchase_units'] ?? []);

            if (($commande['status'] ?? null) !== 'COMPLETED' || $unites->isEmpty()) {
                return 'paiement_non_termine';
            }

            $encaissements = $unites->flatMap(fn ($unite) => data_get($unite, 'payments.captures', []));
            if ($encaissements->isEmpty() || $encaissements->contains(fn ($e) => ($e['status'] ?? null) !== 'COMPLETED')) {
                return 'encaissement_non_termine';
            }

            if ($encaissements->contains(fn ($e) => strtoupper((string) data_get($e, 'amount.currency_code')) !== strtoupper($devise))) {
                return 'devise_differente';
            }

            // En centimes : une comparaison de décimaux refuserait un montant juste.
            $recu = $encaissements->sum(fn ($e) => (int) round((float) data_get($e, 'amount.value') * 100));
            if ($recu < (int) round($montant * 100)) {
                return 'montant_insuffisant';
            }

            $marchand = $this->marchand($client, $identifiants['client_id'], $devise);
            if ($marchand === null || $unites->contains(fn ($unite) => data_get($unite, 'payee.merchant_id') !== $marchand)) {
                return 'beneficiaire_different';
            }

            return null;
        } catch (\Throwable $e) {
            Log::error('Vérification PayPal impossible : ' . $e->getMessage(), ['reference' => $reference]);

            return 'verification_impossible';
        }
    }

    /**
     * Identifiants de la passerelle. L'administration chiffre la clé secrète avec
     * SA clé d'application : si le site ne peut pas la lire, on se rabat sur les
     * identifiants de sa propre configuration, à condition qu'il s'agisse de la
     * même application PayPal (une autre ne verrait pas la commande).
     *
     * @return array{client_id: string, client_secret: string}|null
     */
    private function identifiants(PaymentGateway $passerelle): ?array
    {
        $clientId = (string) $passerelle->paypal_client_id;

        try {
            $secret = (string) $passerelle->paypal_client_secret;
        } catch (DecryptException) {
            $secret = '';
        }

        if ($secret === '') {
            $config = (array) config('paypal.' . $this->mode($passerelle), []);
            if ($clientId !== '' && ($config['client_id'] ?? '') === $clientId) {
                $secret = (string) ($config['client_secret'] ?? '');
            }
        }

        return $clientId !== '' && $secret !== ''
            ? ['client_id' => $clientId, 'client_secret' => $secret]
            : null;
    }

    private function client(PaymentGateway $passerelle, array $identifiants): PendingRequest
    {
        $base = self::API[$this->mode($passerelle)];

        $jeton = Http::baseUrl($base)->timeout(15)->asForm()->acceptJson()
            ->withBasicAuth($identifiants['client_id'], $identifiants['client_secret'])
            ->post('/v1/oauth2/token', ['grant_type' => 'client_credentials'])
            ->throw()
            ->json('access_token');

        return Http::baseUrl($base)->timeout(15)->acceptJson()->withToken((string) $jeton);
    }

    /**
     * Compte marchand propriétaire de ces identifiants. PayPal ne le donne pas
     * directement : on le lit sur une commande vide créée par le serveur (son
     * bénéficiaire est par défaut le compte appelant). Elle n'est jamais
     * approuvée ni encaissée, et le résultat est gardé en cache.
     */
    private function marchand(PendingRequest $client, string $clientId, string $devise): ?string
    {
        $cle = 'paypal_marchand:' . sha1($clientId);

        if ($connu = Cache::get($cle)) {
            return (string) $connu;
        }

        $marchand = $client->withHeaders(['Prefer' => 'return=representation'])
            ->post('/v2/checkout/orders', [
                'intent' => 'CAPTURE',
                'purchase_units' => [['amount' => ['currency_code' => strtoupper($devise), 'value' => '1.00']]],
            ])
            ->throw()
            ->json('purchase_units.0.payee.merchant_id');

        if (! is_string($marchand) || $marchand === '') {
            return null;
        }

        Cache::put($cle, $marchand, now()->addDays(30));

        return $marchand;
    }

    private function mode(PaymentGateway $passerelle): string
    {
        return $passerelle->mode === 'live' ? 'live' : 'sandbox';
    }
}
