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
        Http::fake(['graph.facebook.com/*' => fn () => Http::response(['messages' => [['id' => 'wamid.'.uniqid('', true)]]])]);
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
        $this->get(route('access.edit'))->assertRedirect(route('settings.edit').'#acces');
        $this->get(route('settings.edit'))->assertOk()->assertSee('0555000111')->assertSee('كلمة السر والدخول');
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

    public function test_le_robot_envoie_la_video_de_demonstration(): void
    {
        config(['whatsapp.demo_video' => 'https://exemple.test/demo.mp4']);
        $conversation = $this->botSays("Voici une vidéo de démonstration 👇\n[[VIDEO]]");

        $sent = collect(Http::recorded())->map(fn ($p) => $p[0]->data())->filter(fn ($d) => isset($d['type']));
        $this->assertSame(['text', 'video'], $sent->pluck('type')->values()->all());
        $this->assertSame('Voici une vidéo de démonstration', $sent->first()['text']['body']);
        $this->assertSame('https://exemple.test/demo.mp4', $sent->last()['video']['link']);
        $this->assertSame(2, $conversation->messages()->where('direction', 'out')->count());
    }

    public function test_video_seule_sans_texte(): void
    {
        config(['whatsapp.demo_video' => 'https://exemple.test/demo.mp4']);
        $this->botSays('[[VIDEO]]');

        $sent = collect(Http::recorded())->map(fn ($p) => $p[0]->data())->filter(fn ($d) => isset($d['type']));
        $this->assertSame(['video'], $sent->pluck('type')->values()->all());
    }

    public function test_le_robot_envoie_une_video_de_formation(): void
    {
        $conversation = $this->botSays("أرسل لك فيديو قصيراً يشرح ذلك.\n[[VIDEO: caisse]]");

        $sent = collect(Http::recorded())->map(fn ($p) => $p[0]->data())->filter(fn ($d) => isset($d['type']))->values();
        $this->assertSame(['text', 'video'], $sent->pluck('type')->all());
        $this->assertStringEndsWith('/video/formation/07-a-la-caisse.mp4', $sent[1]['video']['link']);
        $this->assertSame('تكوين 01Fidélité: إعطاء النقاط وتسليم الهدية', $sent[1]['video']['caption']);
        $this->assertSame('[Vidéo de formation envoyée : caisse]', $conversation->messages()->latest('id')->first()->body);
    }

    public function test_cle_inconnue_et_doublons_ignores_deux_videos_au_plus(): void
    {
        $this->botSays("Voici.\n[[VIDEO: inconnue]] [[VIDEO: points]] [[video:points]] [[VIDEO: clients]] [[VIDEO: notifications]]");

        $links = collect(Http::recorded())->map(fn ($p) => $p[0]->data()['video']['link'] ?? null)->filter()->values();
        $this->assertCount(2, $links);
        $this->assertStringEndsWith('03-carte-points.mp4', $links[0]);
        $this->assertStringEndsWith('08-clients.mp4', $links[1]);
        $this->assertSame('Voici.', collect(Http::recorded())->map(fn ($p) => $p[0]->data()['text']['body'] ?? null)->filter()->first());
    }

    public function test_toutes_les_videos_de_formation_existent_et_pesent_moins_de_16_mo(): void
    {
        foreach (config('whatsapp.videos') as $key => $video) {
            $path = public_path($video['file']);
            $this->assertFileExists($path, $key);
            $this->assertLessThan(16 * 1024 * 1024, filesize($path), $key);
        }
        $this->assertStringContainsString('`premier-client`', file_get_contents(resource_path('whatsapp/assistant.md')));
    }

    public function test_reponse_humaine_en_plusieurs_messages_sans_emoji(): void
    {
        $conversation = $this->botSays("Bonjour 👋\n\nLa carte est gratuite jusqu'à 30 clients ✅\n\nC'est quel type de commerce ? 😉");

        $texts = collect(Http::recorded())->map(fn ($p) => $p[0]['text']['body'] ?? null)->filter()->values()->all();
        $this->assertSame(['Bonjour', "La carte est gratuite jusqu'à 30 clients", "C'est quel type de commerce ?"], $texts);
        $this->assertSame(3, $conversation->messages()->where('author', 'bot')->count());
    }

    public function test_decoupage_limite_a_quatre_messages_et_garde_l_arabe(): void
    {
        $parts = Assistant::parts("السلام عليكم\n\nأ\n\nب\n\nج\n\nد");
        $this->assertCount(4, $parts);
        $this->assertSame('السلام عليكم', $parts[0]);
        $this->assertSame("ج\n\nد", $parts[3]);
    }

    public function test_temps_de_frappe_proportionnel(): void
    {
        config(['whatsapp.typing_cps' => 10, 'whatsapp.typing_min' => 2, 'whatsapp.typing_max' => 12]);
        $this->assertSame(2.0, Assistant::typingDelay('Oui'));
        $this->assertSame(5.0, Assistant::typingDelay(str_repeat('a', 50)));
        $this->assertSame(12.0, Assistant::typingDelay(str_repeat('a', 500)));
    }

    public function test_client_deja_inscrit_sur_le_site_pas_de_doublon(): void
    {
        $shop = app(\App\Services\ShopFactory::class)->create(['shop' => 'Coiffeur', 'name' => 'Amine', 'email' => 'amine@ex.dz', 'password' => 'motdepasse1', 'whatsapp' => '0555 00 01 11']);
        $conversation = WhatsAppConversation::create(['wa_id' => '213555000111', 'name' => 'Amine']);
        $this->assertSame($shop->id, Onboarding::shopFor($conversation)?->id);

        // l'IA se trompe et demande une carte : aucun doublon, lien vers la connexion normale
        $this->botSays("Ouvrez : {{lien}}\n[[CARTE: Coiffeur | coiffeur]]");
        $this->assertSame(1, Shop::count());
        $this->assertStringContainsString(route('login'), $this->sentText());
        $this->assertStringNotContainsString('bienvenue', $this->sentText());
    }

    public function test_fiche_client_envoyee_a_l_ia(): void
    {
        config(['whatsapp.ai' => 'gemini', 'whatsapp.gemini_key' => 'k']);
        app(\App\Services\ShopFactory::class)->create(['shop' => 'Coiffeur', 'name' => 'Amine', 'email' => 'amine@ex.dz', 'password' => 'motdepasse1', 'whatsapp' => '0555000111']);
        $conversation = WhatsAppConversation::create(['wa_id' => '213555000111']);
        $conversation->messages()->create(['wamid' => 'w1', 'direction' => 'in', 'author' => 'client', 'body' => 'كم السعر']);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => 'ok']]]]]])]);

        app(Assistant::class)->reply($conversation);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'generativelanguage')
            && str_contains($r['systemInstruction']['parts'][0]['text'], '**Il a déjà une carte** : « Coiffeur »')
            && str_contains($r['systemInstruction']['parts'][0]['text'], '0 client(s)'));
    }

    public function test_delai_humain_avec_pause_entre_messages(): void
    {
        config(['whatsapp.typing_cps' => 5, 'whatsapp.typing_min' => 4, 'whatsapp.typing_max' => 25, 'whatsapp.typing_pause' => [2, 6]]);
        $msg = str_repeat('a', 50); // 10 s de frappe

        foreach (range(1, 20) as $_) {
            $first = Assistant::humanDelay($msg, true);
            $next = Assistant::humanDelay($msg, false);
            $this->assertGreaterThanOrEqual(8, $first);   // 10 s ± 20 %
            $this->assertLessThanOrEqual(12, $first);
            $this->assertGreaterThanOrEqual(9.6, $next);  // (10 + 2..6 s) ± 20 %
            $this->assertLessThanOrEqual(19.2, $next);
        }

        config(['whatsapp.typing_cps' => 0]);
        $this->assertSame(0.0, (float) Assistant::humanDelay($msg, false));
    }

    public function test_nombres_colles_pour_ne_pas_etre_inverses_en_arabe(): void
    {
        $this->assertSame('الباقة 13400 دج بدل 9400 دج، اتصل على 0555123456 أو +213699082386، 10 طوابع',
            \App\Services\WhatsApp\Assistant::joinNumbers("الباقة 13 400 دج بدل 9\u{00A0}400 دج، اتصل على 0555 12 34 56 أو +213 699 08 23 86، 10 طوابع"));
    }
}
