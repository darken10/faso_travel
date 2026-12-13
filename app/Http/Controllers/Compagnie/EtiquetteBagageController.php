<?php

namespace App\Http\Controllers\Compagnie;

use App\Http\Controllers\Controller;
use App\Models\Bagage\Bagage;
use App\Services\Audit\AuditLogger;
use App\Services\Bagage\BagagePdfService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Reçu du passager et étiquettes de ses bagages, pour imprimante thermique. */
class EtiquetteBagageController extends Controller
{
    public function __invoke(Request $request, int $bagage, BagagePdfService $pdf, AuditLogger $journal): Response
    {
        $bagage = Bagage::ofCompagnie((int) $request->user()->compagnie_id)->enCours()->findOrFail($bagage);
        abort_unless($request->user()->hasPermission('embarquement.bagage.register', $bagage), 403);
        $journal->log('bagage.etiquettes.print', $bagage, [], ['reference' => $bagage->numero()]);

        return $pdf->document($bagage)->stream('bagages-'.$bagage->numero().'.pdf');
    }
}
