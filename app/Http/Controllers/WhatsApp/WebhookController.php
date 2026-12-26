<?php

namespace App\Http\Controllers\WhatsApp;

use App\Http\Controllers\Controller;
use App\Jobs\ReplyToWhatsApp;
use App\Models\WhatsAppConversation;
use App\Models\WhatsAppMessage;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;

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
        // nom du client, par numéro ou par identifiant Meta (clients avec nom d'utilisateur)
        $names = [];
        foreach ((array) Arr::get($value, 'contacts', []) as $c) {
            foreach (array_filter([Arr::get($c, 'wa_id'), Arr::get($c, 'user_id')]) as $key) {
                $names[$key] = Arr::get($c, 'profile.name');
            }
        }

        foreach ((array) Arr::get($value, 'messages', []) as $msg) {
            $type = (string) Arr::get($msg, 'type');
            if ($type === 'reaction' || WhatsAppMessage::where('wamid', Arr::get($msg, 'id'))->exists()) {
                continue; // réactions ignorées ; Meta renvoie parfois le même message
            }

            $conversation = $this->conversationFor((string) Arr::get($msg, 'from'), (string) Arr::get($msg, 'from_user_id'));
            if (! $conversation) {
                Log::warning('WhatsApp : message sans numéro ni identifiant, ignoré', ['contenu' => self::masked($value)]);

                continue;
            }
            $conversation->fill(['name' => $names[$conversation->wa_id] ?? $conversation->name, 'last_inbound_at' => now()])->save();

            $message = $conversation->messages()->create([
                'wamid' => Arr::get($msg, 'id'),
                'direction' => 'in',
                'author' => 'client',
                'type' => mb_substr($type, 0, 20),
                'media_id' => in_array($type, ['image', 'sticker'], true) ? Arr::get($msg, "$type.id") : null,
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

            $conversation = $this->conversationFor((string) Arr::get($msg, 'to'), (string) Arr::get($msg, 'to_user_id'));
            if (! $conversation) {
                continue;
            }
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

    /**
     * Conversation du client. Clé : son numéro ; à défaut, l'identifiant Meta (« DZ.123… ») des clients qui ont
     * un nom d'utilisateur et ne partagent pas leur numéro. Si le numéro apparaît plus tard, la conversation le prend.
     */
    private function conversationFor(string $phone, string $userId): ?WhatsAppConversation
    {
        if ($phone === '' && $userId === '') {
            return null;
        }
        if ($phone === '') {
            return WhatsAppConversation::firstOrCreate(['wa_id' => $userId]);
        }

        $conversation = WhatsAppConversation::firstWhere('wa_id', $phone);
        if (! $conversation && $userId !== '' && ($byId = WhatsAppConversation::firstWhere('wa_id', $userId))) {
            $byId->update(['wa_id' => $phone]);

            return $byId;
        }

        return $conversation ?? WhatsAppConversation::create(['wa_id' => $phone]);
    }

    /** Contenu du webhook pour le journal, numéros et identifiants masqués (4 derniers caractères gardés). */
    public static function masked(array $value): array
    {
        array_walk_recursive($value, function (&$v, $k) {
            if (in_array($k, ['wa_id', 'from', 'to', 'user_id', 'from_user_id', 'to_user_id', 'parent_user_id', 'from_parent_user_id', 'display_phone_number'], true) && is_string($v)) {
                $v = str_repeat('*', max(0, mb_strlen($v) - 4)).mb_substr($v, -4);
            } elseif (in_array($k, ['body', 'caption', 'name'], true) && is_string($v)) {
                $v = '['.mb_strlen($v).' caractères]';
            }
        });

        return $value;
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
