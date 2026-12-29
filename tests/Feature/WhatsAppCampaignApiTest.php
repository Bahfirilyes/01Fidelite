<?php

namespace Tests\Feature;

use App\Models\WhatsAppConversation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsAppCampaignApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.admin_api.token' => 'jeton-admin', 'whatsapp.enabled' => true, 'whatsapp.paused' => false,
            'whatsapp.phone_number_id' => '123', 'whatsapp.access_token' => 'x']);
    }

    private function conv(string $wa, $lastIn, string $body): WhatsAppConversation
    {
        $c = WhatsAppConversation::create(['wa_id' => $wa, 'name' => 'P'.$wa, 'last_inbound_at' => $lastIn]);
        $c->messages()->create(['direction' => 'in', 'author' => 'client', 'body' => $body, 'created_at' => $lastIn]);

        return $c;
    }

    public function test_verification_et_envoi(): void
    {
        $this->conv('213550000001', now()->subHours(2), 'Salam, ana حلاق f Blida');
        $this->conv('213550000002', now()->subDays(5), 'Bonjour, institut de beauté');
        $this->conv('213550000003', now()->subHour(), 'STOP');
        $human = $this->conv('213550000004', now()->subHours(3), 'coiffeur');
        $human->messages()->create(['direction' => 'out', 'author' => 'humain', 'body' => 'Je vous appelle', 'created_at' => now()->subHour()]);

        $check = $this->withToken('jeton-admin')->postJson('/api/admin/whatsapp/campaign/check', [
            'numbers' => ['213550000001', '213550000002', '213550000003', '213550000004', '213559999999'], 'keywords' => ['coiff', 'حلاق', 'institut'],
        ])->assertOk()->json();
        $this->assertSame(['known' => true, 'window' => true, 'stop' => false, 'human' => false, 'keyword' => 'حلاق'], $check['213550000001']);
        $this->assertSame([false, 'institut'], [$check['213550000002']['window'], $check['213550000002']['keyword']]);
        $this->assertTrue($check['213550000003']['stop']);
        $this->assertTrue($check['213550000004']['human']);
        $this->assertFalse($check['213559999999']['known']);

        Http::fake(['graph.facebook.com/*' => fn () => Http::response(['messages' => [['id' => 'wamid.'.uniqid()]]])]);
        $send = fn ($wa, $tpl = null) => $this->withToken('jeton-admin')->postJson('/api/admin/whatsapp/campaign/send',
            ['wa_id' => $wa, 'label' => 'Pack', 'text' => 'Offre 7500', 'template' => $tpl, 'template_lang' => 'ar']);

        $send('213550000001')->assertOk()->assertJson(['mode' => 'texte']);
        Http::assertSent(fn ($r) => $r['type'] === 'text' && $r['to'] === '213550000001');
        $this->assertStringContainsString('[Offre envoyée : Pack]', WhatsAppConversation::firstWhere('wa_id', '213550000001')->messages()->latest('id')->value('body'));

        $send('213550000002')->assertStatus(409)->assertJson(['skip' => 'fenetre']);
        $send('213550000002', 'offre_pack_salon')->assertOk()->assertJson(['mode' => 'modele']);
        Http::assertSent(fn ($r) => $r['type'] === 'template' && $r['template']['name'] === 'offre_pack_salon' && $r['template']['language']['code'] === 'ar');

        $send('213550000003', 'offre_pack_salon')->assertStatus(409)->assertJson(['skip' => 'stop']);
        $send('213550000004', 'offre_pack_salon')->assertStatus(409)->assertJson(['skip' => 'humain']);
        // numéro jamais vu : modèle obligatoire, conversation créée
        $send('213559999999', 'offre_pack_salon')->assertOk();
        $this->assertNotNull(WhatsAppConversation::firstWhere('wa_id', '213559999999'));

        config(['whatsapp.paused' => true]);
        $send('213550000001')->assertStatus(409)->assertJson(['retry' => true]);
    }
}
