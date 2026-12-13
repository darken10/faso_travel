<?php

namespace App\Livewire\Compagnie\Colis;

use App\Enums\TypePiece;
use App\Exceptions\ColisException;
use App\Models\Colis\ColisTarif;
use App\Models\Compagnie\Gare;
use App\Models\Finance\Caisse;
use App\Services\Colis\ColisClientService;
use App\Services\Colis\ColisService;
use App\Services\Colis\ColisTarifService;
use App\Traits\AutoriseLesActions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Dépôt d'un colis au guichet : saisie, prix, encaissement, puis impression des deux tickets. */
#[Layout('layouts.compagnie-panel')]
class ColisEnregistrement extends Component
{
    use AutoriseLesActions;

    public string $gare_depart_id = '';

    public string $gare_arrivee_id = '';

    public string $expediteur_nom = '';

    public string $expediteur_telephone = '';

    public string $expediteur_piece_type = 'cnib';

    public string $expediteur_piece_numero = '';

    public string $destinataire_nom = '';

    public string $destinataire_telephone = '';

    public string $colis_tarif_id = '';

    public string $description = '';

    public string $poids = '';

    public string $valeur_declaree = '';

    public string $montant = '';

    public function mount(): void
    {
        $this->gare_depart_id = (string) (Auth::user()->garePrincipale()?->id ?? '');
    }

    /** Un client déjà venu : son nom et sa pièce se remplissent. Ce que l'agent a déjà saisi reste. */
    public function updatedExpediteurTelephone(ColisClientService $clients): void
    {
        $client = $clients->expediteur(Auth::user(), $this->expediteur_telephone);

        if ($client && trim($this->expediteur_nom) === '') {
            $this->expediteur_nom = $client['nom'];
            if ($client['piece_numero'] && trim($this->expediteur_piece_numero) === '') {
                $this->expediteur_piece_type = $client['piece_type'];
                $this->expediteur_piece_numero = $client['piece_numero'];
            }
        }
    }

    public function updatedDestinataireTelephone(ColisClientService $clients): void
    {
        if (trim($this->destinataire_nom) === '') {
            $this->destinataire_nom = (string) $clients->nomDestinataire(Auth::user(), $this->destinataire_telephone);
        }
    }

    public function choisirDestinataire(int $rang, ColisClientService $clients): void
    {
        $choix = $clients->destinatairesHabituels(Auth::user(), $this->expediteur_telephone)->get($rang);

        if ($choix) {
            $this->destinataire_nom = $choix['nom'];
            $this->destinataire_telephone = $choix['telephone'];
            if ((string) $choix['gare_id'] !== $this->gare_depart_id) {
                $this->gare_arrivee_id = (string) $choix['gare_id'];
            }
        }
    }

    /** @return array<string, mixed> */
    protected function rules(): array
    {
        $compagnieId = (int) Auth::user()->compagnie_id;
        $tarifs = app(ColisTarifService::class);
        $aDesTarifs = $this->tarifs()->isNotEmpty();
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
            'expediteur_piece_type' => [Rule::enum(TypePiece::class)],
            'expediteur_piece_numero' => [$tarifs->pieceExpediteurObligatoire($compagnieId) ? 'required' : 'nullable', 'string', 'min:4', 'max:30'],
            'destinataire_nom' => 'required|string|max:100',
            'destinataire_telephone' => $telephone,
            'colis_tarif_id' => [$aDesTarifs ? 'required' : 'nullable', 'integer'],
            'description' => 'required|string|max:1000',
            'poids' => 'nullable|numeric|min:0.1|max:9999',
            'valeur_declaree' => 'required|integer|min:1|max:100000000',
            'montant' => [$aDesTarifs ? 'nullable' : 'required', 'integer', 'min:1', 'max:10000000'],
        ];
    }

    /** @return array<string, string> */
    protected function messages(): array
    {
        return [
            'required' => 'Ce champ est obligatoire.',
            'gare_arrivee_id.different' => 'Choisissez une autre gare que celle de départ.',
            'integer' => 'Indiquez un nombre entier.',
            'expediteur_piece_numero.min' => 'Ce numéro est trop court.',
            'min' => 'Cette valeur est trop petite.',
            'max' => 'Cette valeur est trop grande.',
        ];
    }

    public function enregistrer(ColisService $service)
    {
        $this->autoriser('colis.envoi.register');
        $donnees = $this->validate();
        $entier = fn (string $cle): ?int => $donnees[$cle] === '' || $donnees[$cle] === null ? null : (int) $donnees[$cle];

        try {
            $colis = $service->enregistrer(Auth::user(), [
                ...$donnees,
                'gare_depart_id' => (int) $donnees['gare_depart_id'],
                'gare_arrivee_id' => (int) $donnees['gare_arrivee_id'],
                'colis_tarif_id' => $entier('colis_tarif_id'),
                'montant' => $entier('montant'),
                'poids' => $donnees['poids'] === '' ? null : (float) $donnees['poids'],
                'valeur_declaree' => (int) $donnees['valeur_declaree'],
            ]);
        } catch (ColisException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());

            return null;
        }

        session()->flash('success', 'Colis enregistré, '.number_format($colis->montant, 0, ',', ' ').' F encaissés.');
        session()->flash('imprimer_colis', true);

        return $this->redirectRoute('panel.compagnie.colis.show', $colis);
    }

    private function tarifs()
    {
        return ColisTarif::ofCompagnie((int) Auth::user()->compagnie_id)->where('actif', true)->orderBy('nom')->get();
    }

    public function render()
    {
        $service = app(ColisTarifService::class);
        $compagnieId = (int) Auth::user()->compagnie_id;
        $tarifs = $this->tarifs();
        $tarif = $tarifs->firstWhere('id', (int) $this->colis_tarif_id);
        $valeur = ctype_digit($this->valeur_declaree) ? (int) $this->valeur_declaree : 0;

        return view('livewire.compagnie.colis.colis-enregistrement', [
            'tarifs' => $tarifs,
            'habituels' => app(ColisClientService::class)->destinatairesHabituels(Auth::user(), $this->expediteur_telephone),
            'prix' => $tarif && $valeur > 0 ? $service->prix($tarif, $valeur) : null,
            'auPourcentage' => $tarif && $service->auPourcentage($tarif, $valeur),
            'regle' => $service->regle($compagnieId),
            'prixLibre' => $service->prixLibre($compagnieId),
            'pieceObligatoire' => $service->pieceExpediteurObligatoire($compagnieId),
            'caisseOuverte' => (bool) Caisse::sessionOuverte(),
            'villes' => Gare::with('ville')->orderBy('name')->get()->groupBy(fn (Gare $g): string => $g->ville?->name ?? 'Sans ville')->sortKeys(),
        ]);
    }
}
