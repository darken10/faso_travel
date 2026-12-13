<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\StatutColis;
use App\Exceptions\ColisException;
use App\Helper\Telephone;
use App\Http\Controllers\Controller;
use App\Models\Colis\Colis;
use App\Models\User;
use App\Models\Voyage\VoyageInstance;
use App\Services\Colis\ColisService;
use App\Traits\ApiResponse;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Colis vus du quai : scanner, charger, réceptionner, remettre.
 *
 * Les droits sont exigés même en mode observation (`rbac.enforce` à faux). Ce mode protège
 * les usages d'avant les rôles ; les colis n'en ont aucun.
 */
class ColisController extends Controller
{
    use ApiResponse;

    private const RELATIONS = ['gareDepart.ville', 'gareArrivee.ville', 'voyageInstance'];

    public function __construct(private readonly ColisService $service) {}

    /** Droits du compte sur les colis, et travail qui l'attend. Décide de l'affichage du menu. */
    public function summary(Request $request): JsonResponse
    {
        $agent = $this->agent($request);
        $acces = $agent->hasPermission('colis.envoi.view');

        return $this->successResponse([
            'can_view' => $acces,
            'can_load' => $agent->hasPermission('colis.envoi.load'),
            'can_deliver' => $agent->hasPermission('colis.envoi.deliver'),
            'to_load' => $acces ? $this->deLaGare($agent, StatutColis::Enregistre)->count() : 0,
            'in_transit' => $acces ? $this->deLaGare($agent, StatutColis::Embarque)->count() : 0,
            'to_deliver' => $acces ? $this->deLaGare($agent, StatutColis::Arrive)->count() : 0,
        ]);
    }

    /** Colis de la gare à une étape donnée : à charger, attendus, ou à remettre. */
    public function index(Request $request): JsonResponse
    {
        $donnees = $request->validate(['status' => 'required|in:enregistre,embarque,arrive']);
        $agent = $this->agent($request);
        $this->exiger($agent, 'colis.envoi.view');
        $statut = StatutColis::from($donnees['status']);

        $colis = $this->deLaGare($agent, $statut)->with(self::RELATIONS)->orderBy('id')->limit(200)->get()
            ->filter(fn (Colis $c): bool => $agent->hasPermission('colis.envoi.view', $c))
            ->map(fn (Colis $c): array => $this->presenter($c, $agent))->values();

        return $this->successResponse($colis);
    }

    /** À l'étape « enregistré » le colis concerne la gare de départ, ensuite celle d'arrivée. */
    private function deLaGare(User $agent, StatutColis $statut): Builder
    {
        $gares = $agent->gareIds();

        return Colis::ofCompagnie((int) $agent->compagnie_id)
            ->where('statut', $statut)
            ->when($gares !== [], fn (Builder $q) => $q->whereIn($statut === StatutColis::Enregistre ? 'gare_depart_id' : 'gare_arrivee_id', $gares));
    }

    public function show(Request $request, string $code): JsonResponse
    {
        $agent = $this->agent($request);

        try {
            return $this->successResponse($this->presenter($this->trouver($agent, $code, 'colis.envoi.view'), $agent));
        } catch (ColisException $e) {
            return $this->refus($e);
        }
    }

    public function load(Request $request, string $code): JsonResponse
    {
        $donnees = $request->validate(['voyage_instance_id' => 'required|string']);

        return $this->agir($request, $code, 'colis.envoi.load', function (Colis $colis, User $agent) use ($donnees): Colis {
            $instance = VoyageInstance::ofCompagnie((int) $agent->compagnie_id)->find($donnees['voyage_instance_id']);

            return $instance
                ? $this->service->embarquer($colis, $instance, $agent)
                : throw new ColisException('Ce départ est introuvable.');
        }, 'Colis chargé dans le car.');
    }

    public function receive(Request $request, string $code): JsonResponse
    {
        return $this->agir($request, $code, 'colis.envoi.load',
            fn (Colis $colis, User $agent): Colis => $this->service->receptionner($colis, $agent), 'Colis reçu en gare.');
    }

