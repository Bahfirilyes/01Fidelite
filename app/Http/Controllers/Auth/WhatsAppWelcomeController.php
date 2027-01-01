<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\WhatsApp\Onboarding;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Lien envoyé sur WhatsApp par le robot : connecte le commerçant à sa carte (lien signé, 7 jours),
 * tant qu'il n'a pas choisi son mot de passe. Ensuite, ou lien expiré : page de connexion, numéro déjà rempli.
 */
class WhatsAppWelcomeController extends Controller
{
    /** Robots qui ouvrent les liens pour en faire un aperçu (WhatsApp, Facebook, Telegram…) : jamais connectés. */
    public const PREVIEW_AGENTS = '~^WhatsApp/|facebookexternalhit|facebookcatalog|facebot|meta-externalagent|meta-externalfetcher|telegrambot|twitterbot|slackbot|discordbot|skypeuripreview|linkedinbot|googlebot|bingbot|applebot|embedly~i';

    public function __invoke(Request $request, User $user)
    {
        // « ouvrir » : clic d'un humain sur la page d'aperçu (au cas où son navigateur ressemblerait à un robot)
        if (! $request->boolean('ouvrir') && ($request->isMethod('HEAD') || preg_match(self::PREVIEW_AGENTS, (string) $request->userAgent()))) {
            return response()->view('auth.whatsapp-preview', ['open' => $request->fullUrlWithQuery(['ouvrir' => 1])])->header('X-Robots-Tag', 'noindex, nofollow');
        }

        $valid = $request->hasValidSignatureWhileIgnoring(['ouvrir']) && hash_equals(Onboarding::version($user), (string) $request->query('v'));
        if (! $valid || $user->hasChosenPassword()) {
            return redirect()->route('login')
                ->withInput(['email' => Onboarding::loginIdentifier($user)])
                ->with('status', $user->hasChosenPassword()
                    ? __('Vous avez déjà choisi votre mot de passe : connectez-vous avec votre numéro et ce mot de passe.')
                    : __('Ce lien a expiré : connectez-vous avec votre numéro et votre mot de passe, ou demandez un nouveau lien sur WhatsApp.'));
        }

        Auth::login($user, true);
        $request->session()->regenerate();

        // pas encore de mot de passe choisi : on le lui demande d'abord
        return redirect()->route('access.edit')->with('status', __('Bienvenue ! Votre carte est prête. Choisissez un mot de passe pour revenir quand vous voulez.'));
    }
}
