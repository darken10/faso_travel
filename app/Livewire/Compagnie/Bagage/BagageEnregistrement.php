<?php

namespace App\Livewire\Compagnie\Bagage;

use App\Exceptions\BagageException;
use App\Models\Finance\Caisse;
use App\Services\Bagage\BagageService;
use App\Traits\AutoriseLesActions;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Pesée des bagages d'un passager : billet, nombre, poids, supplément, puis reçu et étiquettes. */
#[Layout('layouts.compagnie-panel')]
class BagageEnregistrement extends Component
{
    use AutoriseLesActions;

    public string $recherche = '';

    public ?int $ticketId = null;

    /** @var list<string> Ce que sont les bagages, un par ligne. */
    public array $descriptions = [''];

    public string $poids = '';

    public function chercher(BagageService $service): void
    {
        $trouves = $service->chercherBillets(Auth::user(), $this->recherche);

        // Un billet scanné ou un nom unique ouvre directement le passager.
        if ($trouves->count() === 1) {
            $this->choisir($trouves->first()->id, $service);
        }
    }

    public function choisir(int $id, BagageService $service): void
    {
        $this->ticketId = $service->billet(Auth::user(), $id)?->id;
        $this->reset(['descriptions', 'poids']);
        $this->resetValidation();
    }

    public function changer(): void
    {
        $this->reset(['ticketId', 'recherche', 'descriptions', 'poids']);
    }

    public function ajouter(): void
    {
        if (count($this->descriptions) < BagageService::PIECES_MAX) {
            $this->descriptions[] = '';
        }
    }

    public function enlever(int $rang): void
    {
        if (count($this->descriptions) > 1) {
            unset($this->descriptions[$rang]);
            $this->descriptions = array_values($this->descriptions);
        }
    }

    /** `$annonce` est le supplément affiché sur le bouton. */
    public function enregistrer(BagageService $service, int $annonce)
    {
        $this->poids = str_replace(',', '.', trim($this->poids));
        $this->validate(
            ['poids' => 'required|numeric|min:0.1|max:999', 'descriptions' => 'required|array|min:1|max:'.BagageService::PIECES_MAX, 'descriptions.*' => 'nullable|string|max:120'],
            ['poids.required' => 'Indiquez le poids total.', 'numeric' => 'Indiquez un poids en kg.', 'min' => 'Ce poids est trop petit.', 'max' => 'Cette valeur est trop grande.'],
        );
        $ticket = $this->ticketId ? $service->billet(Auth::user(), $this->ticketId) : null;
        if (! $ticket) {
            $this->dispatch('toast', type: 'error', message: 'Ce billet n\'est plus valable.');

            return null;
        }
        $this->autoriser('embarquement.bagage.register', $ticket);

        try {
            $bagage = $service->enregistrer(Auth::user(), $ticket, $this->descriptions, (float) $this->poids, $annonce);
        } catch (BagageException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());

            return null;
        }

        session()->flash('success', $bagage->pieces()->count().' bagage(s) enregistré(s) pour '.$bagage->passager().($bagage->montant ? ', '.number_format($bagage->montant, 0, ',', ' ').' F encaissés.' : ', sans supplément.'));
        session()->flash('imprimer_bagage', $bagage->id);

        return $this->redirectRoute('panel.compagnie.bagages');
    }

    public function render(BagageService $service)
    {
        $user = Auth::user();
        $ticket = $this->ticketId ? $service->billet($user, $this->ticketId) : null;
        $saisi = str_replace(',', '.', trim($this->poids));
        $poids = is_numeric($saisi) && $saisi > 0 ? (float) $saisi : 0.0;

        return view('livewire.compagnie.bagage.bagage-enregistrement', [
            'ticket' => $ticket,
            'resultats' => $ticket ? collect() : $service->chercherBillets($user, $this->recherche),
            'tarif' => $ticket ? $service->supplement($ticket, (int) $user->compagnie_id, round($poids, 1)) : null,
            'pese' => $poids > 0,
            'caisseOuverte' => (bool) Caisse::sessionOuverte(),
        ]);
    }
}
