<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Http\Resources\ApiV2\ColisResource;
use App\Models\Colis\Colis;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ColisController extends Controller
{
    use ApiResponse;

    private const RELATIONS = ['compagnie', 'gareDepart.ville', 'gareArrivee.ville', 'voyageInstance', 'evenements'];

    public function index(Request $request): JsonResponse
    {
        $colis = Colis::pourVoyageur($request->user())->with(self::RELATIONS)->latest('id')->limit(50)->get();

        return $this->successResponse([
            // Explique une liste vide : sans numéro vérifié, aucun colis ne peut être rattaché.
            'phone_verified' => Colis::telephoneVerifie($request->user()) !== null,
            'parcels' => ColisResource::collection($colis),
        ]);
    }

    public function show(string $code): JsonResponse
    {
        $colis = Colis::where('code', Colis::lireCode($code))->with(self::RELATIONS)->first();

        return $colis
            ? $this->successResponse(new ColisResource($colis))
            : $this->notFoundResponse('Aucun colis ne porte ce code.');
    }
}
