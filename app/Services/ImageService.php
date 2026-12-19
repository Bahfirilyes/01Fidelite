<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver;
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

    public function delete(?string $path): void
    {
        if ($path) {
            Storage::disk('public')->delete($path);
        }
    }
}
