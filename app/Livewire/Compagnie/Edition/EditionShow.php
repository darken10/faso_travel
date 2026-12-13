<?php

namespace App\Livewire\Compagnie\Edition;

use App\Models\AuditLog;
use App\Models\Edition\Edition;
use App\Services\Edition\EditionService;
use App\Traits\AutoriseLesActions;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/** Lecture d'un document dans l'application, avec ses impressions et son historique. */
#[Layout('layouts.compagnie-panel')]
class EditionShow extends Component
{
    use AutoriseLesActions;

    #[Locked]
    public int $id;

    public function mount(int $edition, EditionService $editions): void
    {
        $edition = $this->edition($edition);
        $this->id = $edition->id;

        // Chiffres changés depuis, ou bordereau : `ouvrir` mène à la bonne page.
        if (in_array($edition->type->value, ['bordereau', 'recapitulatif'], true) || $editions->contenu($edition) === null) {
            $this->redirectRoute('panel.compagnie.editions.ouvrir', ['type' => $edition->type->value] + $edition->parametres);
        }
    }

    #[On('edition-sortie')]
    public function actualiser(): void {}

    public function render(EditionService $editions)
    {
        $edition = $this->edition($this->id);
        $modele = $editions->modele($edition->type, $edition->parametres, $edition->compagnie);
        $this->autoriser($modele->permissionVoir(), $modele->sujet());

        return view('livewire.compagnie.edition.edition-show', [
            'edition' => $edition,
            'resume' => $modele->resume(),
            'traces' => AuditLog::with('user')->where('auditable_type', $edition->getMorphClass())->where('auditable_id', $edition->id)
                ->latest('id')->limit(100)->get(),
        ]);
    }

    private function edition(int $id): Edition
    {
        return Edition::where('compagnie_id', auth()->user()->compagnie_id)->findOrFail($id);
    }
}
