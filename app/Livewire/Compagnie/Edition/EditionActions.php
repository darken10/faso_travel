<?php

namespace App\Livewire\Compagnie\Edition;

use App\Editions\ModeleEdition;
use App\Enums\TypeEdition;
use App\Exceptions\EditionException;
use App\Models\Edition\Edition;
use App\Models\Edition\Exemplaire;
use App\Models\User;
use App\Services\Edition\EditionService;
use App\Traits\AutoriseLesActions;
use Illuminate\Support\Facades\URL;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Impression et envoi de n'importe quel document, depuis n'importe quel écran.
 *
 * Présent une fois dans la page : les boutons des listes se contentent d'émettre un
 * événement. Le document demandé vient du navigateur, il est donc revérifié à chaque appel.
 */
class EditionActions extends Component
{
    use AutoriseLesActions;

    #[Locked]
    public ?string $type = null;

    /** @var array<string, mixed> */
    #[Locked]
    public array $parametres = [];

    /** '' | 'motif' | 'envoi' */
    public string $fenetre = '';

    public string $titre = '';

    public string $motif = '';

    public string $canal = 'email';

    public ?int $destinataireId = null;

    /** @param array<string, mixed> $parametres */
    #[On('edition-imprimer')]
    public function demanderImpression(string $type, array $parametres = []): void
    {
        $this->fermer();
        [$edition] = $this->charger($type, $parametres);

        if (app(EditionService::class)->prochainRang($edition) === Exemplaire::DUPLICATAS_MAX) {
            $this->fenetre = 'motif';

            return;
        }

        $this->imprimer();
    }

    public function imprimer(): void
    {
        $this->resetValidation();
        [$edition, $modele] = $this->charger($this->type, $this->parametres);

        try {
            $exemplaire = app(EditionService::class)->imprimer($edition, $modele, auth()->user(), $this->motif);
        } catch (EditionException $e) {
            $this->fenetre === 'motif'
                ? $this->addError('motif', $e->getMessage())
                : $this->dispatch('toast', type: 'error', message: $e->getMessage());

            return;
        }

        $this->reset();
        $this->dispatch('edition-prete', url: URL::temporarySignedRoute('panel.compagnie.editions.exemplaire', now()->addMinutes(5), $exemplaire, absolute: false));
        $this->dispatch('edition-sortie');
        $restants = Exemplaire::DUPLICATAS_MAX - $exemplaire->rang;
        $this->dispatch('toast', type: 'success', message: $exemplaire->mention().' prêt à imprimer. '.match ($restants) {
            0 => 'C\'était le dernier.',
            1 => 'Il reste 1 duplicata.',
            default => "Il reste {$restants} duplicatas.",
        });
    }

    /** @param array<string, mixed> $parametres */
    #[On('edition-envoyer')]
    public function demanderEnvoi(string $type, array $parametres = []): void
    {
        $this->fermer();
        [, $modele] = $this->charger($type, $parametres);
        $this->destinataireId = $modele->destinataires()->first(fn (User $u): bool => $u->id !== auth()->id())?->id ?? auth()->id();
        $this->fenetre = 'envoi';
    }

    public function envoyer(): void
    {
        $this->resetValidation();
        $this->validate(
            ['canal' => 'required|in:'.implode(',', array_keys(EditionService::CANAUX)), 'destinataireId' => 'required|integer'],
            ['destinataireId.required' => 'Choisissez un destinataire.'],
        );
        [$edition, $modele] = $this->charger($this->type, $this->parametres);
        $destinataire = $modele->destinataires()->firstWhere('id', $this->destinataireId);

        if ($destinataire === null) {
            $this->addError('destinataireId', 'Cette personne n\'a pas accès à ce document.');

            return;
        }

        try {
            app(EditionService::class)->envoyer($edition, $modele, $destinataire, $this->canal, auth()->user());
        } catch (EditionException $e) {
            $this->addError('envoi', $e->getMessage());

            return;
        }

        $this->reset();
        $this->dispatch('edition-sortie');
        $this->dispatch('toast', type: 'success', message: 'Document envoyé à '.$destinataire->name.'.');
    }

    public function fermer(): void
    {
        $this->reset();
        $this->resetValidation();
    }

    public function render()
    {
        $destinataires = collect();

        if ($this->fenetre === 'envoi') {
            [, $modele] = $this->charger($this->type, $this->parametres);
            $destinataires = $modele->destinataires();
        }

        return view('livewire.compagnie.edition.edition-actions', [
            'destinataires' => $destinataires,
            'whatsApp' => app(EditionService::class)->whatsAppDisponible(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $parametres
     * @return array{0: Edition, 1: ModeleEdition}
     */
    private function charger(?string $type, array $parametres): array
    {
        $type = TypeEdition::tryFrom((string) $type) ?? abort(404);
        $service = app(EditionService::class);
        $modele = $service->modele($type, $parametres, auth()->user()->compagnie);
        $this->autoriser($modele->permissionImprimer(), $modele->sujet());

        $edition = $service->enregistrer($modele);
        $this->type = $type->value;
        $this->parametres = $modele->parametres();
        $this->titre = $edition->titre.' '.$edition->reference;

        return [$edition, $modele];
    }
}
