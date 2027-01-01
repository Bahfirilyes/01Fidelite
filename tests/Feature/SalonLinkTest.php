<?php

namespace Tests\Feature;

use App\Models\Shop;
use App\Services\ShopFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalonLinkTest extends TestCase
{
    use RefreshDatabase;

    private function shop(): Shop
    {
        return app(ShopFactory::class)->create(['shop' => 'Barber Yacine', 'activity' => 'coiffeur', 'name' => 'Yacine', 'email' => 'y@ex.dz', 'password' => 'motdepasse1', 'whatsapp' => '0555123491'])->refresh();
    }

    private function key(Shop $shop): string
    {
        $this->actingAs($shop->owner)->post(route('salon.key'))->assertRedirect();
        auth()->logout();

        return $shop->refresh()->salon_key;
    }

    public function test_cle_invalide_refusee(): void
    {
        $this->withToken('fid_inconnue')->postJson('/api/salon/link', ['salon_name' => 'X', 'salon_url' => 'https://s.test/s/x'])->assertUnauthorized();
        $this->postJson('/api/salon/stamp', ['phone' => '0770112233', 'name' => 'A'])->assertUnauthorized();
    }

    public function test_liaison_puis_boutons_sur_la_carte_et_qr_commun(): void
    {
        $shop = $this->shop();
        $key = $this->key($shop);

        $this->withToken($key)->postJson('/api/salon/link', ['salon_name' => 'Barber Yacine', 'salon_url' => 'https://salon.test/s/barber-yacine', 'queue' => true, 'booking' => true])
            ->assertOk()->assertJson(['join_url' => $shop->publicUrl()]);

        // avant la carte : présentation (tour, rendez-vous, cadeau), pas de bouton vers le salon, numéro obligatoire
        $this->get($shop->publicUrl().'?lang=fr')->assertOk()
            ->assertSee('Votre tour à distance')->assertSee('Vos rendez-vous')->assertSee('Votre cadeau fidélité')
            ->assertSee('Obligatoire : pour prendre votre tour', false)
            ->assertDontSee('salon.test', false);
        $this->post(route('card.store', $shop->slug), ['name' => 'Amine'])->assertSessionHasErrors('phone');

        // nouvelle clé : l'ancienne ne marche plus et la présentation du salon disparaît
        $this->key($shop);
        $this->withToken($key)->postJson('/api/salon/stamp', ['phone' => '0770112233', 'name' => 'Amine'])->assertUnauthorized();
        $this->get($shop->publicUrl().'?lang=fr')->assertDontSee('Votre tour à distance');
    }

    public function test_tampon_client_existant_ou_inscrit_par_son_numero(): void
    {
        $shop = $this->shop();
        $shop->forceFill(['welcome_stamp' => false])->save();
        $key = $this->key($shop);
        $existing = $shop->customers()->create(['name' => 'Karim', 'phone' => '213770445566', 'token' => str_repeat('k', 40)]);

        $this->withToken($key)->postJson('/api/salon/stamp', ['phone' => '0770 44 55 66', 'name' => 'Karim', 'ref' => 't1'])->assertOk()->assertJson(['stamps' => 1, 'created' => false]);
        $this->assertSame(1, $existing->refresh()->stamps);
        $this->assertSame('salon', $existing->events()->latest('id')->first()->method);

        // même passage renvoyé : pas de deuxième tampon
        $this->withToken($key)->postJson('/api/salon/stamp', ['phone' => '0770445566', 'name' => 'Karim', 'ref' => 't1'])->assertOk()->assertJson(['duplicate' => true]);
        $this->assertSame(1, $existing->refresh()->stamps);

        $this->withToken($key)->postJson('/api/salon/stamp', ['phone' => '0770112233', 'name' => 'Amine', 'locale' => 'ar', 'ref' => 't2'])->assertOk()->assertJson(['created' => true, 'stamps' => 1]);
        $this->assertSame(1, $shop->customers()->where('phone', '213770112233')->firstOrFail()->stamps);
    }
}
