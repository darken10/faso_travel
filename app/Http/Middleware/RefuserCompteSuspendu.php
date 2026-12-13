<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Un compte bloqué en cours de session est déconnecté dès sa requête suivante. Les jetons d'application sont refusés dans AppServiceProvider. */
class RefuserCompteSuspendu
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->estSuspendu()) {
            return $next($request);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();

        return redirect()->to('/login?session=suspendue');
    }
}
