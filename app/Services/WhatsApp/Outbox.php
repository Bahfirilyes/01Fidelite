<?php

namespace App\Services\WhatsApp;

use App\Models\WhatsAppConversation;

/**
 * Envoie la réponse de l'IA comme le ferait une personne : création de la carte et lien si demandés,
 * plusieurs petits messages sans émoji, chacun après un temps de frappe, puis la vidéo de démonstration si demandée.
 */
class Outbox
{
    public function __construct(private Cloud $cloud, private Onboarding $onboarding) {}

    /**
     * @param  string|null  $replyTo  wamid du message du client (affiche « en train d'écrire… »)
     * @param  float  $alreadySpent  secondes déjà passées (réflexion de l'IA), déduites du premier temps de frappe
     */
    public function deliver(WhatsAppConversation $conversation, string $text, ?string $replyTo = null, float $alreadySpent = 0): int
    {
        $text = $this->onboarding->apply($conversation, $text);
        $text = Assistant::extractVideo($text, $wantsVideo);
        $video = $wantsVideo ? Assistant::demoVideoUrl() : null;
        $sent = 0;

        foreach (Assistant::parts($text) as $i => $part) {
            if ($replyTo && $i > 0) {
                $this->cloud->markReadAndTyping($replyTo);
            }
            $wait = Assistant::humanDelay($part, $i === 0) - ($i === 0 ? $alreadySpent : 0);
            if ($wait > 0) {
                usleep((int) ($wait * 1_000_000));
            }
            $this->record($conversation, $this->cloud->sendText($conversation->wa_id, $part), $part);
            $sent++;
        }

        if ($video) {
            $this->record($conversation, $this->cloud->sendVideo($conversation->wa_id, $video), '[Vidéo de démonstration envoyée]');
            $sent++;
        }

        return $sent;
    }

    private function record(WhatsAppConversation $conversation, string $wamid, string $body): void
    {
        $conversation->messages()->create(['wamid' => $wamid ?: null, 'direction' => 'out', 'author' => 'bot', 'body' => $body]);
    }
}
