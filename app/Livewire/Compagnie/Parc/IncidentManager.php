<?php

namespace App\Livewire\Compagnie\Parc;

use App\Enums\StatutCare;
use App\Exceptions\ParcException;
use App\Models\Parc\IncidentVoyage;
use App\Services\Parc\IncidentService;
use App\Traits\AutoriseLesActions;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Pannes et retards signalés par les chauffeurs : la gare les suit, écrit aux voyageurs et les clôt. */
#[Layout('layouts.compagnie-panel')]
class IncidentManager extends Component
{
    use AutoriseLesActions;
    use WithPagination;

    #[Url]
    public bool $clos = false;

    /** message ou cloture */
    public string $formulaire = '';

    #[Locked]
    public ?int $incidentId = null;

    public string $texte = '';

    public bool $enService = true;

    public function updatedClos(): void
    {
        $this->resetPage();
    }

    public function ouvrir(string $formulaire, int $id, IncidentService $service): void
    {
        $this->resetErrorBag();
        $this->incidentId = $id;
        $this->formulaire = $formulaire;
        $this->enService = true;
        $this->texte = $formulaire === 'message' ? $service->messageVoyageurs($this->incident()) : '';
    }

    public function fermer(): void
    {
        $this->formulaire = '';
    }

    public function envoyer(IncidentService $service): void
    {
        $incident = $this->incident();
        $this->autoriser('voyage.incident.manage', $incident->voyageInstance);
        $this->validate(['texte' => 'required|string|min:10|max:500'], ['required' => 'Écrivez le message.', 'min' => 'Ce message est trop court.', 'max' => 'Ce message est trop long.']);
        $service->prevenirVoyageurs($incident, trim($this->texte));
        $this->fermer();
        $this->dispatch('toast', type: 'success', message: 'Message en cours d\'envoi aux voyageurs.');
    }

    public function clore(IncidentService $service): void
    {
        $incident = $this->incident();
        $this->autoriser('voyage.incident.manage', $incident->voyageInstance);
        $this->validate(['texte' => 'nullable|string|max:500']);
        try {
            $service->resoudre($incident, Auth::user(), $this->texte, $this->enService);
            $this->fermer();
            $this->dispatch('toast', type: 'success', message: 'Incident clos.');
        } catch (ParcException $e) {
            $this->addError('geste', $e->getMessage());
        }
    }

    public function render(IncidentService $service)
    {
        $incident = $this->formulaire ? $this->incident() : null;

        return view('livewire.compagnie.parc.incident-manager', [
            'incidents' => IncidentVoyage::visiblesPar(Auth::user())
                ->when($this->clos, fn ($q) => $q->whereNotNull('resolu_at'), fn ($q) => $q->ouverts())
                ->with(['voyageInstance.chauffer', 'care', 'resoluPar'])->latest()->paginate(15),
            'service' => $service,
            'choisi' => $incident,
            'enPanne' => $incident?->care?->statut === StatutCare::EnPanne,
        ]);
    }

    private function incident(): IncidentVoyage
    {
        return IncidentVoyage::visiblesPar(Auth::user())->with(['voyageInstance', 'care'])->findOrFail($this->incidentId);
    }
}
