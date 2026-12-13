<?php

namespace App\Http\Controllers\Compagnie;

use App\Http\Controllers\Controller;
use App\Models\Colis\Colis;
use App\Services\Audit\AuditLogger;
use App\Services\Colis\ColisPdfService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Ticket du client et étiquette du colis, pour imprimante thermique. */
class TicketColisController extends Controller
{
    public function __invoke(Request $request, int $colis, ColisPdfService $pdf, AuditLogger $journal): Response
    {
        $colis = Colis::ofCompagnie((int) $request->user()->compagnie_id)->findOrFail($colis);
        // Le ticket porte le code de retrait : exigé même en mode observation.
        abort_unless($request->user()->hasPermission('colis.envoi.register', $colis), 403);
        $journal->log('colis.ticket.print', $colis, [], ['reference' => $colis->codeLisible()]);

        return $pdf->document($colis)->stream('colis-'.$colis->code.'.pdf');
    }
}
