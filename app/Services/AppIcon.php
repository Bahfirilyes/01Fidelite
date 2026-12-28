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
        if ($shop && ! $shop->logo_path && ($letter = self::letter($shop))) {
            return $letter($size);
        }
        $logo = self::logo($shop);
        $info = self::analyze($logo);
        // recadrage : un logo à fond transparent perd seulement ses bords transparents (ses parties blanches,
        // ex. le « 1 » blanc de « 01 », font partie du dessin) ; un logo sur fond opaque (JPG sur blanc) perd ses bords blancs
        $logo = self::trim($logo, ! $info['transparent']);
        $brand = self::rgb($shop?->color ?: '#068fd9');

        $img = imagecreatetruecolor($size, $size);
        imagesavealpha($img, true);
        imagealphablending($img, true);

        if ($shop) {
            // carte d'un commerce : le logo seul, sans aucun fond ajouté (il garde sa transparence),
            // agrandi au maximum dans l'icône
            imagealphablending($img, false);
            imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
            imagealphablending($img, true);
            self::place($img, $logo, $size, 0.96, false);
        } elseif ($info['edge']) {
            // logo avec son propre fond (carré plein) : ce fond remplit toute l'icône, le logo est agrandi au centre
            imagefill($img, 0, 0, imagecolorallocate($img, ...$info['edge']));
            self::place($img, $logo, $size, 0.80, false);
        } elseif ($info['light'] || $info['white']) {
            // logo clair (blanc sur transparent) : posé directement sur la couleur du commerce, ou sur un fond sombre si elle est claire.
            // logo transparent avec des parties blanches ET colorées (ex. « 0 » bleu, « 1 » blanc) : fond bleu nuit,
            // sur lequel le blanc et la couleur restent visibles (un rond blanc ferait disparaître le blanc)
            $bg = $info['white'] || self::luma(...$brand) > 170 ? [22, 35, 59] : $brand;
            imagefill($img, 0, 0, imagecolorallocate($img, ...$bg));
            self::place($img, $logo, $size, 0.70, true);
        } else {
            // cas courant : fond à la couleur du commerce, logo dans un rond blanc
            imagefill($img, 0, 0, imagecolorallocate($img, ...$brand));
            $big = $size * 4; // dessiné en 4× puis réduit pour des bords lisses
            $disc = imagecreatetruecolor($big, $big);
            imagealphablending($disc, false);
            imagesavealpha($disc, true);
            imagefill($disc, 0, 0, imagecolorallocatealpha($disc, 0, 0, 0, 127));
            imagefilledellipse($disc, intdiv($big, 2), intdiv($big, 2), (int) ($big * 0.74), (int) ($big * 0.74), imagecolorallocate($disc, 255, 255, 255));
            imagecopyresampled($img, $disc, 0, 0, 0, 0, $size, $size, $big, $big);
            self::place($img, $logo, $size, 0.64, true);
        }

        ob_start();
        imagepng($img, null, 9);

        return (string) ob_get_clean();
    }

    /**
     * Commerce sans logo : son initiale en blanc sur sa couleur (comme l'en-tête de la carte).
     * Seulement pour une lettre latine ou un chiffre (la police n'a pas l'arabe) ; sinon le logo 01Fidélité.
     */
    private static function letter(Shop $shop): ?\Closure
    {
        $char = mb_strtoupper(mb_substr(trim((string) $shop->name), 0, 1));
        $font = resource_path('brand/Fraunces-Black144.ttf');
        if (! preg_match('/^[A-Z0-9À-Þ]$/u', $char) || ! is_file($font) || ! function_exists('imagettftext')) {
            return null;
        }

        return function (int $size) use ($shop, $char, $font): string {
            $img = imagecreatetruecolor($size, $size);
            imagefill($img, 0, 0, imagecolorallocate($img, ...self::rgb($shop->color ?: '#068fd9')));
            $pt = $size * 0.42;
            $box = imagettfbbox($pt, 0, $font, $char);
            $w = $box[2] - $box[0];
            $h = $box[1] - $box[7];
            imagettftext($img, $pt, 0, (int) (($size - $w) / 2 - $box[0]), (int) (($size + $h) / 2 - $box[1]), imagecolorallocate($img, 255, 255, 255), $font, $char);
            ob_start();
            imagepng($img, null, 9);

            return (string) ob_get_clean();
        };
    }

    /**
     * Place le logo au centre. $round : le plus grand rectangle de ses proportions dans un rond de diamètre $d
     * (un logo large prend toute la largeur du rond) ; sinon dans un carré de côté $d.
     */
    private static function place(\GdImage $img, \GdImage $logo, int $size, float $d, bool $round): void
    {
        $w = imagesx($logo);
        $h = imagesy($logo);
        $a = $w / $h;
        [$bw, $bh] = $round ? [$d * $a / sqrt(1 + $a * $a), $d / sqrt(1 + $a * $a)] : [$d, $d];
        $k = min($bw * $size / $w, $bh * $size / $h);
        $nw = max(1, (int) round($w * $k));
        $nh = max(1, (int) round($h * $k));
        imagecopyresampled($img, $logo, intdiv($size - $nw, 2), intdiv($size - $nh, 2), 0, 0, $nw, $nh, $w, $h);
    }

    /**
     * Le logo a-t-il un fond plein (bords opaques d'une même couleur, pas blanche) ? Est-il clair (blanc sur transparent) ?
     *
     * @return array{edge: ?array{0:int,1:int,2:int}, transparent: bool, light: bool, white: bool}
     */
    private static function analyze(\GdImage $logo): array
    {
        $w = imagesx($logo);
        $h = imagesy($logo);
        $px = function (int $x, int $y) use ($logo): array {
            $c = imagecolorat($logo, $x, $y);

            return [($c >> 16) & 0xFF, ($c >> 8) & 0xFF, $c & 0xFF, ($c >> 24) & 0x7F];
        };

        // bords : 40 points par côté
        $border = [];
        for ($i = 0; $i < 40; $i++) {
            $x = (int) ($i * ($w - 1) / 39);
            $y = (int) ($i * ($h - 1) / 39);
            array_push($border, $px($x, 0), $px($x, $h - 1), $px(0, $y), $px($w - 1, $y));
        }
        $opaque = array_filter($border, fn ($p) => $p[3] < 20);
        $edge = null;
        if (count($opaque) >= count($border) * 0.9) {
            $avg = [0, 0, 0];
            foreach ($opaque as $p) {
                $avg = [$avg[0] + $p[0], $avg[1] + $p[1], $avg[2] + $p[2]];
            }
            $avg = array_map(fn ($v) => (int) round($v / count($opaque)), $avg);
            $same = array_filter($opaque, fn ($p) => abs($p[0] - $avg[0]) + abs($p[1] - $avg[1]) + abs($p[2] - $avg[2]) < 60);
            if (count($same) >= count($opaque) * 0.85 && self::luma(...$avg) < 235) {
                $edge = $avg;
            }
        }

        // clarté moyenne des pixels visibles
        $step = max(1, intdiv(max($w, $h), 120));
        [$sum, $n, $white] = [0, 0, 0];
        for ($y = 0; $y < $h; $y += $step) {
            for ($x = 0; $x < $w; $x += $step) {
                $p = $px($x, $y);
                if ($p[3] < 60) {
                    $l = self::luma($p[0], $p[1], $p[2]);
                    $sum += $l;
                    $white += $l > 225 ? 1 : 0;
                    $n++;
                }
            }
        }

        // clair = blanc sur fond transparent (un logo sur fond blanc a des bords opaques : il est recadré, pas clair)
        $transparentBorder = count($opaque) < count($border) * 0.5;

        $light = ! $edge && $transparentBorder && $n > 0 && $sum / $n > 215;

        return [
            'edge' => $edge,
            'transparent' => $transparentBorder,
            'light' => $light,
            // parties blanches (au moins 8 % du dessin) sur fond transparent : invisibles sur un rond blanc
            'white' => ! $edge && ! $light && $transparentBorder && $n > 0 && $white / $n >= 0.08,
        ];
    }

    private static function luma(int $r, int $g, int $b): float
    {
        return 0.299 * $r + 0.587 * $g + 0.114 * $b;
    }

    /** Version de l'icône pour l'adresse (change quand le logo ou la couleur change : le téléphone recharge l'image). */
    public static function version(?Shop $shop): string
    {
        return substr(md5(($shop?->logo_path ?? '').'|'.($shop?->color ?? '').'|'.($shop?->logo_path ? '' : mb_substr((string) $shop?->name, 0, 1)).'|7'), 0, 8);
    }

    private static function logo(?Shop $shop): \GdImage
    {
        if ($shop?->logo_path) {
            $disk = Storage::disk('public');
            foreach ([$shop->logo_path, ImageService::iconPath($shop->logo_path)] as $path) {
                if ($disk->exists($path) && ($src = @imagecreatefromstring((string) $disk->get($path)))) {
                    if (! imageistruecolor($src)) {
                        imagepalettetotruecolor($src);
                    }

                    return $src;
                }
            }
        }

        return imagecreatefrompng(public_path('img/logo-01.png'));
    }

    /** Retire les bords transparents ou blancs du logo, pour qu'il occupe bien le rond. */
    private static function trim(\GdImage $src, bool $whiteIsEmpty = true): \GdImage
    {
        $w = imagesx($src);
        $h = imagesy($src);
        $empty = function (int $x, int $y) use ($src, $whiteIsEmpty): bool {
            $c = imagecolorat($src, $x, $y);
            $a = ($c >> 24) & 0x7F;
            $r = ($c >> 16) & 0xFF;
            $g = ($c >> 8) & 0xFF;
            $b = $c & 0xFF;

            return $a > 110 || ($whiteIsEmpty && $r > 245 && $g > 245 && $b > 245);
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
