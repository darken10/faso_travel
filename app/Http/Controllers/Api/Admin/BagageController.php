<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Bagage\BagagePiece;
use App\Models\User;
use App\Models\Voyage\VoyageInstance;
use App\Traits\ApiResponse;
use App\Traits\TravailleAuQuai;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Bagages des passagers vus du quai, car par car. Les scans passent par {@see ScanQuaiController} ;
 * la pesée et le supplément se font au guichet.
 */
class BagageController extends Controller
{
    use ApiResponse;
    use TravailleAuQuai;

    /** Cars de mes gares qui ont des bagages : ceux qui partent (`out`) ou ceux qui arrivent (`in`). */
    public function trips(Request $request): JsonResponse
    {
        $sens = $request->validate(['direction' => 'required|in:in,out'])['direction'];
        $agent = $this->agent($request);
        $this->exiger($agent, 'embarquement.bagage.load');

        $departs = VoyageInstance::ofCompagnie((int) $agent->compagnie_id)
            // Un car de nuit part la veille ; un bagage oublié en soute se rend encore deux jours après.
            ->whereDate('date', '>=', today()->subDays($sens === 'in' ? 2 : 1))->whereDate('date', '<=', today()->addDay())
            ->whereHas('voyage', fn (Builder $q) => $this->dansMesGares($q, $agent, $sens === 'in' ? 'arrive_id' : 'depart_id'))
            ->with(['voyage.trajet.depart', 'voyage.trajet.arriver', 'care'])->orderBy('date')->orderBy('heure')->get();
        $pieces = $this->pieces($agent, $departs->pluck('id'), $sens)->groupBy(fn (BagagePiece $p): string => $this->car($p, $sens));

        return $this->successResponse($departs->filter(fn (VoyageInstance $i): bool => $pieces->has((string) $i->id))
            ->map(fn (VoyageInstance $i): array => $this->presenterCar($i, $pieces[(string) $i->id], $sens))->values());
    }

    public function trip(Request $request, string $instance): JsonResponse
    {
        $sens = $request->validate(['direction' => 'required|in:in,out'])['direction'];
        $agent = $this->agent($request);
        $this->exiger($agent, 'embarquement.bagage.load');
        $depart = VoyageInstance::ofCompagnie((int) $agent->compagnie_id)
            ->whereHas('voyage', fn (Builder $q) => $this->dansMesGares($q, $agent, $sens === 'in' ? 'arrive_id' : 'depart_id'))
            ->with(['voyage.trajet.depart', 'voyage.trajet.arriver', 'care'])->findOrFail($instance);
        $pieces = $this->pieces($agent, collect([$depart->id]), $sens);

        return $this->successResponse($this->presenterCar($depart, $pieces, $sens) + [
            'bags' => $pieces->map(fn (BagagePiece $p): array => $this->presenterPiece($p))->values(),
        ]);
    }

    /** À l'arrivée, un bagage se cherche dans le car où il a voyagé ; au départ, dans celui de son billet. */
    private function car(BagagePiece $piece, string $sens): string
    {
        return (string) ($sens === 'in' && $piece->voyage_instance_id ? $piece->voyage_instance_id : $piece->bagage->ticket?->voyage_instance_id);
    }

    /**
     * @param  Collection<int, string>  $departs
     * @return Collection<int, BagagePiece>
     */
    private function pieces(User $agent, Collection $departs, string $sens): Collection
    {
        $parBillet = fn (Builder $q) => $q->whereHas('bagage.ticket', fn (Builder $q) => $q->whereIn('voyage_instance_id', $departs));

        return BagagePiece::whereHas('bagage', fn (Builder $q) => $q->ofCompagnie((int) $agent->compagnie_id)->enCours())
            ->where(fn (Builder $q) => $sens === 'in'
                ? $q->whereIn('voyage_instance_id', $departs)->orWhere(fn (Builder $q) => $parBillet($q->whereNull('voyage_instance_id')))
                : $parBillet($q))
            ->with(['bagage' => fn ($q) => $q->withCount('pieces'), 'bagage.ticket.user', 'bagage.ticket.autre_personne'])
            ->orderBy('bagage_id')->orderBy('rang')->get();
    }

    /**
     * @param  Collection<int, BagagePiece>  $pieces
     * @return array<string, mixed>
     */
    private function presenterCar(VoyageInstance $i, Collection $pieces, string $sens): array
    {
        return [
            'id' => (string) $i->id,
            'from' => $i->villeDepart()?->name,
            'to' => $i->villeArrive()?->name,
            'departs_at' => $i->getHeureDepart()->toIso8601String(),
            'plate' => $i->care?->immatrculation,
            'total' => $pieces->count(),
            'done' => $pieces->filter(fn (BagagePiece $p): bool => $sens === 'in' ? $p->remis_at !== null : $p->charge_at !== null)->count(),
        ];
    }

    /** @return array<string, mixed> */
    public static function presenterPiece(BagagePiece $p): array
    {
        $total = $p->bagage->pieces_count ?? $p->bagage->pieces()->count();

        return [
            'code' => $p->code,
            'step' => $p->etape(),
            'description' => $p->description,
            'position' => $total > 1 ? $p->rang.' sur '.$total : null,
            'passenger' => $p->bagage->passager(),
            'seat' => $p->bagage->ticket?->numero_chaise !== null ? (string) $p->bagage->ticket->numero_chaise : null,
            'ticket' => (string) $p->bagage->ticket?->numero_ticket,
        ];
    }
}
