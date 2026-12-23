<?php

namespace App\Http\Controllers\AdminApi;

use App\Http\Controllers\Controller;
use App\Models\WhatsAppConversation;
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
}
