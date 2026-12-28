<?php

namespace App\Services;

use App\Models\Shop;
use Illuminate\Support\Facades\Storage;

/**
 * Icône d'application carrée (écran d'accueil, installation Chrome, iPhone) :
 * fond plein à la couleur du commerce, logo centré dans un rond blanc.
 * Le logo reste dans la zone sûre des icônes « maskable » (80 % du centre) : Android peut la découper en rond ou en carré arrondi.
 */
class AppIcon
{
    public const SIZES = [180, 192, 512];

    public static function png(?Shop $shop, int $size): string
    {
        $img = imagecreatetruecolor($size, $size);
        imagesavealpha($img, true);
        [$r, $g, $b] = self::rgb($shop?->color ?: '#068fd9');
        imagefill($img, 0, 0, imagecolorallocate($img, $r, $g, $b));

        // rond blanc : 72 % de l'icône, dessiné en 4× puis réduit pour des bords lisses
        $big = $size * 4;
        $disc = imagecreatetruecolor($big, $big);
        imagealphablending($disc, false);
        imagesavealpha($disc, true);
        imagefill($disc, 0, 0, imagecolorallocatealpha($disc, 0, 0, 0, 127));
        imagefilledellipse($disc, intdiv($big, 2), intdiv($big, 2), (int) ($big * 0.72), (int) ($big * 0.72), imagecolorallocate($disc, 255, 255, 255));
        imagealphablending($img, true);
        imagecopyresampled($img, $disc, 0, 0, 0, 0, $size, $size, $big, $big);

        // logo dans le carré inscrit au rond (≈ 50 % de l'icône)
        $logo = self::logo($shop);
        $w = imagesx($logo);
        $h = imagesy($logo);
        $box = $size * 0.5;
        $k = min($box / $w, $box / $h);
        $nw = max(1, (int) round($w * $k));
        $nh = max(1, (int) round($h * $k));
        imagecopyresampled($img, $logo, intdiv($size - $nw, 2), intdiv($size - $nh, 2), 0, 0, $nw, $nh, $w, $h);

        ob_start();
        imagepng($img, null, 9);

        return (string) ob_get_clean();
    }

    /** Version de l'icône pour l'adresse (change quand le logo ou la couleur change : le téléphone recharge l'image). */
    public static function version(?Shop $shop): string
    {
        return substr(md5(($shop?->logo_path ?? '').'|'.($shop?->color ?? '').'|1'), 0, 8);
    }

    private static function logo(?Shop $shop): \GdImage
    {
        if ($shop?->logo_path) {
            $disk = Storage::disk('public');
            foreach ([$shop->logo_path, ImageService::iconPath($shop->logo_path)] as $path) {
                if ($disk->exists($path) && ($src = @imagecreatefromstring((string) $disk->get($path)))) {
                    return self::trim($src);
                }
            }
        }

        return imagecreatefrompng(public_path('img/logo-01.png'));
    }

    /** Retire les bords transparents ou blancs du logo, pour qu'il occupe bien le rond. */
    private static function trim(\GdImage $src): \GdImage
    {
        if (! imageistruecolor($src)) {
            imagepalettetotruecolor($src);
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $empty = function (int $x, int $y) use ($src): bool {
            $c = imagecolorat($src, $x, $y);
            $a = ($c >> 24) & 0x7F;
            $r = ($c >> 16) & 0xFF;
            $g = ($c >> 8) & 0xFF;
            $b = $c & 0xFF;

            return $a > 110 || ($r > 245 && $g > 245 && $b > 245);
        };
        $step = max(1, intdiv(max($w, $h), 400));
        [$x0, $y0, $x1, $y1] = [$w, $h, -1, -1];
        for ($y = 0; $y < $h; $y += $step) {
            for ($x = 0; $x < $w; $x += $step) {
                if (! $empty($x, $y)) {
                    $x0 = min($x0, $x); $y0 = min($y0, $y); $x1 = max($x1, $x); $y1 = max($y1, $y);
                }
            }
        }
        if ($x1 < 0 || ($x1 - $x0) < $w * 0.1 || ($y1 - $y0) < $h * 0.1) {
            return $src; // tout vide ou presque : on garde l'image telle quelle
        }
        $x1 = min($w - 1, $x1 + $step);
        $y1 = min($h - 1, $y1 + $step);

        return imagecrop($src, ['x' => $x0, 'y' => $y0, 'width' => $x1 - $x0 + 1, 'height' => $y1 - $y0 + 1]) ?: $src;
    }

    /** @return array{0:int,1:int,2:int} */
    private static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }

        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }
}
