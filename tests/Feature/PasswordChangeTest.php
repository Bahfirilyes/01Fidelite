<?php

namespace Tests\Feature;

use App\Services\ShopFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Le commerçant change son mot de passe depuis « Mot de passe et accès ». */
class PasswordChangeTest extends TestCase
{
    use RefreshDatabase;

    private function owner()
    {
        $shop = app(ShopFactory::class)->create(['shop' => 'Pharmacie Test', 'name' => 'Nadia', 'email' => 'nadia@ex.dz', 'password' => 'ancienmdp1', 'whatsapp' => '0555000222']);

        return $shop->owner;
    }

    public function test_la_page_demande_le_mot_de_passe_actuel(): void
    {
        $this->actingAs($this->owner())->get(route('settings.edit'))
            ->assertOk()->assertSee('كلمة السر الحالية')->assertSee('كلمة السر الجديدة');
    }

    public function test_mauvais_mot_de_passe_actuel_refuse(): void
    {
        $user = $this->owner();
        $this->actingAs($user)->from(route('settings.edit'))->put(route('access.update'), [
            'current_password' => 'faux', 'email' => 'nadia@ex.dz', 'password' => 'nouveaumdp1', 'password_confirmation' => 'nouveaumdp1',
        ])->assertRedirect(route('settings.edit'))->assertSessionHasErrors('current_password');
        $this->assertTrue(Hash::check('ancienmdp1', $user->fresh()->password));
    }

    public function test_changement_reussi(): void
    {
        $user = $this->owner();
        $this->actingAs($user)->from(route('settings.edit'))->put(route('access.update'), [
            'current_password' => 'ancienmdp1', 'email' => 'nadia@ex.dz', 'password' => 'nouveaumdp1', 'password_confirmation' => 'nouveaumdp1',
        ])->assertRedirect(route('settings.edit'))->assertSessionHas('status');
        $this->assertTrue(Hash::check('nouveaumdp1', $user->fresh()->password));
    }

    public function test_confirmation_differente_refusee(): void
    {
        $user = $this->owner();
        $this->actingAs($user)->from(route('settings.edit'))->put(route('access.update'), [
            'current_password' => 'ancienmdp1', 'email' => 'nadia@ex.dz', 'password' => 'nouveaumdp1', 'password_confirmation' => 'autre1234',
        ])->assertSessionHasErrors('password');
        $this->assertTrue(Hash::check('ancienmdp1', $user->fresh()->password));
    }
}
