<?php

namespace App\Jobs;

use App\Models\WhatsAppConversation;
use App\Models\WhatsAppMessage;
use App\Services\WhatsApp\Assistant;
use App\Services\WhatsApp\Cloud;
use App\Services\WhatsApp\Onboarding;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Répond au message d'un client. Lancé après la réponse au webhook (pas besoin de file d'attente).
 * Si le client envoie plusieurs messages à la suite, seul le dernier déclenche une réponse, qui les couvre tous.
 */
class ReplyToWhatsApp
{
    use Dispatchable;

    public function __construct(public int $messageId) {}

    public function handle(Assistant $assistant, Cloud $cloud, Onboarding $onboarding): void
    {
        $message = WhatsAppMessage::find($this->messageId);
        // robot coupé depuis l'admin : le propriétaire répond lui-même, les messages restent enregistrés
        if (! $message || ! config('whatsapp.enabled') || config('whatsapp.paused')) {
            return;
        }

        @set_time_limit(180);

        if (($wait = (int) config('whatsapp.debounce')) > 0) {
            sleep($wait);
        }

        // une seule réponse à la fois par conversation
        Cache::lock('whatsapp-reply-'.$message->conversation_id, 120)->block(100, function () use ($message, $assistant, $cloud, $onboarding) {
            $conversation = WhatsAppConversation::find($message->conversation_id);
            $latest = $conversation->messages()->where('direction', 'in')->max('id');
            $answered = $conversation->messages()->where('direction', 'out')->where('id', '>', $message->id)->exists();

            if ($latest !== $message->id || $answered || $conversation->botPaused()) {
                return; // un message plus récent sera traité, ou le propriétaire a pris la main
            }

            try {
                $text = $assistant->reply($conversation);
                // message qui ne concerne pas 01Fidélité (perso, autre produit…) : le robot se tait,
                // et le message reste « non lu » sur le téléphone du propriétaire
                if ($text === null || Assistant::isSilence($text)) {
                    return;
                }
                $cloud->markReadAndTyping((string) $message->wamid);
                // nom et type du commerce obtenus : la carte est créée et le lien de connexion inséré
                $text = $onboarding->apply($conversation, $text);
                $wamid = $cloud->sendText($conversation->wa_id, $text);
                $conversation->messages()->create([
                    'wamid' => $wamid ?: null, 'direction' => 'out', 'author' => 'bot', 'body' => $text,
                ]);
            } catch (Throwable $e) {
                Log::error('WhatsApp : réponse impossible', ['conversation' => $conversation->id, 'error' => $e->getMessage()]);
            }
        });
    }
}
