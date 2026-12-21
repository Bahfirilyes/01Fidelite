<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Shop;
use App\Services\Wallet\AppleWallet;
use App\Services\Wallet\CardImage;
use App\Services\Wallet\GoogleWallet;
use App\Services\Wallet\Wallet;
use Throwable;

/** Ajout de la carte du client à Google Wallet / Apple Wallet, et images des cartes. */
class WalletController extends Controller
{
    /** Bouton « Ajouter à Google Wallet » : redirection vers Google avec la carte signée. */
    public function google(Shop $shop, string $token)
    {
        $customer = $this->customer($shop, $token);
        abort_unless(Wallet::google($shop), 404);
        try {
            $url = GoogleWallet::saveUrl($customer);
        } catch (Throwable $e) {
            report($e);

            return redirect()->to($customer->cardUrl())->with('error', __('card.wallet_error'));
        }
        $customer->forceFill(['wallet_google_at' => now(), 'wallet_updated_at' => now()])->saveQuietly();

        return redirect()->away($url);
    }

    /** Bouton « Ajouter à Apple Wallet » : téléchargement du .pkpass. */
    public function apple(Shop $shop, string $token)
    {
        $customer = $this->customer($shop, $token);
        abort_unless(Wallet::apple($shop), 404);
        try {
            $pkpass = AppleWallet::pkpass($customer);
        } catch (Throwable $e) {
            report($e);

            return redirect()->to($customer->cardUrl())->with('error', __('card.wallet_error'));
        }
        $customer->forceFill(['wallet_apple_at' => $customer->wallet_apple_at ?? now(), 'wallet_updated_at' => $customer->wallet_updated_at ?? now()])->saveQuietly();

        return response($pkpass, 200, [
            'Content-Type' => 'application/vnd.apple.pkpass',
            'Content-Disposition' => 'attachment; filename="'.$shop->slug.'.pkpass"',
            'Cache-Control' => 'no-store',
        ]);
    }

    /** Bandeau des tampons (Google Wallet le télécharge ; la version dans l'adresse change à chaque tampon). */
    public function strip(string $token, string $version)
    {
        $customer = Customer::with('shop')->where('token', $token)->firstOrFail();

        return response(CardImage::strip($customer, 1032, 336), 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=31536000, immutable']);
    }

    /** Logo carré du commerce pour Google Wallet. */
    public function icon(Shop $shop, string $version)
    {
        return response(CardImage::icon($shop, 660), 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=31536000, immutable']);
    }

    private function customer(Shop $shop, string $token): Customer
    {
        abort_unless($shop->isOnline(), 503);

        return $shop->customers()->where('token', $token)->firstOrFail()->setRelation('shop', $shop);
    }
}
