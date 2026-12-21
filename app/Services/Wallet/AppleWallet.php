<?php

namespace App\Services\Wallet;

use App\Models\Customer;
use App\Models\WalletDevice;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Cartes Apple Wallet (.pkpass signé) et mises à jour automatiques :
 * l'iPhone s'enregistre auprès de notre service web (routes api/wallet/apple/v1/...),
 * on le prévient par APNs quand la carte change, puis il télécharge la nouvelle version.
 */
class AppleWallet
{
    public static function configured(): bool
    {
        $c = config('fidelite.wallet.apple');

        return filled($c['pass_type_id']) && filled($c['team_id']) && is_readable((string) $c['cert_file']) && is_readable((string) $c['wwdr_file']);
    }

    public static function serial(Customer $customer): string
    {
        return 'c'.$customer->id;
    }

    public static function customerFromSerial(string $serial): ?Customer
    {
        return preg_match('/^c(\d+)$/', $serial, $m) ? Customer::with('shop')->find((int) $m[1]) : null;
    }

    /** Jeton que l'iPhone renvoie à notre service web (créé au premier téléchargement). */
    public static function authToken(Customer $customer): string
    {
        if (! $customer->wallet_auth) {
            $customer->forceFill(['wallet_auth' => Str::random(32)])->saveQuietly();
        }

        return $customer->wallet_auth;
    }

    /* ---------- Fichier .pkpass ---------- */

    public static function pass(Customer $customer): array
    {
        $shop = $customer->shop;
        $locale = Wallet::locale($customer);
        [$r, $g, $b] = CardImage::rgb($shop->color);
        $t = fn (string $key, array $p = []) => __('card.'.$key, $p, $locale);

        $pass = [
            'formatVersion' => 1,
            'passTypeIdentifier' => config('fidelite.wallet.apple.pass_type_id'),
            'teamIdentifier' => config('fidelite.wallet.apple.team_id'),
            'serialNumber' => self::serial($customer),
            'organizationName' => $shop->name,
            'description' => $t('wallet_program').' '.$shop->name,
            'logoText' => $shop->name,
            'backgroundColor' => "rgb($r, $g, $b)",
            'foregroundColor' => 'rgb(255, 255, 255)',
            'labelColor' => 'rgb(235, 240, 255)',
            'webServiceURL' => rtrim(config('app.url'), '/').'/api/wallet/apple',
            'authenticationToken' => self::authToken($customer),
            'barcodes' => [['format' => 'PKBarcodeFormatQR', 'message' => $customer->scanUrl(), 'messageEncoding' => 'iso-8859-1', 'altText' => $customer->name]],
            'storeCard' => [
                'headerFields' => [[
                    'key' => 'stamps', 'label' => mb_strtoupper($t('wallet_stamps')),
                    'value' => $customer->stamps.' / '.$shop->stamps_required,
                    'changeMessage' => $t('wallet_new_stamp'),
                ]],
                'secondaryFields' => [
                    ['key' => 'name', 'label' => $t('wallet_client'), 'value' => $customer->name],
                    ['key' => 'reward', 'label' => $t('wallet_reward'), 'value' => Wallet::rewardText($customer)],
                ],
                'backFields' => array_values(array_filter([
                    // un nouveau message du commerce s'affiche en notification (%@ = le message)
                    ['key' => 'message', 'label' => $t('wallet_message'), 'value' => $customer->wallet_message ?: '—', 'changeMessage' => '%@'],
                    ['key' => 'card', 'label' => $t('wallet_card_link'), 'value' => $customer->cardUrl(), 'attributedValue' => '<a href="'.e($customer->cardUrl()).'">'.e($t('wallet_card_link')).'</a>'],
                    $shop->address ? ['key' => 'address', 'label' => $shop->wilaya ?: ' ', 'value' => $shop->address] : null,
                    $shop->phone ? ['key' => 'phone', 'label' => 'Tél.', 'value' => $shop->phone] : null,
                ])),
            ],
        ];

        // alerte de proximité : la carte s'affiche sur l'écran verrouillé près du commerce
        if ($shop->latitude !== null && $shop->longitude !== null) {
            $pass['locations'] = [[
                'latitude' => (float) $shop->latitude,
                'longitude' => (float) $shop->longitude,
                'relevantText' => Wallet::nearText($customer),
            ]];
            $pass['maxDistance'] = (int) config('fidelite.wallet.apple_radius', 150);
        }

        return $pass;
    }

