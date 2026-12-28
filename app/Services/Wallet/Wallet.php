<?php

namespace App\Services\Wallet;

use App\Models\Customer;
use App\Models\Shop;
use Illuminate\Support\Collection;
use Throwable;

use function Illuminate\Support\defer;

/**
 * Cartes Wallet (Apple et Google) d'un commerce : disponibilité, textes, et mises à jour
 * après la réponse HTTP (defer), pour ne jamais ralentir le commerçant ni le client.
 */
class Wallet
{
    /** Option incluse dans la formule du commerce et au moins un service configuré sur le serveur. */
    /** Fonction activée sur ce serveur (FIDELITE_WALLET=true) ? */
    public static function active(): bool
    {
        return (bool) config('fidelite.wallet.enabled');
    }

    public static function enabled(Shop $shop): bool
    {
        return self::active() && $shop->allows('wallet') && (GoogleWallet::configured() || AppleWallet::configured());
    }

    public static function google(Shop $shop): bool
    {
        return self::active() && $shop->allows('wallet') && GoogleWallet::configured();
    }

    public static function apple(Shop $shop): bool
    {
        return self::active() && $shop->allows('wallet') && AppleWallet::configured();
    }

    /* ---------- Textes ---------- */

    public static function locale(Customer $customer): string
    {
        $shop = $customer->shop;

        return in_array($customer->locale, $shop->activeLocales(), true) ? $customer->locale : $shop->activeDefaultLocale();
    }

    public static function rewardText(Customer $customer): string
    {
        $shop = $customer->shop;
        $locale = self::locale($customer);

        return $customer->rewardReady()
            ? __('card.wallet_reward_ready', ['reward' => $shop->tr('reward', $locale, $shop->activeDefaultLocale())], $locale)
            : (string) $shop->tr('reward', $locale, $shop->activeDefaultLocale());
    }

    /** Variables utilisables dans le texte de l'alerte de proximité. */
    public const NEAR_TOKENS = [
        '{prénom}' => 'Le prénom du client.',
        '{tampons}' => 'Ses tampons actuels.',
        '{total}' => 'Le nombre de tampons pour le cadeau.',
        '{reste}' => 'Les tampons qui lui manquent pour le cadeau.',
        '{cadeau}' => 'Le cadeau offert.',
        '{commerce}' => 'Le nom de votre commerce.',
    ];

    /** Texte affiché quand le client passe près du commerce (écran verrouillé de l'iPhone). */
    public static function nearText(Customer $customer): string
    {
        $shop = $customer->shop;
        $locale = self::locale($customer);
        $text = trim((string) ($shop->wallet_text[$locale] ?? '')) ?: self::defaultNearText($locale);

        return mb_substr(trim(\App\Support\Bidi::forLocale(strtr($text, [
            '{prénom}' => $customer->name,
            '{prenom}' => $customer->name,
            '{tampons}' => (string) $customer->balance(),
            '{total}' => (string) $shop->goal(),
            '{reste}' => (string) $customer->stampsLeft(),
            '{cadeau}' => (string) $shop->tr('reward', $locale, $shop->activeDefaultLocale()),
            '{commerce}' => $shop->name,
        ]), $locale)), 0, 120);
    }

    public static function defaultNearText(string $locale): string
    {
        return __('card.wallet_near', [], $locale);
    }

    /* ---------- Adresses des images (Google les télécharge) ---------- */

    public static function stripUrl(Customer $customer): string
    {
        // la version change avec les tampons et la couleur : Google retélécharge l'image
        $v = substr(md5($customer->balance().'|'.$customer->shop->goal().'|'.$customer->shop->color), 0, 10);

        return route('wallet.strip', [$customer->token, $v]);
    }

    public static function iconUrl(Shop $shop): string
    {
        $v = substr(md5((string) $shop->logo_path), 0, 10);

        return route('wallet.icon', [$shop->slug, $v]);
    }

    /* ---------- Mises à jour ---------- */

    /** Carte du client modifiée (tampon, cadeau) : Google et Apple sont prévenus. */
    public static function customerChanged(Customer $customer): void
    {
        if (! self::active() || (! $customer->wallet_google_at && ! $customer->wallet_apple_at)) {
            return;
        }
        $customer->forceFill(['wallet_updated_at' => now()])->saveQuietly();
        defer(fn () => self::safely(function () use ($customer) {
            if ($customer->wallet_google_at && GoogleWallet::configured()) {
                GoogleWallet::syncObject($customer);
            }
            if ($customer->wallet_apple_at) {
                AppleWallet::push($customer);
            }
        }));
    }

    /** Commerce modifié (nom, logo, couleur, cadeau, position, alerte) : toutes ses cartes sont mises à jour. */
    public static function shopChanged(Shop $shop): void
    {
        if (! self::active()) {
            return;
        }
        $customers = $shop->customers()->where(fn ($q) => $q->whereNotNull('wallet_google_at')->orWhereNotNull('wallet_apple_at'))->get();
        if ($customers->isEmpty()) {
            return;
        }
        Customer::whereIn('id', $customers->modelKeys())->update(['wallet_updated_at' => now()]);
        defer(fn () => self::safely(function () use ($shop, $customers) {
            if (GoogleWallet::configured()) {
                GoogleWallet::syncClass($shop);
            }
            foreach ($customers as $customer) {
                $customer->setRelation('shop', $shop);
                if ($customer->wallet_google_at && GoogleWallet::configured()) {
                    GoogleWallet::syncObject($customer);
                }
                if ($customer->wallet_apple_at) {
                    AppleWallet::push($customer);
                }
            }
        }));
    }

    /**
     * Message du commerce (message à tous, relance, rappel automatique) sur les cartes Wallet :
     * notification Android (Google) et notification de la carte sur iPhone (Apple).
     *
     * @return list<int> clients qui ont une carte Wallet (le message leur parviendra)
     */
    public static function message(Collection $customers, string $title, string $body): array
    {
        if (! self::active()) {
            return [];
        }
        $targets = $customers->filter(fn (Customer $c) => ($c->wallet_google_at || $c->wallet_apple_at) && $c->shop->allows('wallet'))->values();
        if ($targets->isEmpty()) {
            return [];
        }
        Customer::whereIn('id', $targets->modelKeys())->update(['wallet_message' => mb_substr($body, 0, 190), 'wallet_updated_at' => now()]);
        defer(fn () => self::safely(function () use ($targets, $title, $body) {
            foreach ($targets as $customer) {
                $customer->wallet_message = mb_substr($body, 0, 190);
                if ($customer->wallet_google_at && GoogleWallet::configured()) {
                    GoogleWallet::message($customer, $title, $body);
                }
                if ($customer->wallet_apple_at) {
                    AppleWallet::push($customer);
                }
            }
        }));

        return $targets->modelKeys();
    }

    private static function safely(callable $fn): void
    {
        try {
            $fn();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
