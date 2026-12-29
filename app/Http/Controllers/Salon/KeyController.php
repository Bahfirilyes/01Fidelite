<?php

namespace App\Http\Controllers\Salon;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Espace commerçant : clé de liaison à coller dans 01Salon (une nouvelle clé coupe l'ancienne liaison). */
class KeyController extends Controller
{
    public function store(Request $request)
    {
        $shop = $request->attributes->get('shop');
        \App\Apps\Apps::forget($request->user(), 'salon');
        $key = 'fid_'.Str::random(40);
        $shop->forceFill([
            'salon_key' => $key,
            'salon_key_hash' => hash('sha256', $key),
            'salon_url' => null, 'salon_name' => null, 'salon_queue' => false, 'salon_booking' => false, 'salon_linked_at' => null,
        ])->saveQuietly();

        return redirect(route('settings.edit').'#salon')->with('status', __('Clé de liaison créée : copiez-la dans 01Salon › Paramètres › Carte de fidélité.'));
    }

    public function destroy(Request $request)
    {
        \App\Apps\Apps::forget($request->user(), 'salon');
        $request->attributes->get('shop')->forceFill([
            'salon_key' => null, 'salon_key_hash' => null,
            'salon_url' => null, 'salon_name' => null, 'salon_queue' => false, 'salon_booking' => false, 'salon_linked_at' => null,
        ])->saveQuietly();

        return redirect(route('settings.edit').'#salon')->with('status', __('Liaison avec 01Salon supprimée.'));
    }
}
