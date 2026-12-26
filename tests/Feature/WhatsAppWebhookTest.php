<?php

namespace Tests\Feature;

use App\Jobs\ReplyToWhatsApp;
use App\Models\WhatsAppConversation;
use App\Models\WhatsAppMessage;
use App\Services\WhatsApp\Assistant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsAppWebhookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'whatsapp.enabled' => true,
            'whatsapp.verify_token' => 'verif',
            'whatsapp.app_secret' => 'secret',
            'whatsapp.access_token' => 'token',
            'whatsapp.phone_number_id' => '111',
            'whatsapp.debounce' => 0,
        ]);
    }

    private function webhook(array $payload)
    {
        $body = json_encode($payload);

        return $this->call('POST', '/api/whatsapp/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'secret'),
        ], $body);
    }

    private function payload(string $field, array $value): array
    {
        return ['object' => 'whatsapp_business_account', 'entry' => [['changes' => [[
            'field' => $field,
            'value' => ['messaging_product' => 'whatsapp', 'metadata' => ['phone_number_id' => '111']] + $value,
        ]]]]];
    }

    private function customerText(string $id, string $text): array
    {
        return $this->payload('messages', [
            'contacts' => [['profile' => ['name' => 'Sofiane'], 'wa_id' => '213555000111']],
            'messages' => [['from' => '213555000111', 'id' => $id, 'type' => 'text', 'text' => ['body' => $text]]],
        ]);
    }

    public function test_verification_meta(): void
    {
        $this->get('/api/whatsapp/webhook?hub.mode=subscribe&hub.verify_token=verif&hub.challenge=42')->assertOk()->assertSee('42');
        $this->get('/api/whatsapp/webhook?hub.mode=subscribe&hub.verify_token=faux&hub.challenge=42')->assertForbidden();
    }

    public function test_signature_obligatoire(): void
    {
        $this->postJson('/api/whatsapp/webhook', $this->customerText('wamid.1', 'salam'))->assertForbidden();
        $this->assertDatabaseCount('whatsapp_messages', 0);
    }

    public function test_message_client_enregistre_et_reponse_lancee(): void
    {
        Bus::fake();
        $this->webhook($this->customerText('wamid.1', 'كارطة'))->assertOk();
        $this->webhook($this->customerText('wamid.1', 'كارطة'))->assertOk(); // renvoi de Meta : ignoré

        $this->assertDatabaseCount('whatsapp_messages', 1);
        $conversation = WhatsAppConversation::firstOrFail();
        $this->assertSame('Sofiane', $conversation->name);
        Bus::assertDispatchedAfterResponse(ReplyToWhatsApp::class, 1);
    }

    public function test_reponse_envoyee_avec_claude(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out']]])]);
        $this->mock(Assistant::class)->shouldReceive('reply')->once()->andReturn('مرحبا! الكارطة بلاش حتى 30 زبون.');

        $this->webhook($this->customerText('wamid.1', 'كارطة'));

        $this->assertDatabaseHas('whatsapp_messages', ['wamid' => 'wamid.out', 'author' => 'bot', 'direction' => 'out']);
        Http::assertSent(fn ($r) => str_contains($r->url(), '/111/messages') && ($r['text']['body'] ?? null) === 'مرحبا! الكارطة بلاش حتى 30 زبون.' && $r['to'] === '213555000111');
    }

    public function test_seul_le_dernier_message_declenche_une_reponse(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out']]])]);
        $this->mock(Assistant::class)->shouldReceive('reply')->once()->andReturn('ok');

        $conversation = WhatsAppConversation::create(['wa_id' => '213555000111']);
        $first = $conversation->messages()->create(['wamid' => 'a', 'direction' => 'in', 'author' => 'client', 'body' => 'salam']);
        $second = $conversation->messages()->create(['wamid' => 'b', 'direction' => 'in', 'author' => 'client', 'body' => 'chhal soum?']);

        ReplyToWhatsApp::dispatchSync($first->id);
        ReplyToWhatsApp::dispatchSync($second->id);

        $this->assertSame(1, WhatsAppMessage::where('author', 'bot')->count());
    }

    public function test_le_robot_continue_apres_une_reponse_du_proprietaire(): void
    {
        $conversation = WhatsAppConversation::create(['wa_id' => '213555000111']);

        $this->webhook($this->payload('smb_message_echoes', [
            'message_echoes' => [['from' => '213699082386', 'to' => '213555000111', 'id' => 'wamid.h', 'type' => 'text', 'text' => ['body' => 'Je vous appelle']]],
        ]))->assertOk();

        $this->assertFalse($conversation->fresh()->botPaused());
        $this->assertDatabaseHas('whatsapp_messages', ['wamid' => 'wamid.h', 'author' => 'humain']);
    }

    public function test_le_proprietaire_prend_la_main(): void
    {
        config(['whatsapp.human_pause_hours' => 12]);
        $conversation = WhatsAppConversation::create(['wa_id' => '213555000111']);

        $this->webhook($this->payload('smb_message_echoes', [
            'message_echoes' => [['from' => '213699082386', 'to' => '213555000111', 'id' => 'wamid.h', 'type' => 'text', 'text' => ['body' => 'Je vous appelle']]],
        ]))->assertOk();

        $this->assertTrue($conversation->fresh()->botPaused());
        $this->assertDatabaseHas('whatsapp_messages', ['wamid' => 'wamid.h', 'author' => 'humain']);

        // pendant la pause, Claude ne répond pas
        Http::fake();
        $this->mock(Assistant::class)->shouldNotReceive('reply');
        $this->webhook($this->customerText('wamid.2', 'merci'));
        Http::assertNotSent(fn ($r) => isset($r['text']));
    }

    public function test_reponse_redigee_par_gemini(): void
    {
        config(['whatsapp.ai' => 'gemini', 'whatsapp.gemini_key' => 'gkey', 'whatsapp.gemini_model' => 'gemini-test']);
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['role' => 'model', 'parts' => [
                ['text' => 'je réfléchis', 'thought' => true],
                ['text' => 'Salam ! La carte est gratuite jusqu\'à 30 clients.'],
            ]]]]]),
            'graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out']]]),
        ]);

        $conversation = WhatsAppConversation::create(['wa_id' => '213555000111']);
        $conversation->messages()->create(['wamid' => 'a', 'direction' => 'out', 'author' => 'humain', 'body' => 'Bonjour']);
        $conversation->messages()->create(['wamid' => 'b', 'direction' => 'in', 'author' => 'client', 'body' => 'salam']);
        $conversation->messages()->create(['wamid' => 'c', 'direction' => 'out', 'author' => 'bot', 'body' => 'Wach t7eb ?']);
        $last = $conversation->messages()->create(['wamid' => 'd', 'direction' => 'in', 'author' => 'client', 'body' => 'chhal soum?']);

        ReplyToWhatsApp::dispatchSync($last->id);

        Http::assertSent(function ($r) {
            if (! str_contains($r->url(), 'generativelanguage.googleapis.com')) {
                return false;
            }

            return str_contains($r->url(), '/models/gemini-test:generateContent')
                && $r->header('x-goog-api-key') === ['gkey']
                && str_contains($r['systemInstruction']['parts'][0]['text'], '2 500 DA')
                && str_contains($r['systemInstruction']['parts'][0]['text'], '/register')
                && $r['generationConfig']['thinkingConfig']['thinkingLevel'] === 'low'
                && array_column($r['contents'], 'role') === ['user', 'model', 'user']; // commence par le client
        });
        $this->assertDatabaseHas('whatsapp_messages', ['author' => 'bot', 'body' => 'Salam ! La carte est gratuite jusqu\'à 30 clients.']);
    }

    public function test_gemini_surcharge_on_reessaie(): void
    {
        config(['whatsapp.ai' => 'gemini', 'whatsapp.gemini_key' => 'gkey', 'whatsapp.gemini_model' => 'gemini-test']);
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::sequence()
                ->push(['error' => ['message' => 'high demand']], 503)
                ->push(['candidates' => [['content' => ['role' => 'model', 'parts' => [['text' => 'Salam !']]]]]]),
            'graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out']]]),
        ]);

        $conversation = WhatsAppConversation::create(['wa_id' => '213555000111']);
        $last = $conversation->messages()->create(['wamid' => 'a', 'direction' => 'in', 'author' => 'client', 'body' => 'salam']);

        ReplyToWhatsApp::dispatchSync($last->id);

        $this->assertDatabaseHas('whatsapp_messages', ['author' => 'bot', 'body' => 'Salam !']);
    }

    public function test_autre_numero_ignore(): void
    {
        $payload = $this->customerText('wamid.1', 'salam');
        $payload['entry'][0]['changes'][0]['value']['metadata']['phone_number_id'] = '999';
        $this->webhook($payload)->assertOk();
        $this->assertDatabaseCount('whatsapp_messages', 0);
    }

    public function test_client_sans_numero_repondu_par_son_identifiant_meta(): void
    {
        config(['whatsapp.ai' => 'claude']);
        $this->mock(\App\Services\WhatsApp\Assistant::class)->shouldReceive('reply')->andReturn('Bonjour');
        Http::fake(['graph.facebook.com/*' => fn () => Http::response(['messages' => [['id' => 'wamid.'.uniqid('', true)]]])]);

        // client avec nom d'utilisateur : pas de « from », seulement « from_user_id »
        $this->webhook($this->payload('messages', [
            'contacts' => [['profile' => ['name' => 'Nadia'], 'user_id' => 'DZ.481900000000680']],
            'messages' => [['from_user_id' => 'DZ.481900000000680', 'id' => 'wamid.u1', 'type' => 'text', 'text' => ['body' => 'Prix ?']]],
        ]))->assertOk();

        $conversation = WhatsAppConversation::sole();
        $this->assertSame('DZ.481900000000680', $conversation->wa_id);
        $this->assertSame('Nadia', $conversation->name);
        Http::assertSent(fn ($r) => ($r->data()['type'] ?? null) === 'text' && $r['recipient'] === 'DZ.481900000000680' && ! isset($r->data()['to']));

        // plus tard le numéro est partagé : même conversation, désormais par numéro
        $this->webhook($this->payload('messages', [
            'contacts' => [['profile' => ['name' => 'Nadia'], 'wa_id' => '213555000999', 'user_id' => 'DZ.481900000000680']],
            'messages' => [['from' => '213555000999', 'from_user_id' => 'DZ.481900000000680', 'id' => 'wamid.u2', 'type' => 'text', 'text' => ['body' => 'Merci']]],
        ]))->assertOk();
        $this->assertSame('213555000999', WhatsAppConversation::sole()->wa_id);
    }

    public function test_message_sans_aucun_identifiant_ignore_et_journalise(): void
    {
        \Illuminate\Support\Facades\Log::spy();
        $this->webhook($this->payload('messages', [
            'messages' => [['id' => 'wamid.x', 'type' => 'text', 'text' => ['body' => 'secret']]],
        ]))->assertOk();

        $this->assertDatabaseCount('whatsapp_conversations', 0);
        \Illuminate\Support\Facades\Log::shouldHaveReceived('warning')->withArgs(fn ($m, $ctx) => str_contains($m, 'sans numéro')
            && $ctx['contenu']['messages'][0]['text']['body'] === '[6 caractères]');
    }

    public function test_photo_du_client_enregistree_avec_son_media(): void
    {
        Bus::fake();
        $this->webhook($this->payload('messages', [
            'contacts' => [['profile' => ['name' => 'Sofiane'], 'wa_id' => '213555000111']],
            'messages' => [['from' => '213555000111', 'id' => 'wamid.img', 'type' => 'image',
                'image' => ['id' => 'media-42', 'mime_type' => 'image/jpeg', 'caption' => 'mon logo']]],
        ]))->assertOk();

        $this->assertDatabaseHas('whatsapp_messages', ['wamid' => 'wamid.img', 'type' => 'image', 'media_id' => 'media-42', 'body' => "[Photo]\nmon logo"]);
    }

    public function test_photo_montree_a_gemini(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        config(['whatsapp.ai' => 'gemini', 'whatsapp.gemini_key' => 'gkey', 'whatsapp.gemini_model' => 'gemini-test']);
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['role' => 'model', 'parts' => [['text' => 'Joli logo, Café des Amis.']]]]]]),
            'graph.facebook.com/*/media-42' => Http::response(['url' => 'https://lookaside.fbsbx.com/whatsapp/media-42', 'mime_type' => 'image/jpeg', 'file_size' => 9]),
            'lookaside.fbsbx.com/*' => Http::response('JPEGBYTES', 200, ['Content-Type' => 'image/jpeg']),
            'graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out']]]),
        ]);

        $conversation = WhatsAppConversation::create(['wa_id' => '213555000111']);
        $conversation->messages()->create(['wamid' => 'a', 'direction' => 'in', 'author' => 'client', 'body' => 'je veux la carte']);
        $conversation->messages()->create(['wamid' => 'b', 'direction' => 'out', 'author' => 'bot', 'body' => 'Le nom de votre commerce ?']);
        $last = $conversation->messages()->create(['wamid' => 'c', 'direction' => 'in', 'author' => 'client', 'type' => 'image', 'media_id' => 'media-42', 'body' => '[Photo]']);

        ReplyToWhatsApp::dispatchSync($last->id);

        Http::assertSent(fn ($r) => str_contains($r->url(), 'generativelanguage')
            && ($r['contents'][2]['parts'][0]['inline_data'] ?? null) === ['mime_type' => 'image/jpeg', 'data' => base64_encode('JPEGBYTES')]
            && $r['contents'][2]['parts'][1]['text'] === '[Photo]');
        \Illuminate\Support\Facades\Storage::disk('local')->assertExists('whatsapp-media/'.$last->id.'.jpg');
        $this->assertDatabaseHas('whatsapp_messages', ['author' => 'bot', 'body' => 'Joli logo, Café des Amis.']);
    }

    public function test_photo_introuvable_le_robot_est_prevenu(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        config(['whatsapp.ai' => 'gemini', 'whatsapp.gemini_key' => 'gkey', 'whatsapp.gemini_model' => 'gemini-test']);
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['role' => 'model', 'parts' => [['text' => 'Que montre la photo ?']]]]]]),
            'graph.facebook.com/*/media-404' => Http::response(['error' => ['message' => 'not found']], 404),
            'graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out']]]),
        ]);

        $conversation = WhatsAppConversation::create(['wa_id' => '213555000111']);
        $last = $conversation->messages()->create(['wamid' => 'c', 'direction' => 'in', 'author' => 'client', 'type' => 'image', 'media_id' => 'media-404', 'body' => '[Photo]']);

        ReplyToWhatsApp::dispatchSync($last->id);

        Http::assertSent(fn ($r) => str_contains($r->url(), 'generativelanguage')
            && count($r['contents'][0]['parts']) === 1
            && $r['contents'][0]['parts'][0]['text'] === '[Photo que tu ne peux pas afficher]');
    }
}
