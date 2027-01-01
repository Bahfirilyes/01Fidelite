<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Shop;
use App\Services\ShopFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Commerce lié à 01Salon : une seule carte pour la fidélité, le tour et les rendez-vous. */
class SalonCardTest extends TestCase
{
    use RefreshDatabase;

    private Shop $shop;

    private string $key;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = app(ShopFactory::class)->create(['shop' => 'Barber Yacine', 'activity' => 'coiffeur', 'name' => 'Yacine', 'email' => 'y@ex.dz', 'password' => 'motdepasse1', 'whatsapp' => '0555123491'])->refresh();
        $this->actingAs($this->shop->owner)->post(route('salon.key'));
        auth()->logout();
        $this->key = $this->shop->refresh()->salon_key;
        $this->withToken($this->key)->postJson('/api/salon/link', ['salon_name' => 'Barber Yacine', 'salon_url' => 'https://salon.test/s/barber-yacine', 'queue' => true, 'booking' => true])->assertOk();
        $this->withoutToken();
        $this->shop->refresh();
    }

    private function customer(?string $phone = '213770112233'): Customer
    {
        return $this->shop->customers()->create(['name' => 'Amine', 'phone' => $phone, 'locale' => 'fr'])->setRelation('shop', $this->shop);
    }

    private function url(Customer $c, string $path = ''): string
    {
        return route('card.salon.state', [$this->shop->slug, $c->token]).$path;
    }

    private function state(array $extra = []): array
    {
        return $extra + [
            'name' => 'Barber Yacine', 'online' => true, 'open_now' => true, 'hours_today' => ['09:00–19:00'],
            'queue' => ['accepts' => true, 'waiting' => 2, 'eta' => 45],
            'booking' => ['services' => [['id' => 7, 'name' => 'Coupe', 'duration' => 20, 'price' => 300]], 'staff' => [['id' => 1, 'name' => 'Walid']], 'days' => [['date' => today()->toDateString(), 'open' => true]]],
            'ticket' => null, 'bookings' => [],
        ];
    }

    public function test_api_du_salon_deduite_de_sa_page(): void
    {
        $this->assertSame('https://salon.test/api/card/barber-yacine', $this->shop->salonApi());
    }

    public function test_la_carte_affiche_le_bloc_salon_et_plus_de_lien_vers_l_autre_appli(): void
    {
        $c = $this->customer();
        $this->get($c->cardUrl().'?lang=fr')->assertOk()
            ->assertSee('data-salon="'.$this->url($c).'"', false)
            ->assertDontSee('salon.test/s/barber-yacine', false);
    }

    public function test_etat_et_tour_en_une_touche_avec_le_numero_de_la_carte(): void
    {
        Http::fake([
            'salon.test/api/card/barber-yacine/ticket' => Http::response($this->state(['ticket' => ['number' => 3, 'status' => 'waiting', 'ahead' => 2, 'eta' => 45, 'staff' => null]])),
            'salon.test/api/card/barber-yacine*' => Http::response($this->state()),
        ]);
        $c = $this->customer();

        $this->getJson($this->url($c))->assertOk()->assertJsonPath('queue.waiting', 2);
        Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://salon.test/api/card/barber-yacine?') && $r['phone'] === '213770112233'
            && $r->hasHeader('Authorization', 'Bearer '.$this->key));

        $this->postJson($this->url($c, '/tour'))->assertOk()->assertJsonPath('ticket.number', 3);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/ticket') && $r['name'] === 'Amine' && $r['phone'] === '213770112233');
    }

    public function test_file_fermee_message_dans_la_langue_du_client(): void
    {
        Http::fake(['salon.test/*' => Http::response(['error' => 'closed'], 409)]);
        $this->postJson($this->url($this->customer(), '/tour?lang=fr'))->assertStatus(409)
            ->assertJsonPath('message', 'Le salon ne prend pas de tour en ligne pour le moment.');
    }

    public function test_salon_injoignable(): void
    {
        Http::fake(['salon.test/*' => fn () => throw new \Illuminate\Http\Client\ConnectionException('down')]);
        $this->getJson($this->url($this->customer()))->assertStatus(503);
    }

    public function test_rendez_vous_depuis_la_carte(): void
    {
        Http::fake([
            'salon.test/api/card/barber-yacine/slots*' => Http::response(['slots' => ['10:00', '10:15']]),
            'salon.test/api/card/barber-yacine/bookings' => Http::response($this->state(['bookings' => [['id' => 9, 'date' => today()->toDateString(), 'time' => '10:00', 'service' => 'Coupe', 'staff' => 'Walid', 'cancellable' => true]]])),
            'salon.test/api/card/barber-yacine/bookings/9/cancel' => Http::response($this->state()),
        ]);
        $c = $this->customer();
        $date = today()->toDateString();

        $this->getJson($this->url($c, '/creneaux?'.http_build_query(['service' => 7, 'date' => $date])))->assertOk()->assertJsonPath('slots.1', '10:15');
        $this->postJson($this->url($c, '/rdv'), ['service' => 7, 'date' => $date, 'time' => '10:00'])->assertOk()->assertJsonPath('bookings.0.id', 9);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/bookings') && $r['time'] === '10:00' && $r['phone'] === '213770112233');
        $this->postJson($this->url($c, '/rdv/9/annuler'))->assertOk()->assertJsonPath('bookings', []);
    }

    public function test_client_sans_numero_l_ajoute_depuis_la_carte(): void
    {
        Http::fake(['salon.test/*' => Http::response($this->state())]);
        $c = $this->customer(null);

        $this->getJson($this->url($c))->assertOk()->assertJsonPath('need_phone', true);
        $this->postJson($this->url($c, '/tour'))->assertStatus(422);
        $this->customer('213661000000');
        $this->postJson($this->url($c, '/telephone'), ['phone' => '0661 00 00 00'])->assertStatus(422); // numéro d'une autre carte
        $this->postJson($this->url($c, '/telephone'), ['phone' => '0770 99 88 77'])->assertOk()->assertJsonPath('queue.waiting', 2);
        $this->assertSame('213770998877', $c->fresh()->phone);
    }

    public function test_notification_du_salon_envoyee_sur_la_carte(): void
    {
        $c = $this->customer();
        $this->withToken($this->key)->postJson('/api/salon/notify', ['phone' => '0770112233', 'title' => 'Bientôt votre tour', 'body' => 'Plus que 1 personne'])
            ->assertOk()->assertJsonPath('ok', true);
        $this->withToken($this->key)->postJson('/api/salon/notify', ['phone' => '0661999999', 'title' => 'x', 'body' => 'y'])->assertNotFound();
        $this->withToken('fid_mauvaise')->postJson('/api/salon/notify', ['phone' => '0770112233', 'title' => 'x', 'body' => 'y'])->assertUnauthorized();
    }

    public function test_commerce_non_lie_pas_de_bloc_salon(): void
    {
        $this->shop->forceFill(['salon_url' => null, 'salon_linked_at' => null])->saveQuietly();
        $c = $this->customer();
        $this->get($c->cardUrl())->assertOk()->assertDontSee('data-salon=', false);
        $this->getJson($this->url($c))->assertNotFound();
    }
}
