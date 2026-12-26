<?php

namespace Tests\Feature;

use App\Jobs\ReplyToWhatsApp;
use App\Models\WhatsAppConversation;
use App\Services\WhatsApp\Assistant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsAppSwitchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.admin_api.token' => 'jeton-admin', 'whatsapp.enabled' => true, 'whatsapp.debounce' => 0]);
    }

    public function test_jeton_obligatoire(): void
    {
        $this->putJson('/api/admin/whatsapp', ['paused' => true])->assertUnauthorized();
    }

    public function test_couper_puis_rallumer_le_robot(): void
    {
        $api = fn ($paused) => $this->withToken('jeton-admin')->putJson('/api/admin/whatsapp', ['paused' => $paused]);

        $api(true)->assertOk()->assertJson(['paused' => true, 'configured' => true]);
        $this->assertTrue(config('whatsapp.paused'));

        // robot coupé : le message est gardé mais personne ne répond
        Http::fake();
        $this->mock(Assistant::class)->shouldNotReceive('reply');
        $conversation = WhatsAppConversation::create(['wa_id' => '213555000111']);
        $msg = $conversation->messages()->create(['wamid' => 'a', 'direction' => 'in', 'author' => 'client', 'body' => 'salam']);
        ReplyToWhatsApp::dispatchSync($msg->id);
        Http::assertNothingSent();

        $api(false)->assertOk()->assertJson(['paused' => false]);
        $this->withToken('jeton-admin')->getJson('/api/admin/whatsapp')->assertOk()->assertJson(['paused' => false, 'conversations_today' => 0]);
    }

    public function test_rallumer_le_robot_repond_aux_messages_restes_sans_reponse(): void
    {
        $api = fn ($paused) => $this->withToken('jeton-admin')->putJson('/api/admin/whatsapp', ['paused' => $paused]);
        $api(true)->assertOk();

        // pendant la coupure : un client sans réponse, un client à qui le propriétaire a répondu,
        // un client trop ancien (hors fenêtre de 24 h), une conversation reprise par le propriétaire
        $waiting = WhatsAppConversation::create(['wa_id' => '213555000111', 'last_inbound_at' => now()->subHours(2)]);
        $waiting->messages()->create(['wamid' => 'a', 'direction' => 'in', 'author' => 'client', 'body' => 'chhal soum ?'])
            ->forceFill(['created_at' => now()->subHours(2)])->save();
        $answered = WhatsAppConversation::create(['wa_id' => '213555000222', 'last_inbound_at' => now()->subHour()]);
        $answered->messages()->create(['wamid' => 'b', 'direction' => 'in', 'author' => 'client', 'body' => 'salam']);
        $answered->messages()->create(['wamid' => 'c', 'direction' => 'out', 'author' => 'humain', 'body' => 'salam !']);
        $old = WhatsAppConversation::create(['wa_id' => '213555000333', 'last_inbound_at' => now()->subHours(30)]);
        $old->messages()->create(['wamid' => 'd', 'direction' => 'in', 'author' => 'client', 'body' => 'la carte ?']);
        $taken = WhatsAppConversation::create(['wa_id' => '213555000444', 'last_inbound_at' => now()->subHour(), 'bot_paused_until' => now()->addHours(5)]);
        $taken->messages()->create(['wamid' => 'e', 'direction' => 'in', 'author' => 'client', 'body' => 'ok']);

        $api(false)->assertOk()->assertJson(['paused' => false, 'unanswered' => 1])
            ->assertJsonPath('message', fn ($m) => str_contains($m, '1 conversation(s)'));
        $this->assertTrue(\Illuminate\Support\Facades\Cache::has(\App\Console\Commands\WhatsAppCatchUp::FLAG));

        Http::fake(['graph.facebook.com/*' => fn () => Http::response(['messages' => [['id' => 'wamid.'.uniqid('', true)]]])]);
        $this->mock(Assistant::class)->shouldReceive('reply')->once()
            ->withArgs(fn ($c, $note) => $c->is($waiting) && str_contains($note, 'attend ta réponse depuis 2 heures'))
            ->andReturn('Pardon pour le retard. La carte est gratuite jusqu\'à 30 clients.');

        $this->artisan('whatsapp:catch-up')->assertSuccessful();
        $this->assertDatabaseHas('whatsapp_messages', ['conversation_id' => $waiting->id, 'author' => 'bot']);
        $this->assertFalse(\Illuminate\Support\Facades\Cache::has(\App\Console\Commands\WhatsAppCatchUp::FLAG));

        // deuxième passage de la tâche cron : plus rien à faire
        $this->artisan('whatsapp:catch-up')->assertSuccessful();
    }

    public function test_sans_demande_de_l_admin_la_tache_ne_fait_rien(): void
    {
        $c = WhatsAppConversation::create(['wa_id' => '213555000111', 'last_inbound_at' => now()]);
        $c->messages()->create(['wamid' => 'a', 'direction' => 'in', 'author' => 'client', 'body' => 'salam']);
        $this->mock(Assistant::class)->shouldNotReceive('reply');

        $this->artisan('whatsapp:catch-up')->assertSuccessful();
    }
}
