<?php

namespace App\Apps;

use App\Models\Shop;
use App\Models\User;
use App\Services\ShopFactory;
use Illuminate\Support\Str;

/**
 * « Mes applications », partie propre à 01Fidélité : le compte est le commerce.
 * Avec 01Salon, l'activation relie aussi la carte de fidélité (QR commun, tampon automatique).
 */
class LocalAccount
{
    /** Synchronisation des comptes liés (Sync) : le modèle du commerce et ses champs partagés avec les autres applis. */
    public const BUSINESS = \App\Models\Shop::class;

    public const SYNC = ['name', 'phone', 'whatsapp', 'address', 'wilaya'];

    public function business(User $user): ?\App\Models\Shop
    {
        return $user->shop;
    }

    /** Valeurs reçues d'une autre appli, au format de celle-ci. */
    public function incoming(array $values): array
    {
        if (array_key_exists('whatsapp', $values)) {
            $values['whatsapp'] = \App\Support\WhatsApp::normalize($values['whatsapp']);
        }

        return $values;
    }

    public function storeLogo(\Illuminate\Database\Eloquent\Model $b, \Illuminate\Http\UploadedFile $file): void
    {
        $b->logo_path = app(\App\Services\ImageService::class)->storeLogo($file, "shops/{$b->id}", $b->logo_path);
        $b->save();
    }

    public function removeLogo(\Illuminate\Database\Eloquent\Model $b): void
    {
        app(\App\Services\ImageService::class)->delete($b->logo_path);
        $b->logo_path = null;
        $b->save();
    }

    public function profile(User $user): array
    {
        $s = $user->shop;
        abort_unless($s, 404);

        return ['account_id' => $s->id, 'name' => $user->name, 'email' => $user->email, 'business' => $s->name, 'whatsapp' => $s->whatsapp, 'locale' => $user->locale ?? 'ar'];
    }

    public function userFor(int $accountId): ?User
    {
        return Shop::find($accountId)?->owner;
    }

    /** @return array{0: User, 1: int, 2: string} */
    public function create(array $data): array
    {
        $activity = $data['extra']['activity'] ?? null;
        $shop = app(ShopFactory::class)->create([
            'shop' => $data['business'], 'name' => $data['name'], 'email' => $data['email'], 'password' => $data['password'],
            'whatsapp' => $data['whatsapp'] ?? null,
            'activity' => array_key_exists((string) $activity, config('fidelite.activities')) ? $activity : null,
        ]);

        return [$shop->owner, $shop->id, $shop->name];
    }

    public function outgoingExtra(User $user, string $app): array
    {
        if ($app !== 'salon') {
            return [];
        }
        $shop = $user->shop;

        return ['kind' => $shop->activity === 'beaute' ? 'women' : 'men'] + $this->newKey($shop);
    }

    public function activated(User $user, string $app, array $extra): void
    {
        if ($app === 'salon' && filled($extra['salon_url'] ?? null)) {
            $this->setSalon($user->shop, $extra);
        }
    }

    public function provisioned(User $user, string $from, array $extra): array
    {
        if ($from !== 'salon' || blank($extra['salon_url'] ?? null)) {
            return [];
        }
        $shop = $user->shop;
        $key = $this->newKey($shop);
        $this->setSalon($shop, $extra);

        return $key;
    }

    /** Nouvelle clé de liaison 01Salon (comme Paramètres › 01Salon) ; renvoyée à 01Salon. */
    private function newKey(Shop $shop): array
    {
        $key = 'fid_'.Str::random(40);
        $shop->forceFill(['salon_key' => $key, 'salon_key_hash' => hash('sha256', $key)])->saveQuietly();

        return ['fidelite_key' => $key, 'fidelite_name' => $shop->name, 'fidelite_join' => $shop->publicUrl()];
    }

    private function setSalon(Shop $shop, array $extra): void
    {
        $shop->forceFill([
            'salon_name' => $extra['salon_name'] ?? null,
            'salon_url' => $extra['salon_url'],
            'salon_queue' => (bool) ($extra['queue'] ?? false),
            'salon_booking' => (bool) ($extra['booking'] ?? false),
            'salon_linked_at' => now(),
        ])->saveQuietly();
    }

