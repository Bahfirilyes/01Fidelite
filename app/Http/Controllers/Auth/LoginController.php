<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Shop;
use App\Services\WhatsApp\Onboarding;
use App\Support\WhatsApp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    public function show()
    {
        return view('auth.login');
    }

    public function store(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'max:190'],
            'password' => ['required', 'string'],
        ]);
        if (! $this->attempt($credentials['email'], $credentials['password'], $request->boolean('remember'))) {
            throw ValidationException::withMessages(['email' => __('Identifiant ou mot de passe incorrect.')]);
        }

        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    /**
     * Connexion par e-mail, ou par numéro de téléphone / WhatsApp (« 0555 12 34 56 », « +213… ») :
     * compte créé par le robot WhatsApp, ou commerce dont le numéro WhatsApp ou le téléphone correspond.
     */
    private function attempt(string $login, string $password, bool $remember): bool
    {
        if (str_contains($login, '@')) {
            return Auth::attempt(['email' => $login, 'password' => $password], $remember);
        }
        $number = WhatsApp::normalize($login);
        if (! $number || strlen($number) < 9) {
            return false;
        }

        $emails = collect([Onboarding::emailFor($number)]);
        $last9 = substr($number, -9);
        Shop::with('owner:id,email')
            ->where(fn ($q) => $q->where('whatsapp', $number)->orWhere('whatsapp', 'like', "%$last9")->orWhereRaw("REPLACE(REPLACE(REPLACE(phone, ' ', ''), '.', ''), '-', '') LIKE ?", ["%$last9"]))
            ->get(['id', 'user_id', 'whatsapp', 'phone'])
            ->filter(fn (Shop $s) => WhatsApp::normalize($s->whatsapp) === $number || WhatsApp::normalize($s->phone) === $number)
            ->each(fn (Shop $s) => $s->owner && $emails->push($s->owner->email));

        // plusieurs comptes avec le même numéro : celui dont le mot de passe correspond
        foreach ($emails->unique() as $email) {
            if (Auth::attempt(['email' => $email, 'password' => $password], $remember)) {
                return true;
            }
        }

        return false;
    }

    public function destroy(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
