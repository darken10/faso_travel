<?php

namespace App\Models\Colis;

use App\Enums\StatutColis;
use App\Enums\TypePiece;
use App\Models\Compagnie\Compagnie;
use App\Models\Compagnie\Gare;
use App\Models\Finance\Caisse;
use App\Models\User;
use App\Models\Voyage\VoyageInstance;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Colis extends Model
{
    /** Distingue le QR d'un colis de celui d'un billet au moment du scan. */
    public const PREFIXE_QR = 'COLIS:';

    protected $table = 'colis';

    protected $fillable = [
        'code', 'compagnie_id', 'gare_depart_id', 'gare_arrivee_id', 'gare_actuelle_id', 'voyage_instance_id', 'colis_envoi_id',
        'caisse_id', 'user_id', 'colis_tarif_id', 'nature', 'prix_calcule', 'statut', 'expediteur_nom', 'expediteur_telephone',
        'expediteur_piece_type', 'expediteur_piece_numero', 'destinataire_nom', 'destinataire_telephone',
        'description', 'poids', 'valeur_declaree', 'montant', 'code_retrait', 'retire_par',
        'arrive_at', 'retire_at', 'frais_garde', 'frais_garde_caisse_id', 'garde_exoneree_par',
    ];

    /** Qui connaît le code de retrait peut emporter le colis. */
    protected $hidden = ['code_retrait', 'expediteur_piece_numero'];

    protected function casts(): array
    {
        return [
            'statut' => StatutColis::class,
            'poids' => 'float',
            'valeur_declaree' => 'integer',
            'montant' => 'integer',
            'prix_calcule' => 'integer',
            'frais_garde' => 'integer',
            'arrive_at' => 'datetime',
            'retire_at' => 'datetime',
            'code_retrait' => 'encrypted',
            'expediteur_piece_type' => TypePiece::class,
            'expediteur_piece_numero' => 'encrypted',
        ];
    }

    public function compagnie(): BelongsTo
    {
        return $this->belongsTo(Compagnie::class);
    }

    public function gareDepart(): BelongsTo
    {
        return $this->belongsTo(Gare::class, 'gare_depart_id')->withoutGlobalScopes();
    }

    public function gareArrivee(): BelongsTo
    {
        return $this->belongsTo(Gare::class, 'gare_arrivee_id')->withoutGlobalScopes();
    }

    /** Où se trouve le colis, ou la dernière gare qu'il a quittée. */
    public function gareActuelle(): BelongsTo
    {
        return $this->belongsTo(Gare::class, 'gare_actuelle_id')->withoutGlobalScopes();
    }

    public function envoi(): BelongsTo
    {
        return $this->belongsTo(ColisEnvoi::class, 'colis_envoi_id');
    }

    public function tarif(): BelongsTo
    {
        return $this->belongsTo(ColisTarif::class, 'colis_tarif_id');
    }

    public function voyageInstance(): BelongsTo
    {
        return $this->belongsTo(VoyageInstance::class);
    }

    public function caisse(): BelongsTo
    {
        return $this->belongsTo(Caisse::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function evenements(): HasMany
    {
        return $this->hasMany(ColisEvenement::class)->orderBy('id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ColisMessage::class)->orderBy('id');
    }

    /** Caisse qui a encaissé la garde : celle de la gare d'arrivée, pas celle du dépôt. */
    public function gardeCaisse(): BelongsTo
    {
        return $this->belongsTo(Caisse::class, 'frais_garde_caisse_id');
    }

    public function perte(): HasOne
    {
        return $this->hasOne(ColisPerte::class);
    }

    public function piece(): HasOne
    {
        return $this->hasOne(ColisPiece::class);
    }

    public function scopeOfCompagnie(Builder $query, int $compagnieId): Builder
    {
        return $query->where('colis.compagnie_id', $compagnieId);
    }

    /**
     * Colis qui concernent l'une de ces gares. Liste vide : compte du siège, tout est visible.
     *
     * @param  list<int>  $gares
     */
    public function scopeDesGares(Builder $query, array $gares): Builder
    {
        return $gares === [] ? $query : $query->where(fn (Builder $q) => $q->whereIn('gare_depart_id', $gares)
            ->orWhereIn('gare_arrivee_id', $gares)->orWhereIn('gare_actuelle_id', $gares));
    }

    /** Colis réellement encaissés : un colis annulé a été remboursé. */
    public function scopeEncaisses(Builder $query): Builder
    {
        return $query->where('colis.statut', '!=', StatutColis::Annule);
    }

    /**
     * Le ticket porte le code de retrait : seule la gare de dépôt l'imprime. Celle qui remet
     * le colis ne doit connaître ce code que par le client.
     */
    public function ticketImprimablePar(User $user): bool
    {
        return $user->hasPermission('colis.envoi.register', $this)
            && ($user->gareIds() === [] || $user->estAffecteALaGare((int) $this->gare_depart_id));
    }

    public function contenuQr(): string
    {
        return self::PREFIXE_QR.$this->code;
    }

    /** Accepte le contenu du QR comme le code recopié à la main. */
    public static function lireCode(string $saisie): string
    {
        $saisie = strtoupper(trim($saisie));

        if (str_starts_with($saisie, self::PREFIXE_QR)) {
            $saisie = substr($saisie, strlen(self::PREFIXE_QR));
        }

        return preg_replace('/[^A-Z0-9]/', '', $saisie);
    }

    /** Tel qu'imprimé : BOB 482 913. */
    public function codeLisible(): string
    {
        return substr($this->code, 0, 3).' '.substr($this->code, 3, 3).' '.substr($this->code, 6);
    }

    public function trajet(): string
    {
        return ($this->gareDepart?->ville?->name ?? '—').' → '.($this->gareArrivee?->ville?->name ?? '—');
    }
}
