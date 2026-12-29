<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** API « Mes applications » : réservée aux autres applis 01Consulting (jeton partagé APPS_TOKEN). */
class AppsToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = (string) config('apps.token');
        abort_if($token === '' || ! hash_equals($token, (string) $request->bearerToken()), 401, 'Jeton invalide.');

        return $next($request);
    }
}
