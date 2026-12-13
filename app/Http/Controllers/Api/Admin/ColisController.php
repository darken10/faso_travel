<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\StatutColis;
use App\Exceptions\ColisException;
use App\Http\Controllers\Controller;
use App\Http\Middleware\BilletsInterditsAuxAgentsColis;
use App\Models\Colis\Colis;
use App\Models\Colis\ColisEnvoi;
use App\Models\Colis\ColisEnvoiLigne;
use App\Models\Compagnie\Gare;
use App\Models\User;
use App\Models\Voyage\VoyageInstance;
use App\Services\Colis\ColisEnvoiService;
use App\Traits\ApiResponse;
use App\Traits\TravailleAuQuai;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Colis vus du quai : l'application agent ne fait que scanner, au départ et à l'arrivée.
 * Le dépôt, la pièce d'identité et la remise se font au guichet, sur le panneau web.
 *
 * Les droits sont exigés même en mode observation (`rbac.enforce` à faux). Ce mode protège
 * les usages d'avant les rôles ; les colis n'en ont aucun.
 */
class ColisController extends Controller
{
    use ApiResponse;
    use TravailleAuQuai;

    private const RELATIONS_ENVOI = ['gareDepart.ville', 'gareArrivee.ville', 'voyageInstance.care'];

    public function __construct(private readonly ColisEnvoiService $envois) {}

    /** Droits du compte, ses gares et le travail qui l'attend. Décide de ce que l'application affiche. */
    public function summary(Request $request): JsonResponse
    {
        $agent = $this->agent($request);
        $acces = $agent->hasPermission('colis.envoi.view');
        $compter = fn (array $statuts, string $gare): int => $acces
            ? $this->dansMesGares(Colis::ofCompagnie((int) $agent->compagnie_id)->whereIn('statut', $statuts), $agent, $gare)->count() : 0;

        return $this->successResponse([
            'can_view' => $acces,
            'can_scan' => $agent->hasPermission('colis.envoi.load'),
            'can_scan_luggage' => $agent->hasPermission('embarquement.bagage.load'),
            'can_scan_tickets' => ! BilletsInterditsAuxAgentsColis::concerne($agent),
            'stations' => $acces || $agent->hasPermission('embarquement.bagage.load') ? $this->mesGares($agent)->map(fn (Gare $g): array => $this->gare($g))->values() : [],
            'to_load' => $compter(StatutColis::aExpedier(), 'gare_actuelle_id'),
            'in_transit' => $compter([StatutColis::Embarque], 'gare_arrivee_id'),
            'missing' => $compter([StatutColis::Manquant], 'gare_actuelle_id'),
        ]);
    }

    /** Gares où envoyer depuis une gare donnée, celles qui ont des colis en attente d'abord. */
    public function destinations(Request $request): JsonResponse
    {
        $agent = $this->agent($request);
        $this->exiger($agent, 'colis.envoi.load');
        $gareId = (int) $request->validate(['station_id' => 'required|integer'])['station_id'];
        $attente = Colis::ofCompagnie((int) $agent->compagnie_id)->whereIn('statut', StatutColis::aExpedier())
            ->where('gare_actuelle_id', $gareId)->toBase()->selectRaw('gare_arrivee_id, count(*) as total')
            ->groupBy('gare_arrivee_id')->pluck('total', 'gare_arrivee_id');

        return $this->successResponse($this->garesCompagnie($agent)->where('id', '!=', $gareId)
            ->map(fn (Gare $g): array => $this->gare($g) + ['waiting' => (int) ($attente[$g->id] ?? 0)])
            ->sortBy(fn (array $g): string => sprintf('%06d', 999999 - $g['waiting']).$g['city'].$g['name'])->values());
    }

