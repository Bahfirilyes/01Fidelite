<?php

namespace Database\Seeders;

use App\Models\Shop;
use App\Models\StampEvent;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Commerce de démonstration avec des clients et 45 jours d'activité.
 * Identifiants lus dans .env : FIDELITE_DEMO_EMAIL / FIDELITE_DEMO_PASSWORD.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $owner = User::updateOrCreate(
            ['email' => env('FIDELITE_DEMO_EMAIL', 'demo@fidelite.test')],
            ['name' => 'Commerce démo', 'password' => env('FIDELITE_DEMO_PASSWORD', 'change-me-demo'), 'role' => 'owner']
        );
        if ($owner->shop) {
            return;
        }

        $shop = new Shop([
            'name' => 'Café Les Oliviers',
            'slug' => 'cafe-les-oliviers',
            'activity' => 'cafe',
            'phone' => '0555 00 00 01',
            'whatsapp' => '213555000001',
            'address' => 'Boulevard Zighoud Youcef',
            'wilaya' => 'Alger',
            'color' => '#7a4a2a',
            'locales' => ['fr', 'ar', 'en'],
            'default_locale' => 'fr',
            'stamps_required' => 10,
            'reward' => ['fr' => 'Un café offert', 'ar' => 'قهوة مجانية', 'en' => 'A free coffee'],
            'stamp_method' => 'both',
            'stamp_code' => Shop::newCode(),
            'cooldown_minutes' => 180,
            'welcome_stamp' => true,
            'google_review_url' => 'https://g.page/r/exemple/review',
            'instagram' => 'https://instagram.com/exemple',
            'plan' => 'pro',
        ]);
        $shop->owner()->associate($owner)->save();

        $names = ['Karim', 'Amina', 'Yacine', 'Sara', 'Mehdi', 'Lina', 'Sofiane', 'Imane', 'Walid', 'Nour', 'Rayan', 'Meriem',
            'Anis', 'Yasmine', 'Bilal', 'Feriel', 'Hamza', 'Khadidja', 'Islam', 'Rania', 'Adel', 'Selma', 'Nassim', 'Dounia',
            'Fares', 'Asma', 'Riad', 'Lydia', 'Amine', 'Hiba', 'Omar', 'Chaima', 'Samir', 'Wafa', 'Zakaria', 'Ines'];

        foreach ($names as $i => $name) {
            $joined = now()->subDays(random_int(1, 45))->setTime(random_int(7, 19), random_int(0, 59));
            $c = $shop->customers()->make(['name' => $name, 'phone' => $i % 3 ? '2135550'.str_pad((string) (10000 + $i), 5, '0', STR_PAD_LEFT) : null, 'locale' => ['fr', 'ar', 'fr', 'en'][$i % 4]]);
            $c->created_at = $joined;
            $c->save();

            // visites : de quelques-unes à beaucoup, certains clients absents depuis longtemps
            $visits = $i % 7 === 0 ? random_int(1, 3) : random_int(2, 16);
            $absent = $i % 5 === 0;
            $at = $joined->copy();
            $stamps = 0;
            for ($v = 0; $v < $visits; $v++) {
                $at = $at->copy()->addDays(random_int(1, 4))->setTime(random_int(7, 20), random_int(0, 59));
                if ($at->isFuture() || ($absent && $at->gt(now()->subDays(25)))) {
                    break;
                }
                $stamps++;
                StampEvent::forceCreate(['shop_id' => $shop->id, 'customer_id' => $c->id, 'type' => 'stamp', 'method' => ['code', 'scan'][random_int(0, 1)], 'created_at' => $at]);
                if ($stamps === $shop->stamps_required && random_int(0, 3)) {
                    StampEvent::forceCreate(['shop_id' => $shop->id, 'customer_id' => $c->id, 'type' => 'reward', 'method' => 'code', 'created_at' => $at->copy()->addMinutes(2)]);
                    $c->rewards_redeemed++;
                    $stamps = 0;
                }
                $c->total_stamps++;
                $c->last_stamp_at = $at;
            }
            $c->stamps = min($stamps, $shop->stamps_required);
            $c->save();
        }
    }
}
