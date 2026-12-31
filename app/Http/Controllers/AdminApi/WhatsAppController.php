<?php

namespace App\Http\Controllers\AdminApi;

use App\Http\Controllers\Controller;
use App\Console\Commands\WhatsAppCatchUp;
use App\Models\WhatsAppConversation;
use App\Models\WhatsAppOrder;
use App\Models\WhatsAppPayment;
use App\Services\WhatsApp\Payments;
use App\Support\FlashOffer;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** API d'administration : couper ou rallumer le robot WhatsApp (le propriétaire répond alors lui-même). */
class WhatsAppController extends Controller
{
    public function show()
    {
        return [
            'configured' => (bool) config('whatsapp.enabled'),
            'paused' => (bool) config('whatsapp.paused'),
            'conversations_today' => WhatsAppConversation::where('last_inbound_at', '>=', today())->count(),
            'follow_up' => [
                'at' => config('whatsapp.follow_up.at'),
                'enabled' => (bool) config('whatsapp.follow_up.enabled'),
                'last_run' => \Illuminate\Support\Facades\Cache::get('whatsapp.follow_up.last_run'),
            ],
            'flash_offer' => FlashOffer::summary(),
            'unanswered' => WhatsAppCatchUp::pending()->count(),
            'lessons' => [
                'last_run' => Cache::get('whatsapp.learn.last_run'),
                'items' => \App\Models\WhatsAppLesson::where('active', true)->orderByDesc('id')->get()
                    ->map(fn ($l) => ['id' => $l->id, 'text' => $l->text, 'at' => $l->created_at?->toIso8601String()])->all(),
            ],
            // preuves de paiement reçues par le robot ces 30 derniers jours, à vérifier sur BaridiMob
            'payments' => WhatsAppPayment::with('shop', 'conversation')->where('created_at', '>=', now()->subDays(30))
                ->latest('id')->limit(20)->get()->map(fn (WhatsAppPayment $p) => [
                    'id' => $p->id,
                    'shop' => $p->shop?->name,
                    'contact' => $p->conversation?->name,
                    'phone' => $p->conversation && ! \App\Services\WhatsApp\Cloud::isUserId($p->conversation->wa_id) ? $p->conversation->wa_id : null,
                    'plan' => config("fidelite.plans.{$p->plan}.name", $p->plan),
                    'amount' => $p->amount,
                    'status' => $p->status,
                    'reason' => $p->reason,
                    'expires_at' => $p->expires_at?->format('d/m/Y'),
                    'at' => $p->created_at->format('d/m H:i'),
                ])->all(),
        ];
    }

    public function update(Request $request)
    {
        $paused = (bool) $request->validate(['paused' => ['required', 'boolean']])['paused'];
        $wasPaused = (bool) config('whatsapp.paused');
        Settings::put(['whatsapp_paused' => $paused]);

        if ($paused) {
            $message = 'Robot WhatsApp coupé : vous répondez vous-même.';
        } elseif (! $wasPaused) {
            $message = 'Robot WhatsApp déjà allumé.';
        } else {
            // rattrapage lancé par la tâche cron dans la minute (le robot prend son temps pour chaque réponse)
            $pending = WhatsAppCatchUp::pending()->count();
            if ($pending > 0) {
                Cache::put(WhatsAppCatchUp::FLAG, true, now()->addHour());
            }
            $message = 'Robot WhatsApp rallumé : il répond aux nouveaux messages'
                .($pending > 0 ? " et, dans la minute, aux $pending conversation(s) restée(s) sans réponse." : '. Aucun message en attente.');
        }

        return ['message' => $message] + $this->show();
    }

    /** Offre limitée (1 an de Pro à prix réduit pour les N premiers) : la régler, ou l'arrêter avec stop=1. */
    public function flashOffer(Request $request)
    {
        if ($request->boolean('stop')) {
            FlashOffer::set(null);

            return ['message' => 'Offre limitée arrêtée : le robot n\'en parle plus.'] + $this->show();
        }

        $data = $request->validate([
            'price' => ['required', 'integer', 'min:1000', 'max:100000'],
            'seats' => ['required', 'integer', 'min:1', 'max:1000'],
            'until' => ['nullable', 'date', 'after_or_equal:today'],
        ]);
        FlashOffer::set($data);

        return ['message' => "Offre limitée lancée : 1 an de Pro à {$data['price']} DA pour les {$data['seats']} premiers. Le robot en parle dès maintenant."] + $this->show();
    }

    /**
     * Contacts du robot (prospects) pour le tableau de prospection de l'admin central.
     * ?since=ISO : seulement les conversations modifiées depuis (synchronisation incrémentale).
     */
    public function prospects(Request $request)
    {
        $since = $request->validate(['since' => ['nullable', 'date']])['since'] ?? null;

        return WhatsAppConversation::with('shop:id,name,activity,wilaya,plan')
            ->when($since, fn ($q) => $q->where('updated_at', '>=', $since))
            ->orderBy('id')->limit(1000)->get()
            ->map(function (WhatsAppConversation $c) {
                $in = $c->messages()->where('direction', 'in');

                return [
                    'wa_id' => $c->wa_id,
                    'name' => $c->name,
                    'first_at' => $c->created_at?->toIso8601String(),
                    'last_inbound_at' => $c->last_inbound_at?->toIso8601String(),
                    'messages' => (clone $in)->count(),
                    'first_message' => \Illuminate\Support\Str::limit((string) (clone $in)->orderBy('id')->value('body'), 200),
                    'last_message' => \Illuminate\Support\Str::limit((string) (clone $in)->orderByDesc('id')->value('body'), 200),
                    'shop' => $c->shop ? ['name' => $c->shop->name, 'activity' => config('fidelite.activities')[$c->shop->activity] ?? $c->shop->activity, 'wilaya' => $c->shop->wilaya, 'plan' => $c->shop->plan] : null,
                ];
            });
    }

    /** Preuve de paiement fausse ou virement non reçu : le commerce retrouve sa formule et son échéance d'avant. */
    /** Leçon jugée mauvaise par le propriétaire : le robot ne l'applique plus. */
    public function forgetLesson(\App\Models\WhatsAppLesson $lesson)
    {
        $lesson->update(['active' => false]);

        return ['message' => 'Leçon retirée : le robot ne l\'applique plus.'];
    }

    public function cancelPayment(WhatsAppPayment $payment)
    {
        Payments::cancel($payment);

        return ['message' => 'Paiement annulé'.($payment->shop ? " : « {$payment->shop->name} » revient à sa formule précédente." : '.')] + $this->show();
    }

    /** Commandes prises par le robot, pour l'admin central (after : dernier identifiant déjà repris). */
    public function orders(Request $request)
    {
        return ['data' => WhatsAppOrder::where('id', '>', (int) $request->query('after', 0))->orderBy('id')->limit(100)->get()
            ->map(fn (WhatsAppOrder $o) => [
                'id' => $o->id,
                'plan' => $o->plan,
                'nfc' => $o->nfc,
                'label' => $o->label(),
                'payment' => $o->payment,
                'price' => $o->price,
                'shop' => $o->shop_name,
                'name' => $o->contact,
                'phone' => $o->phone,
                'city' => $o->city,
                'created_at' => $o->created_at->toIso8601String(),
            ])->all()];
    }
}

