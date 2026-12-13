<?php

namespace App\Livewire\Compagnie\Caisse;

use App\Enums\StatutCaisse;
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

    // Fermeture form
    public int $montant_fermeture = 0;

    public string $note_fermeture = '';

    public string $motif_ecart = '';

    public function ouvrirCaisse(): void
    {
        $this->autoriser('caisse.session.open');
        $this->validate([
            'montant_ouverture' => 'required|integer|min:0',
            'note_ouverture' => 'nullable|string|max:500',
        ]);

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
            'montant_ouverture' => $this->montant_ouverture,
            'statut' => StatutCaisse::Ouverte->value,
            'opened_at' => now(),
            'note_ouverture' => $this->note_ouverture ?: null,
        ]);

        $this->montant_ouverture = 0;
        $this->note_ouverture = '';
        $this->dispatch('toast', type: 'success', message: 'Caisse ouverte ! Vous pouvez commencer les ventes.');
    }

    public function fermerCaisse(): void
    {
        $this->autoriser('caisse.session.close');
        $this->validate([
            'montant_fermeture' => 'required|integer|min:0',
            'note_fermeture' => 'nullable|string|max:500',
            'motif_ecart' => 'nullable|string|max:1000',
        ]);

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
            'motif_ecart' => $this->montant_fermeture === $attendu ? null : trim($this->motif_ecart),
            'statut' => StatutCaisse::Fermee->value,
            'closed_at' => now(),
            'note_fermeture' => $this->note_fermeture ?: null,
        ]);

        $this->montant_fermeture = 0;
        $this->note_fermeture = '';
        $this->motif_ecart = '';
        $this->dispatch('toast', type: 'success', message: 'Caisse fermée avec succès.');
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
                'nombre_colis' => $caisse->nombreColis(),
                'total_colis' => $caisse->totalColis(),
                'montant_ouverture' => $caisse->montant_ouverture,
                'montant_courant' => $caisse->montant_ouverture + $totalVentes,
            ];
        }

        return view('livewire.compagnie.caisse.gestion-caisse', compact('caisse', 'stats'));
    }
}
