<?php

namespace App\Livewire\Compagnie\Colis;

use App\Enums\StatutColis;
use App\Enums\StatutEnvoiColis;
use App\Exceptions\ColisException;
use App\Models\Colis\Colis;
use App\Models\Colis\ColisEnvoi;
use App\Services\Colis\ColisEnvoiService;
use App\Traits\AutoriseLesActions;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Liste d'un envoi, suivie en direct pendant que l'agent scanne avec son téléphone.
 * Le champ de saisie accepte aussi une douchette USB ou un code tapé à la main.
 */
#[Layout('layouts.compagnie-panel')]
class EnvoiShow extends Component
{
    use AutoriseLesActions;

    #[Locked]
    public int $envoiId;

    public string $code = '';

    /** Colis qui va plus loin que cet envoi, en attente de confirmation. */
    public string $correspondance = '';

    public string $question = '';

    public bool $confirmerFin = false;

    public function mount(int $envoi): void
    {
        $this->envoiId = $envoi;
        $this->autoriser('colis.envoi.view', $this->envoi());
    }

    private function envoi(): ColisEnvoi
    {
        return ColisEnvoi::ofCompagnie((int) Auth::user()->compagnie_id)->avecCompteurs()->findOrFail($this->envoiId);
    }

    private function colis(string $code): Colis
    {
        return Colis::ofCompagnie((int) Auth::user()->compagnie_id)->where('code', Colis::lireCode($code))->first()
            ?? throw new ColisException('Aucun colis ne porte ce code.');
    }

    public function scanner(ColisEnvoiService $service, bool $passerParIci = false): void
    {
        $envoi = $this->envoi();
        $this->autoriser('colis.envoi.load', $envoi);
        $code = $passerParIci ? $this->correspondance : $this->code;
        $this->reset(['code', 'correspondance', 'question']);

        if (trim($code) === '') {
            return;
        }

        try {
            $colis = $this->colis($code);

            if ($this->auDepart($envoi)) {
                $service->charger($envoi, $colis, Auth::user(), $passerParIci);
                $this->dispatch('toast', type: 'success', message: 'Colis '.$colis->codeLisible().' chargé.');

                return;
            }

            $colis = $service->recevoir($colis, $envoi->gare_arrivee_id, Auth::user());
            $aDestination = $colis->statut === StatutColis::Arrive;
            $this->dispatch('toast', type: $aDestination ? 'success' : 'error', message: $aDestination ? 'Colis '.$colis->codeLisible().' arrivé.'
                : 'Ce colis n\'est pas à destination : il doit continuer vers '.$colis->gareArrivee?->name.'.');
        } catch (ColisException $e) {
            if ($e->raison === ColisException::AUTRE_DESTINATION) {
                $this->correspondance = Colis::lireCode($code);
                $this->question = $e->getMessage();

                return;
            }
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
    }

    public function retirer(ColisEnvoiService $service, int $colisId): void
    {
        $envoi = $this->envoi();
        $this->autoriser('colis.envoi.load', $envoi);
        $this->agir(fn () => $service->retirer($envoi, Colis::ofCompagnie((int) Auth::user()->compagnie_id)->findOrFail($colisId), Auth::user()), 'Colis retiré de la sortie.');
    }

    public function terminer(ColisEnvoiService $service): void
    {
        $envoi = $this->envoi();
        $this->autoriser('colis.envoi.load', $envoi);
        $this->confirmerFin = false;

        $this->auDepart($envoi)
            ? $this->agir(fn () => $service->terminerSortie($envoi, Auth::user()), 'Sortie terminée. La gare d\'arrivée la voit dans ses arrivées.')
            : $this->agir(fn () => $service->terminerArrivee($envoi, Auth::user()), 'Arrivée pointée.');
    }

    private function agir(callable $action, string $succes): void
    {
        try {
            $action();
            $this->dispatch('toast', type: 'success', message: $succes);
        } catch (ColisException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
    }

    /** Un compte du siège agit au départ tant que la sortie est ouverte, à l'arrivée ensuite. */
    private function auDepart(ColisEnvoi $envoi): bool
    {
        $user = Auth::user();

        return $envoi->statut === StatutEnvoiColis::Ouvert && ($user->gareIds() === [] || $user->estAffecteALaGare($envoi->gare_depart_id));
    }

    public function render()
    {
        $envoi = $this->envoi()->load(['gareDepart.ville', 'gareArrivee.ville', 'voyageInstance.care', 'ouvertPar', 'pointePar', 'lignes.colis.gareArrivee.ville']);
        $user = Auth::user();
        $auDepart = $this->auDepart($envoi);
        $aLArrivee = ! $auDepart && $envoi->statut !== StatutEnvoiColis::Pointe && ($user->gareIds() === [] || $user->estAffecteALaGare($envoi->gare_arrivee_id));

        return view('livewire.compagnie.colis.envoi-show', [
            'envoi' => $envoi,
            'auDepart' => $auDepart,
            'peutScanner' => ($auDepart || $aLArrivee) && $user->peutOuObserve('colis.envoi.load', $envoi),
            'restants' => $envoi->lignes_count - $envoi->recus_count,
        ]);
    }
}