    /** Cars qui font le trajet entre deux gares, pour choisir celui qu'on charge. */
    public function vehicles(Request $request): JsonResponse
    {
        $donnees = $request->validate(['station_id' => 'required|integer', 'destination_id' => 'required|integer']);
        $agent = $this->agent($request);
        $this->exiger($agent, 'colis.envoi.load');
        $gares = $this->garesCompagnie($agent)->keyBy('id');
        $depart = $gares->get((int) $donnees['station_id']);
        $arrivee = $gares->get((int) $donnees['destination_id']);
        abort_unless($depart && $arrivee, 404, 'Gare introuvable.');

        return $this->successResponse($this->envois->cars((int) $agent->compagnie_id, $depart, $arrivee)
            ->map(fn (VoyageInstance $i): array => [
                'id' => $i->id, 'departs_at' => $i->getHeureDepart()->toIso8601String(), 'plate' => $i->care?->immatrculation,
            ]));
    }

    /** Sorties en cours de mes gares (`out`), ou envois attendus dans mes gares (`in`). */
    public function shipments(Request $request): JsonResponse
    {
        $sens = $request->validate(['direction' => 'required|in:in,out'])['direction'];
        $agent = $this->agent($request);
        $this->exiger($agent, 'colis.envoi.load');

        $envois = $this->dansMesGares(ColisEnvoi::ofCompagnie((int) $agent->compagnie_id), $agent, $sens === 'in' ? 'gare_arrivee_id' : 'gare_depart_id')
            ->when($sens === 'in', fn (Builder $q) => $q->attendus(), fn (Builder $q) => $q->where('statut', 'ouvert'))
            ->avecCompteurs()->with(self::RELATIONS_ENVOI)->latest('id')->limit(50)->get();

        return $this->successResponse($envois->map(fn (ColisEnvoi $e): array => $this->presenterEnvoi($e))->values());
    }

    public function openShipment(Request $request): JsonResponse
    {
        $donnees = $request->validate([
            'station_id' => 'required|integer', 'destination_id' => 'required|integer|different:station_id',
            'voyage_instance_id' => 'nullable|string', 'vehicle' => 'nullable|string|max:60',
        ]);
        $agent = $this->agent($request);
        $this->exiger($agent, 'colis.envoi.load');

        return $this->repondre(function () use ($agent, $donnees): JsonResponse {
            $instance = null;
            if ($donnees['voyage_instance_id'] ?? null) {
                $instance = VoyageInstance::ofCompagnie((int) $agent->compagnie_id)->find($donnees['voyage_instance_id'])
                    ?? throw new ColisException('Ce départ est introuvable.', 404);
            }

            return $this->envoi($this->envois->ouvrir($agent, (int) $donnees['station_id'], (int) $donnees['destination_id'], $instance, $donnees['vehicle'] ?? null));
        });
    }

    public function showShipment(Request $request, int $envoi): JsonResponse
    {
        return $this->envoi($this->trouverEnvoi($this->agent($request), $envoi));
    }

    public function loadParcel(Request $request, int $envoi): JsonResponse
    {
        $donnees = $request->validate(['code' => 'required|string|max:60', 'connection' => 'boolean']);

        return $this->scanner($request, fn (User $agent): Colis => $this->envois->charger(
            $this->trouverEnvoi($agent, $envoi), $this->trouver($agent, $donnees['code']), $agent, (bool) ($donnees['connection'] ?? false)), 'loaded');
    }

    public function unloadParcel(Request $request, int $envoi): JsonResponse
    {
        $code = $request->validate(['code' => 'required|string|max:60'])['code'];

        return $this->scanner($request, fn (User $agent): Colis => $this->envois->retirer(
            $this->trouverEnvoi($agent, $envoi), $this->trouver($agent, $code), $agent), 'removed');
    }

    public function depart(Request $request, int $envoi): JsonResponse
    {
        $agent = $this->agent($request);

        return $this->repondre(fn (): JsonResponse => $this->envoi($this->envois->terminerSortie($this->trouverEnvoi($agent, $envoi), $agent)));
    }

