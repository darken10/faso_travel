<?php

namespace App\Livewire\Compagnie\Caisse;

use App\Enums\StatutCaisse;
use App\Models\Compagnie\Gare;
use App\Models\Finance\Caisse;
use App\Support\Montant;
use App\Traits\AutoriseLesActions;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.compagnie-panel')]
class GestionCaisse extends Component
{
    use AutoriseLesActions;

    // Ouverture form
    public int $montant_ouverture = 0;

    public string $note_ouverture = '';

    public ?int $gare_id = null;

    // Fermeture form
    public ?int $montant_fermeture = null;

    public string $note_fermeture = '';

    public string $motif_ecart = '';

    /** @var array<int|string, int|string|null> coupure => nombre */
    public array $billetage = [];

    public function mount(): void
    {
        $this->gare_id = Auth::user()->garePrincipale()?->id;
        $this->billetage = array_fill_keys(Caisse::COUPURES, null);
    }

    public function ouvrirCaisse(): void
    {
        $this->autoriser('caisse.session.open');
        $this->validate([
            'montant_ouverture' => 'required|integer|min:0',
            'note_ouverture' => 'nullable|string|max:500',
        ]);
        $gares = Auth::user()->gareIds();
        if (count($gares) > 1 && ! in_array((int) $this->gare_id, $gares, true)) {
            $this->addError('gare_id', 'Choisissez la gare où vous tenez la caisse.');

            return;
        }

        $existing = Caisse::sessionOuverte();
        if ($existing) {
            $this->dispatch('toast', type: 'error', message: 'Vous avez déjà une caisse ouverte. Fermez-la d\'abord.');

            return;
        }

        $compagnieId = Auth::user()->compagnie_id;
        if (! $compagnieId) {
            $this->dispatch('toast', type: 'error', message: 'Votre compte n\'est pas associé à une compagnie.');

            return;
        }

        Caisse::create([
            'user_id' => Auth::id(),
            'compagnie_id' => $compagnieId,
            'gare_id' => count($gares) > 1 ? (int) $this->gare_id : ($gares[0] ?? null),
            'montant_ouverture' => $this->montant_ouverture,
            'statut' => StatutCaisse::Ouverte->value,
            'opened_at' => now(),
            'note_ouverture' => $this->note_ouverture ?: null,
        ]);

        $this->montant_ouverture = 0;
        $this->note_ouverture = '';
        $this->dispatch('toast', type: 'success', message: 'Caisse ouverte. Vous pouvez servir les clients.');
    }

    public function fermerCaisse(): void
    {
        $this->autoriser('caisse.session.close');
        $this->validate([
            'montant_fermeture' => 'required|integer|min:0',
            'note_fermeture' => 'nullable|string|max:500',
            'motif_ecart' => 'nullable|string|max:1000',
            'billetage' => 'array:'.implode(',', Caisse::COUPURES),
            'billetage.*' => 'nullable|integer|min:0|max:100000',
        ], array_fill_keys(['billetage.*.integer', 'billetage.*.min', 'billetage.*.max'], 'Indiquez un nombre de billets ou de pièces.'));

        $billetage = array_filter(array_map('intval', $this->billetage));
        if ($billetage !== [] && Caisse::totalBilletage($billetage) !== $this->montant_fermeture) {
            $this->addError('montant_fermeture', 'Le billetage donne '.Montant::fcfa(Caisse::totalBilletage($billetage)).'. Corrigez l\'un ou l\'autre.');

            return;
        }

        $caisse = Caisse::sessionOuverte();
        if (! $caisse) {
            $this->dispatch('toast', type: 'error', message: 'Aucune caisse ouverte à fermer.');

            return;
        }

        $attendu = $caisse->calculerMontantAttendu();
        if ($this->montant_fermeture !== $attendu && mb_strlen(trim($this->motif_ecart)) < 5) {
            $this->addError('motif_ecart', 'Écart de '.Montant::ecart($this->montant_fermeture - $attendu).' : expliquez-le avant de fermer.');

            return;
        }

        $caisse->update([
            'montant_fermeture' => $this->montant_fermeture,
            'montant_attendu' => $attendu,
            'billetage' => $billetage ?: null,
            'motif_ecart' => $this->montant_fermeture === $attendu ? null : trim($this->motif_ecart),
            'statut' => StatutCaisse::Fermee->value,
            'closed_at' => now(),
            'note_fermeture' => $this->note_fermeture ?: null,
        ]);

        session()->flash('caisse-fermee', true);
        $this->redirectRoute('panel.compagnie.caisse.detail', $caisse);
    }

    public function render()
    {
        $caisse = Caisse::sessionOuverte();

        $stats = [];
        if ($caisse) {
            $totalVentes = $caisse->totalVentes();
            $stats = [
                'total_ventes' => $totalVentes,
                'nombre_tickets' => $caisse->nombreTickets(),
                'colis' => $caisse->evenementsColis()->selectRaw('statut, COUNT(*) as n')->groupBy('statut')->pluck('n', 'statut')->all(),
                'par_nature' => $caisse->totauxParNature(),
                'total_sorties' => $caisse->totalSorties(),
                'montant_ouverture' => $caisse->montant_ouverture,
                'montant_courant' => $caisse->calculerMontantAttendu(),
            ];
        }

        return view('livewire.compagnie.caisse.gestion-caisse', [...compact('caisse', 'stats'),
            'gares' => $caisse ? collect() : Auth::user()->gares()->withoutGlobalScopes()->with('ville')->get()->sortBy(fn (Gare $g): string => $g->ville?->name.$g->name),
            'aVerser' => $caisse ? null : Caisse::where('user_id', Auth::id())->where('statut', StatutCaisse::Fermee)->where('closed_at', '>=', now()->subDays(30))
                ->whereDoesntHave('bordereauVersement')->latest('closed_at')->first(),
        ]);
    }
}
