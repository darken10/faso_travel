<?php

namespace App\Http\Middleware;

use App\Support\Espaces;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureIsClient
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user) {
            return redirect(Espaces::url('app', '/login'));
        }

        // Les admins ne passent pas par l'espace client
        if ($user->isPlatformUser()) {
            return redirect(Espaces::url('admin'));
        }

        // Les utilisateurs de compagnie vont sur leur espace
        if ($user->compagnie_id) {
            return redirect(Espaces::url('compagnie'));
        }

        return $next($request);
    }
}
