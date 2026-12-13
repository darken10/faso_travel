<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\StatutColis;
use App\Exceptions\BagageException;
use App\Exceptions\ColisException;
use App\Http\Controllers\Controller;
use App\Models\Colis\Colis;
use App\Models\ScanHorsLigne;
use App\Models\User;
use App\Services\Bagage\BagageService;
use App\Services\Colis\ColisEnvoiService;
use App\Traits\ApiResponse;
use App\Traits\TravailleAuQuai;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Scans de l'application agent, envoyés un par un ou par lot quand le réseau revient.
 *
 * Chaque scan porte un identifiant tiré par le téléphone. Renvoyé, il reçoit sa première réponse :
 * un colis ne se charge pas deux fois parce que le réseau a coupé au mauvais moment.
 */
class ScanQuaiController extends Controller
{
    use ApiResponse;
    use TravailleAuQuai;

    private const MAX = 100;

    public function __construct(private readonly ColisEnvoiService $envois, private readonly BagageService $bagages) {}

    public function store(Request $request): JsonResponse
    {
        $scans = $request->validate([
            'scans' => 'required|array|min:1|max:'.self::MAX,
            'scans.*.id' => 'required|uuid|distinct',
            'scans.*.type' => 'required|in:load,unload,receive,bag_load,bag_unload,bag_return',
            'scans.*.code' => 'required|string|max:60',
            'scans.*.shipment_id' => 'required_if:scans.*.type,load,unload|nullable|integer',
            'scans.*.station_id' => 'required_if:scans.*.type,receive|nullable|integer',
            'scans.*.trip_id' => 'required_if:scans.*.type,bag_load|nullable|string|max:64',
            'scans.*.connection' => 'nullable|boolean',
            'scans.*.force' => 'nullable|boolean',
        ])['scans'];
        $agent = $this->agent($request);
        $resultats = [];

        // Dans l'ordre des gestes : on charge un colis avant de le retirer.
        foreach ($scans as $scan) {
            $resultats[] = ['id' => $scan['id']] + $this->traiter($agent, $scan);
        }

        return $this->successResponse($resultats);
    }

    /**
     * `status` : ok, refused (définitif, l'agent doit le savoir) ou retry (panne : à renvoyer).
     *
     * @param  array<string, mixed>  $scan
     * @return array<string, mixed>
     */
    private function traiter(User $agent, array $scan): array
    {
        try {
            return DB::transaction(function () use ($agent, $scan): array {
                // La clé primaire fait attendre un envoi simultané du même scan.
                DB::table('scans_hors_ligne')->insertOrIgnore(['id' => $scan['id'], 'user_id' => $agent->id, 'reponse' => 'null', 'created_at' => now()]);
                $trace = ScanHorsLigne::whereKey($scan['id'])->lockForUpdate()->firstOrFail();
                if ((int) $trace->user_id !== (int) $agent->id) {
                    return ['status' => 'refused', 'message' => 'Ce scan appartient à un autre compte.', 'reason' => null];
                }
                if ($trace->reponse !== null) {
                    return $trace->reponse;
                }

                try {
                    $reponse = ['status' => 'ok'] + DB::transaction(fn (): array => $this->executer($agent, $scan));
                } catch (ColisException|BagageException $e) {
                    $reponse = ['status' => 'refused', 'message' => $e->getMessage(), 'reason' => $e->raison];
                } catch (ModelNotFoundException) {
                    $reponse = ['status' => 'refused', 'message' => 'Cette sortie est introuvable.', 'reason' => null];
                } catch (HttpExceptionInterface $e) {
                    $reponse = ['status' => 'refused', 'message' => $e->getMessage(), 'reason' => null];
                }
                $trace->update(['reponse' => $reponse]);

                return $reponse;
            });
        } catch (Throwable $e) {
            report($e);

            return ['status' => 'retry', 'message' => 'Le serveur n\'a pas pu traiter ce scan. Il sera renvoyé.', 'reason' => null];
        }
    }

    /**
     * @param  array<string, mixed>  $scan
     * @return array<string, mixed>
     */
    private function executer(User $agent, array $scan): array
    {
        if (str_starts_with($scan['type'], 'bag_')) {
            $this->exiger($agent, 'embarquement.bagage.load');
            $piece = match ($scan['type']) {
                'bag_load' => $this->bagages->charger($agent, $scan['code'], (string) $scan['trip_id']),
                'bag_unload' => $this->bagages->decharger($agent, $scan['code']),
                'bag_return' => $this->bagages->rendre($agent, $scan['code'], (bool) ($scan['force'] ?? false)),
            };

            return ['result' => ['bag_load' => 'loaded', 'bag_unload' => 'removed', 'bag_return' => 'returned'][$scan['type']], 'bag' => BagageController::presenterPiece($piece)];
        }

        $this->exiger($agent, 'colis.envoi.load');
        $colis = $this->trouver($agent, $scan['code']);
        $colis = match ($scan['type']) {
            'load' => $this->envois->charger($this->trouverEnvoi($agent, (int) $scan['shipment_id']), $colis, $agent, (bool) ($scan['connection'] ?? false)),
            'unload' => $this->envois->retirer($this->trouverEnvoi($agent, (int) $scan['shipment_id']), $colis, $agent),
            'receive' => $this->envois->recevoir($colis, (int) $scan['station_id'], $agent),
        };

        return [
            'result' => ['load' => 'loaded', 'unload' => 'removed'][$scan['type']] ?? ($colis->statut === StatutColis::Arrive ? 'arrived' : 'wrong_station'),
            'parcel' => $this->presenter(Colis::with($this->relationsColis)->findOrFail($colis->id)),
        ];
    }
}
