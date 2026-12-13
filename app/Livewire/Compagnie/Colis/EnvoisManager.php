<?php

namespace App\Livewire\Compagnie\Colis;

use App\Exceptions\ColisException;
use App\Enums\StatutColis;
use App\Models\Colis\Colis;
use App\Models\Colis\ColisEnvoi;
use App\Models\Compagnie\Gare;
use App\Models\Voyage\VoyageInstance;
use App\Services\Colis\ColisEnvoiService;
use App\Traits\AutoriseLesActions;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

/** Sorties et arrivées de colis : deux listes d'envois, vues de la gare qui charge ou de celle qui décharge. */
#[Layout('layouts.compagnie-panel')]
class EnvoisManager extends Component
{
    use AutoriseLesActions;
    use WithPagination;

    #[Locked]
    public bool $arrivees = false;

    public bool $formulaire = false;

    public string $gare_depart_id = '';

    public string $gare_arrivee_id = '';

    /** Identifiant d'un départ, ou 'autre' pour un camion. */
    public string $transport = '';

    public string $vehicule = '';

    public string $code = '';

    public function mount(): void
    {
        $this->arrivees = request()->routeIs('panel.compagnie.colis.arrivees');
    }

    public function ouvrirFormulaire(?int $versGareId = null): void
    {
        $this->reset(['transport', 'vehicule']);
        $this->resetValidation();
        $this->gare_depart_id = $this->gare_depart_id ?: (string) (Auth::user()->garePrincipale()?->id ?? '');
        $this->gare_arrivee_id = (string) ($versGareId ?? '');
        $this->formulaire = true;
    }

    public function updated(string $champ): void
    {
        if (in_array($champ, ['gare_depart_id', 'gare_arrivee_id'], true)) {
            $this->transport = '';
        }
    }

    public function creerSortie(ColisEnvoiService $service)
    {
        $this->autoriser('colis.envoi.load');
        $this->validate([
            'gare_depart_id' => 'required|integer',
            'gare_arrivee_id' => 'required|integer|different:gare_depart_id',
            'transport' => 'required|string',
            'vehicule' => 'required_if:transport,autre|nullable|string|max:60',
        ], ['required' => 'Ce champ est obligatoire.', 'required_if' => 'Indiquez le véhicule.', 'different' => 'Choisissez une autre gare.']);

        try {
            $envoi = $service->ouvrir(Auth::user(), (int) $this->gare_depart_id, (int) $this->gare_arrivee_id,
                $this->transport === 'autre' ? null : VoyageInstance::ofCompagnie((int) Auth::user()->compagnie_id)->findOrFail($this->transport),
                $this->transport === 'autre' ? $this->vehicule : null);
        } catch (ColisException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());

            return null;
        }

        return $this->redirectRoute('panel.compagnie.colis.envoi', $envoi);
    }

    /** Colis trouvé dans un camion sans envoi annoncé. */
    public function pointer(ColisEnvoiService $service): void
    {
        $this->autoriser('colis.envoi.load');
        $colis = Colis::ofCompagnie((int) Auth::user()->compagnie_id)->where('code', Colis::lireCode($this->code))->first();
        $gareId = Auth::user()->garePrincipale()?->id ?? $colis?->gare_arrivee_id;

        try {
            $colis = $service->recevoir($colis ?? throw new ColisException('Aucun colis ne porte ce code.'), (int) $gareId, Auth::user());
            $this->dispatch('toast', type: $colis->statut === StatutColis::Arrive ? 'success' : 'error', message: $colis->statut === StatutColis::Arrive
                ? 'Colis '.$colis->codeLisible().' arrivé.' : 'Ce colis n\'est pas à destination : il doit continuer vers '.$colis->gareArrivee?->name.'.');
        } catch (ColisException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->code = '';
    }

    public function render()
    {
        $user = Auth::user();
        $compagnieId = (int) $user->compagnie_id;
        $gares = $user->gareIds();
        $dansMesGares = fn (string $colonne) => fn ($q) => $q->whereIn($colonne, $gares);

        $envois = ColisEnvoi::ofCompagnie($compagnieId)
            ->when($gares !== [], $dansMesGares($this->arrivees ? 'gare_arrivee_id' : 'gare_depart_id'))
            // Une sortie encore vide n'intéresse pas la gare d'arrivée.
            ->when($this->arrivees, fn ($q) => $q->whereHas('lignes'))
            ->avecCompteurs()->with(['gareDepart.ville', 'gareArrivee.ville', 'voyageInstance.care'])
            ->orderByRaw("statut = 'pointe'")->latest('id')->paginate(20);

        $enAttente = $this->arrivees ? collect() : Colis::ofCompagnie($compagnieId)->whereIn('statut', StatutColis::aExpedier())
            ->when($gares !== [], $dansMesGares('gare_actuelle_id'))->with('gareArrivee.ville')->get()
            ->groupBy('gare_arrivee_id')->map(fn ($c): array => ['gare' => $c->first()->gareArrivee, 'total' => $c->count()])->sortByDesc('total');

        $listeGares = $this->formulaire ? Gare::with('ville')->orderBy('name')->get()->keyBy('id') : collect();
        $de = $listeGares->get((int) $this->gare_depart_id);
        $a = $listeGares->get((int) $this->gare_arrivee_id);

        return view('livewire.compagnie.colis.envois-manager', [
            'envois' => $envois,
            'enAttente' => $enAttente,
            'gares' => $listeGares,
            'departsPossibles' => $gares === [] ? $listeGares : $listeGares->only($gares),
            'cars' => $de && $a ? app(ColisEnvoiService::class)->cars($compagnieId, $de, $a) : collect(),
            'peutScanner' => $user->peutOuObserve('colis.envoi.load'),
        ]);
    }
}
