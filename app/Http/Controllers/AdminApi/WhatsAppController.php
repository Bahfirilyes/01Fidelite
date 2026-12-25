<?php

namespace App\Http\Controllers\AdminApi;

use App\Http\Controllers\Controller;
use App\Models\WhatsAppConversation;
use App\Support\FlashOffer;
use App\Support\Settings;
use Illuminate\Http\Request;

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
        ];
    }

    public function update(Request $request)
    {
        $paused = $request->validate(['paused' => ['required', 'boolean']])['paused'];
        Settings::put(['whatsapp_paused' => (bool) $paused]);

        return [
            'message' => $paused ? 'Robot WhatsApp coupé : vous répondez vous-même.' : 'Robot WhatsApp rallumé : il répond aux nouveaux messages.',
        ] + $this->show();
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
}
