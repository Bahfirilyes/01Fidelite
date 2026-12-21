<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Shop;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Réglages de la carte : cadeau, nombre de tampons, méthode, thème, code commerçant. */
class CardSettingsController extends Controller
{
    public function edit(Request $request)
    {
        return view('dashboard.card');
    }

    public function update(Request $request)
    {
        $shop = $request->attributes->get('shop');
        $data = $request->validate([
            'stamps_required' => ['required', 'integer', 'min:3', 'max:20'],
            'reward' => ['required', 'array'],
            'reward.*' => ['nullable', 'string', 'max:80'],
            'reward.'.$shop->activeDefaultLocale() => ['required'],
            'stamp_method' => ['required', Rule::in(Shop::METHODS)],
            'cooldown_minutes' => ['required', 'integer', Rule::in([0, 30, 60, 180, 360, 720, 1440])],
            'welcome_stamp' => ['boolean'],
            'referral' => ['boolean'],
            'stamp_icon' => ['sometimes', Rule::in(array_keys(config('fidelite.stamp_icons')))],
            'theme' => ['sometimes', Rule::in(array_filter(array_keys(config('fidelite.themes')), fn ($t) => $shop->planAllowsTheme($t)))],
        ], ['reward.*.required' => 'Indiquez le cadeau.', 'theme.in' => 'Ce thème n\'est pas inclus dans votre formule.'], ['stamps_required' => 'nombre de tampons', 'reward' => 'cadeau']);

        $shop->update([
            'stamps_required' => $data['stamps_required'],
            'reward' => array_map(fn ($v) => trim((string) $v), $data['reward']),
            'stamp_method' => $data['stamp_method'],
            'cooldown_minutes' => $data['cooldown_minutes'],
            'welcome_stamp' => $request->boolean('welcome_stamp'),
            'referral' => $shop->allows('referral') ? $request->boolean('referral') : $shop->referral,
            'theme' => $data['theme'] ?? $shop->theme,
            'stamp_icon' => ($data['stamp_icon'] ?? null) === 'logo' && ! $shop->logo_path ? $shop->stamp_icon : ($data['stamp_icon'] ?? $shop->stamp_icon),
        ]);

        return back()->with('status', 'Carte de fidélité enregistrée.');
    }

    public function regenerateCode(Request $request)
    {
        $shop = $request->attributes->get('shop');
        do {
            $code = Shop::newCode();
        } while ($code === $shop->stamp_code);
        $shop->update(['stamp_code' => $code]);

        return back()->with('status', "Nouveau code commerçant : {$code}. L'ancien code ne fonctionne plus.");
    }
}