    /** Fichier .pkpass signé (zip : pass.json, images, manifest.json, signature). */
    public static function pkpass(Customer $customer): string
    {
        if (! self::configured()) {
            throw new RuntimeException('Apple Wallet non configuré.');
        }
        $shop = $customer->shop;
        $files = [
            'pass.json' => json_encode(self::pass($customer), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'icon.png' => CardImage::icon($shop, 29),
            'icon@2x.png' => CardImage::icon($shop, 58),
            'icon@3x.png' => CardImage::icon($shop, 87),
            'logo.png' => CardImage::icon($shop, 50),
            'logo@2x.png' => CardImage::icon($shop, 100),
            'strip.png' => CardImage::strip($customer, 375, 123),
            'strip@2x.png' => CardImage::strip($customer, 750, 246),
        ];
        $manifest = array_map(fn ($content) => sha1($content), $files);
        $files['manifest.json'] = json_encode($manifest, JSON_UNESCAPED_SLASHES);
        $files['signature'] = self::sign($files['manifest.json']);

        $zipPath = tempnam(sys_get_temp_dir(), 'pkpass');
        $zip = new ZipArchive;
        $zip->open($zipPath, ZipArchive::OVERWRITE);
        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();
        $data = (string) file_get_contents($zipPath);
        @unlink($zipPath);

        return $data;
    }

    /** Signature PKCS#7 détachée (DER) du manifest, avec le certificat du Pass Type ID et l'intermédiaire WWDR. */
    private static function sign(string $manifest): string
    {
        [$cert, $key] = self::credentials();
        $dir = sys_get_temp_dir();
        $in = tempnam($dir, 'mf');
        $out = tempnam($dir, 'sig');
        file_put_contents($in, $manifest);
        try {
            $ok = openssl_pkcs7_sign($in, $out, $cert, $key, [], PKCS7_BINARY | PKCS7_DETACHED, config('fidelite.wallet.apple.wwdr_file'));
            if (! $ok) {
                throw new RuntimeException('Apple Wallet : signature impossible ('.openssl_error_string().').');
            }
            // sortie S/MIME : on garde la partie base64 de smime.p7s, convertie en DER
            $smime = (string) file_get_contents($out);
            $start = strpos($smime, 'filename="smime.p7s"');
            $body = substr($smime, $start + strlen('filename="smime.p7s"'));
            $body = substr($body, 0, strpos($body, '------'));

            return base64_decode(trim($body));
        } finally {
            @unlink($in);
            @unlink($out);
        }
    }

    /** Certificat et clé du Pass Type ID (.p12, ou .pem contenant les deux). */
    private static function credentials(): array
    {
        $file = config('fidelite.wallet.apple.cert_file');
        $raw = (string) file_get_contents($file);
        if (str_ends_with(strtolower($file), '.pem')) {
            return [$raw, [$raw, (string) config('fidelite.wallet.apple.cert_password')]];
        }
        if (! openssl_pkcs12_read($raw, $p12, (string) config('fidelite.wallet.apple.cert_password'))) {
            throw new RuntimeException('Apple Wallet : certificat .p12 illisible (mot de passe ? sinon le convertir : openssl pkcs12 -legacy -in apple-pass.p12 -out apple-pass.pem -nodes).');
        }

        return [$p12['cert'], $p12['pkey']];
    }

    /* ---------- Notifications de mise à jour (APNs) ---------- */

    /** Prévient les iPhone qui ont cette carte : ils viennent chercher la nouvelle version. */
    public static function push(Customer $customer): void
    {
        $devices = WalletDevice::where('customer_id', $customer->id)->get();
        if ($devices->isEmpty() || ! self::configured()) {
            return;
        }
        $pem = self::apnsPem();
        foreach ($devices as $device) {
            $ch = curl_init('https://api.push.apple.com/3/device/'.$device->push_token);
            curl_setopt_array($ch, [
                CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_2_0,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => '{}',
                CURLOPT_HTTPHEADER => ['apns-topic: '.config('fidelite.wallet.apple.pass_type_id'), 'apns-push-type: background', 'apns-priority: 5'],
                CURLOPT_SSLCERT => $pem,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 10,
            ]);
            $body = curl_exec($ch);
            $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);
            if ($status === 410 || ($status === 400 && str_contains((string) $body, 'BadDeviceToken'))) {
                $device->delete();
            } elseif ($status !== 200) {
                logger()->warning('Apple Wallet : notification refusée', ['customer' => $customer->id, 'status' => $status, 'body' => $body]);
            }
        }
    }

    /** Certificat + clé au format PEM pour APNs (créé une fois, dans le dossier privé). */
    private static function apnsPem(): string
    {
        $pem = storage_path('app/private/wallet/apns.pem');
        if (! is_file($pem) || filemtime($pem) < filemtime(config('fidelite.wallet.apple.cert_file'))) {
            [$cert, $key] = self::credentials();
            $keyPem = is_array($key) ? $key[0] : $key;
            if (! is_array($key)) {
                openssl_pkey_export($key, $keyPem);
            }
            File::ensureDirectoryExists(dirname($pem), 0700);
            File::put($pem, $cert.(is_array($key) ? '' : "\n".$keyPem));
            @chmod($pem, 0600);
        }

        return $pem;
    }
}
