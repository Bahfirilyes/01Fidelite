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
}
