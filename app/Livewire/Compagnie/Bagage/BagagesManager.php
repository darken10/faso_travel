<?php

namespace App\Livewire\Compagnie\Bagage;

use App\Exceptions\BagageException;
use App\Models\Bagage\Bagage;
use App\Models\Voyage\VoyageInstance;
use App\Services\Bagage\BagageService;
use App\Traits\AutoriseLesActions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Bagages enregistrés, départ par départ : ce qui est à quai, en soute, rendu. */
#[Layout('layouts.compagnie-panel')]
class BagagesManager extends Component
{
    use AutoriseLesActions;
    use WithPagination;

    public string $search = '';

    #[Url]
    public string $jour = '';

    #[Url]
    public string $car = '';

    public ?int $aAnnuler = null;

    public string $motif = '';

    public function mount(): void
    {
        $this->jour = $this->jour ?: today()->toDateString();
    }

    public function updated(string $champ): void
    {
        if (in_array($champ, ['search', 'jour'], true)) {
            $this->car = '';
            $this->resetPage();
        }
    }

    public function filtrerCar(string $id): void
    {
        $this->car = $this->car === $id ? '' : $id;
        $this->resetPage();
    }

    public function demanderAnnulation(?int $id = null): void
    {
        $this->aAnnuler = $id;
        $this->motif = '';
        $this->resetValidation();
    }

    public function annuler(BagageService $service): void
    {
        $this->validate(['motif' => 'required|string|min:5|max:255'], ['required' => 'Indiquez le motif.', 'min' => 'C\'est trop court.']);
        $bagage = Bagage::ofCompagnie((int) Auth::user()->compagnie_id)->findOrFail($this->aAnnuler);
        $this->autoriser('embarquement.bagage.cancel', $bagage);

        try {
            $service->annuler($bagage, Auth::user(), $this->motif);
        } catch (BagageException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());

            return;
        }

        $this->aAnnuler = null;
        $this->dispatch('toast', type: 'success', message: $bagage->montant ? 'Pesée annulée. Rendez '.number_format($bagage->montant, 0, ',', ' ').' F au passager.' : 'Pesée annulée.');
    }

    public function render()
    {
        $user = Auth::user();
        $compagnieId = (int) $user->compagnie_id;
        $gares = $user->porteePour('embarquement.bagage.view') === 'gare' ? ($user->gareIds() ?: [0]) : [];
        $recherche = trim($this->search);
        $jour = preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->jour) ? $this->jour : today()->toDateString();

        $dansMesGares = fn (Builder $q) => $q->where(fn (Builder $q) => $q->whereIn('depart_id', $gares)->orWhereIn('arrive_id', $gares));
        $departs = VoyageInstance::ofCompagnie($compagnieId)->whereDate('date', $jour)
            ->when($gares !== [], fn (Builder $q) => $q->whereHas('voyage', $dansMesGares))
            ->whereIn('id', Bagage::ofCompagnie($compagnieId)->enCours()->join('tickets', 'tickets.id', '=', 'bagages.ticket_id')->select('tickets.voyage_instance_id'))
            ->with(['voyage.trajet.depart', 'voyage.trajet.arriver', 'care'])->orderBy('heure')->get();
        $parDepart = Bagage::ofCompagnie($compagnieId)->enCours()->with(['pieces', 'ticket' => fn ($q) => $q->withOnly([])])
            ->whereHas('ticket', fn (Builder $q) => $q->whereIn('voyage_instance_id', $departs->pluck('id')))->get()
            ->groupBy(fn (Bagage $b): string => (string) $b->ticket->voyage_instance_id);

        // Une recherche porte sur tous les jours : le passager qui réclame ne sait pas toujours la date.
        $bagages = Bagage::ofCompagnie($compagnieId)
            ->whereHas('ticket', fn (Builder $q) => $q
                ->when($gares !== [], fn (Builder $q) => $q->whereHas('voyageInstance.voyage', $dansMesGares))
                ->when($this->car !== '', fn (Builder $q) => $q->where('voyage_instance_id', $this->car))
                ->when($recherche === '' && $this->car === '', fn (Builder $q) => $q->whereHas('voyageInstance', fn (Builder $q) => $q->whereDate('date', $jour))))
            ->when($recherche !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->whereHas('pieces', fn (Builder $q) => $q->where('code', 'like', '%'.\App\Models\Bagage\BagagePiece::lireCode($recherche).'%'))
                ->when(preg_match('/^BG-?0*(\d+)$/i', $recherche, $n), fn (Builder $q) => $q->orWhere('bagages.id', (int) $n[1]))
                ->orWhereHas('ticket', fn (Builder $q) => $q->where('numero_ticket', 'like', "%{$recherche}%")
                    ->orWhereHas('user', fn (Builder $q) => $q->where('name', 'like', "%{$recherche}%")->orWhere('numero', 'like', "%{$recherche}%"))
                    ->orWhereHas('autre_personne', fn (Builder $q) => $q->where('name', 'like', "%{$recherche}%")->orWhere('numero', 'like', "%{$recherche}%")))))
            ->with(['pieces', 'user', 'ticket.user', 'ticket.autre_personne', 'ticket.voyageInstance.voyage.trajet.depart', 'ticket.voyageInstance.voyage.trajet.arriver'])
            ->latest('id')->paginate(20);

        return view('livewire.compagnie.bagage.bagages-manager', [
            'departs' => $departs,
            'parDepart' => $parDepart,
            'bagages' => $bagages,
            'peutEnregistrer' => $user->peutOuObserve('embarquement.bagage.register'),
            'peutAnnuler' => fn (Bagage $b): bool => $user->hasPermission('embarquement.bagage.cancel', $b),
        ]);
    }
}
