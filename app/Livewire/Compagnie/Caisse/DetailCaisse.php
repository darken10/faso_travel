<?php

namespace App\Livewire\Compagnie\Caisse;

use App\Models\Finance\Caisse;
use App\Services\BordereauVersementService;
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

        try {
            $bordereau = app(BordereauVersementService::class)->emettre($this->caisse, auth()->user());
        } catch (DomainException $exception) {
            $this->dispatch('toast', type: 'error', message: $exception->getMessage());

            return;
        }

        $this->caisse->load('bordereauVersement');
        $this->dispatch('toast', type: 'success', message: 'Bordereau '.$bordereau->numero.' émis. Présentez-le à la finance avec les espèces.');
    }

    public function render()
    {
        $tickets = $this->caisse->tickets()
            ->with(['autre_personne', 'voyageInstance.voyage.trajet'])
            ->latest()
            ->paginate(15);

        return view('livewire.compagnie.caisse.detail-caisse', compact('tickets'));
    }
}
