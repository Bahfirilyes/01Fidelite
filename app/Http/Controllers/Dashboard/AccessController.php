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
        $placeholder = Onboarding::hasPlaceholderEmail($request->user());

        return view('dashboard.access', ['placeholder' => $placeholder, 'needsEmail' => $placeholder && ! $request->user()->shop?->whatsapp]);
    }

    public function update(Request $request)
    {
        $user = $request->user();
        $placeholder = Onboarding::hasPlaceholderEmail($user);
        // client WhatsApp sans numéro connu (nom d'utilisateur) : l'e-mail est son seul identifiant de connexion
        $needsEmail = $placeholder && ! $user->shop?->whatsapp;

        // compte créé sur WhatsApp : premier mot de passe, sans ancien mot de passe connu ;
        // sinon le mot de passe actuel est demandé (un téléphone resté connecté ne suffit pas à changer l'accès)
        $data = $request->validate([
            'current_password' => $placeholder ? ['nullable'] : ['required', 'current_password'],
            'email' => [$placeholder && ! $needsEmail ? 'nullable' : 'required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['required', 'confirmed', Password::min(8)],
        ], ['current_password.current_password' => __('Le mot de passe actuel est incorrect.')], ['password' => __('nouveau mot de passe'), 'current_password' => __('mot de passe actuel')]);

        $user->update([
            'password' => $data['password'],
            'email' => filled($data['email'] ?? null) ? $data['email'] : $user->email,
        ]);

        if ($placeholder) {
            return redirect()->route('card.edit')->with('status', __('Mot de passe enregistré. Choisissez maintenant votre cadeau, puis imprimez votre affiche QR.'));
        }
        return back()->with('status', __('Mot de passe modifié. Utilisez-le à votre prochaine connexion.'));
    }
}
