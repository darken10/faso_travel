<?php

namespace App\Livewire\Compagnie\Chauffeur;

use App\Enums\StatutVoyageInstance;
use App\Enums\TypeIncident;
use App\Exceptions\ParcException;
use App\Models\Parc\IncidentVoyage;
use App\Models\Voyage\VoyageInstance;
use App\Services\Parc\EntretienService;
use App\Services\Parc\IncidentService;
use App\Traits\AutoriseLesActions;
use App\Traits\ScopedToCompagnie;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Un départ vu par son chauffeur : passagers, compteur, signalement. */
#[Layout('layouts.compagnie-panel')]
class MonDepart extends Component
{
    use AutoriseLesActions;
    use ScopedToCompagnie;

    #[Locked]
    public string $departId;

    /** signaler ou compteur */
    public string $formulaire = '';

    public string $type = 'retard';

    /** Vide au départ : on n'annonce jamais aux voyageurs une durée que le chauffeur n'a pas choisie. */
    public string $minutes = '';

    public string $lieu = '';

    public string $description = '';

    public string $km = '';

    public function mount(string $depart): void
    {
        $this->departId = $depart;
        $this->depart();
    }

    public function ouvrir(string $formulaire): void
    {
        $this->resetErrorBag();
        $this->reset(['type', 'minutes', 'lieu', 'description', 'km']);
        $this->formulaire = $formulaire;
    }

    public function fermer(): void
    {
        $this->formulaire = '';
    }

    public function signaler(IncidentService $service): void
    {
        $depart = $this->depart();
        $this->autoriser('voyage.incident.report', $depart);
        $this->validate([
            'type' => ['required', Rule::enum(TypeIncident::class)],
            'minutes' => [$this->type === 'retard' ? 'required' : 'nullable', 'integer', 'min:5', 'max:1440'],
            'lieu' => 'nullable|string|max:160', 'description' => 'nullable|string|max:500',
        ], ['minutes.*' => 'Choisissez la durée du retard, même approximative.', 'max' => 'C\'est trop long.']);
        $type = TypeIncident::from($this->type);

        try {
            $service->signaler(Auth::user(), $depart, $type, [
                'retard_minutes' => $type === TypeIncident::Accident || $this->minutes === '' ? null : (int) $this->minutes,
                'lieu' => trim($this->lieu) ?: null, 'description' => trim($this->description) ?: null,
            ]);
            $this->fermer();
            $this->dispatch('toast', type: 'success', message: $type->previentLesVoyageurs() ? 'La gare et les voyageurs sont prévenus.' : 'La gare est prévenue.');
        } catch (ParcException $e) {
            $this->addError('geste', $e->getMessage());
        }
    }

    public function releverCompteur(EntretienService $service): void
    {
        $depart = $this->depart();
        $this->autoriser('voyage.affectation.view', $depart);
        $this->km = preg_replace('/\s+/', '', $this->km);
        $this->validate(['km' => 'required|integer|min:0|max:5000000'], ['km.*' => 'Recopiez le nombre affiché au compteur.']);
        if (! $depart->care) {
            return;
        }
        try {
            $service->releverCompteur($depart->care, (int) $this->km);
            $this->fermer();
            $this->dispatch('toast', type: 'success', message: 'Compteur enregistré.');
        } catch (ParcException $e) {
            $this->addError('geste', $e->getMessage());
        }
    }

    public function render(IncidentService $service)
    {
        $depart = $this->depart();
        $passagers = $service->billets($depart)->with(['user', 'autre_personne'])->orderBy('numero_chaise')->get();

        return view('livewire.compagnie.chauffeur.mon-depart', [
            'depart' => $depart,
            'passagers' => $passagers,
            'incidents' => IncidentVoyage::where('voyage_instance_id', $depart->id)->latest()->get(),
            'peutSignaler' => $service->signalable($depart) && ! in_array($depart->statut, [StatutVoyageInstance::ANNULE, StatutVoyageInstance::INACTIF], true),
        ]);
    }

    /** Introuvable pour tout autre que le chauffeur affecté, même si l'adresse est devinée. */
    private function depart(): VoyageInstance
    {
        return VoyageInstance::ofCompagnie($this->compagnieId())
            ->whereHas('chauffer', fn ($q) => $q->where('user_id', Auth::id()))
            ->with(['voyage.trajet', 'voyage.gareDepart', 'voyage.gareArriver', 'care', 'chauffer'])->findOrFail($this->departId);
    }
}
