<?php

namespace Tests\Feature;

use App\Models\WhatsAppConversation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WhatsAppProspectsTest extends TestCase
{
    use RefreshDatabase;

    public function test_liste_des_contacts_du_robot_pour_l_admin(): void
    {
        config(['services.admin_api.token' => 'jeton-admin']);
        $c = WhatsAppConversation::create(['wa_id' => '213551234567', 'name' => 'Karim', 'last_inbound_at' => now()]);
        $c->messages()->create(['direction' => 'in', 'author' => 'client', 'body' => 'Salam, combien la carte ?', 'created_at' => now()]);
        $c->messages()->create(['direction' => 'out', 'author' => 'bot', 'body' => 'Bonjour !', 'created_at' => now()]);
        $c->messages()->create(['direction' => 'in', 'author' => 'client', 'body' => 'Merci je réfléchis', 'created_at' => now()]);

        $this->getJson('/api/admin/whatsapp/prospects')->assertUnauthorized();
        $this->withToken('jeton-admin')->getJson('/api/admin/whatsapp/prospects')->assertOk()
            ->assertJsonPath('0.wa_id', '213551234567')->assertJsonPath('0.name', 'Karim')
            ->assertJsonPath('0.messages', 2)->assertJsonPath('0.first_message', 'Salam, combien la carte ?')
            ->assertJsonPath('0.last_message', 'Merci je réfléchis')->assertJsonPath('0.shop', null);

        $this->withToken('jeton-admin')->getJson('/api/admin/whatsapp/prospects?since='.urlencode(now()->addMinute()->toIso8601String()))
            ->assertOk()->assertJsonCount(0);
    }
}
