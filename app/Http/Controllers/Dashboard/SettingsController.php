<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\ImageService;
use App\Support\WhatsApp;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Informations du commerce, apparence, langues et liens. */
class SettingsController extends Controller
{
    public function edit()
    {
        return view('dashboard.settings');
    }

    public function update(Request $request, ImageService $images)
    {
        $shop = $request->attributes->get('shop');
        $planLocales = $shop->planLocales();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'activity' => ['nullable', Rule::in(array_keys(config('fidelite.activities')))],
            'phone' => ['nullable', 'string', 'max:30'],
            'whatsapp' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:190'],
            'wilaya' => ['nullable', 'string', 'max:60'],
            'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'logo' => ['nullable', 'image', 'max:4096'],
            'remove_logo' => ['boolean'],
            'locales' => ['required', 'array', 'min:1'],
            'locales.*' => [Rule::in($planLocales)],
            'default_locale' => ['required', Rule::in($planLocales)],
            'google_review_url' => ['nullable', 'url', 'max:255'],
            'instagram' => ['nullable', 'url', 'max:255'],
            'facebook' => ['nullable', 'url', 'max:255'],
            'tiktok' => ['nullable', 'url', 'max:255'],
            'website' => ['nullable', 'url', 'max:255'],
        ], [
            'locales.*.in' => 'Cette langue n\'est pas incluse dans votre formule.',
            'default_locale.in' => 'Cette langue n\'est pas incluse dans votre formule.',
        ], ['name' => 'nom', 'color' => 'couleur']);

        // langues cochées (ordre fr, ar, en) ; la langue par défaut en fait toujours partie :
        // si elle a été décochée, c'est la première langue cochée qui la remplace
        $locales = array_values(array_intersect(array_keys(config('fidelite.locales')), $data['locales']));
        $data['default_locale'] = in_array($data['default_locale'], $locales, true) ? $data['default_locale'] : $locales[0];
        $values = [
            'name' => $data['name'],
            'activity' => $data['activity'] ?? null,
            'phone' => $data['phone'] ?? null,
            'whatsapp' => WhatsApp::normalize($data['whatsapp'] ?? null),
            'address' => $data['address'] ?? null,
            'wilaya' => $data['wilaya'] ?? null,
            'color' => strtolower($data['color']),
            'locales' => $locales,
            'default_locale' => $data['default_locale'],
        ];
        // liens : enregistrés seulement si la formule les inclut
        if ($shop->allows('links')) {
            foreach (['google_review_url', 'instagram', 'facebook', 'tiktok', 'website'] as $k) {
                $values[$k] = $data[$k] ?? null;
            }
        }

        if ($request->hasFile('logo')) {
            $values['logo_path'] = $images->storeLogo($request->file('logo'), "shops/{$shop->id}", $shop->logo_path);
        } elseif ($request->boolean('remove_logo') && $shop->logo_path) {
            $images->delete($shop->logo_path);
            $values['logo_path'] = null;
        }

        $shop->update($values);

        // textes de la carte manquants dans une langue activée
        $missing = array_filter($locales, fn ($l) => blank($shop->reward[$l] ?? null));
        if ($missing) {
            $names = implode(', ', array_map(fn ($l) => config("fidelite.locales.$l"), $missing));

            return back()->with('status', "Paramètres enregistrés. Pensez à écrire le cadeau en : {$names} (Ma carte de fidélité).");
        }

        return back()->with('status', 'Paramètres enregistrés.');
    }
}
