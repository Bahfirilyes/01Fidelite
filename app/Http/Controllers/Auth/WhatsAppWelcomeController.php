<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\WhatsApp\Onboarding;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Lien envoyé sur WhatsApp par le robot : connecte le commerçant à sa carte (lien signé, 7 jours). */
class WhatsAppWelcomeController extends Controller
{
    public function __invoke(Request $request, User $user)
    {
        abort_unless(hash_equals(Onboarding::version($user), (string) $request->query('v')), 403, __('Ce lien n\'est plus valable : demandez-en un nouveau sur WhatsApp.'));

        Auth::login($user, true);
        $request->session()->regenerate();

        // pas encore de mot de passe choisi : on le lui demande d'abord
        return Onboarding::hasPlaceholderEmail($user)
            ? redirect()->route('access.edit')->with('status', __('Bienvenue ! Votre carte est prête. Choisissez un mot de passe pour revenir quand vous voulez.'))
            : redirect()->route('card.edit');
    }
}