    /* ---------- Page « Paramètres » unique (App\Apps\Settings) ---------- */

    /** Réglages propres à 01Fidélité (le commerce et le compte sont dans la partie commune). */
    public function settingsSections(User $user): array
    {
        $shop = $user->shop;
        abort_unless($shop, 404);
        $planLocales = $shop->planLocales();
        $locales = collect(config('fidelite.locales'))->map(fn ($label, $code) => ['value' => $code, 'label' => $label.(in_array($code, $planLocales, true) ? '' : ' (Pro)'), 'disabled' => ! in_array($code, $planLocales, true)])->values()->all();

        $sections = [[
            'id' => 'carte',
            'title' => __('Carte de fidélité'),
            'hint' => __('Le cadeau, les tampons ou les points se règlent dans « Ma carte de fidélité ».'),
            'fields' => [
                ['name' => 'activity', 'type' => 'select', 'label' => __('Activité'), 'value' => $shop->activity,
                    'options' => array_merge([['value' => '', 'label' => '—']], collect(config('fidelite.activities'))->map(fn ($l, $k) => ['value' => $k, 'label' => __($l)])->values()->all())],
                ['name' => 'color', 'type' => 'color', 'label' => __('Couleur de la carte'), 'value' => $shop->color],
                ['name' => 'locales', 'type' => 'checkboxes', 'label' => __('Langues de la carte'), 'value' => $shop->locales ?? [], 'options' => $locales],
                ['name' => 'default_locale', 'type' => 'select', 'label' => __('Langue par défaut'), 'value' => $shop->default_locale,
                    'hint' => __('Langue affichée en premier aux clients, choisie parmi les langues cochées.'),
                    'options' => array_map(fn ($c) => ['value' => $c, 'label' => config("fidelite.locales.$c")], $planLocales)],
            ],
        ], [
            'id' => 'liens',
            'title' => __('Avis et réseaux sociaux'),
            'hint' => $shop->allows('links') ? __('Lien d\'avis Google : dans votre fiche Google Business, « Demander des avis ».') : __('Affichez un bouton « Laisser un avis Google » et vos réseaux sur la carte de vos clients avec la formule Essentiel ou Pro.'),
            'locked' => $shop->allows('links') ? null : __('Essentiel'),
            'fields' => collect(['google_review_url' => __('Lien d\'avis Google'), 'instagram' => 'Instagram', 'facebook' => 'Facebook', 'tiktok' => 'TikTok', 'website' => __('Site web')])
                ->map(fn ($l, $f) => ['name' => $f, 'type' => 'url', 'label' => $l, 'value' => $shop->$f, 'wide' => $f === 'google_review_url'])->values()->all(),
        ]];

        if (\App\Services\Wallet\Wallet::active()) {
            $sections[] = [
                'id' => 'wallet',
                'title' => __('Carte Wallet et alerte de proximité'),
                'hint' => $shop->allows('wallet')
                    ? __('Quand un client passe près de votre commerce, son téléphone lui rappelle sa carte. Appuyez sur « Je suis dans mon commerce » depuis votre téléphone, dans votre commerce. Laissez vide pour ne pas avoir d\'alerte.')
                    : __('Avec la formule Essentiel ou Pro, vos clients ajoutent leur carte dans Apple Wallet ou Google Wallet. Elle s\'affiche toute seule sur leur téléphone quand ils passent près de votre commerce.'),
                'locked' => $shop->allows('wallet') ? null : __('Essentiel'),
                'fields' => [
                    ['name' => 'coords', 'type' => 'coords', 'label' => __('Position du commerce'), 'value' => ['latitude' => $shop->latitude, 'longitude' => $shop->longitude]],
                    ['name' => 'wallet_text', 'type' => 'translations', 'label' => __('Texte de l\'alerte'), 'max' => 120, 'value' => $shop->wallet_text ?? [],
                        'hint' => __('Vide = texte proposé. Variables :').' '.implode(', ', array_keys(\App\Services\Wallet\Wallet::NEAR_TOKENS)),
                        'options' => array_map(fn ($c) => ['value' => $c, 'label' => config("fidelite.locales.$c")], $shop->activeLocales())],
                ],
            ];
        }

        return $sections;
    }

