<?php

namespace Tests\Feature;

use App\Services\ShopFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PhoneLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_connexion_par_numero_whatsapp_ou_telephone(): void
    {
        $shop = app(ShopFactory::class)->create(['shop' => 'Café Test', 'name' => 'Karim', 'email' => 'karim@ex.dz', 'password' => 'motdepasse1', 'whatsapp' => '0555 12 34 56']);
        $shop->forceFill(['phone' => '0661 22 33 44'])->save();

        foreach (['0555123456', '+213 555 12 34 56', '00213555123456', '0661223344', 'karim@ex.dz'] as $login) {
            $this->post('/login', ['email' => $login, 'password' => 'motdepasse1'])->assertRedirect(route('dashboard'));
            $this->assertAuthenticated();
            $this->post('/logout');
        }

        $this->post('/login', ['email' => '0555123456', 'password' => 'mauvais'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => '0555999999', 'password' => 'motdepasse1'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_espace_en_arabe_par_defaut_puis_en_francais(): void
    {
        $shop = app(ShopFactory::class)->create(['shop' => 'Café Test', 'name' => 'Karim', 'email' => 'karim@ex.dz', 'password' => 'motdepasse1', 'whatsapp' => '0555123456'])->refresh();
        $this->assertSame('ar', $shop->default_locale);

        $this->get('/login')->assertSee('dir="rtl"', false)->assertSee('تسجيل الدخول');
        $this->actingAs($shop->owner->refresh())->get('/dashboard')->assertSee('لوحة التحكم')->assertSee($shop->stamp_code);

        $this->post('/langue/fr')->assertRedirect();
        $this->assertSame('fr', $shop->owner->fresh()->locale);
        $this->get('/dashboard')->assertSee('dir="ltr"', false)->assertSee('Tableau de bord');
        $this->get('/dashboard/notifications');
    }
}
