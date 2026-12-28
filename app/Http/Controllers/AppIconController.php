<?php

namespace App\Http\Controllers;

use App\Models\Shop;
use App\Services\AppIcon;

/** Icônes d'écran d'accueil (carte client d'un commerce, espace commerçant) et manifeste de l'espace commerçant. */
class AppIconController extends Controller
{
    public function shop(Shop $shop, int $size)
    {
        abort_unless(in_array($size, AppIcon::SIZES, true), 404);

        return $this->png(AppIcon::png($shop, $size));
    }

    public function app(int $size)
    {
        abort_unless(in_array($size, AppIcon::SIZES, true), 404);

        return $this->png(AppIcon::png(null, $size));
    }

    /** Espace commerçant installable sur l'écran d'accueil (« 01Fidélité »). */
    public function manifest()
    {
        $icon = fn (int $s, string $purpose) => ['src' => route('app.icon', $s), 'sizes' => "{$s}x{$s}", 'type' => 'image/png', 'purpose' => $purpose];

        return response()->json([
            'id' => route('dashboard'),
            'name' => '01Fidélité · Espace commerçant',
            'short_name' => '01Fidélité',
            'start_url' => route('dashboard'),
            // seulement l'espace commerçant : les cartes des clients (/c/…) ne s'ouvrent jamais dans cette appli
            'scope' => url('/dashboard'), // sans « / » final : Laravel redirige /dashboard/ vers /dashboard
            'display' => 'standalone',
            'background_color' => '#ffffff',
            'theme_color' => '#068fd9',
            'icons' => [$icon(192, 'any'), $icon(512, 'any'), $icon(512, 'maskable')],
        ], 200, ['Content-Type' => 'application/manifest+json'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private function png(string $png)
    {
        // l'adresse contient une version : l'image peut rester longtemps en cache
        return response($png, 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=2592000, immutable']);
    }
}
