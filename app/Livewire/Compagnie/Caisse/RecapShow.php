<?php

namespace App\Livewire\Compagnie\Caisse;

use App\Editions\EditionRecapitulatif;
use App\Enums\StatutBordereauRecap;
use App\Models\AuditLog;
use App\Models\Finance\BordereauRecap;
use App\Services\BordereauRecapService;
use App\Services\Edition\EditionService;
use App\Traits\AutoriseLesActions;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

#[Layout('layouts.compagnie-panel')]
class RecapShow extends Component
{
    use AutoriseLesActions;

    #[Locked]
    public int $id;

    /** validation ou rejet */
    public ?string $actionEnCours = null;

    public int $montant = 0;

    public string $note = '';

    public function mount(int $recap): void
    {
        $this->id = $recap;
        $this->autoriser('caisse.bordereau.view', BordereauRecap::findOrFail($recap));
    }

    public function ouvrirAction(string $action): void
    {
        abort_unless(in_array($action, ['validation', 'rejet'], true), 404);
        $recap = BordereauRecap::findOrFail($this->id);
        $this->autoriser($recap->circuit->permissionValidation(), $recap);
        $this->resetValidation();
        $this->actionEnCours = $action;
        $this->montant = $recap->montant_recu;
        $this->note = '';
    }

    public function annulerAction(): void
    {
        $this->reset(['actionEnCours', 'montant', 'note']);
        $this->resetValidation();
    }

    public function confirmerAction(BordereauRecapService $service): void
    {
        $recap = BordereauRecap::findOrFail($this->id);
        $this->autoriser($recap->circuit->permissionValidation(), $recap);
        $this->validate(
            ['montant' => 'required|integer|min:0', 'note' => 'nullable|string|max:1000'],
            ['montant.*' => 'Saisissez un montant en francs CFA.'],
        );

        try {
            $this->actionEnCours === 'rejet'
                ? $service->rejeter($recap, auth()->user(), $this->note)
                : $service->comptabiliser($recap, auth()->user(), $this->montant, $this->note ?: null);
        } catch (DomainException $e) {
            $this->addError('action', $e->getMessage());

            return;
        }

        $message = $this->actionEnCours === 'rejet' ? 'Récapitulatif renvoyé à '.$recap->emetteur?->name.'.' : 'Versements clôturés.';
        $this->annulerAction();
        $this->dispatch('toast', type: 'success', message: $message);
    }

    #[On('edition-sortie')]
    public function actualiser(): void {}

    public function render(EditionService $editions)
    {
        $modele = EditionRecapitulatif::depuis(['id' => $this->id], auth()->user()->compagnie);
        $recap = $modele->sujet();
        $edition = $editions->enregistrer($modele);

        return view('livewire.compagnie.caisse.recap-show', [
            'recap' => $recap,
            'edition' => $edition,
            'peutDecider' => $recap->statut === StatutBordereauRecap::Transmis && auth()->user()->peutOuObserve($recap->circuit->permissionValidation(), $recap),
            'peutRefaire' => $recap->statut === StatutBordereauRecap::Rejete && (int) $recap->emitted_by_id === (int) auth()->id(),
            'traces' => AuditLog::with('user')->where(fn (Builder $q) => $q
                ->where(fn (Builder $q) => $q->where('auditable_type', $edition->getMorphClass())->where('auditable_id', $edition->id))
                ->orWhere(fn (Builder $q) => $q->where('auditable_type', $recap->getMorphClass())->where('auditable_id', $recap->id)))
                ->latest('id')->limit(100)->get(),
        ]);
    }
}
