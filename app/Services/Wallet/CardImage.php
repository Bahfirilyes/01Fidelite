<?php

namespace App\Services\Wallet;

use App\Models\Customer;
use App\Models\Shop;
use App\Services\ImageService;
use Illuminate\Support\Facades\Storage;

/** Images des cartes Wallet : bandeau des tampons et icône du commerce (PNG, GD). */
class CardImage
{
    /** Bandeau avec les tampons du client (pleins / vides), aux couleurs du commerce. */
    public static function strip(Customer $customer, int $width, int $height): string
    {
        $shop = $customer->shop;
        $img = imagecreatetruecolor($width, $height);
        imagesavealpha($img, true);
        [$r, $g, $b] = self::rgb($shop->color);
        $bg = imagecolorallocate($img, (int) ($r * 0.82), (int) ($g * 0.82), (int) ($b * 0.82));
        imagefill($img, 0, 0, $bg);

        // carte à points : 10 pastilles remplies au prorata du solde
        $total = $shop->isPoints() ? 10 : max(1, $shop->stamps_required);
        $done = $shop->isPoints() ? (int) floor(min(1, $customer->balance() / $shop->goal()) * 10) : $customer->stamps;
        $rows = $total > 6 ? 2 : 1;
        $perRow = (int) ceil($total / $rows);
        $cell = min($width / ($perRow + 0.6), $height / ($rows + 0.5));
        $radius = (int) ($cell * 0.36);
        $startX = ($width - $cell * $perRow) / 2 + $cell / 2;
        $startY = ($height - $cell * $rows) / 2 + $cell / 2;

        $white = imagecolorallocate($img, 255, 255, 255);
        $ring = imagecolorallocatealpha($img, 255, 255, 255, 60);
        $fill = imagecolorallocate($img, $r, $g, $b);
        $thick = max(2, (int) ($radius * 0.14));

        for ($i = 0; $i < $total; $i++) {
            $cx = (int) ($startX + ($i % $perRow) * $cell);
            $cy = (int) ($startY + intdiv($i, $perRow) * $cell);
            if ($i < $done) {
                imagefilledellipse($img, $cx, $cy, $radius * 2, $radius * 2, $white);
                imagefilledellipse($img, $cx, $cy, (int) ($radius * 1.6), (int) ($radius * 1.6), $fill);
                // coche
                imagesetthickness($img, $thick);
                imageline($img, (int) ($cx - $radius * 0.38), $cy, (int) ($cx - $radius * 0.08), (int) ($cy + $radius * 0.3), $white);
                imageline($img, (int) ($cx - $radius * 0.08), (int) ($cy + $radius * 0.3), (int) ($cx + $radius * 0.42), (int) ($cy - $radius * 0.32), $white);
            } else {
                imagesetthickness($img, $thick);
                imagearc($img, $cx, $cy, $radius * 2, $radius * 2, 0, 360, $ring);
            }
        }

        return self::png($img);
    }

    /** Icône carrée du commerce (son logo, sinon l'icône 01Fidélité). */
    public static function icon(Shop $shop, int $size): string
    {
        $src = null;
        if ($shop->logo_path) {
            $disk = Storage::disk('public');
            $path = $disk->exists(ImageService::iconPath($shop->logo_path)) ? ImageService::iconPath($shop->logo_path) : $shop->logo_path;
            $src = @imagecreatefromstring((string) $disk->get($path)) ?: null;
        }
        $src ??= imagecreatefrompng(public_path('img/apple-touch-icon.png'));

        $out = imagecreatetruecolor($size, $size);
        imagesavealpha($out, true);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 255, 255, 255, 0));
        $w = imagesx($src);
        $h = imagesy($src);
        $scale = min($size / $w, $size / $h);
        $nw = (int) ($w * $scale);
        $nh = (int) ($h * $scale);
        imagecopyresampled($out, $src, (int) (($size - $nw) / 2), (int) (($size - $nh) / 2), 0, 0, $nw, $nh, $w, $h);

        return self::png($out);
    }

    /** @return array{0:int,1:int,2:int} */
    public static function rgb(?string $hex): array
    {
        $hex = ltrim((string) $hex ?: '#068fd9', '#');

        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }

    private static function png(\GdImage $img): string
    {
        ob_start();
        imagepng($img);

        return (string) ob_get_clean();
    }
}
