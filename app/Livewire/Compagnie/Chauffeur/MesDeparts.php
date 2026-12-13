<?php

namespace App\Livewire\Compagnie\Chauffeur;

use App\Enums\StatutTicket;
use App\Enums\StatutVoyageInstance;
use App\Models\Compagnie\Chauffer;
use App\Models\Voyage\VoyageInstance;
use App\Traits\ScopedToCompagnie;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** L'accueil du chauffeur : ce qu'il conduit aujourd'hui et les jours suivants. */
#[Layout('layouts.compagnie-panel')]
class MesDeparts extends Component
{
    use ScopedToCompagnie;

    public function render()
    {
        $chauffeur = Chauffer::ofCompagnie($this->compagnieId())->where('user_id', Auth::id())->first();

        return view('livewire.compagnie.chauffeur.mes-departs', [
            'chauffeur' => $chauffeur,
            // La veille reste affichée : un car de nuit arrive le lendemain de son départ.
            'jours' => $chauffeur ? VoyageInstance::where('chauffer_id', $chauffeur->id)
                ->whereBetween('date', [today()->subDay()->toDateString(), today()->addDays(14)->toDateString()])
                ->where('statut', '!=', StatutVoyageInstance::INACTIF)
                ->with(['voyage.trajet', 'voyage.gareDepart', 'care'])
                ->withCount(['tickets as passagers' => fn ($q) => $q->whereIn('statut', [StatutTicket::Payer, StatutTicket::Valider])])
                ->orderBy('date')->orderBy('heure')->get()
                ->groupBy(fn (VoyageInstance $d): string => $d->date->toDateString()) : collect(),
        ]);
    }
}
