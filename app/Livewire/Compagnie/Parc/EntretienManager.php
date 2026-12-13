<?php

namespace App\Livewire\Compagnie\Parc;

use App\Enums\StatutCare;
use App\Models\Compagnie\Care;
use App\Models\Parc\EntretienPlan;
use App\Services\Parc\EntretienService;
use App\Traits\ScopedToCompagnie;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Tout ce qui est à prévoir sur le parc, le plus pressé d'abord. */
#[Layout('layouts.compagnie-panel')]
class EntretienManager extends Component
{
    use ScopedToCompagnie;

    public string $recherche = '';

    public bool $tout = false;

    public function render(EntretienService $service)
    {
        $id = $this->compagnieId();
        $echeances = $service->echeances($id);
        $cares = Care::where('compagnie_id', $id)->orderBy('immatrculation')->get();

        return view('livewire.compagnie.parc.entretien-manager', [
            'echeances' => $this->filtrer($this->tout ? $echeances : $echeances->filter(fn (EntretienPlan $p): bool => $p->niveau() > 0),
                fn (EntretienPlan $p): string => $p->nom().' '.$p->care?->immatrculation.' '.$p->care?->numero),
            'nombre' => $echeances->count(),
            'documents' => $service->documentsAPrevoir($id),
            'enPanne' => $cares->where('statut', StatutCare::EnPanne),
            'sansSuivi' => $cares->whereNotIn('id', $echeances->pluck('care_id')),
            'sansCompteur' => $cares->whereNull('km_actuel')->whereIn('id', $echeances->whereNotNull('tous_les_km')->pluck('care_id')),
        ]);
    }

    private function filtrer(Collection $liste, callable $texte): Collection
    {
        $mots = preg_split('/\s+/', Str::ascii(mb_strtolower(trim($this->recherche))), -1, PREG_SPLIT_NO_EMPTY);

        return $liste->filter(fn ($l): bool => collect($mots)->every(fn (string $m): bool => str_contains(Str::ascii(mb_strtolower($texte($l))), $m)));
    }
}
