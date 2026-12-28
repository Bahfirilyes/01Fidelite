<?php

namespace Tests\Feature;

use App\Models\Shop;
use App\Models\WhatsAppConversation;
use App\Services\ShopFactory;
use App\Services\WhatsApp\Assistant;
use App\Support\FlashOffer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsAppFollowUpTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-25 20:15');
        config(['whatsapp.enabled' => true, 'whatsapp.access_token' => 't', 'whatsapp.phone_number_id' => '123', 'services.admin_api.token' => 'jeton-admin']);
        Http::fake(['graph.facebook.com/*' => fn () => Http::response(['messages' => [['id' => 'wamid.'.uniqid('', true)]]])]);
    }

    /** Conversation : le client a écrit il y a $hours heures, le robot a répondu en dernier. */
    private function conversation(string $waId, float $hours, string $lastAuthor = 'bot'): WhatsAppConversation
    {
        $at = now()->subMinutes((int) ($hours * 60));
        $c = WhatsAppConversation::create(['wa_id' => $waId, 'name' => 'Karim', 'last_inbound_at' => $at]);
        $c->messages()->create(['wamid' => uniqid(), 'direction' => 'in', 'author' => 'client', 'body' => 'Comment ça marche ?', 'created_at' => $at]);
        if ($lastAuthor !== 'client') {
            $c->messages()->create(['wamid' => uniqid(), 'direction' => 'out', 'author' => $lastAuthor, 'body' => 'Réponse', 'created_at' => $at->copy()->addMinute()]);
        }

        return $c;
    }

    private function sentTo(): array
    {
        return collect(Http::recorded())->map(fn ($p) => $p[0]->data())->filter(fn ($d) => ($d['type'] ?? null) === 'text')->pluck('to')->unique()->values()->all();
    }

    public function test_relance_seulement_dans_la_fenetre_et_une_seule_fois(): void
    {
        $this->mock(Assistant::class)->shouldReceive('reply')->andReturn("Bonsoir Karim\n\nVous avez pu réfléchir pour la carte ?");

        $this->conversation('213500000001', 5);              // à relancer
        $this->conversation('213500000002', 1);              // trop récent
        $this->conversation('213500000003', 23.5);           // fenêtre de 24 h presque fermée
        $this->conversation('213500000004', 5, 'client');    // le robot s'était tu (hors sujet)
        $this->conversation('213500000005', 5, 'humain');    // le propriétaire a pris la main

        $this->artisan('whatsapp:follow-up')->assertSuccessful();
        $this->assertSame(['213500000001'], $this->sentTo());
        $this->assertSame(2, WhatsAppConversation::firstWhere('wa_id', '213500000001')->messages()->where('author', 'bot')->count() - 1);

        // deuxième passage le même soir : pas de nouvelle relance
        Http::fake(['graph.facebook.com/*' => fn () => Http::response(['messages' => [['id' => 'wamid.'.uniqid('', true)]]])]);
        $before = count(Http::recorded());
        $this->artisan('whatsapp:follow-up')->assertSuccessful();
        $this->assertCount($before, Http::recorded());
    }

    public function test_silence_de_l_ia_et_robot_coupe(): void
    {
        $this->mock(Assistant::class)->shouldReceive('reply')->andReturn('[[SILENCE]]');
        $c = $this->conversation('213500000001', 5);

        $this->artisan('whatsapp:follow-up')->assertSuccessful();
        $this->assertSame([], $this->sentTo());
        $this->assertNotNull($c->fresh()->followed_up_at);

        config(['whatsapp.paused' => true]);
        $this->conversation('213500000009', 5);
        $this->artisan('whatsapp:follow-up')->assertSuccessful();
        $this->assertNull(WhatsAppConversation::firstWhere('wa_id', '213500000009')->followed_up_at);
    }

    public function test_offre_limitee_compteur_reel(): void
    {
        $this->withToken('jeton-admin')->putJson('/api/admin/whatsapp/flash-offer', ['price' => 5000, 'seats' => 2, 'until' => '2027-01-15'])
            ->assertOk()->assertJsonPath('flash_offer.left', 2);
        $this->assertStringContainsString("5\u{00A0}000 DA au lieu de 5\u{00A0}900 DA", FlashOffer::prompt());
        $this->assertStringContainsString('Il reste exactement 2 place(s)', FlashOffer::prompt());

        $shops = collect(range(1, 3))->map(fn ($i) => app(ShopFactory::class)->create(['shop' => "Café $i", 'name' => 'K', 'email' => "k$i@ex.dz", 'password' => 'motdepasse1', 'whatsapp' => '055500011'.$i]));

        $this->withToken('jeton-admin')->postJson("/api/admin/accounts/{$shops[0]->id}/offer", ['type' => 'flash'])
            ->assertOk()->assertJsonPath('account.plan', 'pro')->assertJsonPath('account.expires_at', '2027-12-25');
        $this->assertStringContainsString('Il reste exactement 1 place(s)', FlashOffer::prompt());
        $this->withToken('jeton-admin')->postJson("/api/admin/accounts/{$shops[1]->id}/offer", ['type' => 'flash'])->assertOk();

        // plus de place : l'offre s'arrête, le robot n'en parle plus
        $this->withToken('jeton-admin')->postJson("/api/admin/accounts/{$shops[2]->id}/offer", ['type' => 'flash'])->assertStatus(422);
        $this->assertFalse(FlashOffer::active());
        $this->assertStringContainsString('Aucune offre limitée', FlashOffer::prompt());
        $this->withToken('jeton-admin')->getJson('/api/admin/meta')->assertJsonPath('flash_offer.sold', 2)->assertJsonPath('flash_offer.left', 0);

        $this->withToken('jeton-admin')->putJson('/api/admin/whatsapp/flash-offer', ['stop' => true])->assertOk()->assertJsonPath('flash_offer', null);
    }

    public function test_commerces_a_accompagner_et_pas_d_e_mail_factice(): void
    {
        $f = app(ShopFactory::class);
        $nouveau = $f->create(['shop' => 'Coiffure Amine', 'name' => 'A', 'email' => 'wa213500000001@whatsapp.invalid', 'password' => 'motdepasse1', 'whatsapp' => '213500000001']);
        $actif = $f->create(['shop' => 'Café Actif', 'name' => 'B', 'email' => 'b@ex.dz', 'password' => 'motdepasse1', 'whatsapp' => '0555000222']);
        foreach (range(1, 5) as $i) {
            $actif->customers()->create(['name' => "Client $i", 'phone' => '05550003'.str_pad($i, 2, '0', STR_PAD_LEFT)]);
        }

        $res = $this->withToken('jeton-admin')->getJson('/api/admin/accounts?f=onboarding')->assertOk();
        $this->assertSame(1, $res->json('counts.onboarding'));
        $this->assertSame(['Coiffure Amine'], array_column($res->json('data'), 'name'));
        $this->assertSame('whatsapp', $res->json('data.0.source'));
        $this->assertTrue($res->json('data.0.onboarding'));

        // rappel d'échéance par e-mail : jamais vers l'adresse interne d'un compte WhatsApp
        \Illuminate\Support\Facades\Notification::fake();
        Carbon::setTestNow(now()->addDays(13));
        $this->artisan('fidelite:remind-expiring')->assertSuccessful();
        \Illuminate\Support\Facades\Notification::assertNothingSentTo($nouveau->owner);
        \Illuminate\Support\Facades\Notification::assertSentTo($actif->owner, \App\Notifications\SubscriptionExpiring::class);
    }
}
