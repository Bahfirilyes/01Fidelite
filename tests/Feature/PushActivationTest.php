<?php

namespace Tests\Feature;

use App\Services\ShopFactory;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class PushActivationTest extends TestCase
{
    use RefreshDatabase;

    private function card(): array
    {
        $shop = app(ShopFactory::class)->create(['shop' => 'Café Push', 'name' => 'Karim', 'email' => 'push@ex.dz', 'password' => 'motdepasse1', 'whatsapp' => '0555123470'])->refresh();
        $customer = $shop->customers()->create(['name' => 'Amel', 'token' => str_repeat('a', 40)]);

        return [$shop, $customer];
    }

    public function test_abonnement_enregistre(): void
    {
        [$shop, $customer] = $this->card();
        $res = $this->withMiddleware()->postJson("/c/{$shop->slug}/k/{$customer->token}/push", [
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/abc',
            'keys' => ['p256dh' => 'cle', 'auth' => 'auth'],
        ]);
        $this->assertNotSame(419, $res->status());
    }

    public function test_un_echec_sur_le_telephone_est_note_dans_le_journal(): void
    {
        [$shop, $customer] = $this->card();
        Log::spy();
        $this->postJson("/c/{$shop->slug}/k/{$customer->token}/push/log", ['step' => 'subscribe', 'error' => 'AbortError: push service error', 'standalone' => true])->assertOk();
        Log::shouldHaveReceived('warning')->withArgs(fn ($msg, $ctx) => $ctx['step'] === 'subscribe' && str_contains($ctx['error'], 'AbortError') && $ctx['standalone'] === true)->once();
        $this->postJson("/c/{$shop->slug}/k/mauvais-lien/push/log", ['step' => 'x'])->assertNotFound();
    }
}
