<?php

namespace App\Livewire\Compagnie\Colis;

use App\Enums\StatutColis;
use App\Helper\Telephone;
use App\Models\Colis\Colis;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.compagnie-panel')]
class ColisManager extends Component
{
    use WithPagination;

    public string $search = '';

    /** Vide, ou une valeur de StatutColis. */
    #[Url]
    public string $statut = '';

    public function mount(): void
    {
        if (request()->routeIs('panel.compagnie.colis.manquants')) {
            $this->statut = StatutColis::Manquant->value;
        }
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatut(): void
    {
        $this->resetPage();
    }

    public function render()
    {
        $compagnieId = (int) Auth::user()->compagnie_id;
        $recherche = trim($this->search);

        $base = Colis::ofCompagnie($compagnieId);
        // La portée « gare » d'un agent s'applique aussi à la liste.
        if ((Auth::user()->permissionsEffectives()['colis.envoi.view'] ?? null) === 'gare') {
            $base->desGares(Auth::user()->gareIds());
        }

        $compteurs = (clone $base)->toBase()->selectRaw('statut, count(*) as total')->groupBy('statut')->pluck('total', 'statut');

        $colis = (clone $base)
            ->with(['gareDepart.ville', 'gareArrivee.ville'])
            ->when(StatutColis::tryFrom($this->statut), fn ($q, $statut) => $q->where('statut', $statut))
            ->when($recherche !== '', function ($q) use ($recherche): void {
                $chiffres = preg_replace('/\D/', '', $recherche);
                $q->where(fn ($q) => $q->where('code', 'like', '%'.Colis::lireCode($recherche).'%')
                    ->orWhere('expediteur_nom', 'like', "%{$recherche}%")
                    ->orWhere('destinataire_nom', 'like', "%{$recherche}%")
                    ->when(strlen($chiffres) >= 4, fn ($q) => $q
                        ->orWhere('expediteur_telephone', 'like', "%{$chiffres}%")
                        ->orWhere('destinataire_telephone', 'like', "%{$chiffres}%")));
            })
            ->latest('id')
            ->paginate(20);

        return view('livewire.compagnie.colis.colis-manager', [
            'colis' => $colis,
            'compteurs' => $compteurs,
            'peutEnregistrer' => Auth::user()->peutOuObserve('colis.envoi.register'),
            'telephone' => fn (?string $n): string => Telephone::afficher($n),
        ]);
    }
}
