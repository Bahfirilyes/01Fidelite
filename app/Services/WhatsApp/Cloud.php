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
            ...self::recipient($to),
            'type' => 'text',
            'text' => ['body' => mb_substr($body, 0, 4096), 'preview_url' => true],
        ]);

        if ($response->failed()) {
            throw new RuntimeException('WhatsApp : envoi refusé ('.$response->status().') '.$response->body());
        }

        return (string) $response->json('messages.0.id');
    }

    /** Envoie une vidéo hébergée à une adresse publique (MP4 H.264/AAC, 16 Mo max) ; renvoie le wamid. */
    public function sendVideo(string $to, string $link, ?string $caption = null): string
    {
        $video = array_filter(['link' => $link, 'caption' => $caption ? mb_substr($caption, 0, 1024) : null]);
        $response = $this->request()->post($this->endpoint(), [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            ...self::recipient($to),
            'type' => 'video',
            'video' => $video,
        ]);

        if ($response->failed()) {
            throw new RuntimeException('WhatsApp : vidéo refusée ('.$response->status().') '.$response->body());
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

    /** Destinataire : « to » pour un numéro, « recipient » pour l'identifiant Meta d'un client sans numéro (« DZ.123… »). */
    public static function recipient(string $to): array
    {
        return self::isUserId($to) ? ['recipient' => $to] : ['to' => $to];
    }

    public static function isUserId(string $waId): bool
    {
        return (bool) preg_match('/^[A-Z]{2}\./', $waId);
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
