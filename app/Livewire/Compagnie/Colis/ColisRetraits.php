<?php

namespace App\Livewire\Compagnie\Colis;

use App\Enums\StatutColis;
use App\Models\Colis\Colis;
use App\Services\Colis\ColisGardeService;
use App\Services\Colis\ColisMessageService;
use App\Traits\AutoriseLesActions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

/** Colis arrivés dans ma gare : prévenir les clients en une fois, puis remettre contre le code. */
#[Layout('layouts.compagnie-panel')]
class ColisRetraits extends Component
{
    use AutoriseLesActions;
    use WithPagination;

    private const ESSAIS = 10;

    public string $search = '';

    /** Ceux qui attendent depuis le plus longtemps d'abord. */
    public bool $anciens = false;

    public bool $destinataires = true;

    public bool $expediteurs = false;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    /** Six chiffres : c'est le code que présente le client. Il ouvre directement son colis. */
    public function chercher()
    {
        $saisie = preg_replace('/\s+/', '', $this->search);
        $trouve = null;

        if (preg_match('/^\d{6}$/', $saisie)) {
            // Chercher par code reviendrait à le deviner : les échecs sont comptés par compte.
            $cle = 'colis-recherche-retrait:'.Auth::id();
            if (RateLimiter::tooManyAttempts($cle, self::ESSAIS)) {
                $this->dispatch('toast', type: 'error', message: 'Trop de codes inconnus. Cherchez le colis par son numéro ou par le nom.');

                return null;
            }
            $trouves = $this->base()->get()->filter(fn (Colis $c): bool => hash_equals($c->code_retrait, $saisie));
            $trouve = $trouves->count() === 1 ? $trouves->first() : null;
            if ($trouves->isEmpty()) {
                RateLimiter::hit($cle, 900);
                $this->dispatch('toast', type: 'error', message: 'Aucun colis à retirer ici avec ce code.');

                return null;
            }
            if ($trouve) {
                session()->flash('code_retrait', $saisie);
            }
        } elseif ($saisie !== '') {
            $trouve = $this->base()->where('code', Colis::lireCode($saisie))->first();
        }

        return $trouve ? $this->redirectRoute('panel.compagnie.colis.show', $trouve) : null;
    }

    public function prevenir(ColisMessageService $messages): void
    {
        $this->autoriser('colis.envoi.notify');
        $roles = array_keys(array_filter(['destinataire' => $this->destinataires, 'expediteur' => $this->expediteurs]));

        if ($roles === []) {
            $this->dispatch('toast', type: 'error', message: 'Choisissez qui prévenir.');

            return;
        }
        if (! $messages->actif((int) Auth::user()->compagnie_id)) {
            $this->dispatch('toast', type: 'error', message: 'Les SMS et WhatsApp ne sont pas activés pour votre compagnie.');

            return;
        }

        $nombre = $messages->annoncerArrivee($this->base()->with('messages')->get(), $roles);
        $this->dispatch('toast', type: $nombre ? 'success' : 'error', message: match (true) {
            $nombre === 0 => 'Tout le monde est déjà prévenu.',
            $nombre === 1 => 'Un message part maintenant.',
            default => $nombre.' messages partent maintenant.',
        });
    }

    private function base(): Builder
    {
        $user = Auth::user();

        return Colis::ofCompagnie((int) $user->compagnie_id)->where('statut', StatutColis::Arrive)
            ->when($user->gareIds() !== [], fn ($q) => $q->whereIn('gare_arrivee_id', $user->gareIds()));
    }

    public function render()
    {
        $recherche = trim($this->search);
        $chiffres = preg_replace('/\D/', '', $recherche);
        $nonPrevenus = fn (string $role): int => $this->base()->whereDoesntHave('messages', fn ($q) => $q->where('evenement', 'arrivee')->where('role', $role))->count();

        return view('livewire.compagnie.colis.colis-retraits', [
            'colis' => $this->base()->with(['gareArrivee.ville', 'gareDepart.ville', 'messages'])
                ->when($recherche !== '', fn ($q) => $q->where(fn ($q) => $q->where('code', 'like', '%'.Colis::lireCode($recherche).'%')
                    ->orWhere('destinataire_nom', 'like', "%{$recherche}%")
                    ->when(strlen($chiffres) >= 7, fn ($q) => $q->orWhere('destinataire_telephone', 'like', "%{$chiffres}%"))))
                ->orderBy('arrive_at', $this->anciens ? 'asc' : 'desc')->orderByDesc('id')->paginate(20),
            'total' => $this->base()->count(),
            'aPrevenir' => ['destinataire' => $nonPrevenus('destinataire'), 'expediteur' => $nonPrevenus('expediteur')],
            'garde' => app(ColisGardeService::class),
            'messagerieActive' => app(ColisMessageService::class)->actif((int) Auth::user()->compagnie_id),
            'peutPrevenir' => Auth::user()->peutOuObserve('colis.envoi.notify'),
        ]);
    }
}
