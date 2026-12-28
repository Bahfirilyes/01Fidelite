<?php

namespace Tests\Feature;

use App\Services\ShopFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppIconTest extends TestCase
{
    use RefreshDatabase;

    public function test_manifeste_installable_avec_icones_aux_vraies_tailles(): void
    {
        $shop = app(ShopFactory::class)->create(['shop' => 'Café Test', 'name' => 'Karim', 'email' => 'k@ex.dz', 'password' => 'motdepasse1', 'whatsapp' => '0555000111'])->refresh();
        $customer = $shop->customers()->create(['name' => 'Sara']);

        $m = $this->get(route('card.manifest', [$shop->slug, $customer->token]))->assertOk()->json();
        $this->assertSame('standalone', $m['display']);
        $this->assertSame([['192x192', 'any'], ['512x512', 'any'], ['512x512', 'maskable']], array_map(fn ($i) => [$i['sizes'], $i['purpose']], $m['icons']));

        foreach ($m['icons'] as $icon) {
            $png = $this->get($icon['src'])->assertOk()->assertHeader('Content-Type', 'image/png')->getContent();
            [$w, $h] = getimagesizefromstring($png);
            $this->assertSame($icon['sizes'], "{$w}x{$h}");
        }

        $this->get('/icone/app-512.png')->assertOk();
        $this->get('/icone/app-100.png')->assertNotFound();
        $this->get('/app.webmanifest')->assertOk()->assertJsonPath('short_name', '01Fidélité');
    }
}
