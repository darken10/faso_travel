<?php

namespace App\Http\Middleware;

use App\Support\Espaces;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureIsAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->user()) {
            return redirect(Espaces::url('app', '/login'));
        }

        if (! $request->user()->isPlatformUser()) {
            abort(403, 'Accès réservé aux administrateurs.');
        }

        return $next($request);
    }
}