    public function deliver(Request $request, string $code): JsonResponse
    {
        $donnees = $request->validate([
            'picked_up_by' => 'required|string|max:100',
            'pickup_code' => 'nullable|string|max:6',
            'identity_document' => 'nullable|string|max:100',
        ]);

        return $this->agir($request, $code, 'colis.envoi.deliver',
            fn (Colis $colis, User $agent): Colis => $this->service->remettre($colis, $agent, $donnees['picked_up_by'],
                $donnees['pickup_code'] ?? null, $donnees['identity_document'] ?? null), 'Colis remis.');
    }

    /** @param Closure(Colis, User): Colis $action */
    private function agir(Request $request, string $code, string $permission, Closure $action, string $message): JsonResponse
    {
        $agent = $this->agent($request);

        try {
            $colis = $action($this->trouver($agent, $code, $permission), $agent);
        } catch (ColisException $e) {
            return $this->refus($e);
        }

        return $this->successResponse($this->presenter($colis->load(self::RELATIONS), $agent), $message);
    }

    /** 409 : l'étape est refusée. 404 : le code n'existe pas. */
    private function refus(ColisException $e): JsonResponse
    {
        return $this->errorResponse($e->getMessage(), $e->getCode() ?: 409);
    }

    private function agent(Request $request): User
    {
        abort_if($request->user()->compagnie_id === null, 403, 'Compte non associé à une compagnie.');

        return $request->user();
    }

    private function trouver(User $agent, string $code, string $permission): Colis
    {
        $this->exiger($agent, $permission);
        $colis = Colis::ofCompagnie((int) $agent->compagnie_id)->where('code', Colis::lireCode($code))->with(self::RELATIONS)->first();
        if (! $colis) {
            throw new ColisException('Aucun colis de votre compagnie ne porte ce code.', 404);
        }
        abort_unless($agent->hasPermission($permission, $colis), 403,
            'Ce colis va de '.$colis->gareDepart?->name.' à '.$colis->gareArrivee?->name.' : il ne concerne pas votre gare.');

        return $colis;
    }

    private function exiger(User $agent, string $permission): void
    {
        abort_unless($agent->hasPermission($permission), 403, 'Votre rôle ne vous permet pas de gérer les colis.');
    }

    /** @return array<string, mixed> */
    private function presenter(Colis $colis, User $agent): array
    {
        $gares = $agent->gareIds();
        $surPlace = fn (int $gareId): bool => $gares === [] || in_array($gareId, $gares, true);
        $peut = fn (string $droit): bool => $agent->hasPermission('colis.envoi.'.$droit, $colis);

        return [
            'code' => $colis->code,
            'status' => $colis->statut->value,
            'status_label' => $colis->statut->label(),
            'departure_city' => $colis->gareDepart?->ville?->name,
            'departure_station' => $colis->gareDepart?->name,
            'arrival_city' => $colis->gareArrivee?->ville?->name,
            'arrival_station' => $colis->gareArrivee?->name,
            'description' => $colis->description,
            'weight' => $colis->poids,
            'sender_name' => $colis->expediteur_nom,
            'recipient_name' => $colis->destinataire_nom,
            'recipient_phone' => Telephone::afficher($colis->destinataire_telephone),
            'voyage_instance_id' => $colis->voyage_instance_id,
            'departs_at' => $colis->voyageInstance?->getHeureDepart()->toIso8601String(),
            // L'application n'affiche que ces gestes : la règle reste ici.
            'actions' => array_values(array_filter([
                $colis->statut === StatutColis::Enregistre && $surPlace($colis->gare_depart_id) && $peut('load') ? 'load' : null,
                $colis->statut === StatutColis::Embarque && $surPlace($colis->gare_arrivee_id) && $peut('load') ? 'receive' : null,
                $colis->statut === StatutColis::Arrive && $surPlace($colis->gare_arrivee_id) && $peut('deliver') ? 'deliver' : null,
            ])),
        ];
    }
}
