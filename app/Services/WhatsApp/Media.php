<?php

namespace App\Services\WhatsApp;

use App\Models\WhatsAppMessage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Photos envoyées par les clients : téléchargées une fois chez Meta (le lien expire),
 * gardées sur le disque privé, puis jointes à la conversation envoyée à l'IA.
 */
class Media
{
    public const MAX_BYTES = 5 * 1024 * 1024;

    public const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    public function __construct(private Cloud $cloud) {}

    /** ['mime' => …, 'data' => base64] ou null (pas de photo, trop lourde, téléchargement impossible). */
    public function image(WhatsAppMessage $message): ?array
    {
        if (! $message->media_id) {
            return null;
        }

        $disk = Storage::disk('local');
        $base = 'whatsapp-media/'.$message->id;
        foreach (self::IMAGE_TYPES as $mime) {
            if ($disk->exists($path = $base.'.'.self::ext($mime))) {
                return ['mime' => $mime, 'data' => base64_encode($disk->get($path))];
            }
        }

        try {
            $file = $this->cloud->downloadMedia($message->media_id, self::MAX_BYTES);
        } catch (Throwable $e) {
            Log::warning('WhatsApp : photo du client non téléchargée', ['message' => $message->id, 'error' => $e->getMessage()]);

            return null;
        }
        $mime = strtolower(trim(explode(';', $file['mime'])[0]));
        if (! in_array($mime, self::IMAGE_TYPES, true)) {
            return null;
        }
        $disk->put($base.'.'.self::ext($mime), $file['bytes']);

        return ['mime' => $mime, 'data' => base64_encode($file['bytes'])];
    }

    private static function ext(string $mime): string
    {
        return ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime];
    }
}
