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

    public function show()
    {
        return view('auth.register');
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
        ], [], ['shop' => 'nom du commerce', 'activity' => 'activité', 'name' => 'votre nom']);

        $user = $factory->create([
            'shop' => $data['shop'],
            'activity' => $data['activity'] ?? null,
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'whatsapp' => $data['whatsapp'],
        ])->owner;

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('card.edit')->with('status', 'Bienvenue ! Choisissez votre cadeau et le nombre de tampons, puis imprimez votre affiche QR.');
    }
}
