<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\QrCode;
use Illuminate\Http\Request;

/** Affiche à poser sur le comptoir : le QR code ouvre la page d'inscription. */
class PosterController extends Controller
{
    public function index()
    {
        return redirect()->to(route('settings.edit').'#affiche'); // l'affiche est dans Paramètres
    }

    public function print(Request $request)
    {
        $format = in_array($request->query('format'), ['a4', 'a5', 'a6'], true) ? $request->query('format') : 'a5';

        return view('dashboard.poster-print', ['format' => $format]);
    }

    public function qr(Request $request)
    {
        $shop = $request->attributes->get('shop');

        return response(QrCode::svg($shop->publicUrl(), 800, 2), 200, [
            'Content-Type' => 'image/svg+xml',
            'Content-Disposition' => 'attachment; filename="qr-'.$shop->slug.'.svg"',
        ]);
    }
}
