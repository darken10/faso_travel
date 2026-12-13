<?php

namespace App\Http\Resources\ApiV2;

use App\Helper\Telephone;
use App\Models\Colis\ColisEvenement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Suivi côté voyageur. Qui n'est ni l'expéditeur ni le destinataire ne voit que le trajet
 * et l'étape : le code imprimé sur l'étiquette est lisible par tous ceux qui la croisent.
 *
 * @mixin \App\Models\Colis\Colis
 */
class ColisResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $role = $this->roleDe($request->user());

        return [
            'code' => $this->code,
            'qr' => $this->contenuQr(),
            'status' => $this->statut->value,
            'status_label' => $this->statut->label(),
            'company' => $this->compagnie?->name,
            'departure_city' => $this->gareDepart?->ville?->name,
            'arrival_city' => $this->gareArrivee?->ville?->name,
            'arrival_station' => $this->gareArrivee?->name,
            'departs_at' => $this->voyageInstance?->getHeureDepart()->toIso8601String(),
            'created_at' => $this->created_at->toIso8601String(),
            'events' => $this->evenements->map(fn (ColisEvenement $e): array => [
                'status' => $e->statut->value,
                'label' => $e->statut->label(),
                'at' => $e->created_at->toIso8601String(),
            ])->values(),
            'role' => $role,
            'details' => $role === null ? null : [
                'description' => $this->description,
                'sender_name' => $this->expediteur_nom,
                'sender_phone' => Telephone::afficher($this->expediteur_telephone),
                'recipient_name' => $this->destinataire_nom,
                'recipient_phone' => Telephone::afficher($this->destinataire_telephone),
                'price' => $role === 'sender' ? $this->montant : null,
                'pickup_code' => $this->code_retrait,
                'picked_up_by' => $this->retire_par,
            ],
        ];
    }
}
