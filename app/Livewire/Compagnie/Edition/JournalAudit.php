<?php

namespace App\Livewire\Compagnie\Edition;

use App\Models\AuditLog;
use App\Models\User;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Piste d'audit de la compagnie, en lecture seule. */
#[Layout('layouts.compagnie-panel')]
class JournalAudit extends Component
{
    use WithPagination;

    public const FILTRES = ['' => 'Toutes les actions', 'document.' => 'Documents', 'caisse.bordereau.' => 'Bordereaux', 'colis.' => 'Colis', 'compagnie.' => 'Équipe et réglages'];

    #[Url]
    public string $famille = '';

    #[Url]
    public string $personne = '';

    #[Url]
    public string $jour = '';

    public function updated(): void
    {
        $this->resetPage();
    }

    public function render()
    {
        $compagnieId = (int) auth()->user()->compagnie_id;
        $jour = strtotime($this->jour) ? $this->jour : null;

        return view('livewire.compagnie.edition.journal-audit', [
            'traces' => AuditLog::ofCompagnie($compagnieId)->with(['user', 'auditable'])
                ->when($this->famille !== '' && isset(self::FILTRES[$this->famille]), fn ($q) => $q->where('action', 'like', $this->famille.'%'))
                ->when($this->personne !== '', fn ($q) => $q->where('user_id', (int) $this->personne))
                ->when($jour, fn ($q) => $q->whereDate('created_at', $jour))
                ->latest('id')->paginate(30),
            'personnes' => User::where('compagnie_id', $compagnieId)->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
