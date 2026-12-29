<?php

namespace Tests\Feature;

use App\Models\AppLink;
use App\Models\User;
use App\Services\ShopFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AppsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['apps.token' => 'jeton-apps', 'apps.self' => 'fidelite', 'apps.catalog.salon.url' => 'https://salon.test']);
    }

    private function shop(array $extra = [])
    {
        return app(ShopFactory::class)->create($extra + ['shop' => 'Barber Riad', 'activity' => 'coiffeur', 'name' => 'Riad', 'email' => 'riad@ex.dz', 'password' => 'motdepasse1', 'whatsapp' => '0555123488'])->refresh();
    }

    public function test_page_mes_applications_et_activation_de_01salon_avec_liaison_de_la_carte(): void
    {
        $shop = $this->shop();
        Http::fake(['salon.test/api/apps/provision' => function ($req) use ($shop) {
            $this->assertSame('jeton-apps', str_replace('Bearer ', '', $req->header('Authorization')[0]));
            $this->assertSame('riad@ex.dz', $req['email']);
            $this->assertSame($shop->id, $req['account_id']);
            $this->assertTrue(Hash::check('motdepasse1', $req['password_hash']));
            $this->assertStringStartsWith('fid_', $req['extra']['fidelite_key']);

            return Http::response(['account_id' => 7, 'name' => 'Barber Riad', 'url' => 'https://salon.test/sso/9?sig', 'extra' => ['salon_name' => 'Barber Riad', 'salon_url' => 'https://salon.test/s/barber-riad', 'queue' => true, 'booking' => true]], 201);
        }]);

        $this->actingAs($shop->owner)->get('/applications')->assertOk()->assertSee('01Salon')->assertSee('MenuQR');
        $this->actingAs($shop->owner)->post('/applications/salon/activer')->assertRedirect('https://salon.test/sso/9?sig');

        $this->assertSame(7, AppLink::where('user_id', $shop->owner->id)->where('app', 'salon')->value('account_id'));
        $shop->refresh();
        $this->assertSame('https://salon.test/s/barber-riad', $shop->salon_url);
        $this->assertSame($shop->id, \App\Models\Shop::findBySalonKey(Http::recorded()[0][0]['extra']['fidelite_key'])->id);
        // le menu propose maintenant 01Salon
        $this->actingAs($shop->owner)->get(route('dashboard'))->assertSee('01Salon ↗', false);
    }

    public function test_compte_existant_dans_l_autre_appli(): void
    {
        $shop = $this->shop();
        Http::fake(['salon.test/*' => Http::response(['error' => 'exists'], 409)]);
        $this->actingAs($shop->owner)->from('/applications')->post('/applications/salon/activer')->assertRedirect('/applications')->assertSessionHasErrors('app');
        $this->assertSame(0, AppLink::count());
    }

    public function test_api_creation_depuis_01salon_meme_mot_de_passe_et_sso(): void
    {
        $hash = Hash::make('secret-salon');
        $this->postJson('/api/apps/provision', [])->assertUnauthorized();

        $res = $this->withToken('jeton-apps')->postJson('/api/apps/provision', [
            'from' => 'salon', 'account_id' => 5, 'name' => 'Sami', 'email' => 'Sami@ex.dz', 'password_hash' => $hash,
            'business' => 'Salon Sami', 'whatsapp' => '0555123477', 'locale' => 'ar',
            'extra' => ['activity' => 'coiffeur', 'salon_name' => 'Salon Sami', 'salon_url' => 'https://salon.test/s/salon-sami', 'queue' => true, 'booking' => false],
        ])->assertCreated()->assertJsonStructure(['account_id', 'url', 'extra' => ['fidelite_key', 'fidelite_join']]);

        $user = User::where('email', 'sami@ex.dz')->firstOrFail();
        $this->assertTrue(Hash::check('secret-salon', $user->password));
        $this->assertSame('coiffeur', $user->shop->activity);
        $this->assertSame('https://salon.test/s/salon-sami', $user->shop->salon_url);

        // le lien ouvre l'espace sans bandeau « mode administrateur »
        $this->get($res->json('url'))->assertRedirect(route('dashboard'));
        $this->assertNull(session('impersonated'));

        // même e-mail : refusé
        $this->withToken('jeton-apps')->postJson('/api/apps/provision', ['from' => 'salon', 'account_id' => 6, 'name' => 'X', 'email' => 'sami@ex.dz', 'password_hash' => $hash, 'business' => 'X'])->assertStatus(409);

        // SSO : seulement pour le compte relié
        $id = $res->json('account_id');
        $this->withToken('jeton-apps')->postJson('/api/apps/sso', ['from' => 'salon', 'from_account_id' => 5, 'account_id' => $id])->assertOk()->assertJsonStructure(['url']);
        $this->withToken('jeton-apps')->postJson('/api/apps/sso', ['from' => 'salon', 'from_account_id' => 99, 'account_id' => $id])->assertForbidden();
        $this->withToken('jeton-apps')->postJson('/api/apps/sso', ['from' => 'menuqr', 'from_account_id' => 5, 'account_id' => $id])->assertForbidden();
    }
}
