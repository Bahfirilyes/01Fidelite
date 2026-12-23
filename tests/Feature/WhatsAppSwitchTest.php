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
}
