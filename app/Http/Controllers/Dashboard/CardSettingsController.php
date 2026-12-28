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
            'program' => ['required', Rule::in(Shop::PROGRAMS)],
            'stamps_required' => ['required', 'integer', 'min:3', 'max:20'],
            'point_step' => ['required_if:program,points', 'nullable', 'integer', 'min:1', 'max:1000000'],
            'point_value' => ['required_if:program,points', 'nullable', 'integer', 'min:1', 'max:1000'],
            'points_required' => ['required_if:program,points', 'nullable', 'integer', 'min:1', 'max:1000000'],
            'bonus_points' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'reward' => ['required', 'array'],
            'reward.*' => ['nullable', 'string', 'max:80'],
            'reward.'.$shop->activeDefaultLocale() => ['required'],
            'stamp_method' => ['required', Rule::in(Shop::METHODS)],
            'cooldown_minutes' => ['required', 'integer', Rule::in([0, 30, 60, 180, 360, 720, 1440])],
            'welcome_stamp' => ['boolean'],
            'referral' => ['boolean'],
            'stamp_icon' => ['sometimes', Rule::in(array_keys(config('fidelite.stamp_icons')))],
            'theme' => ['sometimes', Rule::in(array_filter(array_keys(config('fidelite.themes')), fn ($t) => $shop->planAllowsTheme($t)))],
        ], ['reward.*.required' => __('Indiquez le cadeau.'), 'theme.in' => __('Ce thème n\'est pas inclus dans votre formule.')], ['stamps_required' => __('nombre de tampons'), 'reward' => __('cadeau'), 'point_step' => __('tranche en DA'), 'point_value' => __('points par tranche'), 'points_required' => __('points pour le cadeau'), 'bonus_points' => __('points offerts')]);

        $shop->update([
            'program' => $data['program'],
            'stamps_required' => $data['stamps_required'],
            'point_step' => $data['point_step'] ?? $shop->point_step,
            'point_value' => $data['point_value'] ?? $shop->point_value,
            'points_required' => $data['points_required'] ?? $shop->points_required,
            'bonus_points' => $data['bonus_points'] ?? $shop->bonus_points,
            'reward' => array_map(fn ($v) => trim((string) $v), $data['reward']),
            'stamp_method' => $data['stamp_method'],
            'cooldown_minutes' => $data['cooldown_minutes'],
            'welcome_stamp' => $request->boolean('welcome_stamp'),
            'referral' => $shop->allows('referral') ? $request->boolean('referral') : $shop->referral,
            'theme' => $data['theme'] ?? $shop->theme,
            'stamp_icon' => ($data['stamp_icon'] ?? null) === 'logo' && ! $shop->logo_path ? $shop->stamp_icon : ($data['stamp_icon'] ?? $shop->stamp_icon),
        ]);

        return back()->with('status', __('Carte de fidélité enregistrée.'));
    }

    public function regenerateCode(Request $request)
    {
        $shop = $request->attributes->get('shop');
        do {
            $code = Shop::newCode();
        } while ($code === $shop->stamp_code);
        $shop->update(['stamp_code' => $code]);

        return back()->with('status', __('Nouveau code commerçant : :code. L\'ancien code ne fonctionne plus.', ['code' => $code]));
    }
}
