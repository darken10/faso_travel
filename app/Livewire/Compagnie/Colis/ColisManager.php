<?php

namespace App\Livewire\Compagnie\Colis;

use App\Enums\StatutColis;
use App\Exceptions\ColisException;
use App\Helper\Telephone;
use App\Models\Colis\Colis;
use App\Models\Compagnie\Gare;
use App\Models\Finance\Caisse;
use App\Services\Colis\ColisService;
use App\Traits\AutoriseLesActions;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.compagnie-panel')]
class ColisManager extends Component
{
    use AutoriseLesActions;
    use WithPagination;

    private const CHAMPS = [
        'gare_arrivee_id', 'expediteur_nom', 'expediteur_telephone', 'destinataire_nom', 'destinataire_telephone',
        'description', 'poids', 'valeur_declaree', 'montant',
    ];

    public string $search = '';

    /** Vide, ou une valeur de StatutColis. */
    #[Url]
    public string $statut = '';

    public bool $showModal = false;

    public string $gare_depart_id = '';

    public string $gare_arrivee_id = '';

    public string $expediteur_nom = '';

    public string $expediteur_telephone = '';

    public string $destinataire_nom = '';

    public string $destinataire_telephone = '';

    public string $description = '';

    public string $poids = '';

    public string $valeur_declaree = '';

    public string $montant = '';

    protected function rules(): array
    {
        $telephone = ['required', 'string', 'max:25', function (string $attribut, mixed $valeur, callable $echec): void {
            if (strlen(preg_replace('/\D/', '', (string) $valeur)) < 8) {
                $echec('Ce numéro est incomplet.');
            }
        }];

        return [
            'gare_depart_id' => 'required|integer',
            'gare_arrivee_id' => 'required|integer|different:gare_depart_id',
            'expediteur_nom' => 'required|string|max:100',
            'expediteur_telephone' => $telephone,
            'destinataire_nom' => 'required|string|max:100',
            'destinataire_telephone' => $telephone,
            'description' => 'required|string|max:255',
            'poids' => 'nullable|numeric|min:0.1|max:999',
            'valeur_declaree' => 'nullable|integer|min:0|max:100000000',
            'montant' => 'required|integer|min:1|max:10000000',
        ];
    }

    protected function messages(): array
    {
        return [
            'required' => 'Ce champ est obligatoire.',
            'gare_arrivee_id.different' => 'Choisissez une autre gare que celle de départ.',
        ];
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatut(): void
    {
        $this->resetPage();
    }

    public function openCreate(): void
    {
        $this->autoriser('colis.envoi.register');

        if (! Caisse::sessionOuverte()) {
            $this->dispatch('toast', type: 'error', message: 'Ouvrez votre caisse avant d\'enregistrer un colis.');

            return;
        }

        $this->reset(self::CHAMPS);
        $this->resetValidation();
        $this->gare_depart_id = (string) (Auth::user()->garePrincipale()?->id ?? '');
        $this->showModal = true;
    }

    public function save(ColisService $service)
    {
        $this->autoriser('colis.envoi.register');
        $donnees = $this->validate();

        try {
            $colis = $service->enregistrer(Auth::user(), [
                ...$donnees,
                'gare_depart_id' => (int) $donnees['gare_depart_id'],
                'gare_arrivee_id' => (int) $donnees['gare_arrivee_id'],
                'montant' => (int) $donnees['montant'],
                'poids' => $donnees['poids'] === '' ? null : (float) $donnees['poids'],
                'valeur_declaree' => $donnees['valeur_declaree'] === '' ? null : (int) $donnees['valeur_declaree'],
            ]);
        } catch (ColisException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());

            return null;
        }

        session()->flash('success', 'Colis enregistré. Imprimez le reçu et l\'étiquette.');

        return $this->redirectRoute('panel.compagnie.colis.show', $colis);
    }

    public function render()
    {
        $compagnieId = (int) Auth::user()->compagnie_id;
        $recherche = trim($this->search);

        $base = Colis::ofCompagnie($compagnieId);
        // La portée « gare » d'un agent s'applique aussi à la liste.
        if ((Auth::user()->permissionsEffectives()['colis.envoi.view'] ?? null) === 'gare') {
            $gares = Auth::user()->gareIds();
            $base->where(fn ($q) => $q->whereIn('gare_depart_id', $gares)->orWhereIn('gare_arrivee_id', $gares));
        }

        $compteurs = (clone $base)->toBase()->selectRaw('statut, count(*) as total')->groupBy('statut')->pluck('total', 'statut');

        $colis = (clone $base)
            ->with(['gareDepart.ville', 'gareArrivee.ville'])
            ->when(StatutColis::tryFrom($this->statut), fn ($q, $statut) => $q->where('statut', $statut))
            ->when($recherche !== '', function ($q) use ($recherche): void {
                $chiffres = preg_replace('/\D/', '', $recherche);
                $q->where(fn ($q) => $q->where('code', 'like', '%'.Colis::lireCode($recherche).'%')
                    ->orWhere('expediteur_nom', 'like', "%{$recherche}%")
                    ->orWhere('destinataire_nom', 'like', "%{$recherche}%")
                    ->when(strlen($chiffres) >= 4, fn ($q) => $q
                        ->orWhere('expediteur_telephone', 'like', "%{$chiffres}%")
                        ->orWhere('destinataire_telephone', 'like', "%{$chiffres}%")));
            })
            ->latest('id')
            ->paginate(20);

        return view('livewire.compagnie.colis.colis-manager', [
            'colis' => $colis,
            'compteurs' => $compteurs,
            'gares' => $this->showModal ? Gare::with('ville')->orderBy('name')->get() : collect(),
            'telephone' => fn (?string $n): string => Telephone::afficher($n),
        ]);
    }
}
