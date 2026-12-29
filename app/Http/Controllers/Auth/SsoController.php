<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

/**
 * Connexion depuis l'admin central (« Ouvrir son espace », mode administrateur)
 * ou depuis une autre appli 01Consulting du commerçant (via=apps, « Mes applications »).
 * Le lien est signé, valable 2 minutes et utilisable une seule fois.
 */
class SsoController extends Controller
{
    public function login(Request $request, User $user)
    {
        abort_unless(Cache::add('sso:'.$request->query('n'), true, now()->addMinutes(5)), 403, 'Lien déjà utilisé.');

        Auth::login($user);
        $request->session()->regenerate();
        if ($request->query('via') !== 'apps') {
            $request->session()->put('impersonated', true);
        }

        return redirect()->route('dashboard');
    }

    /** Fin du mode administrateur : déconnexion et retour à l'admin central. */
    public function leave(Request $request)
    {
        abort_unless($request->session()->get('impersonated'), 403);
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->away(config('services.admin_api.admin_url'));
    }
}
