<?php

namespace App\Http\Controllers;

use App\Http\Middleware\PanelLocale;
use Illuminate\Http\Request;

/** Bouton « العربية / Français » de l'espace commerçant. */
class LocaleController extends Controller
{
    public function __invoke(Request $request, string $locale)
    {
        abort_unless(isset(PanelLocale::LOCALES[$locale]), 404);
        $request->session()->put('panel_locale', $locale);
        $request->user()?->forceFill(['locale' => $locale])->save();

        return back();
    }
}
