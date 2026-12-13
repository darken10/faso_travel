<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Models\Voyage\VoyageInstance;
use App\Services\Meteo\MeteoService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;

class MeteoController extends Controller
{
    use ApiResponse;

    /** Météo au départ et à destination, le jour du voyage. */
    public function show(string $id, MeteoService $meteo): JsonResponse
    {
        $instance = VoyageInstance::with([
            'voyage.trajet.depart',
            'voyage.trajet.arriver',
            'voyage.gareDepart',
            'voyage.gareArriver',
        ])->find($id);

        if (! $instance) {
            return $this->notFoundResponse('Voyage introuvable');
        }

        return $this->successResponse($meteo->pourVoyage($instance));
    }
}
