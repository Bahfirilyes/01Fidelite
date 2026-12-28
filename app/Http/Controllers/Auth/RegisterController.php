<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\ShopFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class RegisterController extends Controller
{
    public function __construct()
    {
        abort_unless(config('fidelite.registration'), 404);
    }

    /** La démo du site vitrine envoie ici la carte dessinée (?shop=&activity=&color=&stamps=&reward=&lang=). */
    public function show(Request $request)
    {
        $draft = validator($request->only(self::DRAFT), $this->draftRules())->valid();

        return view('auth.register', ['draft' => $draft]);
    }

    private const DRAFT = ['shop', 'activity', 'color', 'stamps', 'reward', 'lang'];

    private function draftRules(): array
    {
        return [
            'shop' => ['string', 'max:120'],
            'activity' => [Rule::in(array_keys(config('fidelite.activities')))],
            'color' => ['regex:/^#[0-9a-fA-F]{6}$/'],
            'stamps' => ['integer', 'min:3', 'max:20'],
            'reward' => ['string', 'max:80'],
            'lang' => [Rule::in(['fr', 'ar', 'en'])],
        ];
    }

    public function store(Request $request, ShopFactory $factory)
    {
        $data = $request->validate([
            'shop' => ['required', 'string', 'max:120'],
            'activity' => ['nullable', Rule::in(array_keys(config('fidelite.activities')))],
            'name' => ['required', 'string', 'max:120'],
            'whatsapp' => ['required', 'string', 'max:20'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'stamps' => ['nullable', 'integer', 'min:3', 'max:20'],
            'reward' => ['nullable', 'string', 'max:80'],
            'lang' => ['nullable', Rule::in(['fr', 'ar', 'en'])],
        ], [], ['shop' => __('nom du commerce'), 'activity' => __('activité'), 'name' => __('votre nom')]);

        $user = $factory->create([
            'shop' => $data['shop'],
            'activity' => $data['activity'] ?? null,
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'whatsapp' => $data['whatsapp'],
            'color' => $data['color'] ?? null,
            'stamps_required' => $data['stamps'] ?? null,
            'reward_text' => $data['reward'] ?? null,
            'reward_locale' => $data['lang'] ?? 'fr',
        ])->owner;

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('card.edit')->with('status', __('Bienvenue ! Choisissez votre cadeau et le nombre de tampons, puis imprimez votre affiche QR.'));
    }
}
