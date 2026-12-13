<?php

namespace App\Models\Finance;

use App\Enums\StatutCaisse;
use App\Enums\StatutPayement;
use App\Models\Colis\Colis;
use App\Models\Compagnie\Compagnie;
use App\Models\Ticket\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

class Caisse extends Model
{
    protected $fillable = [
        'user_id',
        'compagnie_id',
        'montant_ouverture',
        'montant_fermeture',
        'montant_attendu',
        'motif_ecart',
        'statut',
        'opened_at',
        'closed_at',
        'note_ouverture',
        'note_fermeture',
    ];

    protected function casts(): array
    {
        return [
            'statut' => StatutCaisse::class,
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'montant_ouverture' => 'integer',
            'montant_fermeture' => 'integer',
            'montant_attendu' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope('compagnie', function (Builder $builder) {
            if (Auth::check() && Auth::user()->compagnie_id) {
                $builder->where('compagnie_id', Auth::user()->compagnie_id);
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function compagnie(): BelongsTo
    {
        return $this->belongsTo(Compagnie::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function colis(): HasMany
    {
        return $this->hasMany(Colis::class);
    }

    public function bordereauVersement(): HasOne
    {
        return $this->hasOne(BordereauVersement::class);
    }

    public function isOuverte(): bool
    {
        return $this->statut === StatutCaisse::Ouverte;
    }

    /** Espèces encaissées pendant la session : billets et colis. */
    public function totalVentes(): int
    {
        return $this->totalEspeces();
    }

    /** Prix des colis encaissés au guichet, toujours en espèces. */
    public function totalColis(): int
    {
        return (int) $this->colis()->encaisses()->sum('montant');
    }

    /** Montant effectivement détenu par l'agent, hors paiements électroniques. */
    public function totalEspeces(): int
    {
        return $this->totalColis() + (int) $this->tickets()
            ->whereHas('payements', fn ($q) => $q
                ->where('statut', StatutPayement::Complete->value)
                ->where('moyen_payment', \App\Enums\MoyenPayment::ESPECE->value))
            ->withSum(['payements as total' => fn ($q) => $q
                ->where('statut', StatutPayement::Complete->value)
                ->where('moyen_payment', \App\Enums\MoyenPayment::ESPECE->value)], 'montant')
            ->get()
            ->sum('total');
    }

    /**
     * Détail des espèces encaissées. La somme des lignes est égale à `totalEspeces()`.
     *
     * @return Collection<int, array{date: ?Carbon, nature: string, reference: string, client: string, detail: string, montant: int}>
     */
    public function lignesVentes(): Collection
    {
        $especes = fn ($q) => $q->where('statut', StatutPayement::Complete->value)
            ->where('moyen_payment', \App\Enums\MoyenPayment::ESPECE->value);

        $billets = $this->tickets()->whereHas('payements', $especes)
            ->withSum(['payements as total' => $especes], 'montant')
            ->with(['user', 'autre_personne', 'voyageInstance.voyage.trajet.depart', 'voyageInstance.voyage.trajet.arriver'])
            ->get()
            ->map(function (Ticket $t): array {
                $trajet = $t->voyageInstance?->voyage?->trajet;

                return [
                    'date' => $t->created_at,
                    'nature' => 'Billet',
                    'reference' => (string) $t->numero_ticket,
                    'client' => ($t->is_my_ticket ? $t->user?->name : $t->autre_personne?->name) ?? $t->user?->name ?? '',
                    'detail' => trim(($trajet?->depart?->name ?? '').' - '.($trajet?->arriver?->name ?? ''), ' -')
                        .($t->numero_chaise ? ', siège '.$t->numero_chaise : ''),
                    'montant' => (int) $t->total,
                ];
            });

        $colis = $this->colis()->encaisses()->with(['gareDepart.ville', 'gareArrivee.ville'])->get()
            ->map(fn (Colis $c): array => [
                'date' => $c->created_at,
                'nature' => 'Colis',
                'reference' => $c->codeLisible(),
                'client' => (string) $c->expediteur_nom,
                'detail' => $c->gareDepart?->ville?->name.' - '.$c->gareArrivee?->ville?->name,
                'montant' => (int) $c->montant,
            ]);

        return $billets->toBase()->concat($colis)->sortBy('date')->values();
    }

    /**
     * Get the number of tickets sold during this session.
     */
    public function nombreTickets(): int
    {
        return $this->tickets()->count();
    }

    public function nombreColis(): int
    {
        return $this->colis()->encaisses()->count();
    }

    /**
     * Get the expected closing amount (opening + sales).
     */
    public function calculerMontantAttendu(): int
    {
        return $this->montant_ouverture + $this->totalVentes();
    }

    /**
     * Get the difference between actual and expected closing amounts.
     */
    public function ecart(): ?int
    {
        if ($this->montant_fermeture === null) {
            return null;
        }
        return $this->montant_fermeture - $this->calculerMontantAttendu();
    }

    /**
     * Find or check if the current user has an open cash register session.
     */
    public static function sessionOuverte(): ?self
    {
        if (!Auth::check()) {
            return null;
        }

        return static::where('user_id', Auth::id())
            ->where('statut', StatutCaisse::Ouverte->value)
            ->latest('opened_at')
            ->first();
    }
}
