<?php

namespace Tests\Feature;

use App\Jobs\ReplyToWhatsApp;
use App\Models\WhatsAppConversation;
use App\Models\WhatsAppOrder;
use App\Services\WhatsApp\Assistant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsAppOrderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['whatsapp.enabled' => true, 'whatsapp.debounce' => 0, 'whatsapp.access_token' => 't', 'whatsapp.phone_number_id' => '123',
            'services.admin_api.token' => 'jeton-admin']);
        Http::fake(['graph.facebook.com/*' => fn () => Http::response(['messages' => [['id' => 'wamid.'.uniqid('', true)]]])]);
    }

    private function botSays(string $reply): WhatsAppConversation
    {
        $this->mock(Assistant::class)->shouldReceive('reply')->andReturn($reply);
        $conversation = WhatsAppConversation::firstOrCreate(['wa_id' => '213555000111'], ['name' => 'Amine']);
        $msg = $conversation->messages()->create(['wamid' => uniqid(), 'direction' => 'in', 'author' => 'client', 'body' => 'Coiffure Amine, Blida']);
        ReplyToWhatsApp::dispatchSync($msg->id);

        return $conversation;
    }

    public function test_commande_a_la_livraison_notee_et_ligne_cachee(): void
    {
        $conversation = $this->botSays("تم تسجيل طلبك، يتصل بك الفريق للتأكيد.\n[[COMMANDE: essentiel+nfc | cod | Coiffure Amine | Blida, Boufarik | ]]");

        $order = WhatsAppOrder::sole();
        $this->assertSame(['essentiel', true, 'cod', 5000, 'Coiffure Amine', '0555000111', 'Blida, Boufarik', 'Amine'],
            [$order->plan, $order->nfc, $order->payment, $order->price, $order->shop_name, $order->phone, $order->city, $order->contact]);
        $this->assertSame('Essentiel · 1 an + affiche NFC', $order->label());
        $this->assertStringNotContainsString('COMMANDE', $conversation->messages()->where('author', 'bot')->pluck('body')->implode(' '));
    }

    public function test_affiche_nfc_seule_par_baridimob_et_pas_de_doublon(): void
    {
        $this->botSays('[[COMMANDE: nfc | baridimob | Café Nour | Alger | 0661 22 33 44]]');
        $this->botSays('[[COMMANDE: nfc | baridimob | Café Nour | Alger | 0661 22 33 44]]');

        $order = WhatsAppOrder::sole();
        $this->assertSame([null, true, 'baridimob', 1500, '0661223344'], [$order->plan, $order->nfc, $order->payment, $order->price, $order->phone]);
    }

    public function test_pack_salon_note_avec_son_prix(): void
    {
        $this->botSays('[[COMMANDE: pack-pro | baridimob | Coiffure Amine | Blida | ]]');

        $order = WhatsAppOrder::sole();
        $this->assertSame(['pack_pro', 9900, 'Pack Pro 01Salon + 01Fidélité · 1 an'], [$order->plan, $order->price, $order->label()]);
    }

    public function test_salon_le_robot_est_pousse_a_proposer_le_pack_une_fois(): void
    {
        $context = fn ($c) => (fn () => $this->clientContext($c))->call(app(Assistant::class), $c);
        $c = WhatsAppConversation::create(['wa_id' => '213555000222', 'name' => 'Karim']);
        $c->messages()->create(['wamid' => 's1', 'direction' => 'in', 'author' => 'client', 'body' => 'Bonjour, comment ça marche ?']);
        $this->assertStringNotContainsString('salon', $context($c));

        $c->messages()->create(['wamid' => 's2', 'direction' => 'in', 'author' => 'client', 'body' => 'أنا حلاق في البليدة']);
        $this->assertStringContainsString('présente-le dans cette réponse', $context($c));

        $c->messages()->create(['wamid' => 's3', 'direction' => 'out', 'author' => 'bot', 'body' => 'عندنا عرض خاص: 01Fidélité مع 01Salon.']);
        $this->assertStringContainsString('déjà été présenté', $context($c));
    }

    public function test_ligne_sans_formule_ignoree(): void
    {
        $this->botSays('[[COMMANDE: rien | cod | X | Y | ]]');
        $this->assertSame(0, WhatsAppOrder::count());
    }

    public function test_api_admin_liste_les_commandes_apres_un_identifiant(): void
    {
        $this->botSays('[[COMMANDE: pro | cod | Pizza Roma | Oran | ]]');
        $id = WhatsAppOrder::sole()->id;

        $this->getJson('/api/admin/whatsapp/orders')->assertUnauthorized();
        $this->withToken('jeton-admin')->getJson('/api/admin/whatsapp/orders')->assertOk()
            ->assertJsonPath('data.0.label', 'Pro · 1 an')->assertJsonPath('data.0.price', 5900)
            ->assertJsonPath('data.0.payment', 'cod')->assertJsonPath('data.0.city', 'Oran');
        $this->withToken('jeton-admin')->getJson('/api/admin/whatsapp/orders?after='.$id)->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_le_robot_voit_ses_questions_deja_posees_et_la_commande_notee(): void
    {
        $conversation = WhatsAppConversation::create(['wa_id' => '213555000111', 'name' => 'Amine']);
        $ask = 'أرسل لي اسم محلك، الولاية والبلدية، ورقم الهاتف للتوصيل. هل تريد الدفع عند الاستلام؟';
        foreach ([1, 2] as $i) {
            $conversation->messages()->create(['wamid' => "q$i", 'direction' => 'out', 'author' => 'bot', 'body' => $ask]);
            $conversation->messages()->create(['wamid' => "r$i", 'direction' => 'in', 'author' => 'client', 'body' => 'est-ce que ça marche sur iPhone ?']);
        }
        $context = fn () => (fn () => $this->clientContext($conversation))->call(new Assistant);

        $this->assertStringContainsString('Questions que tu lui as déjà posées', $context());
        $this->assertStringContainsString('« هل تريد الدفع عند الاستلام؟ » : posée 2 fois, la dernière il y a 1 message(s) du client : ne la repose plus', $context());

        // une seule fois, puis 3 messages du client : il peut la rappeler une fois
        $other = WhatsAppConversation::create(['wa_id' => '213555000222']);
        $other->messages()->create(['wamid' => 'o1', 'direction' => 'out', 'author' => 'bot', 'body' => 'ما اسم محلك؟']);
        $ctx = fn () => (fn () => $this->clientContext($other))->call(new Assistant);
        $this->assertStringContainsString('dans ton dernier message : trop tôt pour la reposer', $ctx());
        foreach ([1, 2, 3] as $i) {
            $other->messages()->create(['wamid' => "o-r$i", 'direction' => 'in', 'author' => 'client', 'body' => 'question']);
        }
        $this->assertStringContainsString('il y a 3 message(s) du client : tu peux la rappeler une fois, en fin de message', $ctx());
        $this->assertStringNotContainsString('commande est déjà notée', $context());

        WhatsAppOrder::create(['conversation_id' => $conversation->id, 'plan' => 'essentiel', 'nfc' => false, 'payment' => 'cod', 'price' => 3500,
            'shop_name' => 'Coiffure Amine', 'phone' => '0555000111', 'city' => 'Blida']);
        $this->assertStringContainsString('**Sa commande est déjà notée**', $context());
        $this->assertStringContainsString('Essentiel · 1 an, 3500 DA, paiement en espèces à la livraison, Blida', $context());
    }
}

