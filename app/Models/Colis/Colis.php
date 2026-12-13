<?php

namespace App\Models\Colis;

use App\Enums\StatutColis;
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
        'code', 'compagnie_id', 'gare_depart_id', 'gare_arrivee_id', 'voyage_instance_id', 'caisse_id', 'user_id',
        'statut', 'expediteur_nom', 'expediteur_telephone', 'destinataire_nom', 'destinataire_telephone',
        'description', 'poids', 'valeur_declaree', 'montant', 'code_retrait', 'retire_par',
    ];

    /** Qui connaît le code de retrait peut emporter le colis. */
    protected $hidden = ['code_retrait'];

    protected function casts(): array
    {
        return [
            'statut' => StatutColis::class,
            'poids' => 'float',
            'valeur_declaree' => 'integer',
            'montant' => 'integer',
            'code_retrait' => 'encrypted',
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

    public function piece(): HasOne
    {
        return $this->hasOne(ColisPiece::class);
    }

    public function scopeOfCompagnie(Builder $query, int $compagnieId): Builder
    {
        return $query->where('colis.compagnie_id', $compagnieId);
    }

    /** Colis réellement encaissés : un colis annulé a été remboursé. */
    public function scopeEncaisses(Builder $query): Builder
    {
        return $query->where('statut', '!=', StatutColis::Annule);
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
