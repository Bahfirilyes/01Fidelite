<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Langue de l'espace commerçant et des pages de connexion : arabe par défaut, français au choix
 * (enregistré sur le compte, ou en session avant la connexion). La carte client choisit sa propre langue.
 */
class PanelLocale
{
    public const LOCALES = ['ar' => 'العربية', 'fr' => 'Français'];

    public function handle(Request $request, Closure $next)
    {
        $locale = $request->user()?->locale ?? ($request->hasSession() ? $request->session()->get('panel_locale') : null);
        app()->setLocale(isset(self::LOCALES[$locale]) ? $locale : 'ar');

        return $next($request);
    }
}
