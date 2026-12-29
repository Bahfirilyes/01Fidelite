<?php

namespace App\Apps;

use App\Models\Shop;
use App\Models\User;
use App\Services\ShopFactory;
use Illuminate\Support\Str;

/**
 * « Mes applications », partie propre à 01Fidélité : le compte est le commerce.
 * Avec 01Salon, l'activation relie aussi la carte de fidélité (QR commun, tampon automatique).
 */
class LocalAccount
{
    /** Synchronisation des comptes liés (Sync) : le modèle du commerce et ses champs partagés avec les autres applis. */
    public const BUSINESS = \App\Models\Shop::class;

    public const SYNC = ['name', 'phone', 'whatsapp', 'address', 'wilaya'];

    public function business(User $user): ?\App\Models\Shop
    {
        return $user->shop;
    }

    /** Valeurs reçues d'une autre appli, au format de celle-ci. */
    public function incoming(array $values): array
    {
        if (array_key_exists('whatsapp', $values)) {
            $values['whatsapp'] = \App\Support\WhatsApp::normalize($values['whatsapp']);
        }

        return $values;
    }

    public function storeLogo(\Illuminate\Database\Eloquent\Model $b, \Illuminate\Http\UploadedFile $file): void
    {
        $b->logo_path = app(\App\Services\ImageService::class)->storeLogo($file, "shops/{$b->id}", $b->logo_path);
        $b->save();
    }

    public function removeLogo(\Illuminate\Database\Eloquent\Model $b): void
    {
        app(\App\Services\ImageService::class)->delete($b->logo_path);
        $b->logo_path = null;
        $b->save();
    }

    public function profile(User $user): array
    {
        $s = $user->shop;
        abort_unless($s, 404);

        return ['account_id' => $s->id, 'name' => $user->name, 'email' => $user->email, 'business' => $s->name, 'whatsapp' => $s->whatsapp, 'locale' => $user->locale ?? 'ar'];
    }

    public function userFor(int $accountId): ?User
    {
        return Shop::find($accountId)?->owner;
    }

    /** @return array{0: User, 1: int, 2: string} */
    public function create(array $data): array
    {
        $activity = $data['extra']['activity'] ?? null;
        $shop = app(ShopFactory::class)->create([
            'shop' => $data['business'], 'name' => $data['name'], 'email' => $data['email'], 'password' => $data['password'],
            'whatsapp' => $data['whatsapp'] ?? null,
            'activity' => array_key_exists((string) $activity, config('fidelite.activities')) ? $activity : null,
        ]);

        return [$shop->owner, $shop->id, $shop->name];
    }

    public function outgoingExtra(User $user, string $app): array
    {
        if ($app !== 'salon') {
            return [];
        }
        $shop = $user->shop;

        return ['kind' => $shop->activity === 'beaute' ? 'women' : 'men'] + $this->newKey($shop);
    }

    public function activated(User $user, string $app, array $extra): void
    {
        if ($app === 'salon' && filled($extra['salon_url'] ?? null)) {
            $this->setSalon($user->shop, $extra);
        }
    }

    public function provisioned(User $user, string $from, array $extra): array
    {
        if ($from !== 'salon' || blank($extra['salon_url'] ?? null)) {
            return [];
        }
        $shop = $user->shop;
        $key = $this->newKey($shop);
        $this->setSalon($shop, $extra);

        return $key;
    }

    /** Nouvelle clé de liaison 01Salon (comme Paramètres › 01Salon) ; renvoyée à 01Salon. */
    private function newKey(Shop $shop): array
    {
        $key = 'fid_'.Str::random(40);
        $shop->forceFill(['salon_key' => $key, 'salon_key_hash' => hash('sha256', $key)])->saveQuietly();

        return ['fidelite_key' => $key, 'fidelite_name' => $shop->name, 'fidelite_join' => $shop->publicUrl()];
    }

    private function setSalon(Shop $shop, array $extra): void
    {
        $shop->forceFill([
            'salon_name' => $extra['salon_name'] ?? null,
            'salon_url' => $extra['salon_url'],
            'salon_queue' => (bool) ($extra['queue'] ?? false),
            'salon_booking' => (bool) ($extra['booking'] ?? false),
            'salon_linked_at' => now(),
        ])->saveQuietly();
    }
}
