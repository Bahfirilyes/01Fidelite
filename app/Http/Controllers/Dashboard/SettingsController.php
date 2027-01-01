<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\ImageService;
use App\Support\WhatsApp;
use Illuminate\Http\Request;

/** Page « Paramètres » unique : le commerce (partie commune) ; les réglages de chaque appli passent par App\Apps\Settings. */
class SettingsController extends Controller
{
    public function edit(Request $request)
    {
        $placeholder = \App\Services\WhatsApp\Onboarding::hasPlaceholderEmail($request->user());

        return view('dashboard.settings', [
            'placeholder' => $placeholder,
            'needsEmail' => $placeholder && ! $request->user()->shop?->whatsapp,
            // cette appli et les applis reliées, chacune avec ses réglages propres
            'apps' => app(\App\Apps\Settings::class)->all($request->user()),
        ]);
    }

    /** Partie commune : le commerce (appliqué aux autres applis reliées par App\Apps\Sync). */
    public function update(Request $request, ImageService $images)
    {
        $shop = $request->attributes->get('shop');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'whatsapp' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:190'],
            'wilaya' => ['nullable', 'string', 'max:60'],
            'logo' => ['nullable', 'image', 'max:4096'],
            'remove_logo' => ['boolean'],
        ], [], ['name' => 'nom']);

        $values = [
            'name' => $data['name'],
            'phone' => $data['phone'] ?? null,
            'whatsapp' => WhatsApp::normalize($data['whatsapp'] ?? null),
            'address' => $data['address'] ?? null,
            'wilaya' => $data['wilaya'] ?? null,
        ];
        if ($request->hasFile('logo')) {
            $values['logo_path'] = $images->storeLogo($request->file('logo'), "shops/{$shop->id}", $shop->logo_path);
        } elseif ($request->boolean('remove_logo') && $shop->logo_path) {
            $images->delete($shop->logo_path);
            $values['logo_path'] = null;
        }
        $shop->update($values);

        return redirect(route('settings.edit').'#commerce')->with('status', __('Paramètres enregistrés.'));
    }
}
