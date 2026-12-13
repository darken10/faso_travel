<?php

namespace App\Livewire\Compagnie\Voyage;

use App\Services\Voyage\PrevisionRemplissageService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts.compagnie-panel')]
class PrevisionRemplissage extends Component
{
    /** tous | ajouter | regrouper */
    #[Url]
    public string $filtre = 'tous';

    public function render(PrevisionRemplissageService $previsions)
    {
        $departs = $previsions->pourCompagnie((int) Auth::user()->compagnie_id);

        return view('livewire.compagnie.voyage.prevision-remplissage', [
            'departs' => in_array($this->filtre, ['ajouter', 'regrouper'], true)
                ? $departs->where('conseil', $this->filtre)->values()
                : $departs,
            'compteurs' => [
                'tous' => $departs->count(),
                'ajouter' => $departs->where('conseil', 'ajouter')->count(),
                'regrouper' => $departs->where('conseil', 'regrouper')->count(),
            ],
        ]);
    }
}
