<?php

namespace App\Livewire\Compagnie\Caisse;

use App\Enums\CircuitVersement;
use App\Enums\StatutBordereauRecap;
use App\Enums\StatutBordereauVersement;
use App\Models\Finance\BordereauRecap;
use App\Models\Finance\BordereauVersement;
use App\Services\BordereauRecapService;
use App\Traits\AutoriseLesActions;
use DomainException;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.compagnie-panel')]
class BordereauxRecap extends Component
{
    use AutoriseLesActions;
    use WithPagination;

    /** @var list<int|string> */
    public array $choisis = [];

    public string $reference = '';

    public string $note = '';

    /** Récapitulatif rejeté que l'on refait. */
    #[Locked]
    public ?int $remplace = null;

    public function mount(): void
    {
        $ancien = BordereauRecap::where('statut', StatutBordereauRecap::Rejete)->find((int) request()->query('remplace'));
        $prets = $this->prets()->pluck('id');
        $this->remplace = $ancien?->id;
        $this->reference = (string) $ancien?->reference_comptable;
        $this->choisis = ($ancien ? $prets->intersect($ancien->lignes()->pluck('bordereau_id')) : $prets)->map(fn (int $id): string => (string) $id)->values()->all();
    }

    public function transmettre(BordereauRecapService $service): void
    {
        $this->autoriser('caisse.bordereau.transfer');
        $this->validate(['reference' => 'nullable|string|max:100', 'note' => 'nullable|string|max:1000', 'choisis' => 'array|max:200', 'choisis.*' => 'integer']);

        try {
            $recap = $service->transmettre(auth()->user(), $this->choisis, $this->reference, $this->note, $this->remplace ? BordereauRecap::find($this->remplace) : null);
        } catch (DomainException $e) {
            $this->addError('transmission', $e->getMessage());

            return;
        }

        session()->flash('success', 'Récapitulatif '.$recap->numero.' transmis '.CircuitVersement::a($recap->circuit->valideur()).'.');
        $this->redirectRoute('panel.compagnie.bordereaux-recap.show', $recap);
    }

    public function render()
    {
        return view('livewire.compagnie.caisse.bordereaux-recap', [
            'prets' => $prets = $this->prets(),
            'destinataire' => ($circuits = $prets->pluck('circuit')->unique())->count() === 1 ? CircuitVersement::a($circuits->first()->valideur()) : null,
            'recaps' => BordereauRecap::with('emetteur')->withCount('lignes')
                ->when(auth()->user()->porteePour('caisse.bordereau.view') === 'own', fn ($q) => $q->where('emitted_by_id', auth()->id()))
                ->latest('emitted_at')->latest('id')->paginate(15),
        ]);
    }

    /**
     * Bordereaux que la personne connectée a comptés et pas encore transmis.
     *
     * @return Collection<int, BordereauVersement>
     */
    private function prets(): Collection
    {
        if (! auth()->user()->peutOuObserve('caisse.bordereau.transfer')) {
            return collect();
        }

        return BordereauVersement::with('emetteur')
            ->where('statut', StatutBordereauVersement::RecuFinance)->whereNull('recap_id')
            ->where('received_by_id', auth()->id())
            ->orderBy('received_at')->get();
    }
}
