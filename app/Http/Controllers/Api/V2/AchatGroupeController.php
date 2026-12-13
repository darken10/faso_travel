<?php

namespace App\Http\Controllers\Api\V2;

use App\Exceptions\AchatImpossibleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V2\AchatGroupeRequest;
use App\Models\Ticket\Ticket;
use App\Services\V2\AchatGroupeService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;

class AchatGroupeController extends Controller
{
    use ApiResponse;

    /** Un paiement Orange Money pour un ou plusieurs passagers d'un même voyage. */
    public function orangeMoney(AchatGroupeRequest $request, AchatGroupeService $achats): JsonResponse
    {
        try {
            $achat = $achats->acheterParOrangeMoney($request->user(), $request->validated());
        } catch (AchatImpossibleException $e) {
            return $this->errorResponse($e->getMessage(), $e->status);
        }

        return $this->successResponse([
            'ticket_ids' => $achat['tickets']->pluck('id')->values(),
            'tickets' => $achat['tickets']->map(fn (Ticket $ticket): array => [
                'id' => $ticket->id,
                'numero_chaise' => $ticket->numero_chaise,
                'passager' => $ticket->autre_personne?->name ?? $ticket->user?->name,
            ])->values(),
            'montant' => $achat['montant'],
            'transaction_id' => $achat['transaction_id'],
        ], $achat['tickets']->count() > 1 ? 'Paiement effectué, vos billets sont prêts.' : 'Paiement effectué, votre billet est prêt.');
    }
}
