<?php

namespace App\Http\Controllers\Apps;

use App\Apps\Apps;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/** Page « Mes applications » de l'espace commerçant. */
class AppsController extends Controller
{
    public function index(Request $request, Apps $apps)
    {
        return view('apps.index', [
            'apps' => $apps->forUser($request->user()),
            'business' => app(\App\Apps\LocalAccount::class)->profile($request->user())['business'],
        ]);
    }

    public function activate(Request $request, Apps $apps, string $app)
    {
        return redirect()->away($apps->activate($request->user(), $app));
    }

    public function open(Request $request, Apps $apps, string $app)
    {
        return redirect()->away($apps->open($request->user(), $app));
    }

    /** Page « Paramètres » unique : enregistre une section (de cette appli ou d'une appli reliée). */
    public function saveSettings(Request $request, \App\Apps\Settings $settings, string $app, string $section)
    {
        abort_unless(config()->has("apps.catalog.$app") && preg_match('/^[a-z_]{2,40}$/', $section), 404);
        $back = strtok(url()->previous(), '#').'#'.$app.'-'.$section;
        try {
            $message = $settings->save($request->user(), $app, $section, $request->except(['_token', '_method', '_section']));
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e->redirectTo($back);
        }

        return redirect()->to($back)->with('status', $message);
    }
}
