<?php

namespace App\Services;

use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

class QrCode
{
    public static function svg(string $text, int $size = 320, int $margin = 1): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle($size, $margin), new SvgImageBackEnd()));
        $svg = $writer->writeString($text, 'UTF-8');

        // retire l'en-tête XML pour pouvoir l'insérer directement dans une page
        return preg_replace('/^<\?xml[^>]*\?>\s*/', '', $svg);
    }
}
