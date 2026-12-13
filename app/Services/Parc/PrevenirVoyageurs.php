<?php

namespace App\Services\Parc;

use App\Models\Parc\IncidentVoyage;
use Illuminate\Foundation\Bus\Dispatchable;

class PrevenirVoyageurs
{
    use Dispatchable;

    public function __construct(private readonly int $incidentId, private readonly string $message) {}

    public function handle(IncidentService $incidents): void
    {
        if ($incident = IncidentVoyage::find($this->incidentId)) {
            $incidents->envoyerAuxVoyageurs($incident, $this->message);
        }
    }
}
