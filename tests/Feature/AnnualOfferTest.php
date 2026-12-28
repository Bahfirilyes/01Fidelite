<?php

namespace Tests\Feature;

use App\Models\Shop;
use App\Services\ShopFactory;
use App\Support\AnnualOffer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AnnualOfferTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.admin_api.token' => 'jeton-admin', 'fidelite.annual_offer.until' => '2027-01-31', 'fidelite.annual_offer.price' => 12000, 'fidelite.annual_offer.regular' => 20000]);
    }

    private function shop(array $data = []): Shop
    {
        return app(ShopFactory::class)->create($data + ['shop' => 'Café Test', 'name' => 'Karim', 'email' => uniqid().'@ex.dz', 'password' => 'motdepasse1', 'whatsapp' => '0555000111']);
    }

    public function test_offre_active_jusqu_a_la_date_incluse(): void
    {
        Carbon::setTestNow('2027-01-31 23:00');
        $this->assertTrue(AnnualOffer::active());
        $this->assertStringContainsString('31 janvier 2027', AnnualOffer::prompt());
        $this->assertStringContainsString("12\u{00A0}000 DA au lieu de 20\u{00A0}000 DA", AnnualOffer::prompt());

        Carbon::setTestNow('2027-02-01 08:00');
        $this->assertFalse(AnnualOffer::active());
        $this->assertNull(AnnualOffer::summary());
        $this->assertStringContainsString('Aucune offre', AnnualOffer::prompt());
    }

    public function test_appliquer_l_offre_depuis_l_admin(): void
    {
        Carbon::setTestNow('2026-12-24 10:00');
        $shop = $this->shop(); // essai Pro de 14 jours

        $this->withToken('jeton-admin')->getJson('/api/admin/meta')->assertJsonPath('annual_offer.price', 12000);
        $this->withToken('jeton-admin')->postJson("/api/admin/accounts/{$shop->id}/offer")
            ->assertOk()->assertJsonPath('account.plan', 'pro')->assertJsonPath('account.expires_at', '2027-12-24');

        // déjà payé en Pro : l'année s'ajoute à l'échéance
        Carbon::setTestNow('2027-01-20 10:00');
        $this->withToken('jeton-admin')->postJson("/api/admin/accounts/{$shop->id}/offer")->assertJsonPath('account.expires_at', '2028-12-24');

        Carbon::setTestNow('2027-02-01 10:00');
        $this->withToken('jeton-admin')->postJson("/api/admin/accounts/{$shop->id}/offer")->assertStatus(422);
        $this->withToken('jeton-admin')->getJson('/api/admin/meta')->assertJsonPath('annual_offer', null);
    }
}
