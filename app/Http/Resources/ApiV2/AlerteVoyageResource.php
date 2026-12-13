<?php

namespace App\Http\Resources\ApiV2;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Voyage\AlerteVoyage */
class AlerteVoyageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        // Renseigné dès la création pour une place, à l'envoi pour un trajet.
        $instance = $this->voyageInstance;

        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'status' => $this->notified_at ? 'available' : 'waiting',
            'trip_id' => $this->voyage_instance_id,
            'departure_city' => $instance ? $instance->villeDepart()?->name : $this->depart?->name,
            'arrival_city' => $instance ? $instance->villeArrive()?->name : $this->arriver?->name,
            'date' => ($instance?->date ?? $this->date)?->toDateString(),
            'time' => $instance?->getHeureDepart()->format('H:i'),
            'places' => $this->places,
        ];
    }
}
