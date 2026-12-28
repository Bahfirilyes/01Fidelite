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

    public function test_variables_en_arabe_dans_les_rappels(): void
    {
        $shop = app(ShopFactory::class)->create(['shop' => 'Café Test', 'name' => 'Karim', 'email' => 'karim2@ex.dz', 'password' => 'motdepasse1', 'whatsapp' => '0555123457'])->refresh();
        $shop->update(['stamps_required' => 10, 'push_texts' => ['absent' => ['ar' => 'مرحباً {الاسم}، لديك {الطوابع} من {المطلوب}', 'fr' => 'Bonjour {prénom}, {tampons}/{total}']]]);
        $c = $shop->customers()->create(['name' => 'Amel', 'locale' => 'ar'])->setRelation('shop', $shop);
        $c->forceFill(['stamps' => 3]);
        $this->assertSame('مرحباً Amel، لديك 3 من 10', $c->autoPushBody('absent'));
        $this->assertStringContainsString('{الاسم}', \App\Models\Customer::defaultAutoText('absent', 'ar'));
        $this->assertStringContainsString('{prénom}', \App\Models\Customer::defaultAutoText('absent', 'fr'));

        $this->actingAs($shop->owner->refresh())->get('/dashboard/notifications')->assertOk()->assertSee('{الاسم}')->assertSee('الزبونة أمال تستلم');
    }

    public function test_les_trois_etapes_disparaissent_au_premier_client(): void
    {
        $shop = app(ShopFactory::class)->create(['shop' => 'Café Test', 'name' => 'Karim', 'email' => 'karim3@ex.dz', 'password' => 'motdepasse1', 'whatsapp' => '0555123458'])->refresh();
        $this->actingAs($shop->owner->refresh());
        $this->get('/dashboard')->assertSee('أطلق بطاقة الوفاء في ثلاث خطوات');

        $shop->customers()->create(['name' => 'Amel', 'locale' => 'ar']);
        $this->get('/dashboard')->assertDontSee('أطلق بطاقة الوفاء في ثلاث خطوات');
    }

    public function test_contacter_pour_le_pro_ouvre_whatsapp(): void
    {
        config(['fidelite.vendor_whatsapp' => '213555999888']);
        $shop = app(ShopFactory::class)->create(['shop' => 'Café Test', 'name' => 'Karim', 'email' => 'karim4@ex.dz', 'password' => 'motdepasse1', 'whatsapp' => '0555123459'])->refresh();
        $shop->update(['plan' => 'essentiel']);
        $this->actingAs($shop->owner->refresh())->get('/dashboard/parametres')->assertOk()
            ->assertSee('https://wa.me/213555999888?text=', false);
    }
}
