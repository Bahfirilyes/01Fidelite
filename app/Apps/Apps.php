<?php

namespace App\Apps;

use App\Models\AppLink;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * « Mes applications » : un commerçant voit ses applis 01Consulting, passe de l'une à l'autre sans
 * mot de passe, et active une nouvelle appli en un clic (même e-mail, même mot de passe).
 * Fichier identique dans chaque appli ; ce qui est propre à l'appli est dans LocalAccount.
 */
class Apps
{
    public function __construct(private LocalAccount $local) {}

    public static function self(): string
    {
        return config('apps.self');
    }

    /** Les autres applis du catalogue, avec le compte du commerçant s'il en a un. */
    public function forUser(User $user): array
    {
        $links = AppLink::where('user_id', $user->id)->get()->keyBy('app');

        return collect(config('apps.catalog'))
            ->except(self::self())
            ->map(fn ($app, $key) => $app + ['key' => $key, 'link' => $links[$key] ?? null])
            ->sortByDesc(fn ($app) => (int) (bool) $app['link'])
            ->all();
    }

    public static function enabled(): bool
    {
        return filled(config('apps.token'));
    }

    /** Crée le compte du commerçant dans une autre appli, puis renvoie le lien pour l'ouvrir. */
    public function activate(User $user, string $app): string
    {
        abort_unless($this->known($app), 404);
        if (AppLink::where('user_id', $user->id)->where('app', $app)->exists()) {
            return $this->open($user, $app);
        }

        $profile = $this->local->profile($user);
        $res = $this->call($app, 'provision', $profile + [
            'from' => self::self(),
            'password_hash' => $user->getAuthPassword(),
            'extra' => $this->local->outgoingExtra($user, $app),
        ]);
        if ($res->status() === 409) {
            throw ValidationException::withMessages(['app' => __('Vous avez déjà un compte :app avec l\'adresse :email. Connectez-vous-y avec votre mot de passe habituel.', ['app' => $this->name($app), 'email' => $user->email])]);
        }
        $this->fail($res, $app);

        AppLink::updateOrCreate(['user_id' => $user->id, 'app' => $app], ['account_id' => $res->json('account_id'), 'name' => $res->json('name')]);
        $this->local->activated($user, $app, (array) $res->json('extra'));

        return $res->json('url');
    }

    /** Lien de connexion à usage unique vers le compte du commerçant dans l'autre appli. */
    public function open(User $user, string $app): string
    {
        $link = AppLink::where('user_id', $user->id)->where('app', $app)->firstOrFail();
        $res = $this->call($app, 'sso', [
            'from' => self::self(),
            'from_account_id' => $this->local->profile($user)['account_id'],
            'account_id' => $link->account_id,
        ]);
        if ($res->status() === 404 || $res->status() === 403) {
            $link->delete(); // compte supprimé ou liaison coupée de l'autre côté

            throw ValidationException::withMessages(['app' => __('Ce compte :app n\'est plus relié à votre espace.', ['app' => $this->name($app)])]);
        }
        $this->fail($res, $app);

        return $res->json('url');
    }

    // --- côté appli qui reçoit (API /api/apps/…) ---

    /** @return array{account_id:int,name:string,extra:array,url:string}|null null si l'e-mail a déjà un compte ici */
    public function provisioned(array $data): ?array
    {
        if (User::where('email', $data['email'])->exists()) {
            return null;
        }

        return DB::transaction(function () use ($data) {
            [$user, $accountId, $name] = $this->local->create($data + ['password' => Str::random(40)]);
            // même mot de passe que dans l'appli d'origine (même algorithme : bcrypt de Laravel)
            if (preg_match('/^\$2[aby]\$\d\d\$/', (string) $data['password_hash'])) {
                DB::table('users')->where('id', $user->id)->update(['password' => $data['password_hash']]);
            }
            AppLink::updateOrCreate(['user_id' => $user->id, 'app' => $data['from']], ['account_id' => $data['account_id'], 'name' => $data['business']]);
            $extra = $this->local->provisioned($user, $data['from'], (array) ($data['extra'] ?? []));

            return ['account_id' => $accountId, 'name' => $name, 'extra' => $extra, 'url' => $this->loginUrl($user)];
        });
    }

    /** Lien de connexion pour l'appli d'origine, seulement si les deux comptes sont bien reliés. */
    public function sso(string $from, int $fromAccountId, int $accountId): ?string
    {
        $user = $this->local->userFor($accountId);
        if (! $user || ! AppLink::where('user_id', $user->id)->where('app', $from)->where('account_id', $fromAccountId)->exists()) {
            return null;
        }

        return $this->loginUrl($user);
    }

    /** Relie deux comptes existants (par ex. après une liaison 01Fidélité / 01Salon par clé). */
    public static function remember(User $user, string $app, int $accountId, ?string $name = null): void
    {
        AppLink::updateOrCreate(['user_id' => $user->id, 'app' => $app], ['account_id' => $accountId, 'name' => $name]);
    }

    public static function forget(User $user, string $app): void
    {
        AppLink::where('user_id', $user->id)->where('app', $app)->delete();
    }

    private function loginUrl(User $user): string
    {
        return URL::temporarySignedRoute('sso', now()->addMinutes(2), ['user' => $user->id, 'n' => Str::random(24), 'via' => 'apps']);
    }

    private function known(string $app): bool
    {
        return $app !== self::self() && config()->has("apps.catalog.$app");
    }

    private function name(string $app): string
    {
        return config("apps.catalog.$app.name", $app);
    }

    private function call(string $app, string $path, array $data)
    {
        abort_unless(self::enabled(), 503);
        try {
            return Http::acceptJson()->timeout(20)->withToken(config('apps.token'))
                ->post(rtrim(config("apps.catalog.$app.url"), '/').'/api/apps/'.$path, $data);
        } catch (Throwable $e) {
            report($e);

            throw ValidationException::withMessages(['app' => __(':app ne répond pas. Réessayez dans quelques minutes.', ['app' => $this->name($app)])]);
        }
    }

    private function fail($res, string $app): void
    {
        if (! $res->successful() || ! $res->json('url')) {
            logger()->warning('apps: échec', ['app' => $app, 'status' => $res->status(), 'body' => mb_substr($res->body(), 0, 300)]);

            throw ValidationException::withMessages(['app' => __(':app ne répond pas. Réessayez dans quelques minutes.', ['app' => $this->name($app)])]);
        }
    }
}
