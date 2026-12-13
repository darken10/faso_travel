<?php

namespace App\Models\Finance;

use App\Enums\StatutCaisse;
use App\Enums\StatutPayement;
use App\Models\Bagage\Bagage;
use App\Models\Colis\Colis;
use App\Models\Colis\ColisEvenement;
use App\Models\Colis\ColisPerte;
use App\Models\Compagnie\Compagnie;
use App\Models\Compagnie\Gare;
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
    /** Natures de `lignesVentes()`, telles qu'écrites sur les documents. */
    public const NATURES = [
        'Billet' => 'Billets vendus en espèces', 'Colis' => 'Colis encaissés',
        'Garde' => 'Frais de garde de colis', 'Bagage' => 'Suppléments bagages',
    ];

    /** Coupures et pièces du franc CFA, de la plus grande à la plus petite. */
    public const COUPURES = [10000, 5000, 2000, 1000, 500, 250, 200, 100, 50, 25, 10, 5];

    protected $fillable = [
        'user_id',
        'compagnie_id',
        'gare_id',
        'billetage',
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
            'billetage' => 'array',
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

    public function gare(): BelongsTo
    {
        return $this->belongsTo(Gare::class)->withoutGlobalScopes();
    }

    /** @return list<int> Gare où la caisse est tenue ; celles de l'agent si elle n'a pas été notée. */
    public function gareIds(): array
    {
        return $this->gare_id ? [(int) $this->gare_id] : ($this->user?->gareIds() ?? []);
    }

    public function nomGare(): string
    {
        $gares = $this->gare_id ? collect([$this->gare]) : ($this->user?->gares()->withoutGlobalScopes()->with('ville')->get() ?? collect());

        return $gares->filter()->map(fn (Gare $g): string => implode(', ', array_filter([$g->ville?->name, $g->name])))->implode(' ; ') ?: 'Non précisée';
    }

    /**
     * Décompte des espèces à la clôture, ou vide s'il n'a pas été fait ou ne vaut plus pour ce montant.
     *
     * @return array<int, int> coupure => nombre
     */
    public function billetagePour(int $montant): array
    {
        $billetage = array_filter(array_map('intval', $this->billetage ?? []));
        krsort($billetage);

        return self::totalBilletage($billetage) === $montant ? $billetage : [];
    }

    /** @param array<int|string, int> $billetage */
    public static function totalBilletage(array $billetage): int
    {
        return (int) array_sum(array_map(fn ($coupure, $nombre): int => (int) $coupure * (int) $nombre, array_keys($billetage), $billetage));
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function colis(): HasMany
    {
        return $this->hasMany(Colis::class);
    }

    /** Dépôts, remises et annulations de colis faits pendant cette session. */
    public function evenementsColis(): HasMany
    {
        return $this->hasMany(ColisEvenement::class);
    }

    /** Colis dont la garde a été payée ici, au moment du retrait. */
    public function colisGardes(): HasMany
    {
        return $this->hasMany(Colis::class, 'frais_garde_caisse_id')->where('frais_garde', '>', 0);
    }

    public function bagages(): HasMany
    {
        return $this->hasMany(Bagage::class)->encaisses();
    }

    /** Dédommagements versés depuis cette caisse. */
    public function dedommagements(): HasMany
    {
        return $this->hasMany(ColisPerte::class);
    }

    public function bordereauVersement(): HasOne
    {
        return $this->hasOne(BordereauVersement::class);
    }

    public function isOuverte(): bool
    {
        return $this->statut === StatutCaisse::Ouverte;
    }

    /** Espèces encaissées pendant la session : billets, colis, garde et bagages. */
    public function totalVentes(): int
    {
        return $this->totalEspeces();
    }

    /** Prix des colis encaissés au guichet, toujours en espèces. */
    public function totalColis(): int
    {
        return (int) $this->colis()->encaisses()->sum('montant');
    }

    public function totalGardes(): int
    {
        return (int) $this->colisGardes()->sum('frais_garde');
    }

    public function totalBagages(): int
    {
        return (int) $this->bagages()->sum('montant');
    }

    /** @return array<string, int> Ventes autres que les billets, sans les natures à zéro. */
    public function totauxParNature(): array
    {
        return array_filter(['Colis' => $this->totalColis(), 'Garde de colis' => $this->totalGardes(), 'Bagages' => $this->totalBagages()]);
    }

    /** Argent sorti de la caisse pendant la session. */
    public function totalSorties(): int
    {
        return (int) $this->dedommagements()->sum('montant');
    }

    /** Montant effectivement détenu par l'agent, hors paiements électroniques. */
    public function totalEspeces(): int
    {
        return $this->totalColis() + $this->totalGardes() + $this->totalBagages() + (int) $this->tickets()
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

        $gardes = $this->colisGardes()->with('gareArrivee')->get()
            ->map(fn (Colis $c): array => [
                'date' => $c->retire_at,
                'nature' => 'Garde',
                'reference' => $c->codeLisible(),
                'client' => (string) $c->retire_par,
                'detail' => 'Colis gardé à '.$c->gareArrivee?->name,
                'montant' => (int) $c->frais_garde,
            ]);

        $bagages = $this->bagages()->with(['ticket.user', 'ticket.autre_personne'])->get()
            ->map(fn (Bagage $b): array => [
                'date' => $b->created_at,
                'nature' => 'Bagage',
                'reference' => $b->numero(),
                'client' => $b->passager(),
                'detail' => 'Ticket '.$b->ticket?->numero_ticket.', '.str_replace('.', ',', (string) $b->poids_facture).' kg en plus',
                'montant' => (int) $b->montant,
            ]);

        return $billets->toBase()->concat($colis)->concat($gardes)->concat($bagages)->sortBy('date')->values();
    }

    /**
     * Détail de l'argent sorti. La somme des lignes est égale à `totalSorties()`.
     *
     * @return Collection<int, array{date: ?Carbon, reference: string, client: string, detail: string, montant: int}>
     */
    public function lignesSorties(): Collection
    {
        return $this->dedommagements()->with('colis')->get()->toBase()
            ->map(fn (ColisPerte $p): array => [
                'date' => $p->paye_at,
                'reference' => $p->numero(),
                'client' => (string) $p->beneficiaire,
                'detail' => 'Dédommagement du colis '.$p->colis?->codeLisible(),
                'montant' => (int) $p->montant,
            ])->sortBy('date')->values();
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
     * Ce que la caisse doit contenir : le fonds, plus les ventes, moins l'argent sorti.
     */
    public function calculerMontantAttendu(): int
    {
        return $this->montant_ouverture + $this->totalVentes() - $this->totalSorties();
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
     * Caisse ouverte d'un agent, verrouillée : elle ne doit pas se fermer pendant qu'on y ajoute
     * ou qu'on en retire une somme. À appeler dans une transaction.
     */
    public static function verrouillerOuverte(User $agent): ?self
    {
        return static::withoutGlobalScopes()
            ->where('user_id', $agent->id)->where('compagnie_id', $agent->compagnie_id)
            ->where('statut', StatutCaisse::Ouverte->value)
            ->latest('opened_at')->lockForUpdate()->first();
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
