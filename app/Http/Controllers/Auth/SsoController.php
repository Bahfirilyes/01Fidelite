<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

/**
 * Connexion depuis l'admin central (« Ouvrir son espace ») ou depuis l'espace client 01Consulting (portal=1).
 * Le lien est signé, valable 2 minutes et utilisable une seule fois.
 */
class SsoController extends Controller
{
    public function login(Request $request, User $user)
    {
        abort_unless(Cache::add('sso:'.$request->query('n'), true, now()->addMinutes(5)), 403, 'Lien déjà utilisé.');

        Auth::login($user);
        $request->session()->regenerate();
        // depuis l'espace client 01Consulting : le client lui-même ; sinon l'admin central (mode administrateur)
        $request->session()->put($request->boolean('portal') ? 'portal' : 'impersonated', true);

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
