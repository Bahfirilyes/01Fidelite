<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Encoders\PngEncoder;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\ImageManager;

/** Redimensionne les images envoyées et les enregistre en WebP (léger sur mobile). */
class ImageService
{
    public function store(UploadedFile $file, string $dir, int $width, ?int $height = null, ?string $old = null): string
    {
        $image = ImageManager::usingDriver(Driver::class)->decodePath($file->getRealPath());
        $image->orient();

        $height ? $image->coverDown($width, $height) : $image->scaleDown($width);

        $path = trim($dir, '/').'/'.Str::random(24).'.webp';
        Storage::disk('public')->put($path, (string) $image->encode(new WebpEncoder(quality: 80)));

        $this->delete($old);

        return $path;
    }

    /**
     * Logo du commerce : jamais recadré (un logo horizontal reste entier), marges vides
     * retirées, transparence conservée. Une icône carrée PNG est créée à côté
     * (écran d'accueil du téléphone, affiche) : voir iconPath().
     */
    public function storeLogo(UploadedFile $file, string $dir, ?string $old = null): string
    {
        $manager = ImageManager::usingDriver(Driver::class);
        $image = $manager->decodePath($file->getRealPath());
        $image->orient();
        try {
            $image->trim(12);
        } catch (\Throwable) {
            // image unie : on la garde telle quelle
        }

        $path = trim($dir, '/').'/'.Str::random(24).'.webp';
        $logo = (clone $image)->scaleDown(640, 320);
        Storage::disk('public')->put($path, (string) $logo->encode(new WebpEncoder(quality: 85)));

        // Icône 512×512 : logo centré sur fond blanc, avec une marge pour les icônes arrondies.
        $icon = $manager->createImage(512, 512)->fill('ffffff');
        $icon->insert((clone $image)->scale(...$this->fit($image->width(), $image->height(), 380)), alignment: 'center');
        Storage::disk('public')->put(self::iconPath($path), (string) $icon->encode(new PngEncoder()));

        $this->delete($old);

        return $path;
    }

    /** Chemin de l'icône carrée associée à un logo. */
    public static function iconPath(string $logoPath): string
    {
        return preg_replace('/\.webp$/', '', $logoPath).'-icon.png';
    }

    public function delete(?string $path): void
    {
        if ($path) {
            Storage::disk('public')->delete([$path, self::iconPath($path)]);
        }
    }

    /** Dimensions pour faire tenir w×h dans un carré de $box pixels. */
    private function fit(int $w, int $h, int $box): array
    {
        $k = $box / max($w, $h);

        return [max(1, (int) round($w * $k)), max(1, (int) round($h * $k))];
    }
}
