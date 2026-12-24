<?php

namespace Tests\Feature;

use App\Jobs\ReplyToWhatsApp;
use App\Models\Shop;
use App\Models\User;
use App\Models\WhatsAppConversation;
use App\Services\WhatsApp\Assistant;
use App\Services\WhatsApp\Onboarding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsAppOnboardingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['whatsapp.enabled' => true, 'whatsapp.debounce' => 0, 'whatsapp.access_token' => 't', 'whatsapp.phone_number_id' => '123']);
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out']]])]);
    }

    private function botSays(string $text): WhatsAppConversation
    {
        $this->mock(Assistant::class)->shouldReceive('reply')->andReturn($text);
        $conversation = WhatsAppConversation::firstOrCreate(['wa_id' => '213555000111'], ['name' => 'Karim']);
        $msg = $conversation->messages()->create(['wamid' => uniqid(), 'direction' => 'in', 'author' => 'client', 'body' => 'قهوة الياسمين']);
        ReplyToWhatsApp::dispatchSync($msg->id);

        return $conversation->fresh();
    }

    private function sentText(): string
    {
        return collect(Http::recorded())->map(fn ($p) => $p[0]['text']['body'] ?? null)->filter()->last();
    }

    public function test_le_robot_cree_la_carte_et_envoie_le_lien(): void
    {
        $conversation = $this->botSays("✅ كارطتك واجدة! حل هاد الرابط: {{lien}}\n[[CARTE: Café Yasmine | cafe]]");

        $shop = Shop::sole();
        $this->assertSame('Café Yasmine', $shop->name);
        $this->assertSame('cafe', $shop->activity);
        $this->assertSame('213555000111', $shop->whatsapp);
        $this->assertSame($shop->id, $conversation->shop_id);
        $this->assertSame('wa213555000111@whatsapp.invalid', $shop->owner->email);

        $text = $this->sentText();
        $this->assertStringNotContainsString('[[CARTE', $text);
        $this->assertStringNotContainsString('{{lien}}', $text);
        $this->assertMatchesRegularExpression('#/bienvenue/\d+\?#', $text);

        // le lien connecte le commerçant et lui demande un mot de passe
        preg_match('#https?://\S+#', $text, $m);
        $this->get($m[0])->assertRedirect(route('access.edit'));
        $this->assertAuthenticatedAs($shop->owner);
    }

    public function test_une_seule_carte_par_numero_et_nouveau_lien(): void
    {
        $this->botSays('Prête : {{lien}} [[CARTE: Café Yasmine | cafe]]');
        $this->botSays('Voici un nouveau lien : {{lien}} [[CARTE: Autre nom | coiffeur]]');

        $this->assertSame(1, Shop::count());
        $this->assertStringContainsString('/bienvenue/', $this->sentText());
    }

    public function test_type_inconnu_devient_autre_et_sans_balise_rien_n_est_cree(): void
    {
        $this->botSays('Salam, wach men mahal 3andek ?');
        $this->assertSame(0, Shop::count());

        $this->botSays('C\'est prêt [[CARTE: Mega Store | supermarche]]');
        $this->assertSame('autre', Shop::sole()->activity);
        $this->assertStringContainsString('/bienvenue/', $this->sentText()); // lien ajouté même si {{lien}} oublié
    }

    public function test_mot_de_passe_puis_connexion_par_numero_et_ancien_lien_refuse(): void
    {
        $this->botSays('Prête : {{lien}} [[CARTE: Café Yasmine | cafe]]');
        preg_match('#https?://\S+#', $this->sentText(), $m);
        $user = User::sole();

        $this->get($m[0]);
        $this->get(route('access.edit'))->assertOk()->assertSee('+213555000111')->assertSee('Mot de passe et accès');
        $this->put(route('access.update'), ['password' => 'motdepasse1', 'password_confirmation' => 'motdepasse1'])->assertRedirect(route('card.edit'));
        $this->post(route('logout'));

        $this->get($m[0])->assertForbidden(); // lien envoyé avant le changement de mot de passe
        $this->post(route('login'), ['email' => '0555 00 01 11', 'password' => 'motdepasse1'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_message_hors_sujet_le_robot_se_tait(): void
    {
        $this->botSays('[[SILENCE]]');

        Http::assertNothingSent(); // ni réponse, ni accusé de lecture : le message reste non lu sur le téléphone
        $this->assertSame(0, \App\Models\WhatsAppMessage::where('author', 'bot')->count());
    }

    public function test_lien_falsifie_refuse(): void
    {
        $user = User::factory()->create();
        $this->get('/bienvenue/'.$user->id.'?v='.Onboarding::version($user))->assertForbidden();
    }
}
