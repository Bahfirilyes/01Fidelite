<?php

namespace Tests\Feature;

use App\Services\ShopFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** L'appli commerçant et les cartes clients installées sur le même téléphone ne doivent pas se mélanger. */
class AppScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_l_appli_commercant_ne_couvre_que_son_espace_et_chaque_carte_que_son_lien(): void
    {
        $shop = app(ShopFactory::class)->create(['shop' => 'Café Scope', 'name' => 'Karim', 'email' => 'scope@ex.dz', 'password' => 'motdepasse1', 'whatsapp' => '0555123480'])->refresh();
        $customer = $shop->customers()->create(['name' => 'Amel', 'token' => str_repeat('b', 40)]);

        $app = $this->get(route('app.manifest'))->assertOk()->json();
        $this->assertSame(url('/dashboard'), $app['scope']);
        $this->assertStringStartsWith($app['scope'], $app['start_url']);
        $this->assertStringStartsNotWith($app['scope'], $customer->cardUrl()); // un lien de carte n'ouvre pas l'appli commerçant

        $card = $this->get(route('card.manifest', [$shop->slug, $customer->token]))->assertOk()->json();
        $this->assertSame($customer->cardUrl(), $card['scope']);
        $this->assertStringStartsNotWith($card['scope'], route('dashboard'));
    }

    public function test_le_qr_court_mene_a_la_fiche_dans_l_espace_commercant(): void
    {
        $shop = app(ShopFactory::class)->create(['shop' => 'Café Scope', 'name' => 'Karim', 'email' => 'scope2@ex.dz', 'password' => 'motdepasse1', 'whatsapp' => '0555123481'])->refresh();
        $customer = $shop->customers()->create(['name' => 'Amel', 'token' => str_repeat('c', 40)]);

        $this->assertSame(url('/s/'.$customer->token), $customer->scanUrl()); // QR et cartes Wallet : adresse inchangée
        $this->actingAs($shop->owner)->get($customer->scanUrl())->assertRedirect(route('scan.show', $customer->token));
        $this->assertStringStartsWith(url('/dashboard'), route('scan.show', $customer->token));
        $this->actingAs($shop->owner)->get(route('scan.show', $customer->token))->assertOk()->assertSee('Amel');
        $this->actingAs($shop->owner)->post(route('scan.stamp', $customer->token))->assertRedirect();
        $this->assertSame(1, $customer->refresh()->stamps);
    }
}
