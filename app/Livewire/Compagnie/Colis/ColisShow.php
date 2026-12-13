<?php

namespace App\Livewire\Compagnie\Colis;

use App\Exceptions\ColisException;
use App\Models\Colis\Colis;
use App\Services\Colis\ColisMessageService;
use App\Services\Colis\ColisPieceService;
use App\Services\Colis\ColisService;
use App\Traits\AutoriseLesActions;
use Closure;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts.compagnie-panel')]
class ColisShow extends Component
{
    use AutoriseLesActions;
    use WithFileUploads;

    private const PIECE_VIDE = [
        'type' => 'cnib', 'numero' => '', 'nom' => '', 'prenoms' => '', 'date_naissance' => '',
        'lieu_naissance' => '', 'date_delivrance' => '', 'date_expiration' => '',
    ];

    #[Locked]
    public int $colisId;

    public string $retire_par = '';

    public string $code_retrait = '';

    /** @var array<string, string> */
    public array $piece = self::PIECE_VIDE;

    public bool $saisirPiece = false;

    public $photo_recto = null;

    public $photo_verso = null;

    public bool $sansCode = false;

    public bool $showAnnulation = false;

    public string $motif = '';

    public function mount(string $colis): void
    {
        $this->colisId = $this->trouver((int) $colis)->id;
        $this->autoriser('colis.envoi.view', $this->trouver($this->colisId));
        $this->retire_par = $this->trouver($this->colisId)->destinataire_nom;
        // Le client a déjà donné son code à l'écran « Colis à retirer ».
        $this->code_retrait = (string) session('code_retrait', '');
    }

    public function remettre(ColisService $service, ColisPieceService $pieces): void
    {
        $numeroExige = $this->sansCode || $pieces->obligatoire((int) Auth::user()->compagnie_id);

        $this->validate([
            'retire_par' => 'required|string|max:100',
            'code_retrait' => $this->sansCode ? 'nullable' : 'required|digits:6',
            ...ColisPieceService::regles('piece'),
            ...($numeroExige ? ['piece.numero' => ['required', 'string', 'min:4', 'max:30']] : []),
            'photo_recto' => ColisPieceService::reglesPhoto(),
            'photo_verso' => ColisPieceService::reglesPhoto(),
        ], [
            'required' => 'Ce champ est obligatoire.',
            'digits' => 'Le code de retrait a six chiffres.',
            'min' => 'Ce numéro est trop court.',
            'before' => 'Cette date doit être passée.',
            'before_or_equal' => 'Cette date doit être passée.',
            'after' => 'L\'expiration doit suivre la délivrance.',
            'date_format' => 'Date invalide.',
            'mimes' => 'La photo doit être une image JPEG, PNG ou WebP.',
            'photo_recto.max' => 'Cette photo dépasse 8 Mo.',
            'photo_verso.max' => 'Cette photo dépasse 8 Mo.',
        ]);

        $remis = $this->agir('colis.envoi.deliver', fn (Colis $c) => $service->remettre(
            $c, Auth::user(), $this->retire_par,
            $this->sansCode ? null : $this->code_retrait,
            $this->piece,
        ), 'Colis remis.');

        if ($remis) {
            $this->enregistrerPhotos($pieces);
        }
    }

    public function retirerPhoto(string $face): void
    {
        abort_unless(in_array($face, ColisPieceService::FACES, true), 404);
        $this->{'photo_'.$face}?->delete();
        $this->reset('photo_'.$face);
    }

    /** Le colis est déjà remis : une photo refusée se signale, elle n'annule rien. */
    private function enregistrerPhotos(ColisPieceService $pieces): void
    {
        try {
            $pieces->ajouterPhotos($this->trouver($this->colisId), Auth::user(), $this->photo_recto, $this->photo_verso);
        } catch (ColisException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }

        // Livewire garde le fichier reçu en clair jusqu'au lendemain.
        $this->photo_recto?->delete();
        $this->photo_verso?->delete();
        $this->reset(['piece', 'photo_recto', 'photo_verso', 'saisirPiece']);
    }

    public function annuler(ColisService $service): void
    {
        $this->validate(['motif' => 'required|string|max:255'], ['required' => 'Indiquez le motif.']);

        if ($this->agir('colis.envoi.cancel', fn (Colis $c) => $service->annuler($c, Auth::user(), $this->motif), 'Envoi annulé. Rendez l\'argent à l\'expéditeur.')) {
            $this->showAnnulation = false;
        }
    }

    public function renvoyerMessages(ColisMessageService $messages): void
    {
        $colis = $this->trouver($this->colisId);
        $this->autoriser('colis.envoi.notify', $colis);
        $envoyes = $messages->relancer($colis);

        $this->dispatch('toast', type: $envoyes ? 'success' : 'error',
            message: $envoyes ? 'Messages transmis.' : 'Aucun message n\'est parti. Le motif est indiqué sur la page.');
    }

    /** @param Closure(Colis): Colis $action */
    private function agir(string $permission, Closure $action, string $succes): bool
    {
        $colis = $this->trouver($this->colisId);
        $this->autoriser($permission, $colis);

        try {
            $action($colis);
        } catch (ColisException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());

            return false;
        }

        $this->reset(['code_retrait', 'sansCode']);
        $this->dispatch('toast', type: 'success', message: $succes);

        return true;
    }

    private function trouver(int $id): Colis
    {
        return Colis::ofCompagnie((int) Auth::user()->compagnie_id)->findOrFail($id);
    }

    public function render()
    {
        $colis = $this->trouver($this->colisId)->load(['gareDepart.ville', 'gareArrivee.ville', 'gareActuelle', 'envoi.voyageInstance.care', 'tarif', 'user', 'evenements.user', 'evenements.gare', 'messages', 'piece']);
        $pieces = app(ColisPieceService::class);

        return view('livewire.compagnie.colis.colis-show', [
            'colis' => $colis,
            'pieceObligatoire' => $pieces->obligatoire((int) $colis->compagnie_id),
            'photoActive' => $pieces->photoActive((int) $colis->compagnie_id),
            'peutImprimer' => Auth::user()->hasPermission('colis.envoi.register', $colis),
            'peutRemettre' => Auth::user()->hasPermission('colis.envoi.deliver', $colis),
        ]);
    }
}
