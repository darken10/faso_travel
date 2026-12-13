<?php

namespace App\Livewire\Compagnie\Caisse;

use App\Enums\CircuitVersement;
use App\Models\Finance\Caisse;
use App\Services\BordereauVersementService;
use App\Services\Colis\ColisCaisseService;
use App\Traits\AutoriseLesActions;
use DomainException;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.compagnie-panel')]
class DetailCaisse extends Component
{
    use AutoriseLesActions;
    use WithPagination;

    public Caisse $caisse;

    /** Caisse fermée avec un écart resté sans explication : on la demande avant d'émettre. */
    public bool $demanderMotif = false;

    public string $motifEcart = '';

    /** La route n'exige que de pouvoir lire sa propre caisse : celle d'un collègue demande davantage. */
    public function mount(Caisse $caisse): void
    {
        $permission = collect(['caisse.session.view.all', 'caisse.session.view.gare'])
            ->first(fn (string $p): bool => auth()->user()->hasPermission($p, $caisse), 'caisse.session.view.own');
        $this->autoriser($permission, $caisse);
        $this->caisse = $caisse;
    }

    public function emettreBordereau(): void
    {
        $this->autoriser('caisse.bordereau.emit', $this->caisse);
        $this->validate(['motifEcart' => 'nullable|string|max:1000']);

        if ($this->caisse->ecart() && blank($this->caisse->motif_ecart) && blank($this->motifEcart)) {
            $this->demanderMotif ? $this->addError('motifEcart', 'Expliquez cet écart.') : $this->demanderMotif = true;

            return;
        }

        try {
            $bordereau = app(BordereauVersementService::class)->emettre($this->caisse, auth()->user(), motifEcart: $this->motifEcart ?: null);
        } catch (DomainException $exception) {
            $this->dispatch('toast', type: 'error', message: $exception->getMessage());

            return;
        }

        $this->demanderMotif = false;
        $this->caisse->load('bordereauVersement');
        $this->dispatch('toast', type: 'success', message: 'Bordereau '.$bordereau->numero.' émis. Présentez-le '.CircuitVersement::a($bordereau->circuit->premier()).' avec les espèces.');
    }

    public function render(ColisCaisseService $colis)
    {
        $tickets = $this->caisse->tickets()
            ->with(['autre_personne', 'voyageInstance.voyage.trajet'])
            ->latest()
            ->paginate(15);

        return view('livewire.compagnie.caisse.detail-caisse', [
            'tickets' => $tickets,
            'activite' => $colis->activite($this->caisse),
            'autresVentes' => $this->caisse->lignesVentes()->whereIn('nature', ['Garde', 'Bagage']),
            'sorties' => $this->caisse->lignesSorties(),
        ]);
    }
}
