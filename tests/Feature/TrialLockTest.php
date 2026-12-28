<?php

namespace Tests\Feature;

use App\Models\Shop;
use App\Services\ShopFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class TrialLockTest extends TestCase
{
    use RefreshDatabase;

    private function shop(): Shop
    {
        return app(ShopFactory::class)->create(['shop' => 'Café Test', 'name' => 'Karim', 'email' => uniqid().'@ex.dz', 'password' => 'motdepasse1', 'whatsapp' => '0555000111'])->refresh();
    }

    public function test_nouveau_commerce_bloque_apres_l_essai(): void
    {
        Carbon::setTestNow('2027-01-01 10:00');
        $shop = $this->shop();
        $customer = $shop->customers()->create(['name' => 'Sara']);
        $this->assertTrue($shop->isOnline());
        $this->assertSame('pro', $shop->activePlan());

        Carbon::setTestNow('2027-01-20 10:00');
        $shop->refresh();
        $this->assertTrue($shop->isLocked());
        $this->assertFalse($shop->isOnline());
        $this->get($customer->cardUrl())->assertStatus(503);

        $this->actingAs($shop->owner)->get('/dashboard')->assertSee('انتهت التجربة المجانية', false)->assertSee("3\u{00A0}500 دج/سنة", false);
        $this->actingAs($shop->owner)->post("/dashboard/clients/{$customer->id}/stamp")->assertForbidden();

        // payé : tout revient
        $shop->forceFill(['plan' => 'essentiel', 'expires_at' => '2028-01-20'])->save();
        $this->assertTrue($shop->fresh()->isOnline());
    }

    public function test_ancien_commerce_garde_la_formule_gratuite(): void
    {
        Carbon::setTestNow('2027-01-01 10:00');
        $shop = $this->shop();
        $shop->forceFill(['free_fallback' => true])->save();

        Carbon::setTestNow('2027-01-20 10:00');
        $shop->refresh();
        $this->assertFalse($shop->isLocked());
        $this->assertTrue($shop->isOnline());
        $this->assertSame('gratuit', $shop->activePlan());
    }
}
