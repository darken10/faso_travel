<?php

namespace App\Livewire\Compagnie\Finance;

use App\Services\Finance\RentabiliteService;
use App\Traits\ScopedToCompagnie;
use Carbon\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Throwable;

/** Quels cars et quelles lignes rapportent vraiment, une fois les frais retirés. */
#[Layout('layouts.compagnie-panel')]
class Rentabilite extends Component
{
    use ScopedToCompagnie;

    #[Url]
    public string $du = '';

    #[Url]
    public string $au = '';

    /** lignes ou cars */
    #[Url]
    public string $vue = 'lignes';

    public function mount(): void
    {
        $this->du = $this->du ?: today()->startOfMonth()->toDateString();
        $this->au = $this->au ?: today()->toDateString();
    }

    public function raccourci(string $nom): void
    {
        [$this->du, $this->au] = match ($nom) {
            'mois_dernier' => [today()->subMonthNoOverflow()->startOfMonth()->toDateString(), today()->subMonthNoOverflow()->endOfMonth()->toDateString()],
            'trimestre' => [today()->subMonthsNoOverflow(3)->addDay()->toDateString(), today()->toDateString()],
            'annee' => [today()->startOfYear()->toDateString(), today()->toDateString()],
            default => [today()->startOfMonth()->toDateString(), today()->toDateString()],
        };
    }

    public function render(RentabiliteService $service)
    {
        $du = $this->date($this->du, today()->startOfMonth());
        $au = $this->date($this->au, today());
        $this->vue = $this->vue === 'cars' ? 'cars' : 'lignes';

        return view('livewire.compagnie.finance.rentabilite', [
            'r' => $service->periode($this->compagnieId(), $du->min($au)->startOfDay(), $du->max($au)->endOfDay()),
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
