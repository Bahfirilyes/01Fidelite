<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\WhatsApp\Onboarding;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** Mon accès : mot de passe et e-mail de connexion (e-mail facultatif pour les comptes créés sur WhatsApp). */
class AccessController extends Controller
{
    public function edit(Request $request)
    {
        return view('dashboard.access', ['placeholder' => Onboarding::hasPlaceholderEmail($request->user())]);
    }

    public function update(Request $request)
    {
        $user = $request->user();
        $placeholder = Onboarding::hasPlaceholderEmail($user);

        $data = $request->validate([
            'email' => [$placeholder ? 'nullable' : 'required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['required', 'confirmed', Password::min(8)],
        ], [], ['password' => 'mot de passe']);

        $user->update([
            'password' => $data['password'],
            'email' => filled($data['email'] ?? null) ? $data['email'] : $user->email,
        ]);

        return redirect()->route('card.edit')->with('status', 'Mot de passe enregistré. Choisissez maintenant votre cadeau, puis imprimez votre affiche QR.');
    }
}
