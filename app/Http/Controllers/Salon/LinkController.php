<?php

namespace App\Http\Controllers\Salon;

use App\Http\Controllers\Controller;
use App\Models\Shop;
use App\Support\WhatsApp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * API appelée par 01Salon, authentifiée par la clé de liaison du commerce (Paramètres › 01Salon).
 * - link : enregistre la page du salon (boutons « Prendre mon tour / Réserver » sur la carte) et renvoie le QR commun ;
 * - stamp : un client servi au salon gagne un tampon (retrouvé par son numéro, inscrit s'il n'a pas encore de carte) ;
 * - notify : notification d'un ticket ou rendez-vous pris depuis la carte, envoyée sur la carte.
 */
class LinkController extends Controller
{
    public function link(Request $request)
    {
        $shop = $this->shop($request);
        $data = $request->validate([
            'salon_name' => ['required', 'string', 'max:120'],
            'salon_url' => ['required', 'url', 'max:255'],
            'queue' => ['boolean'],
            'booking' => ['boolean'],
            'salon_id' => ['nullable', 'integer'],
        ]);
        // « Mes applications » : passage d'une appli à l'autre pour le même commerçant
        if (! empty($data['salon_id']) && $shop->owner) {
            \App\Apps\Apps::remember($shop->owner, 'salon', (int) $data['salon_id'], $data['salon_name']);
        }
        $shop->forceFill([
            'salon_name' => $data['salon_name'],
            'salon_url' => $data['salon_url'],
            'salon_queue' => (bool) ($data['queue'] ?? false),
            'salon_booking' => (bool) ($data['booking'] ?? false),
            'salon_linked_at' => $shop->salon_linked_at ?? now(),
        ])->saveQuietly();

        return response()->json(['name' => $shop->name, 'join_url' => $shop->publicUrl(), 'account_id' => $shop->id]);
    }

    public function unlink(Request $request)
    {
        $shop = $this->shop($request);
        if ($shop->owner) {
            \App\Apps\Apps::forget($shop->owner, 'salon');
        }
        $shop->forceFill(['salon_url' => null, 'salon_name' => null, 'salon_queue' => false, 'salon_booking' => false, 'salon_linked_at' => null])->saveQuietly();

        return response()->json(['ok' => true]);
    }

    public function stamp(Request $request)
    {
        $shop = $this->shop($request);
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'name' => ['required', 'string', 'max:80'],
            'locale' => ['nullable', 'in:fr,ar,en'],
            'ref' => ['nullable', 'string', 'max:20'],
        ]);
        if (! $shop->isOnline()) {
            return response()->json(['error' => 'offline'], 409);
        }
        if ($shop->isPoints()) {
            // carte à points : le montant de l'achat est inconnu, le commerçant les donne lui-même
            return response()->json(['error' => 'points'], 409);
        }
        $phone = WhatsApp::normalize($data['phone']);
        if (! $phone || strlen($phone) < 9) {
            return response()->json(['error' => 'phone'], 422);
        }
        // même passage envoyé deux fois (réseau) : un seul tampon
        if (! empty($data['ref']) && ! Cache::add("salon-stamp:{$shop->id}:{$data['ref']}", true, now()->addDays(2))) {
            return response()->json(['ok' => true, 'duplicate' => true]);
        }

        return DB::transaction(function () use ($shop, $data, $phone) {
            $customer = $shop->customers()->where('phone', $phone)->lockForUpdate()->first();
            $created = false;
            if (! $customer) {
                if (! $shop->acceptsNewCustomers()) {
                    return response()->json(['error' => 'full'], 409);
                }
                $customer = $shop->customers()->create(['name' => mb_substr(trim($data['name']), 0, 60), 'phone' => $phone, 'locale' => $data['locale'] ?? $shop->activeDefaultLocale()]);
                $created = true;
            }
            $customer->setRelation('shop', $shop);
            if ($created && $shop->welcome_stamp) {
                $customer->addBonus('welcome');
            }
            if ($customer->rewardReady()) {
                return response()->json(['ok' => true, 'reward_ready' => true, 'stamps' => $customer->stamps, 'card_url' => $customer->cardUrl()]);
            }
            $customer->addStamp('salon');

            return response()->json(['ok' => true, 'created' => $created, 'stamps' => $customer->stamps, 'total' => $shop->stamps_required, 'card_url' => $customer->cardUrl()]);
        });
    }

    /** Notification d'un ticket ou rendez-vous pris depuis la carte (« c'est bientôt votre tour »…) : envoyée sur la carte. */
    public function notify(Request $request)
    {
        $shop = $this->shop($request);
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'title' => ['required', 'string', 'max:80'],
            'body' => ['required', 'string', 'max:240'],
        ]);
        $phone = WhatsApp::normalize($data['phone']);
        $customer = $phone ? $shop->customers()->where('phone', $phone)->first() : null;
        if (! $customer) {
            return response()->json(['error' => 'customer'], 404);
        }
        $customer->setRelation('shop', $shop);

        return response()->json(['ok' => true, 'reached' => \App\Services\Push::send($customer, $data['title'], $data['body'])]);
    }

    private function shop(Request $request): Shop
    {
        $shop = Shop::findBySalonKey($request->bearerToken());
        abort_unless($shop, 401, 'Clé de liaison invalide.');

        return $shop;
    }
}
