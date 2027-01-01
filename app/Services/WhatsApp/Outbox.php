<?php

namespace App\Services\WhatsApp;

use App\Models\WhatsAppConversation;

/**
 * Envoie la réponse de l'IA comme le ferait une personne : création de la carte et lien si demandés,
 * plusieurs petits messages sans émoji, chacun après un temps de frappe, puis les vidéos demandées (démonstration, formation).
 */
class Outbox
{
    public function __construct(private Cloud $cloud, private Onboarding $onboarding, private Payments $payments, private Orders $orders) {}

    /**
     * @param  string|null  $replyTo  wamid du message du client (affiche « en train d'écrire… »)
     * @param  float  $alreadySpent  secondes déjà passées (réflexion de l'IA), déduites du premier temps de frappe
     */
    public function deliver(WhatsAppConversation $conversation, string $text, ?string $replyTo = null, float $alreadySpent = 0): int
    {
        $text = $this->onboarding->apply($conversation, $text);
        // reçu de paiement lu par l'IA : activation de l'abonnement pour un an
        $text = $this->payments->apply($conversation, $text);
        // commande (paiement à la livraison, affiche NFC) : notée pour l'admin central
        $text = $this->orders->apply($conversation, $text);
        $text = Assistant::joinNumbers(Assistant::extractVideo($text, $wantsVideo, $videos));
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

        // vidéos de formation : 2 au plus par réponse ; le nom reste dans l'historique pour ne pas la renvoyer
        foreach (array_slice($videos, 0, 2) as $key) {
            if ($training = Assistant::trainingVideo($key)) {
                $this->record($conversation, $this->cloud->sendVideo($conversation->wa_id, $training[0], $training[1]), "[Vidéo de formation envoyée : $key]");
                $sent++;
            }
        }

        return $sent;
    }

    private function record(WhatsAppConversation $conversation, string $wamid, string $body): void
    {
        $conversation->messages()->create(['wamid' => $wamid ?: null, 'direction' => 'out', 'author' => 'bot', 'body' => $body]);
    }
}
