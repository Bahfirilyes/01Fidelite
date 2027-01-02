<?php

namespace Tests\Feature;

use App\Jobs\ReplyToWhatsApp;
use App\Models\Shop;
use App\Models\WhatsAppConversation;
use App\Models\WhatsAppPayment;
use App\Services\ShopFactory;
use App\Services\WhatsApp\Assistant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsAppPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['whatsapp.enabled' => true, 'whatsapp.debounce' => 0, 'whatsapp.access_token' => 't', 'whatsapp.phone_number_id' => '123',
            'services.admin_api.token' => 'jeton-admin']);
        Http::fake(['graph.facebook.com/*' => fn () => Http::response(['messages' => [['id' => 'wamid.'.uniqid('', true)]]])]);
    }

    private function shop(): Shop
    {
        $shop = app(ShopFactory::class)->create(['shop' => 'Coiffure Amine', 'name' => 'Amine', 'email' => 'amine@ex.dz', 'password' => 'motdepasse1', 'whatsapp' => '0555000111']);
        // inscrit il y a un mois, essai terminé
        $shop->forceFill(['created_at' => now()->subMonth(), 'plan' => 'pro', 'expires_at' => now()->subDays(10)->toDateString()])->save();

        return $shop->fresh();
    }

    /** Le client envoie une photo, l'IA répond $reply. */
    private function receipt(string $reply, bool $photo = true): WhatsAppConversation
    {
        $this->mock(Assistant::class)->shouldReceive('reply')->andReturn($reply);
        $conversation = WhatsAppConversation::firstOrCreate(['wa_id' => '213555000111'], ['name' => 'Amine']);
        $msg = $conversation->messages()->create(['wamid' => uniqid(), 'direction' => 'in', 'author' => 'client',
            'type' => $photo ? 'image' : 'text', 'media_id' => $photo ? 'media-'.uniqid() : null, 'body' => $photo ? '[Photo]' : 'payé']);
        ReplyToWhatsApp::dispatchSync($msg->id);

        return $conversation;
    }

    public function test_recu_valide_active_un_an(): void
    {
        $shop = $this->shop();

        $conversation = $this->receipt("شكراً على الدفع.\n[[PAIEMENT: essentiel | 3 500]]");

        $shop->refresh();
        $this->assertSame('essentiel', $shop->plan);
        $this->assertSame(now()->addYear()->toDateString(), $shop->expires_at->toDateString());
        $this->assertDatabaseHas('whatsapp_payments', ['shop_id' => $shop->id, 'status' => 'activated', 'amount' => 3500, 'plan' => 'essentiel']);
        $last = $conversation->messages()->where('author', 'bot')->latest('id')->first()->body;
        $this->assertStringContainsString('تم تفعيل اشتراكك في باقة Essentiel حتى '.now()->addYear()->format('d/m/Y'), $last);
        $this->assertStringNotContainsString('PAIEMENT', $conversation->messages()->where('author', 'bot')->pluck('body')->implode(' '));
    }

    public function test_montant_insuffisant_a_verifier(): void
    {
        $shop = $this->shop();

        $conversation = $this->receipt("شكراً.\n[[PAIEMENT: pro | 3500]]");

        $this->assertSame('pro', $shop->fresh()->plan);
        $this->assertTrue($shop->fresh()->isExpired());
        $this->assertDatabaseHas('whatsapp_payments', ['status' => 'pending', 'reason' => 'montant insuffisant (3500 DA pour 5900 DA)']);
        $this->assertStringContainsString('سيتحقق الفريق', $conversation->messages()->where('author', 'bot')->latest('id')->first()->body);
    }

    public function test_sans_photo_ou_sans_carte_pas_d_activation(): void
    {
        $this->receipt("[[PAIEMENT: essentiel | 3500]]", photo: false);
        $this->assertDatabaseHas('whatsapp_payments', ['status' => 'pending', 'reason' => 'pas de photo de reçu']);

        $this->receipt("[[PAIEMENT: essentiel | 3500]]");
        $this->assertDatabaseHas('whatsapp_payments', ['status' => 'pending', 'reason' => 'aucune carte à ce numéro']);
    }

    public function test_une_seule_activation_automatique_puis_verification(): void
    {
        $shop = $this->shop();
        $this->receipt('[[PAIEMENT: essentiel | 3500]]');
        $expires = $shop->fresh()->expires_at->toDateString();

        $this->receipt('[[PAIEMENT: essentiel | 3500]]');

        $this->assertSame($expires, $shop->fresh()->expires_at->toDateString());
        $this->assertDatabaseHas('whatsapp_payments', ['status' => 'pending', 'reason' => 'déjà activé automatiquement récemment']);
    }

    public function test_annulation_depuis_l_admin(): void
    {
        $shop = $this->shop();
        $before = $shop->expires_at->toDateString();
        $this->receipt('[[PAIEMENT: essentiel | 3500]]');
        $payment = WhatsAppPayment::sole();

        $this->withToken('jeton-admin')->getJson('/api/admin/whatsapp')->assertOk()
            ->assertJsonPath('payments.0.shop', 'Coiffure Amine')->assertJsonPath('payments.0.status', 'activated');
        $this->withToken('jeton-admin')->postJson("/api/admin/whatsapp/payments/{$payment->id}/cancel")->assertOk()
            ->assertJsonPath('payments.0.status', 'cancelled');

        $shop->refresh();
        $this->assertSame('pro', $shop->plan);
        $this->assertSame($before, $shop->expires_at->toDateString());
    }

    public function test_le_robot_connait_le_compte_baridimob(): void
    {
        config(['whatsapp.payment_rip' => '00799999002470242558']);
        $prompt = (fn () => $this->systemPrompt())->call(new Assistant);

        $this->assertStringContainsString('00799999002470242558', $prompt);
        $this->assertStringContainsString('[[PAIEMENT: essentiel | 3500]]', $prompt);
        $this->assertStringNotContainsString('{{rip}}', $prompt);
        $this->assertStringContainsString('(3500 DA pour un an)', $prompt);
        $this->assertStringContainsString('appeler directement le responsable au **0699082386**', $prompt);
        $this->assertStringNotContainsString('{{owner_phone}}', $prompt);
    }
}
