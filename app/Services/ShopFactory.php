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
     * @param  array{shop:string,name:string,email:string,password:string,whatsapp:?string,activity?:?string,plan?:string,expires_at?:?string}  $data
     */
    public function create(array $data): Shop
    {
        return DB::transaction(function () use ($data) {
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
                'stamps_required' => 10,
                'reward' => ['fr' => 'Un cadeau offert', 'ar' => 'هدية مجانية', 'en' => 'A free gift'],
                'stamp_method' => 'both',
                'stamp_code' => Shop::newCode(),
                'plan' => $data['plan'] ?? config('fidelite.trial_plan', 'pro'),
                'expires_at' => array_key_exists('expires_at', $data)
                    ? $data['expires_at']
                    : now()->addDays(config('fidelite.trial_days'))->toDateString(),
            ]);
            $shop->owner()->associate($user)->save();

            return $shop;
        });
    }
}
