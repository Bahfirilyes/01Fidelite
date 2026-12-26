<?php

namespace App\Jobs;

use App\Models\WhatsAppConversation;
use App\Models\WhatsAppMessage;
use App\Services\WhatsApp\Assistant;
use App\Services\WhatsApp\Cloud;
use App\Services\WhatsApp\Outbox;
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

    /** @param string|null $note consigne interne au robot (ex. : le client attend depuis longtemps) */
    public function __construct(public int $messageId, public ?string $note = null) {}

    public function handle(Assistant $assistant, Cloud $cloud, Outbox $outbox): void
    {
        $message = WhatsAppMessage::find($this->messageId);
        // robot coupé depuis l'admin : le propriétaire répond lui-même, les messages restent enregistrés
        if (! $message || ! config('whatsapp.enabled') || config('whatsapp.paused')) {
            return;
        }

        @set_time_limit(420);

        if (($wait = (int) config('whatsapp.debounce')) > 0) {
            sleep($wait);
        }

        // une seule réponse à la fois par conversation
        Cache::lock('whatsapp-reply-'.$message->conversation_id, 360)->block(300, function () use ($message, $assistant, $cloud, $outbox) {
            $conversation = WhatsAppConversation::find($message->conversation_id);
            $latest = $conversation->messages()->where('direction', 'in')->max('id');
            $answered = $conversation->messages()->where('direction', 'out')->where('id', '>', $message->id)->exists();

            if ($latest !== $message->id || $answered || $conversation->botPaused()) {
                return; // un message plus récent sera traité, ou le propriétaire a pris la main
            }

            try {
                $started = microtime(true);
                $text = $assistant->reply($conversation, $this->note);
                // message qui ne concerne pas 01Fidélité (perso, autre produit…) : le robot se tait,
                // et le message reste « non lu » sur le téléphone du propriétaire
                if ($text === null || Assistant::isSilence($text)) {
                    // trace de chaque silence : un prospect ignoré à tort doit se voir dans le journal
                    Log::info('WhatsApp : le robot se tait', ['conversation' => $conversation->id, 'raison' => $text === null ? 'réponse vide' : 'hors sujet', 'message' => mb_substr((string) $message->body, 0, 80)]);

                    return;
                }
                $cloud->markReadAndTyping((string) $message->wamid);
                // carte et lien, plusieurs petits messages avec temps de frappe, vidéo si demandée
                $outbox->deliver($conversation, $text, (string) $message->wamid, microtime(true) - $started);
            } catch (Throwable $e) {
                Log::error('WhatsApp : réponse impossible', ['conversation' => $conversation->id, 'error' => $e->getMessage()]);
            }
        });
    }
}
