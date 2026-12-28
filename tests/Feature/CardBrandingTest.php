<?php

namespace Tests\Feature;

use App\Services\ShopFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CardBrandingTest extends TestCase
{
    use RefreshDatabase;

    public function test_essentiel_affiche_01fidelite_et_01consulting_en_bas_de_la_carte_pas_le_pro(): void
    {
        config(['fidelite.vendor_url' => 'https://01consulting.eu/dz/', 'fidelite.vendor_name' => '01Consulting']);
        $shop = app(ShopFactory::class)->create(['shop' => 'Café Pub', 'name' => 'Karim', 'email' => 'pub@ex.dz', 'password' => 'motdepasse1', 'whatsapp' => '0555123490'])->refresh();
        $customer = $shop->customers()->create(['name' => 'Amel', 'token' => str_repeat('d', 40)]);
        $url = route('card.show', [$shop->slug, $customer->token]).'?lang=fr';

        $shop->forceFill(['plan' => 'essentiel'])->save();
        $this->assertTrue($shop->refresh()->allows('branding'));
        $this->get($url)->assertOk()
            ->assertSee('https://01consulting.eu/dz/fidelite.html', false)
            ->assertSee('>01Fidélité</a>', false)
            ->assertSee('>01Consulting</a>', false)
            ->assertSee('Commerçant ? Créez la vôtre');

        $shop->forceFill(['plan' => 'pro'])->save();
        $this->get($url)->assertOk()->assertDontSee('>01Consulting</a>', false);
    }
}
