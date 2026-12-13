<?php

namespace App\Http\Controllers\Api\V2;

use App\Enums\TypeAlerteVoyage;
use App\Exceptions\AlerteInutileException;
use App\Http\Controllers\Controller;
use App\Http\Resources\ApiV2\AlerteVoyageResource;
use App\Models\Ville\Ville;
use App\Models\Voyage\AlerteVoyage;
use App\Models\Voyage\VoyageInstance;
use App\Services\Voyage\AlerteVoyageService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AlerteVoyageController extends Controller
{
    use ApiResponse;

    private const RELATIONS = ['voyageInstance.voyage.trajet', 'depart', 'arriver'];

    public function index(Request $request): JsonResponse
    {
        $alertes = AlerteVoyage::visibles()
            ->where('user_id', $request->user()->id)
            ->with(self::RELATIONS)
            ->latest('id')
            ->get()
            // Le départ trouvé peut être parti depuis : l'annoncer tromperait.
            ->reject(fn (AlerteVoyage $alerte): bool => $alerte->notified_at && ! $alerte->voyageInstance?->getHeureDepart()->isFuture())
            ->values();

        return $this->successResponse(AlerteVoyageResource::collection($alertes));
    }

    public function store(Request $request, AlerteVoyageService $alertes): JsonResponse
    {
        $donnees = $request->validate([
            'type' => 'required|in:place,trajet',
            'trip_id' => 'required_if:type,place|nullable|string|exists:voyage_instances,id',
            'departure_city' => 'required_if:type,trajet|nullable|string|exists:villes,name',
            'arrival_city' => 'required_if:type,trajet|nullable|string|exists:villes,name|different:departure_city',
            'date' => 'nullable|date_format:Y-m-d|after_or_equal:today',
            'places' => 'nullable|integer|min:1|max:8',
        ], [
            'departure_city.exists' => 'Cette ville de départ est inconnue.',
            'arrival_city.exists' => "Cette ville d'arrivée est inconnue.",
        ]);
        $places = (int) ($donnees['places'] ?? 1);

        try {
            $alerte = TypeAlerteVoyage::from($donnees['type']) === TypeAlerteVoyage::Place
                ? $alertes->surveillerPlaces($request->user(), VoyageInstance::with('care')->findOrFail($donnees['trip_id']), $places)
                : $alertes->surveillerTrajet(
                    $request->user(),
                    Ville::where('name', $donnees['departure_city'])->value('id'),
                    Ville::where('name', $donnees['arrival_city'])->value('id'),
                    $donnees['date'] ?? null,
                    $places,
                );
        } catch (AlerteInutileException $e) {
            return $this->errorResponse($e->getMessage(), 409);
        }

        return $this->successResponse(new AlerteVoyageResource($alerte->load(self::RELATIONS)), 'Nous vous préviendrons.');
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        AlerteVoyage::where('user_id', $request->user()->id)->findOrFail($id)->delete();

        return $this->successResponse(null, 'Alerte supprimée.');
    }
}
