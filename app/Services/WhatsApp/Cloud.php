<?php

namespace App\Services\WhatsApp;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Envoi de messages par l'API WhatsApp Cloud de Meta. */
class Cloud
{
    /** Envoie un texte ; renvoie l'identifiant WhatsApp du message (wamid). */
    public function sendText(string $to, string $body): string
    {
        $response = $this->request()->post($this->endpoint(), [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $to,
            'type' => 'text',
            'text' => ['body' => mb_substr($body, 0, 4096), 'preview_url' => true],
        ]);

        if ($response->failed()) {
            throw new RuntimeException('WhatsApp : envoi refusé ('.$response->status().') '.$response->body());
        }

        return (string) $response->json('messages.0.id');
    }

    /** Marque le message du client comme lu et affiche « en train d'écrire… » (jusqu'à la réponse, 25 s max). */
    public function markReadAndTyping(string $wamid): void
    {
        $this->request()->post($this->endpoint(), [
            'messaging_product' => 'whatsapp',
            'status' => 'read',
            'message_id' => $wamid,
            'typing_indicator' => ['type' => 'text'],
        ]);
    }

    private function request(): PendingRequest
    {
        return Http::withToken((string) config('whatsapp.access_token'))->acceptJson()->timeout(20);
    }

    private function endpoint(): string
    {
        return sprintf('https://graph.facebook.com/%s/%s/messages', config('whatsapp.graph_version'), config('whatsapp.phone_number_id'));
    }
}
