<?php

namespace App\Services;

use App\Models\Shop;
use App\Models\User;
use App\Support\WhatsApp;
use Illuminate\Support\Facades\DB;

/** Crée un compte commerçant + son commerce (inscription libre ou création par l'admin). */
class ShopFactory
{
    /**
     * @param  array{shop:string,name:string,email:string,password:string,whatsapp:?string,activity?:?string,plan?:string,expires_at?:?string,color?:?string,stamps_required?:?int,reward_text?:?string,reward_locale?:string}  $data
     *  color, stamps_required, reward_text : carte dessinée dans la démo du site vitrine
     */
    public function create(array $data): Shop
    {
        $reward = ['fr' => 'Un cadeau offert', 'ar' => 'هدية مجانية', 'en' => 'A free gift'];
        if (! empty($data['reward_text'])) {
            $reward[in_array($data['reward_locale'] ?? 'fr', ['fr', 'ar', 'en'], true) ? $data['reward_locale'] : 'fr'] = $data['reward_text'];
        }

        return DB::transaction(function () use ($data, $reward) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
            ]);

            $shop = new Shop([
                'name' => $data['shop'],
                'slug' => Shop::uniqueSlug($data['shop']),
                'activity' => $data['activity'] ?? null,
                'stamp_icon' => Shop::defaultStampIcon($data['activity'] ?? null),
                'whatsapp' => WhatsApp::normalize($data['whatsapp'] ?? null),
                'phone' => $data['whatsapp'] ?? null,
                'locales' => ['fr', 'ar'],
                'default_locale' => 'fr',
                'stamps_required' => $data['stamps_required'] ?? 10,
                'reward' => $reward,
                'stamp_method' => 'both',
                'stamp_code' => Shop::newCode(),
                'plan' => $data['plan'] ?? config('fidelite.trial_plan', 'pro'),
                'expires_at' => array_key_exists('expires_at', $data)
                    ? $data['expires_at']
                    : now()->addDays(config('fidelite.trial_days'))->toDateString(),
            ]);
            if (! empty($data['color'])) {
                $shop->color = $data['color'];
            }
            $shop->owner()->associate($user)->save();

            return $shop;
        });
    }
}
