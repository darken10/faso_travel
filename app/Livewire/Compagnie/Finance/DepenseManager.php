<?php

namespace App\Livewire\Compagnie\Finance;

use App\Enums\NatureDepense;
use App\Exports\DepensesExport;
use App\Models\Compagnie\Care;
use App\Models\Finance\CategorieDepense;
use App\Models\Finance\Depense;
use App\Traits\AutoriseLesActions;
use App\Traits\JournaliseLesActions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel;

#[Layout('layouts.compagnie-panel')]
class DepenseManager extends Component
{
    use AutoriseLesActions;
    use JournaliseLesActions;
    use WithPagination;

    public string $search = '';

    public string $categorieFilter = '';

    public bool $showModal = false;

    public ?int $editingId = null;

    public string $libelle = '';

    public int $montant = 0;

    public string $date_depense = '';

    public ?int $categorie_depense_id = null;

    public ?int $care_id = null;

    public string $nature = '';

    public string $reference = '';

    public string $note = '';

    protected function rules(): array
    {
        return [
            'libelle' => 'required|string|max:255',
            'montant' => 'required|integer|min:1',
            'date_depense' => 'required|date',
            'categorie_depense_id' => 'nullable|exists:categorie_depenses,id',
            'care_id' => ['nullable', Rule::exists('cares', 'id')->where('compagnie_id', Auth::user()->compagnie_id)],
            'nature' => ['nullable', 'required_with:care_id', Rule::enum(NatureDepense::class)],
            'reference' => 'nullable|string|max:100',
            'note' => 'nullable|string|max:500',
        ];
    }

    /** @return array<string, string> */
    protected function messages(): array
    {
        return ['nature.required_with' => 'Choisissez le type de frais de ce car.'];
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedCategorieFilter(): void
    {
        $this->resetPage();
    }

    public function openDocPanel(int $id): void
    {
        $dep = Depense::findOrFail($id);
        $this->dispatch('open-doc-panel',
            type: Depense::class,
            id: (string) $id,
            label: $dep->libelle.' · '.number_format($dep->montant, 0, ',', ' ').' F',
            typeName: 'Dépense',
        );
    }

    #[On('doc-panel-saved')]
    public function refreshDocCounts(): void {}

    public function openCreate(): void
    {
        $this->reset(['editingId', 'libelle', 'montant', 'date_depense', 'categorie_depense_id', 'care_id', 'nature', 'reference', 'note']);
        $this->date_depense = now()->format('Y-m-d');
        $this->showModal = true;
    }

    public function openEdit(int $id): void
    {
        $dep = Depense::findOrFail($id);
        $this->editingId = $id;
        $this->libelle = $dep->libelle;
        $this->montant = $dep->montant;
        $this->date_depense = $dep->date_depense?->format('Y-m-d') ?? '';
        $this->categorie_depense_id = $dep->categorie_depense_id;
        $this->care_id = $dep->care_id;
        $this->nature = $dep->nature?->value ?? '';
        $this->reference = $dep->reference ?? '';
        $this->note = $dep->note ?? '';
        $this->showModal = true;
    }

    public function save(): void
    {
        $this->autoriser($this->editingId ? 'finance.depense.update' : 'finance.depense.create');
        $this->validate();
        $compagnieId = Auth::user()->compagnie_id;

        $data = [
            'libelle' => $this->libelle,
            'montant' => $this->montant,
            'date_depense' => $this->date_depense,
            'categorie_depense_id' => $this->categorie_depense_id,
            'care_id' => $this->care_id ?: null,
            'nature' => $this->care_id ? $this->nature : null,
            'reference' => $this->reference ?: null,
            'note' => $this->note ?: null,
        ];

        if ($this->editingId) {
            Depense::findOrFail($this->editingId)->update($data);
        } else {
            Depense::create(array_merge($data, [
                'compagnie_id' => $compagnieId,
                'user_id' => Auth::id(),
            ]));
        }

        $this->showModal = false;
        $this->dispatch('toast', type: 'success', message: $this->editingId ? 'Dépense mise à jour.' : 'Dépense enregistrée.');
        $this->reset(['editingId', 'libelle', 'montant', 'date_depense', 'categorie_depense_id', 'care_id', 'nature', 'reference', 'note']);
    }

    public function delete(int $id): void
    {
        $this->autoriser('finance.depense.delete');
        $depense = Depense::findOrFail($id);
        $avant = $depense->attributesToArray();
        $depense->delete();

        // Journalisé avec l'état complet : une suppression ne laisse rien derrière elle,
        // la trace est la seule façon de savoir ce qui a disparu.
        $this->journaliser('finance.depense.delete', $depense, $avant);
        $this->dispatch('toast', type: 'success', message: 'Dépense supprimée.');
    }

    public function export()
    {
        $this->autoriser('finance.rapport.export');
        $compagnieId = Auth::user()->compagnie_id;
        $query = Depense::where('compagnie_id', $compagnieId)
            ->when($this->search, fn ($q) => $q->where('libelle', 'like', '%'.$this->search.'%'))
            ->when($this->categorieFilter, fn ($q) => $q->where('categorie_depense_id', $this->categorieFilter))
            ->with('categorie')
            ->latest('date_depense');

        return Excel::download(new DepensesExport($query), 'depenses-'.now()->format('Y-m-d').'.xlsx');
    }

    public function render()
    {
        $compagnieId = Auth::user()->compagnie_id;

        $depenses = Depense::withCount('documents')
            ->where('compagnie_id', $compagnieId)
            ->when($this->search, fn ($q) => $q->where('libelle', 'like', '%'.$this->search.'%'))
            ->when($this->categorieFilter, fn ($q) => $q->where('categorie_depense_id', $this->categorieFilter))
            ->with(['categorie', 'care'])
            ->latest('date_depense')
            ->paginate(15);

        $categories = CategorieDepense::where('compagnie_id', $compagnieId)->orderBy('nom')->get();
        $totalFiltre = Depense::where('compagnie_id', $compagnieId)
            ->when($this->search, fn ($q) => $q->where('libelle', 'like', '%'.$this->search.'%'))
            ->when($this->categorieFilter, fn ($q) => $q->where('categorie_depense_id', $this->categorieFilter))
            ->sum('montant');

        return view('livewire.compagnie.finance.depense-manager', compact('depenses', 'categories', 'totalFiltre') + [
            'cares' => Care::orderBy('immatrculation')->get(['id', 'immatrculation', 'numero']),
        ]);
    }
}
