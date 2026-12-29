<?php

namespace Tests\Feature;

use App\Services\ShopFactory;
use App\Support\InstallBrowser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstallBrowserTest extends TestCase
{
    use RefreshDatabase;

    private const UA = [
        'chrome' => 'Mozilla/5.0 (Linux; Android 13; SM-A145F) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36',
        'samsung' => 'Mozilla/5.0 (Linux; Android 13; SM-A145F) AppleWebKit/537.36 (KHTML, like Gecko) SamsungBrowser/26.0 Chrome/122.0.0.0 Mobile Safari/537.36',
        'other' => 'Mozilla/5.0 (Linux; U; Android 12; Redmi Note 11) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/112.0.5615.136 Mobile Safari/537.36 XiaoMi/MiuiBrowser/14.5',
        'inapp' => 'Mozilla/5.0 (Linux; Android 13; SM-A145F Build/TP1A; wv) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/131.0 Mobile Safari/537.36 [FB_IAB/FB4A;FBAV/450.0;]',
        'ios' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1',
    ];

    public function test_detection_des_navigateurs(): void
    {
        foreach (self::UA as $kind => $ua) {
            $this->assertSame($kind, InstallBrowser::detect($ua), $kind);
        }
        $this->assertSame('inapp', InstallBrowser::detect('Mozilla/5.0 (Linux; Android 14; Pixel 7) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/131.0 Mobile Safari/537.36 GSA/15.1.33'));
    }

    public function test_carte_propose_chrome_hors_de_chrome(): void
    {
        $shop = app(ShopFactory::class)->create(['shop' => 'Café Test', 'name' => 'K', 'email' => 'k@ex.dz', 'password' => 'motdepasse1', 'whatsapp' => '0555123411'])->refresh();
        $customer = $shop->customers()->create(['name' => 'Amel', 'token' => str_repeat('e', 40)]);
        $url = route('card.show', [$shop->slug, $customer->token]).'?lang=fr';

        $this->withHeader('User-Agent', self::UA['samsung'])->get($url)->assertOk()
            ->assertSee('Ouvrir ma carte dans Chrome')->assertSee('intent://', false)->assertSee('Ajouter la page à');
        $this->withHeader('User-Agent', self::UA['chrome'])->get($url)->assertOk()->assertDontSee('Ouvrir ma carte dans Chrome');

        $this->withHeader('User-Agent', self::UA['other'])->postJson(route('card.install.log', [$shop->slug, $customer->token]), ['step' => 'open-chrome'])->assertOk();
    }
}
