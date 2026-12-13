<?php

namespace App\Livewire\Compagnie\Caisse;

use App\Enums\StatutBordereauVersement;
use App\Models\Finance\BordereauVersement;
use App\Traits\TraiteBordereaux;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.compagnie-panel')]
class BordereauxVersement extends Component
{
    use TraiteBordereaux;
    use WithPagination;

    #[Url]
    public string $statut = '';

    public function updatedStatut(): void
    {
        $this->resetPage();
    }

    public function render()
    {
        $bordereaux = BordereauVersement::with(['emetteur'])
            ->when(auth()->user()->porteePour('caisse.bordereau.view') === 'own', fn ($q) => $q->where('emitted_by_id', auth()->id()))
            ->when(StatutBordereauVersement::tryFrom($this->statut), fn ($q, $statut) => $q->where('statut', $statut))
            ->latest('emitted_at')->latest('id')
            ->paginate(15);

        return view('livewire.compagnie.caisse.bordereaux-versement', compact('bordereaux'));
    }
}
