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
            'text' => ['body' => mb_substr(\App\Support\Bidi::auto($body), 0, 4096), 'preview_url' => true],
        ]);

        if ($response->failed()) {
            throw new RuntimeException('WhatsApp : envoi refusé ('.$response->status().') '.$response->body());
        }

        return (string) $response->json('messages.0.id');
    }

    /**
     * Envoie un modèle approuvé par Meta (seul message permis hors de la fenêtre de 24 h ; facturé par Meta).
     * $params : valeurs des variables {{1}}, {{2}}… du corps du modèle.
     */
    public function sendTemplate(string $to, string $name, string $lang, array $params = []): string
    {
        $template = ['name' => $name, 'language' => ['code' => $lang]];
        if ($params) {
            $template['components'] = [['type' => 'body', 'parameters' => array_map(fn ($v) => ['type' => 'text', 'text' => (string) $v], array_values($params))]];
        }
        $response = $this->request()->post($this->endpoint(), [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            ...self::recipient($to),
            'type' => 'template',
            'template' => $template,
        ]);

        if ($response->failed()) {
            throw new RuntimeException('WhatsApp : modèle refusé ('.$response->status().') '.$response->body());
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

    /**
     * Télécharge un média reçu (photo du client) : Meta donne d'abord une adresse temporaire, puis le fichier.
     * Renvoie ['mime' => …, 'bytes' => …].
     */
    public function downloadMedia(string $mediaId, int $maxBytes): array
    {
        $info = $this->request()->get(sprintf('https://graph.facebook.com/%s/%s', config('whatsapp.graph_version'), $mediaId));
        if ($info->failed() || ! $info->json('url')) {
            throw new RuntimeException('WhatsApp : média introuvable ('.$info->status().')');
        }
        if ((int) $info->json('file_size') > $maxBytes) {
            throw new RuntimeException('WhatsApp : média trop lourd ('.$info->json('file_size').' octets)');
        }

        $file = $this->request()->timeout(30)->get((string) $info->json('url'));
        if ($file->failed() || strlen($file->body()) > $maxBytes) {
            throw new RuntimeException('WhatsApp : téléchargement du média refusé ('.$file->status().')');
        }

        return ['mime' => (string) ($info->json('mime_type') ?: $file->header('Content-Type')), 'bytes' => $file->body()];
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
