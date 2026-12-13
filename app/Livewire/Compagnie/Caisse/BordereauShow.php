<?php

namespace App\Livewire\Compagnie\Caisse;

use App\Editions\EditionBordereau;
use App\Models\AuditLog;
use App\Models\Edition\Edition;
use App\Models\Finance\BordereauVersement;
use App\Services\Edition\EditionService;
use App\Traits\TraiteBordereaux;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

#[Layout('layouts.compagnie-panel')]
class BordereauShow extends Component
{
    use TraiteBordereaux;

    #[Locked]
    public int $id;

    public function mount(int $bordereau): void
    {
        $this->id = $bordereau;
        $this->autoriser('caisse.bordereau.view', BordereauVersement::findOrFail($bordereau));
    }

    /** Une impression ou un envoi vient d'avoir lieu : l'historique se met à jour. */
    #[On('edition-sortie')]
    public function actualiser(): void {}

    public function render(EditionService $editions)
    {
        $modele = EditionBordereau::depuis(['id' => $this->id], auth()->user()->compagnie);
        $bordereau = $modele->sujet();
        $edition = $editions->enregistrer($modele);
        $versions = Edition::where('compagnie_id', $bordereau->compagnie_id)
            ->where('cle', 'like', 'bordereau:'.$bordereau->id.':v%')->pluck('id');

        $traces = AuditLog::with('user')
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $q) => $q->where('auditable_type', $edition->getMorphClass())->whereIn('auditable_id', $versions))
                ->orWhere(fn (Builder $q) => $q->where('auditable_type', $bordereau->getMorphClass())->where('auditable_id', $bordereau->id)))
            ->latest('id')->limit(100)->get();

        return view('livewire.compagnie.caisse.bordereau-show', compact('bordereau', 'edition', 'traces'));
    }
}
