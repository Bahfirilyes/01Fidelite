<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/** Réserve l'espace commerçant aux comptes qui possèdent un commerce. */
class EnsureShop
{
    public function handle(Request $request, Closure $next): Response
    {
        $shop = $request->user()?->shop;

        abort_unless($shop, 403, 'Aucun commerce associé à ce compte.');

        $request->attributes->set('shop', $shop);
        View::share('shop', $shop);

        return $next($request);
    }
}
