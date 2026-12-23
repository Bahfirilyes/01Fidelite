<?php

namespace App\Http\Controllers\WhatsApp;

use App\Http\Controllers\Controller;
use App\Jobs\ReplyToWhatsApp;
use App\Models\WhatsAppConversation;
use App\Models\WhatsAppMessage;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/** Webhook de l'API WhatsApp Cloud : messages des clients et réponses envoyées depuis l'application. */
class WebhookController extends Controller
{
    /** Vérification de l'adresse par Meta, lors de l'inscription du webhook. */
    public function verify(Request $request)
    {
        $token = (string) config('whatsapp.verify_token');

        if ($token !== '' && $request->query('hub_mode') === 'subscribe'
            && hash_equals($token, (string) $request->query('hub_verify_token'))) {
            return response((string) $request->query('hub_challenge'), 200)->header('Content-Type', 'text/plain');
        }

        abort(403);
    }

    public function receive(Request $request)
    {
        $secret = (string) config('whatsapp.app_secret');
        $signature = (string) $request->header('X-Hub-Signature-256');
        if ($secret === '' || ! hash_equals('sha256='.hash_hmac('sha256', $request->getContent(), $secret), $signature)) {
            abort(403);
        }

        foreach ((array) $request->input('entry', []) as $entry) {
            foreach ((array) Arr::get($entry, 'changes', []) as $change) {
                $value = (array) Arr::get($change, 'value', []);
                if ((string) Arr::get($value, 'metadata.phone_number_id') !== (string) config('whatsapp.phone_number_id')) {
                    continue;
                }
                match (Arr::get($change, 'field')) {
                    'messages' => $this->customerMessages($value),
                    'smb_message_echoes' => $this->ownerMessages($value),
                    default => null,
                };
            }
        }

        return response()->noContent(200);
    }

    private function customerMessages(array $value): void
    {
        $names = collect(Arr::get($value, 'contacts', []))->pluck('profile.name', 'wa_id');

        foreach ((array) Arr::get($value, 'messages', []) as $msg) {
            $type = (string) Arr::get($msg, 'type');
            if ($type === 'reaction' || WhatsAppMessage::where('wamid', Arr::get($msg, 'id'))->exists()) {
                continue; // réactions ignorées ; Meta renvoie parfois le même message
            }

            $conversation = WhatsAppConversation::firstOrCreate(['wa_id' => (string) Arr::get($msg, 'from')]);
            $conversation->fill(['name' => $names[$conversation->wa_id] ?? $conversation->name, 'last_inbound_at' => now()])->save();

            $message = $conversation->messages()->create([
                'wamid' => Arr::get($msg, 'id'),
                'direction' => 'in',
                'author' => 'client',
                'type' => mb_substr($type, 0, 20),
                'body' => $this->bodyOf($msg),
            ]);

            ReplyToWhatsApp::dispatchAfterResponse($message->id);
        }
    }

    /** Messages écrits par le propriétaire dans l'application WhatsApp Business : Claude se met en retrait. */
    private function ownerMessages(array $value): void
    {
        foreach ((array) Arr::get($value, 'message_echoes', []) as $msg) {
            if (WhatsAppMessage::where('wamid', Arr::get($msg, 'id'))->exists()) {
                continue; // message envoyé par Claude lui-même
            }

            $conversation = WhatsAppConversation::firstOrCreate(['wa_id' => (string) Arr::get($msg, 'to')]);
            $conversation->messages()->create([
                'wamid' => Arr::get($msg, 'id'),
                'direction' => 'out',
                'author' => 'humain',
                'type' => mb_substr((string) Arr::get($msg, 'type'), 0, 20),
                'body' => $this->bodyOf($msg),
            ]);

            if (($hours = (int) config('whatsapp.human_pause_hours')) > 0) {
                $conversation->update(['bot_paused_until' => now()->addHours($hours)]);
            }
        }
    }

    /** Texte du message ; pour un média, une description entre crochets que Claude comprend. */
    private function bodyOf(array $msg): string
    {
        $type = (string) Arr::get($msg, 'type');
        $caption = trim((string) Arr::get($msg, "$type.caption", ''));

        $text = match ($type) {
            'text' => (string) Arr::get($msg, 'text.body'),
            'button' => (string) Arr::get($msg, 'button.text'),
            'interactive' => (string) (Arr::get($msg, 'interactive.button_reply.title') ?? Arr::get($msg, 'interactive.list_reply.title')),
            'audio' => '[Message vocal]',
            'image' => '[Photo]',
            'video' => '[Vidéo]',
            'document' => '[Document]',
            'sticker' => '[Autocollant]',
            'location' => '[Position partagée]',
            'contacts' => '[Contact partagé]',
            default => '[Message non pris en charge]',
        };

        // client venu d'une pub « Cliquer pour WhatsApp » : on garde le titre de la pub
        if ($ad = Arr::get($msg, 'referral.headline')) {
            $text = "[Venu de la publicité : $ad]\n".$text;
        }

        return mb_substr(trim($text.($caption !== '' ? "\n".$caption : '')), 0, 4000);
    }
}
