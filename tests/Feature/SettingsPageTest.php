<?php

namespace Tests\Feature;

use App\Models\AppLink;
use App\Services\ShopFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Page « Paramètres » unique : le commerce une fois, puis une section par appli (celle-ci et les applis reliées). */
class SettingsPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['apps.token' => 'jeton-apps', 'apps.self' => 'fidelite', 'apps.catalog.salon.url' => 'https://salon.test']);
    }

    private function shop()
    {
        $shop = app(ShopFactory::class)->create(['shop' => 'Barber Riad', 'activity' => 'coiffeur', 'name' => 'Riad', 'email' => 'riad@ex.dz', 'password' => 'motdepasse1', 'whatsapp' => '0555123488'])->refresh();
        $shop->owner->forceFill(['locale' => 'fr'])->saveQuietly();

        return $shop->refresh();
    }

    private function salonSections(): array
    {
        return ['sections' => [
            ['id' => 'fonctionnement', 'title' => 'Fonctionnement', 'fields' => [
                ['name' => 'avg_minutes', 'type' => 'number', 'label' => 'Durée moyenne d\'un client (min)', 'value' => 20],
            ]],
            ['id' => 'horaires', 'title' => 'Horaires d\'ouverture', 'fields' => [
                ['name' => 'hours', 'type' => 'hours', 'label' => '', 'value' => ['0' => [['09:00', '19:00']]], 'days' => [[0, 'Dimanche']]],
            ]],
        ], 'plan' => ['name' => 'Pro', 'until' => '31/12/2027', 'expired' => false, 'days_left' => 360]];
    }

    public function test_sans_autre_appli_le_commerce_puis_les_reglages_de_01fidelite(): void
    {
        $shop = $this->shop();
        $this->actingAs($shop->owner)->get(route('settings.edit'))->assertOk()
            ->assertSeeInOrder(['Mon commerce', '01Fidélité', 'Carte de fidélité', 'Avis et réseaux sociaux', 'Affiche QR'])
            ->assertDontSee('01Salon ·');
    }

    public function test_partie_commune_enregistree(): void
    {
        $shop = $this->shop();
        $this->actingAs($shop->owner)->put(route('settings.update'), ['name' => 'Barber Riad 2', 'whatsapp' => '0770 11 22 33', 'wilaya' => 'Oran'])
            ->assertRedirect(route('settings.edit').'#commerce');
        $shop->refresh();
        $this->assertSame('Barber Riad 2', $shop->name);
        $this->assertSame('213770112233', $shop->whatsapp);
        $this->assertSame('coiffeur', $shop->activity); // les réglages de l'appli ne bougent pas
    }

    public function test_section_de_01fidelite_enregistree_et_erreurs_dans_la_bonne_section(): void
    {
        $shop = $this->shop();
        $this->actingAs($shop->owner)->from(route('settings.edit'))
            ->put(route('apps.settings', ['fidelite', 'carte']), ['_section' => 'fidelite-carte', 'activity' => 'cafe', 'color' => '#112233', 'locales' => ['ar', 'fr'], 'default_locale' => 'fr'])
            ->assertRedirect(route('settings.edit').'#fidelite-carte');
        $shop->refresh();
        $this->assertSame(['fr', 'ar'], $shop->locales);
        $this->assertSame('#112233', $shop->color);
        $this->assertSame('cafe', $shop->activity);

        $this->from(route('settings.edit'))->put(route('apps.settings', ['fidelite', 'carte']), ['_section' => 'fidelite-carte', 'color' => 'rouge', 'locales' => ['fr'], 'default_locale' => 'fr'])
            ->assertSessionHasErrors('color', null, 'settings_fidelite_carte');
    }

    public function test_les_reglages_de_01salon_dans_la_meme_page_et_enregistres_dans_01salon(): void
    {
        $shop = $this->shop();
        AppLink::create(['user_id' => $shop->owner->id, 'app' => 'salon', 'account_id' => 7, 'name' => 'Barber Riad']);
        Http::fake([
            'salon.test/api/apps/settings/save' => fn ($r) => $r['values']['avg_minutes'] === '0'
                ? Http::response(['errors' => ['avg_minutes' => ['Trop court.']]], 422)
                : Http::response(['message' => 'Paramètres enregistrés.']),
            'salon.test/api/apps/settings' => Http::response($this->salonSections()),
        ]);

        $this->actingAs($shop->owner)->get(route('settings.edit'))->assertOk()
            ->assertSeeInOrder(['Mon commerce', '01Fidélité', 'Carte de fidélité', '01Salon', 'Fonctionnement', 'Horaires d&#039;ouverture'], false)
            ->assertSee('31/12/2027');
        Http::assertSent(fn ($r) => $r->url() === 'https://salon.test/api/apps/settings' && $r['from'] === 'fidelite' && $r['account_id'] === 7 && $r['from_account_id'] === $shop->id);

        $this->from(route('settings.edit'))->put(route('apps.settings', ['salon', 'fonctionnement']), ['_section' => 'salon-fonctionnement', 'avg_minutes' => '25'])
            ->assertRedirect(route('settings.edit').'#salon-fonctionnement')->assertSessionHas('status', 'Paramètres enregistrés.');
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/settings/save') && $r['section'] === 'fonctionnement' && $r['values'] === ['avg_minutes' => '25']);

        $this->from(route('settings.edit'))->put(route('apps.settings', ['salon', 'fonctionnement']), ['_section' => 'salon-fonctionnement', 'avg_minutes' => '0'])
            ->assertSessionHasErrors('avg_minutes', null, 'settings_salon_fonctionnement');
    }

    public function test_appli_reliee_injoignable_la_page_reste_utilisable(): void
    {
        $shop = $this->shop();
        AppLink::create(['user_id' => $shop->owner->id, 'app' => 'salon', 'account_id' => 7, 'name' => 'Barber Riad']);
        Http::fake(['salon.test/*' => Http::response('', 500)]);

        $this->actingAs($shop->owner)->get(route('settings.edit'))->assertOk()->assertSee('01Salon ne répond pas');
    }

    public function test_appli_pas_encore_a_jour_la_liaison_est_gardee(): void
    {
        $shop = $this->shop();
        AppLink::create(['user_id' => $shop->owner->id, 'app' => 'salon', 'account_id' => 7, 'name' => 'Barber Riad']);
        Http::fake(['salon.test/*' => Http::response('', 404)]);

        $this->actingAs($shop->owner)->get(route('settings.edit'))->assertOk()->assertSee('01Salon ne répond pas');
        $this->assertSame(1, AppLink::count());
    }

    public function test_api_reglages_pour_une_appli_reliee(): void
    {
        $shop = $this->shop();
        AppLink::create(['user_id' => $shop->owner->id, 'app' => 'salon', 'account_id' => 7]);
        $ids = ['from' => 'salon', 'from_account_id' => 7, 'account_id' => $shop->id, 'locale' => 'fr'];

        $this->withToken('jeton-apps')->postJson('/api/apps/settings', $ids)->assertOk()
            ->assertJsonPath('sections.0.id', 'carte')
            ->assertJsonPath('plan.name', $shop->planName());
        $this->withToken('jeton-apps')->postJson('/api/apps/settings', ['from_account_id' => 8] + $ids)->assertForbidden();
        $this->withToken('autre')->postJson('/api/apps/settings', $ids)->assertUnauthorized();

        $this->withToken('jeton-apps')->postJson('/api/apps/settings/save', $ids + ['section' => 'carte', 'values' => ['color' => '#445566', 'locales' => ['ar'], 'default_locale' => 'ar']])
            ->assertOk()->assertJsonPath('message', fn ($m) => str_starts_with($m, 'Paramètres enregistrés'));
        $this->assertSame('#445566', $shop->fresh()->color);
        $this->withToken('jeton-apps')->postJson('/api/apps/settings/save', $ids + ['section' => 'carte', 'values' => ['color' => 'x']])->assertStatus(422);
    }
}