    /** Scan au déchargement. Aucun envoi n'est demandé : un colis présent se pointe, annoncé ou non. */
    public function receive(Request $request): JsonResponse
    {
        $donnees = $request->validate(['code' => 'required|string|max:60', 'station_id' => 'required|integer']);

        return $this->scanner($request, fn (User $agent): Colis => $this->envois->recevoir(
            $this->trouver($agent, $donnees['code']), (int) $donnees['station_id'], $agent), null);
    }

    public function finish(Request $request, int $envoi): JsonResponse
    {
        $agent = $this->agent($request);

        return $this->repondre(function () use ($agent, $envoi): JsonResponse {
            $manquants = $this->envois->terminerArrivee($this->trouverEnvoi($agent, $envoi), $agent)->load($this->relationsColis);

            return $this->successResponse(['missing' => $manquants->map(fn (Colis $c): array => $this->presenter($c))->values()]);
        });
    }

    /** Colis d'une étape, pour consultation : à expédier ou manquants dans ma gare. */
    public function index(Request $request): JsonResponse
    {
        $statut = $request->validate(['status' => 'required|in:to_load,missing'])['status'];
        $agent = $this->agent($request);
        $this->exiger($agent, 'colis.envoi.view');

        $colis = $this->dansMesGares(Colis::ofCompagnie((int) $agent->compagnie_id)
            ->whereIn('statut', $statut === 'missing' ? [StatutColis::Manquant] : StatutColis::aExpedier()), $agent, 'gare_actuelle_id')
            ->with($this->relationsColis)->orderBy('id')->limit(200)->get();

        return $this->successResponse($colis->map(fn (Colis $c): array => $this->presenter($c))->values());
    }

    public function show(Request $request, string $code): JsonResponse
    {
        $agent = $this->agent($request);
        $this->exiger($agent, 'colis.envoi.view');

        return $this->repondre(fn (): JsonResponse => $this->successResponse($this->presenter($this->trouver($agent, $code))));
    }

    /** @param Closure(User): Colis $action */
    private function scanner(Request $request, Closure $action, ?string $resultat): JsonResponse
    {
        $agent = $this->agent($request);
        $this->exiger($agent, 'colis.envoi.load');

        return $this->repondre(function () use ($action, $agent, $resultat): JsonResponse {
            $colis = $action($agent)->load($this->relationsColis);

            return $this->successResponse([
                'result' => $resultat ?? ($colis->statut === StatutColis::Arrive ? 'arrived' : 'wrong_station'),
                'parcel' => $this->presenter($colis),
            ]);
        });
    }

    /**
     * 409 : geste refusé. 404 : code inconnu. `reason` laisse l'application proposer une suite.
     *
     * @param  Closure(): JsonResponse  $action
     */
    private function repondre(Closure $action): JsonResponse
    {
        try {
            return $action();
        } catch (ColisException $e) {
            return response()->json([
                'success' => false, 'message' => $e->getMessage(), 'reason' => $e->raison,
            ], $e->getCode() ?: 409);
        }
    }

    private function envoi(ColisEnvoi $envoi): JsonResponse
    {
        $envoi = ColisEnvoi::avecCompteurs()->with([...self::RELATIONS_ENVOI, 'lignes.colis.gareDepart.ville', 'lignes.colis.gareArrivee.ville', 'lignes.colis.gareActuelle.ville'])
            ->findOrFail($envoi->id);

        return $this->successResponse($this->presenterEnvoi($envoi) + [
            'parcels' => $envoi->lignes->map(fn (ColisEnvoiLigne $l): array => ['line_status' => $l->statut] + $this->presenter($l->colis))->values(),
        ]);
    }

    /** @return array<string, mixed> */
    private function presenterEnvoi(ColisEnvoi $envoi): array
    {
        return [
            'id' => $envoi->id,
            'number' => $envoi->numero(),
            'status' => $envoi->statut->value,
            'from' => $this->gare($envoi->gareDepart),
            'to' => $this->gare($envoi->gareArrivee),
            'transport' => $envoi->transport(),
            'departed_at' => $envoi->parti_at?->toIso8601String(),
            'total' => (int) $envoi->lignes_count,
            'received' => (int) $envoi->recus_count,
        ];
    }
}