    /** Enregistre une section de settingsSections ; renvoie le message à afficher. */
    public function saveSettings(User $user, string $section, array $values): string
    {
        $shop = $user->shop;
        abort_unless($shop, 404);
        $planLocales = $shop->planLocales();

        switch ($section) {
            case 'carte':
                $data = $this->check($user, $section, $values, [
                    'activity' => ['nullable', \Illuminate\Validation\Rule::in(array_keys(config('fidelite.activities')))],
                    'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
                    'locales' => ['required', 'array', 'min:1'],
                    'locales.*' => [\Illuminate\Validation\Rule::in($planLocales)],
                    'default_locale' => ['required', \Illuminate\Validation\Rule::in($planLocales)],
                ], ['locales.*.in' => __('Cette langue n\'est pas incluse dans votre formule.'), 'default_locale.in' => __('Cette langue n\'est pas incluse dans votre formule.')]);
                // la langue par défaut fait toujours partie des langues cochées
                $locales = array_values(array_intersect(array_keys(config('fidelite.locales')), $data['locales']));
                $shop->update([
                    'activity' => $data['activity'] ?? null,
                    'color' => strtolower($data['color']),
                    'locales' => $locales,
                    'default_locale' => in_array($data['default_locale'], $locales, true) ? $data['default_locale'] : $locales[0],
                ]);
                $missing = array_filter($locales, fn ($l) => blank($shop->reward[$l] ?? null));

                return $missing
                    ? __('Paramètres enregistrés. Pensez à écrire le cadeau en : :langs (Ma carte de fidélité).', ['langs' => implode(', ', array_map(fn ($l) => config("fidelite.locales.$l"), $missing))])
                    : __('Paramètres enregistrés.');

            case 'liens':
                abort_unless($shop->allows('links'), 403);
                $fields = ['google_review_url', 'instagram', 'facebook', 'tiktok', 'website'];
                $data = $this->check($user, $section, $values, array_fill_keys($fields, ['nullable', 'url', 'max:255']));
                $shop->update(collect($fields)->mapWithKeys(fn ($f) => [$f => $data[$f] ?? null])->all());

                return __('Paramètres enregistrés.');

            case 'wallet':
                abort_unless(\App\Services\Wallet\Wallet::active() && $shop->allows('wallet'), 403);
                $data = $this->check($user, $section, $values, [
                    'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
                    'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
                    'wallet_text' => ['nullable', 'array'],
                    'wallet_text.*' => ['nullable', 'string', 'max:120'],
                ]);
                $shop->update([
                    'latitude' => isset($data['latitude']) ? round((float) $data['latitude'], 7) : null,
                    'longitude' => isset($data['longitude']) ? round((float) $data['longitude'], 7) : null,
                    'wallet_text' => collect($data['wallet_text'] ?? [])->only($shop->activeLocales())->map(fn ($t) => trim((string) $t))->filter()->all() ?: null,
                ]);

                return __('Paramètres enregistrés.');
        }

        abort(404);
    }

    /** Valide une section avec les libellés affichés comme noms de champs (« durée moyenne… » plutôt que « avg minutes »). */
    private function check(User $user, string $section, array $values, array $rules, array $messages = []): array
    {
        $fields = collect($this->settingsSections($user))->firstWhere('id', $section)['fields'] ?? [];
        $names = collect($fields)->filter(fn ($f) => filled($f['label']))->mapWithKeys(fn ($f) => [$f['name'] => mb_strtolower($f['label'])])
            ->put('latitude', mb_strtolower(__('Latitude')))->put('longitude', mb_strtolower(__('Longitude')))->all();

        return \Illuminate\Support\Facades\Validator::make($values, $rules, $messages, $names)->validate();
    }

    /** Formule et échéance, pour le bloc « Mes abonnements ». */
    public function planSummary(User $user): ?array
    {
        $shop = $user->shop;

        return $shop ? [
            'name' => $shop->planName(),
            'until' => $shop->expires_at?->format('d/m/Y'),
            'expired' => $shop->isExpired(),
            'days_left' => $shop->daysLeft(),
        ] : null;
    }
}
