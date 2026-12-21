<?php

namespace App\Services\Wallet;

use App\Models\Customer;
use App\Models\Shop;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Cartes Google Wallet (API REST « walletobjects », sans bibliothèque Google).
 * Une classe par commerce (nom, logo, couleur, position pour l'alerte de proximité),
 * un objet par client (tampons, QR code de la carte, messages du commerce).
 */
class GoogleWallet
{
    /** Google refuse certaines adresses IPv6 de serveurs (403 même sans identifiants) : on passe en IPv4. */
    private const NET = ['force_ip_resolve' => 'v4'];

    private const API = 'https://walletobjects.googleapis.com/walletobjects/v1/';

    private const SCOPE = 'https://www.googleapis.com/auth/wallet_object.issuer';

    public static function configured(): bool
    {
        $file = config('fidelite.wallet.google.key_file');

        return filled(config('fidelite.wallet.google.issuer_id')) && $file && is_readable($file);
    }

    public static function classId(Shop $shop): string
    {
        return config('fidelite.wallet.google.issuer_id').'.'.config('fidelite.wallet.google.prefix').'-shop-'.$shop->id;
    }

    public static function objectId(Customer $customer): string
    {
        return config('fidelite.wallet.google.issuer_id').'.'.config('fidelite.wallet.google.prefix').'-card-'.$customer->id;
    }

    /* ---------- Contenu ---------- */

    public static function classPayload(Shop $shop): array
    {
        $locale = $shop->activeDefaultLocale();
        $class = [
            'id' => self::classId($shop),
            'issuerName' => mb_substr($shop->name, 0, 40),
            'programName' => __('card.wallet_program', [], $locale),
            'programLogo' => ['sourceUri' => ['uri' => Wallet::iconUrl($shop)]],
            'hexBackgroundColor' => $shop->color,
            'countryCode' => 'DZ',
            'reviewStatus' => 'UNDER_REVIEW',
        ];
        // position du commerce : Google affiche une notification quand le client s'y trouve
        if ($shop->latitude !== null && $shop->longitude !== null) {
            $class['merchantLocations'] = [['latitude' => (float) $shop->latitude, 'longitude' => (float) $shop->longitude]];
        }

        return $class;
    }

    public static function objectPayload(Customer $customer): array
    {
        $shop = $customer->shop;
        $locale = Wallet::locale($customer);

        $object = [
            'id' => self::objectId($customer),
            'classId' => self::classId($shop),
            'state' => 'ACTIVE',
            'accountId' => strtoupper(substr($customer->token, 0, 8)),
            'accountName' => mb_substr($customer->name, 0, 40),
            'loyaltyPoints' => [
                'label' => __('card.wallet_stamps', [], $locale),
                'balance' => ['string' => $customer->stamps.' / '.$shop->stamps_required],
            ],
            'barcode' => ['type' => 'QR_CODE', 'value' => $customer->scanUrl(), 'alternateText' => $customer->name],
            'heroImage' => ['sourceUri' => ['uri' => Wallet::stripUrl($customer)]],
            'textModulesData' => [[
                'id' => 'reward',
                'header' => __('card.wallet_reward', [], $locale),
                'body' => Wallet::rewardText($customer),
            ]],
            'linksModuleData' => ['uris' => [['id' => 'card', 'uri' => $customer->cardUrl(), 'description' => __('card.wallet_card_link', [], $locale)]]],
        ];
        if ($shop->latitude !== null && $shop->longitude !== null) {
            $object['merchantLocations'] = [['latitude' => (float) $shop->latitude, 'longitude' => (float) $shop->longitude]];
        }

        return $object;
    }

    /* ---------- Bouton « Ajouter à Google Wallet » ---------- */

    /** Lien d'ajout : JWT signé contenant la classe du commerce et la carte du client. */
    public static function saveUrl(Customer $customer): string
    {
        $key = self::key();
        $jwt = self::jwt([
            'iss' => $key['client_email'],
            'aud' => 'google',
            'typ' => 'savetowallet',
            'iat' => time(),
            'origins' => [rtrim(config('app.url'), '/')],
            'payload' => [
                'loyaltyClasses' => [self::classPayload($customer->shop)],
                'loyaltyObjects' => [self::objectPayload($customer)],
            ],
        ], $key['private_key']);

        return 'https://pay.google.com/gp/v/save/'.$jwt;
    }

    /* ---------- Mises à jour ---------- */

    /** Met à jour la carte d'un client (tampons, cadeau…). Rien si le client ne l'a jamais ajoutée. */
    public static function syncObject(Customer $customer): void
    {
        self::put('loyaltyObject/'.self::objectId($customer), self::objectPayload($customer));
    }

    /** Met à jour la présentation du commerce (nom, logo, couleur, position). */
    public static function syncClass(Shop $shop): void
    {
        self::put('loyaltyClass/'.self::classId($shop), self::classPayload($shop));
    }

    /** Message du commerce sur la carte, avec notification Android. */
    public static function message(Customer $customer, string $header, string $body): bool
    {
        $res = self::api()->post(self::API.'loyaltyObject/'.self::objectId($customer).'/addMessage', ['message' => [
            'id' => 'm'.now()->format('YmdHis').random_int(100, 999),
            'header' => mb_substr($header, 0, 60),
            'body' => mb_substr($body, 0, 500),
            'messageType' => 'TEXT_AND_NOTIFY',
        ]]);
        if ($res->status() === 404) {
            return false; // carte jamais ajoutée
        }
        if ($res->failed()) {
            logger()->warning('Google Wallet : message refusé', ['customer' => $customer->id, 'status' => $res->status(), 'body' => $res->body()]);
        }

        return $res->successful();
    }

    private static function put(string $path, array $payload): void
    {
        $res = self::api()->put(self::API.$path, $payload);
        if ($res->failed() && $res->status() !== 404) {
            logger()->warning('Google Wallet : mise à jour refusée', ['path' => $path, 'status' => $res->status(), 'body' => $res->body()]);
        }
    }

    /* ---------- Authentification (compte de service) ---------- */

    private static function api(): \Illuminate\Http\Client\PendingRequest
    {
        return Http::withToken(self::accessToken())->withOptions(self::NET)->acceptJson()->timeout(15);
    }

    private static function accessToken(): string
    {
        return Cache::remember('google-wallet.token', 3000, function () {
            $key = self::key();
            $now = time();
            $assertion = self::jwt([
                'iss' => $key['client_email'],
                'scope' => self::SCOPE,
                'aud' => $key['token_uri'] ?? 'https://oauth2.googleapis.com/token',
                'iat' => $now,
                'exp' => $now + 3600,
            ], $key['private_key']);

            $res = Http::asForm()->withOptions(self::NET)->timeout(15)->post($key['token_uri'] ?? 'https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $assertion,
            ]);
            if (! $res->successful() || ! $res->json('access_token')) {
                throw new RuntimeException('Google Wallet : authentification refusée ('.$res->status().').');
            }

            return $res->json('access_token');
        });
    }

    /** @return array{client_email:string,private_key:string,token_uri?:string} */
    private static function key(): array
    {
        $key = json_decode((string) @file_get_contents(config('fidelite.wallet.google.key_file')), true);
        if (empty($key['client_email']) || empty($key['private_key'])) {
            throw new RuntimeException('Google Wallet : clé du compte de service illisible.');
        }

        return $key;
    }

    /** JWT signé RS256. */
    private static function jwt(array $claims, string $privateKey): string
    {
        $b64 = fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $data = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])).'.'.$b64(json_encode($claims, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        if (! openssl_sign($data, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Google Wallet : signature impossible.');
        }

        return $data.'.'.$b64($signature);
    }
}
