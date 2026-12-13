<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Remplace l'alias `verified` de Laravel, qui ne connaît que l'email : un compte confirmé
 * par SMS restait bloqué sur la page de vérification d'email.
 */
class ExigerCompteVerifie
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->isVerified()) {
            return $next($request);
        }

        abort_if($request->expectsJson(), 403, 'Ce compte n\'est pas encore vérifié.');

        return redirect()->guest(route('verification.notice'));
    }
}
