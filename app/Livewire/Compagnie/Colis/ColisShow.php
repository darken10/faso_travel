<?php

namespace App\Livewire\Compagnie\Colis;

use App\Enums\StatutColis;
use App\Enums\StatutVoyageInstance;
use App\Exceptions\ColisException;
use App\Models\Colis\Colis;
use App\Models\Voyage\VoyageInstance;
use App\Services\Colis\ColisMessageService;
use App\Services\Colis\ColisService;
use App\Traits\AutoriseLesActions;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

#[Layout('layouts.compagnie-panel')]
class ColisShow extends Component
{
    use AutoriseLesActions;

    #[Locked]
    public int $colisId;

    public string $voyage_instance_id = '';

    public string $retire_par = '';

    public string $code_retrait = '';

    public string $piece_identite = '';

    public bool $sansCode = false;

    public bool $showAnnulation = false;

    public string $motif = '';

    public function mount(string $colis): void
    {
        $this->colisId = $this->trouver((int) $colis)->id;
        $this->autoriser('colis.envoi.view', $this->trouver($this->colisId));
        $this->retire_par = $this->trouver($this->colisId)->destinataire_nom;
    }

    public function embarquer(ColisService $service): void
    {
        $this->validate(['voyage_instance_id' => 'required|string'], ['required' => 'Choisissez un départ.']);
        $instance = VoyageInstance::ofCompagnie((int) Auth::user()->compagnie_id)->findOrFail($this->voyage_instance_id);

        $this->agir('colis.envoi.load', fn (Colis $c) => $service->embarquer($c, $instance, Auth::user()), 'Colis chargé dans le car.');
    }

    public function receptionner(ColisService $service): void
    {
        $this->agir('colis.envoi.load', fn (Colis $c) => $service->receptionner($c, Auth::user()), 'Arrivée du colis enregistrée.');
    }

    public function remettre(ColisService $service): void
    {
        $this->validate([
            'retire_par' => 'required|string|max:100',
            'code_retrait' => $this->sansCode ? 'nullable' : 'required|digits:6',
            'piece_identite' => $this->sansCode ? 'required|string|min:4|max:100' : 'nullable',
        ], ['required' => 'Ce champ est obligatoire.', 'digits' => 'Le code de retrait a six chiffres.']);

        $this->agir('colis.envoi.deliver', fn (Colis $c) => $service->remettre(
            $c, Auth::user(), $this->retire_par,
            $this->sansCode ? null : $this->code_retrait,
            $this->sansCode ? $this->piece_identite : null,
        ), 'Colis remis.');
    }

    public function annuler(ColisService $service): void
    {
        $this->validate(['motif' => 'required|string|max:255'], ['required' => 'Indiquez le motif.']);

        if ($this->agir('colis.envoi.cancel', fn (Colis $c) => $service->annuler($c, Auth::user(), $this->motif), 'Envoi annulé. Rendez l\'argent à l\'expéditeur.')) {
            $this->showAnnulation = false;
        }
    }

    public function renvoyerMessages(ColisMessageService $messages): void
    {
        $colis = $this->trouver($this->colisId);
        $this->autoriser('colis.envoi.load', $colis);
        $envoyes = $messages->relancer($colis);

        $this->dispatch('toast', type: $envoyes ? 'success' : 'error',
            message: $envoyes ? 'Messages transmis.' : 'Aucun message n\'est parti. Le motif est indiqué sur la page.');
    }

    /** @param Closure(Colis): Colis $action */
    private function agir(string $permission, Closure $action, string $succes): bool
    {
        $colis = $this->trouver($this->colisId);
        $this->autoriser($permission, $colis);

        try {
            $action($colis);
        } catch (ColisException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());

            return false;
        }

        $this->reset(['voyage_instance_id', 'code_retrait', 'piece_identite', 'sansCode']);
        $this->dispatch('toast', type: 'success', message: $succes);

        return true;
    }

    private function trouver(int $id): Colis
    {
        return Colis::ofCompagnie((int) Auth::user()->compagnie_id)->findOrFail($id);
    }

    /** @return Collection<int, VoyageInstance> */
    private function departsPossibles(Colis $colis): Collection
    {
        if (! in_array($colis->statut, [StatutColis::Enregistre, StatutColis::Embarque], true)) {
            return collect();
        }

        return VoyageInstance::query()
            ->whereHas('voyage', fn ($q) => $q->withoutGlobalScopes()->where('compagnie_id', $colis->compagnie_id)
                ->whereHas('trajet', fn ($q) => $q->where('depart_id', $colis->gareDepart?->ville_id)->where('arriver_id', $colis->gareArrivee?->ville_id)))
            ->whereBetween('date', [today()->subDay()->toDateString(), today()->addDays(3)->toDateString()])
            ->whereNotIn('statut', [StatutVoyageInstance::ANNULE, StatutVoyageInstance::INACTIF])
            ->with('care')
            ->orderBy('date')->orderBy('heure')
            ->get()
            ->reject(fn (VoyageInstance $i): bool => $i->id === $colis->voyage_instance_id || $i->getHeureDepart()->lt(now()->subDay()))
            ->values();
    }

    public function render()
    {
        $colis = $this->trouver($this->colisId)->load(['gareDepart.ville', 'gareArrivee.ville', 'voyageInstance.care', 'user', 'evenements.user', 'messages']);

        return view('livewire.compagnie.colis.colis-show', [
            'colis' => $colis,
            'departs' => $this->departsPossibles($colis),
        ]);
    }
}
