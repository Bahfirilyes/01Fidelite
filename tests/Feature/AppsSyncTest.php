<?php

namespace Tests\Feature;

use App\Apps\Sync;
use App\Models\AppLink;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Synchronisation du profil entre applis liées (fichier identique dans chaque appli, sauf l'en-tête). */
class AppsSyncTest extends TestCase
{
    use RefreshDatabase;

    private const SELF = 'fidelite';

    private const OTHER = 'salon';

    private const THIRD = 'menuqr';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        config(['apps.token' => 'jeton-apps', 'apps.self' => self::SELF,
            'apps.catalog.'.self::OTHER.'.url' => 'https://other.test', 'apps.catalog.'.self::THIRD.'.url' => 'https://third.test']);
    }

    private function business()
    {
        return app(\App\Services\ShopFactory::class)->create(['shop' => 'Barber Riad', 'activity' => 'coiffeur', 'name' => 'Riad', 'email' => 'riad@ex.dz', 'password' => 'motdepasse1', 'whatsapp' => '0555123488'])->refresh();
    }

    private function link($b, string $app = self::OTHER, int $account = 9): AppLink
    {
        return AppLink::create(['user_id' => $b->user_id, 'app' => $app, 'account_id' => $account, 'name' => 'X']);
    }

    private function png(): string
    {
        $im = imagecreatetruecolor(300, 300);
        imagefill($im, 0, 0, imagecolorallocate($im, 0, 120, 200));
        ob_start();
        imagepng($im);

        return ob_get_clean();
    }

    public function test_seuls_les_champs_modifies_partent_en_un_seul_envoi(): void
    {
        $b = $this->business();
        $this->link($b);
        Http::fake(['other.test/api/apps/sync' => Http::response(['status' => 200, 'applied' => []])]);

        $b->owner->update(['name' => 'Nouveau Nom', 'password' => 'nouveau-mdp-1']);
        $b->update(['whatsapp' => '0661000000']);
        Sync::flush();

        Http::assertSentCount(1);
        Http::assertSent(function ($r) use ($b) {
            $c = $r['changes'];

            return $r['from'] === self::SELF && $r['account_id'] === 9 && $r['from_account_id'] === $b->id
                && $c['user'] === ['name' => 'Nouveau Nom'] && $c['business'] === ['whatsapp' => '0661000000']
                && Hash::check('nouveau-mdp-1', $c['password_hash']) && ! isset($c['logo_url']);
        });
    }

    public function test_appli_injoignable_puis_nouvel_essai(): void
    {
        $b = $this->business();
        $link = $this->link($b);
        Http::fake(['other.test/*' => Http::sequence()->push('erreur', 500)->push(['status' => 200], 200)]);

        $b->update(['name' => 'Nom Changé']);
        Sync::flush();
        $this->assertSame(['business.name'], $link->fresh()->sync_pending);

        $this->assertSame(1, Sync::retry());
        $this->assertNull($link->fresh()->sync_pending);
        Http::assertSent(fn ($r) => ($r['changes']['business']['name'] ?? null) === 'Nom Changé');
    }

    public function test_email_refuse_de_l_autre_cote(): void
    {
        $b = $this->business();
        $link = $this->link($b);
        Http::fake(['other.test/*' => Http::response(['status' => 409, 'message' => 'Adresse déjà utilisée.'], 409)]);

        $b->owner->update(['email' => 'pris@ex.dz']);
        Sync::flush();
        $this->assertNull($link->fresh()->sync_pending);
        $this->assertSame('Adresse déjà utilisée.', $link->fresh()->sync_error);
    }

    public function test_reception_appliquee_puis_transmise_aux_autres_applis(): void
    {
        $b = $this->business();
        $this->link($b);
        $this->link($b, self::THIRD, 5);
        Http::fake([
            'other.test/*' => Http::response(['status' => 200]),
            'third.test/*' => Http::response(['status' => 200]),
            'cdn.test/logo.png' => Http::response($this->png(), 200, ['Content-Type' => 'image/png']),
        ]);
        $hash = Hash::make('mdp-de-l-autre-appli');

        $this->withToken('jeton-apps')->postJson('/api/apps/sync', [
            'from' => self::OTHER, 'from_account_id' => 9, 'account_id' => $b->id,
            'changes' => ['user' => ['name' => 'Karim B', 'email' => 'Karim@Ex.dz'], 'password_hash' => $hash,
                'business' => ['name' => 'Commerce Renommé', 'whatsapp' => '0770000000', 'slug' => 'pirate'], 'logo_url' => 'https://cdn.test/logo.png'],
        ])->assertOk();

        $b->refresh();
        $user = User::find($b->user_id);
        $this->assertSame(['Karim B', 'karim@ex.dz'], [$user->name, $user->email]);
        $this->assertTrue(Hash::check('mdp-de-l-autre-appli', $user->password));
        $this->assertSame(['Commerce Renommé', '213770000000'], [$b->name, $b->whatsapp]); // au format de l'appli
        $this->assertNotSame('pirate', $b->slug); // seuls les champs partagés
        $this->assertNotNull($b->logo_path);
        Storage::disk('public')->assertExists($b->logo_path);

        // transmis à la troisième appli, jamais renvoyé à celle qui l'a envoyé
        Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://third.test') && ($r['changes']['business']['name'] ?? null) === 'Commerce Renommé' && isset($r['changes']['password_hash']));
        Http::assertNotSent(fn ($r) => str_starts_with($r->url(), 'https://other.test'));

        // même changement reçu une deuxième fois : rien ne bouge, rien ne repart (pas de boucle)
        $count = count(Http::recorded());
        $this->withToken('jeton-apps')->postJson('/api/apps/sync', [
            'from' => self::OTHER, 'from_account_id' => 9, 'account_id' => $b->id,
            'changes' => ['user' => ['name' => 'Karim B'], 'password_hash' => $hash, 'business' => ['name' => 'Commerce Renommé']],
        ])->assertOk()->assertJsonPath('applied', []);
        $this->assertCount($count, Http::recorded());

        // logo retiré dans l'autre appli
        $this->withToken('jeton-apps')->postJson('/api/apps/sync', [
            'from' => self::OTHER, 'from_account_id' => 9, 'account_id' => $b->id, 'changes' => ['logo_url' => ''],
        ])->assertOk();
        $this->assertNull($b->fresh()->logo_path);
    }

    public function test_reception_refusee_sans_liaison_ou_email_pris(): void
    {
        $b = $this->business();
        $this->postJson('/api/apps/sync', [])->assertUnauthorized();
        $this->withToken('jeton-apps')->postJson('/api/apps/sync', ['from' => self::OTHER, 'from_account_id' => 9, 'account_id' => $b->id, 'changes' => ['user' => ['name' => 'X']]])->assertForbidden();

        $this->link($b);
        User::factory()->create(['email' => 'deja@ex.dz']);
        $this->withToken('jeton-apps')->postJson('/api/apps/sync', ['from' => self::OTHER, 'from_account_id' => 9, 'account_id' => $b->id, 'changes' => ['user' => ['email' => 'deja@ex.dz']]])->assertStatus(409);
        $this->assertNotSame('deja@ex.dz', User::find($b->user_id)->email);
    }
}
