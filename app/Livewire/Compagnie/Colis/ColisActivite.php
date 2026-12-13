<?php

namespace App\Livewire\Compagnie\Colis;

use App\Models\Compagnie\Gare;
use App\Services\Colis\ColisActiviteService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Throwable;

/** Combien de colis, combien d'argent, et où ça coince. */
#[Layout('layouts.compagnie-panel')]
class ColisActivite extends Component
{
    #[Url]
    public string $du = '';

    #[Url]
    public string $au = '';

    #[Url]
    public string $gare = '';

    public function mount(): void
    {
        $this->du = $this->du ?: today()->startOfMonth()->toDateString();
        $this->au = $this->au ?: today()->toDateString();
    }

    public function raccourci(string $nom): void
    {
        [$this->du, $this->au] = match ($nom) {
            'semaine' => [today()->subDays(6)->toDateString(), today()->toDateString()],
            'mois_dernier' => [today()->subMonthNoOverflow()->startOfMonth()->toDateString(), today()->subMonthNoOverflow()->endOfMonth()->toDateString()],
            'annee' => [today()->startOfYear()->toDateString(), today()->toDateString()],
            default => [today()->startOfMonth()->toDateString(), today()->toDateString()],
        };
    }

    public function render(ColisActiviteService $activite)
    {
        $user = Auth::user();
        // La portée « gare » ne montre que ses gares, même si l'adresse de la page en demande une autre.
        $permises = $user->porteePour('colis.statistique.view') === 'gare' ? ($user->gareIds() ?: [0]) : [];
        $choisie = (int) $this->gare;
        $gares = $choisie && ($permises === [] || in_array($choisie, $permises, true)) ? [$choisie] : $permises;

        $du = $this->date($this->du, today()->startOfMonth());
        $au = $this->date($this->au, today());

        return view('livewire.compagnie.colis.colis-activite', [
            'a' => $activite->periode((int) $user->compagnie_id, $gares, $du->min($au)->startOfDay(), $du->max($au)->endOfDay()),
            'villes' => Gare::with('ville')->when($permises !== [], fn ($q) => $q->whereIn('gares.id', $permises))->orderBy('name')->get()
                ->groupBy(fn (Gare $g): string => $g->ville?->name ?? 'Sans ville')->sortKeys(),
        ]);
    }

    private function date(string $saisie, Carbon $defaut): Carbon
    {
        try {
            return $saisie === '' ? $defaut : Carbon::createFromFormat('!Y-m-d', $saisie);
        } catch (Throwable) {
            return $defaut;
        }
    }
}
