<?php

namespace App\Apps;

use App\Models\AppLink;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Une seule page « Paramètres » pour toutes les applis du commerçant : la partie commune (son commerce, son compte)
 * une seule fois, puis une section par appli ajoutée, avec seulement les réglages propres à cette appli.
 *
 * Chaque appli décrit ses réglages (LocalAccount::settingsSections) dans un format commun, affiché par
 * la vue apps.settings-section, et sait les enregistrer (LocalAccount::saveSettings). La section d'une autre appli
 * est lue et enregistrée par l'API « Mes applications » (jeton APPS_TOKEN + comptes reliés).
 *
 * Format d'une section : ['id', 'title', 'hint'?, 'locked'? (badge, champs désactivés), 'fields' => [champ…]]
 * Champ : ['name', 'type', 'label', 'value', 'hint'?, 'options'? [[value, label, hint?]], 'min'?, 'max'?, 'step'?, 'required'?]
 * Types : text, tel, url, number, select, radio, checkboxes, color, hours, translations, note.
 * Fichier identique dans chaque appli ; ce qui est propre à l'appli est dans LocalAccount.
 */
class Settings
{
    public function __construct(private LocalAccount $local) {}

    /** Sections de cette appli et des applis reliées, dans l'ordre du catalogue (la même page partout). */
    public function all(User $user): array
    {
        $links = AppLink::where('user_id', $user->id)->get()->keyBy('app');
        $out = [];
        foreach (config('apps.catalog') as $key => $app) {
            if ($key === Apps::self()) {
                $out[$key] = ['key' => $key, 'name' => $app['name'], 'icon' => $app['icon'] ?? null, 'local' => true,
                    'sections' => $this->local->settingsSections($user), 'plan' => $this->local->planSummary($user), 'error' => null];
            } elseif (isset($links[$key]) && Apps::enabled()) {
                $out[$key] = ['key' => $key, 'name' => $app['name'], 'icon' => $app['icon'] ?? null, 'local' => false] + $this->remote($user, $key, $links[$key]);
            }
        }

        return $out;
    }

    /** Enregistre une section : ici si c'est cette appli, sinon dans l'appli reliée. Renvoie le message à afficher. */
    public function save(User $user, string $app, string $section, array $values): string
    {
        $bag = "settings_{$app}_{$section}";
        if ($app === Apps::self()) {
            try {
                return $this->local->saveSettings($user, $section, $values);
            } catch (ValidationException $e) {
                throw $e->errorBag($bag);
            }
        }

        $link = AppLink::where('user_id', $user->id)->where('app', $app)->firstOrFail();
        $res = $this->call($app, 'settings/save', $this->ids($user, $link) + ['section' => $section, 'values' => $values]);
        if ($res && $res->status() === 422) {
            throw ValidationException::withMessages((array) $res->json('errors', ['settings' => [__('Données refusées.')]]))->errorBag($bag);
        }
        if (! $res || ! $res->successful()) {
            throw ValidationException::withMessages(['settings' => [__(':app ne répond pas. Réessayez dans quelques minutes.', ['app' => config("apps.catalog.$app.name", $app)])]])->errorBag($bag);
        }

        return (string) $res->json('message', __('Paramètres enregistrés.'));
    }

    // --- côté appli qui reçoit (API /api/apps/settings…) ---

    /** Sections et abonnement de ce commerçant, pour l'appli reliée qui les affiche. */
    public function describe(array $data): ?array
    {
        $user = $this->linkedUser($data);
        if (! $user) {
            return null;
        }
        app()->setLocale($data['locale'] ?? $user->locale ?? 'ar');

        return ['sections' => $this->local->settingsSections($user), 'plan' => $this->local->planSummary($user)];
    }

    /** @return array{message: string}|null */
    public function apply(array $data): ?array
    {
        $user = $this->linkedUser($data);
        if (! $user) {
            return null;
        }
        app()->setLocale($data['locale'] ?? $user->locale ?? 'ar');

        return ['message' => $this->local->saveSettings($user, $data['section'], (array) ($data['values'] ?? []))];
    }

    private function remote(User $user, string $app, AppLink $link): array
    {
        $res = $this->call($app, 'settings', $this->ids($user, $link));
        // seulement sur réponse explicite : une appli pas encore à jour (404) ne coupe pas la liaison
        if ($res && $res->status() === 403 && $res->json('error') === 'not_linked') {
            $link->delete(); // compte supprimé ou liaison coupée de l'autre côté

            return ['sections' => [], 'plan' => null, 'error' => 'unlinked'];
        }
        if (! $res || ! $res->successful()) {
            return ['sections' => [], 'plan' => null, 'error' => 'down'];
        }

        return ['sections' => (array) $res->json('sections', []), 'plan' => $res->json('plan'), 'error' => null];
    }

    private function ids(User $user, AppLink $link): array
    {
        return [
            'from' => Apps::self(),
            'from_account_id' => $this->local->profile($user)['account_id'],
            'account_id' => $link->account_id,
            'locale' => app()->getLocale(),
        ];
    }

    private function linkedUser(array $data): ?User
    {
        $user = $this->local->userFor((int) $data['account_id']);

        return $user && AppLink::where('user_id', $user->id)->where('app', $data['from'])->where('account_id', (int) $data['from_account_id'])->exists()
            ? $user : null;
    }

    private function call(string $app, string $path, array $data)
    {
        try {
            return Http::acceptJson()->timeout(8)->withToken(config('apps.token'))
                ->post(rtrim(config("apps.catalog.$app.url"), '/').'/api/apps/'.$path, $data);
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }
}
