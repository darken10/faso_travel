<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Un agent colis ne touche pas aux billets, même en mode observation (`rbac.enforce` à faux) :
 * son rôle est né avec les colis, aucun usage ancien n'est à ménager.
 */
class BilletsInterditsAuxAgentsColis
{
    public static function concerne(User $user): bool
    {
        return $user->hasPermission('colis.envoi.load') && ! $user->hasPermission('embarquement.ticket.scan');
    }

    public function handle(Request $request, Closure $next): Response
    {
        abort_if($request->user() && self::concerne($request->user()), 403, 'Votre rôle vous permet de scanner les colis, pas les billets.');

        return $next($request);
    }
}
