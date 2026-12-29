<?php

namespace App\Apps;

use App\Models\AppLink;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Synchronisation des comptes liés (« Mes applications ») : quand le commerçant change son nom, son e-mail,
 * son mot de passe, sa langue, le nom, le téléphone, le WhatsApp, l'adresse ou le logo de son commerce dans une appli,
 * le changement part vers ses autres applis.
 *
 * - Seuls les champs vraiment modifiés partent (jamais d'écrasement de ce qui n'a pas bougé).
 * - Un seul envoi par appli et par requête, après la réponse au navigateur (pas d'attente pour le commerçant).
 * - Appli injoignable : le changement reste en attente sur la liaison et repart avec « php artisan apps:sync ».
 * - Une appli qui reçoit un changement le transmet à ses propres liaisons, sauf à celle qui l'a envoyé ;
 *   une valeur déjà à jour ne produit aucun changement, donc rien ne tourne en boucle.
 * Fichier identique dans chaque appli ; ce qui est propre à l'appli est dans LocalAccount.
 */
class Sync
{
    public const USER_FIELDS = ['name', 'email', 'password', 'locale'];

    /** @var array<int, array<string, true>> user_id => champs modifiés pendant cette requête */
    private static array $buffer = [];

    /** Appli d'où vient le changement en cours d'application (on ne le lui renvoie pas). */
    private static ?string $from = null;

    private static bool $flushing = false;

    public static function boot(): void
    {
        User::updated(function (User $user) {
            $fields = array_keys(array_intersect_key($user->getChanges(), array_flip(self::USER_FIELDS)));
            self::touch($user->id, array_map(fn ($f) => "user.$f", $fields));
        });
        $business = LocalAccount::BUSINESS;
        $business::updated(function (Model $b) {
            $fields = array_intersect(array_keys($b->getChanges()), [...LocalAccount::SYNC, 'logo_path']);
            if ($fields && ($owner = $b->getAttribute('user_id'))) {
                self::touch((int) $owner, array_map(fn ($f) => "business.$f", $fields));
            }
        });
    }

    private static function touch(int $userId, array $fields): void
    {
        if (! $fields || ! Apps::enabled()) {
            return;
        }
        if (! self::$buffer) {
            app()->terminating(fn () => self::flush());
        }
        foreach ($fields as $f) {
            self::$buffer[$userId][$f] = true;
        }
    }

    /** Envoie les changements de la requête (appelé après la réponse, ou à la main dans les tests et commandes). */
    public static function flush(): void
    {
        if (self::$flushing) {
            return;
        }
        self::$flushing = true;
        try {
            while ($buffer = self::$buffer) {
                self::$buffer = [];
                foreach ($buffer as $userId => $fields) {
                    foreach (AppLink::where('user_id', $userId)->get() as $link) {
                        if ($link->app !== self::$from) {
                            self::send($link, array_keys($fields));
                        }
                    }
                }
            }
        } finally {
            self::$flushing = false;
        }
    }

    /** Liaisons dont l'envoi a échoué : nouvel essai (tâche planifiée). @return int envois réussis */
    public static function retry(): int
    {
        $ok = 0;
        foreach (AppLink::whereNotNull('sync_pending')->get() as $link) {
            $ok += (int) self::send($link, []);
        }

        return $ok;
    }

    private static function send(AppLink $link, array $fields): bool
    {
        $fields = array_values(array_unique([...($link->sync_pending ?? []), ...$fields]));
        $user = User::find($link->user_id);
        $business = $user ? app(LocalAccount::class)->business($user) : null;
        if (! $fields || ! $business) {
            return false;
        }

        $changes = [];
        foreach ($fields as $field) {
            [$kind, $f] = explode('.', $field, 2) + [1 => ''];
            match (true) {
                $field === 'user.password' => $changes['password_hash'] = $user->getAuthPassword(),
                $kind === 'user' => $changes['user'][$f] = $user->getAttribute($f),
                $field === 'business.logo_path' => $changes['logo_url'] = $business->logo_path ? url(Storage::disk('public')->url($business->logo_path)) : '',
                $kind === 'business' => $changes['business'][$f] = $business->getAttribute($f),
                default => null,
            };
        }
        if (! $changes) {
            return false;
        }

        try {
            $res = Http::acceptJson()->timeout(15)->withToken(config('apps.token'))
                ->post(rtrim(config("apps.catalog.{$link->app}.url"), '/').'/api/apps/sync', [
                    'from' => Apps::self(),
                    'from_account_id' => $business->getKey(),
                    'account_id' => $link->account_id,
                    'changes' => $changes,
                ]);
        } catch (Throwable $e) {
            $res = null;
        }

        if ($res?->successful()) {
            $link->forceFill(['sync_pending' => null, 'sync_error' => null])->save();

            return true;
        }
        if ($res && in_array($res->status(), [403, 404], true)) {
            $link->delete(); // compte supprimé ou liaison coupée de l'autre côté

            return false;
        }
        // 409 : refusé là-bas (ex. e-mail déjà pris) ; autre : appli injoignable, on réessaiera
        $error = $res?->status() === 409 ? (string) $res->json('message') : null;
        $link->forceFill(['sync_pending' => $error ? null : $fields, 'sync_error' => $error ?: ($res ? 'HTTP '.$res->status() : 'injoignable')])->save();
        logger()->warning('apps: synchronisation non faite', ['app' => $link->app, 'status' => $res?->status(), 'fields' => $fields]);

        return false;
    }

    // --- côté appli qui reçoit (API /api/apps/sync) ---

    /** @return array{status:int, message?:string, applied?:string[]} */
    public static function receive(array $data): array
    {
        $local = app(LocalAccount::class);
        $user = $local->userFor((int) $data['account_id']);
        if (! $user || ! AppLink::where('user_id', $user->id)->where('app', $data['from'])->where('account_id', $data['from_account_id'])->exists()) {
            return ['status' => 403];
        }
        $business = $local->business($user);
        $c = $data['changes'];

        $email = $c['user']['email'] ?? null;
        if ($email && User::where('email', $email)->whereKeyNot($user->id)->exists()) {
            return ['status' => 409, 'message' => "L'adresse $email est déjà utilisée par un autre compte ".config('apps.catalog.'.Apps::self().'.name').'.'];
        }

        self::$from = $data['from'];
        try {
            $applied = DB::transaction(function () use ($user, $business, $c, $local) {
                $applied = [];
                $userValues = array_filter(
                    array_intersect_key($c['user'] ?? [], array_flip(['name', 'email', 'locale'])),
                    fn ($v, $k) => $k !== 'locale' || Schema::hasColumn('users', 'locale'),
                    ARRAY_FILTER_USE_BOTH,
                );
                $user->forceFill($userValues);
                $applied = array_merge($applied, array_keys($user->getDirty()));
                $user->save();

                // même mot de passe (bcrypt de Laravel) : écrit tel quel, sans le chiffrer une deuxième fois
                $hash = $c['password_hash'] ?? null;
                if ($hash && preg_match('/^\$2[aby]\$\d\d\$/', $hash) && $hash !== $user->getAuthPassword()) {
                    DB::table('users')->where('id', $user->id)->update(['password' => $hash, 'remember_token' => null]);
                    $applied[] = 'password';
                    self::touch($user->id, ['user.password']); // transmis aux autres liaisons
                }

                $business->forceFill($local->incoming(array_intersect_key($c['business'] ?? [], array_flip(LocalAccount::SYNC))));
                $applied = array_merge($applied, array_keys($business->getDirty()));
                $business->save();

                if (array_key_exists('logo_url', $c)) {
                    if ($c['logo_url'] === '' || $c['logo_url'] === null) {
                        if ($business->logo_path) {
                            $local->removeLogo($business);
                            $applied[] = 'logo';
                        }
                    } elseif ($file = self::download($c['logo_url'])) {
                        $local->storeLogo($business, $file);
                        $applied[] = 'logo';
                    }
                }

                return $applied;
            });
            self::flush();
        } finally {
            self::$from = null;
        }

        return ['status' => 200, 'applied' => $applied];
    }

    /** Logo de l'autre appli : image de 3 Mo au plus, re-traitée par l'appli comme un envoi du commerçant. */
    private static function download(string $url): ?UploadedFile
    {
        try {
            $res = Http::timeout(15)->get($url);
            $bytes = $res->successful() ? $res->body() : '';
            $info = $bytes !== '' && strlen($bytes) <= 3 * 1024 * 1024 ? @getimagesizefromstring($bytes) : false;
            if (! $info || ! in_array($info['mime'], ['image/png', 'image/jpeg', 'image/webp', 'image/gif'], true)) {
                return null;
            }
            $path = tempnam(sys_get_temp_dir(), 'logo');
            file_put_contents($path, $bytes);

            return new UploadedFile($path, 'logo.'.explode('/', $info['mime'])[1], $info['mime'], null, true);
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }
}
