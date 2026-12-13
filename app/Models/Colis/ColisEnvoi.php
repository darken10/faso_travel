<?php

namespace App\Models\Colis;

use App\Enums\StatutEnvoiColis;
use App\Models\Compagnie\Gare;
use App\Models\User;
use App\Models\Voyage\VoyageInstance;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Colis chargés ensemble dans un car ou un camion, d'une gare vers une autre. */
class ColisEnvoi extends Model
{
    protected $table = 'colis_envois';

    protected $fillable = [
        'compagnie_id', 'gare_depart_id', 'gare_arrivee_id', 'voyage_instance_id', 'vehicule', 'statut',
        'ouvert_par', 'parti_at', 'pointe_par', 'pointe_at',
    ];

    protected function casts(): array
    {
        return ['statut' => StatutEnvoiColis::class, 'parti_at' => 'datetime', 'pointe_at' => 'datetime'];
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

    public function ouvertPar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ouvert_par');
    }

    public function pointePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pointe_par');
    }

    public function lignes(): HasMany
    {
        return $this->hasMany(ColisEnvoiLigne::class)->orderByDesc('id');
    }

    public function scopeOfCompagnie(Builder $query, int $compagnieId): Builder
    {
        return $query->where('colis_envois.compagnie_id', $compagnieId);
    }

    /** Envois attendus : partis, ou chargés sans que la sortie ait été validée. */
    public function scopeAttendus(Builder $query): Builder
    {
        return $query->whereIn('statut', [StatutEnvoiColis::Ouvert, StatutEnvoiColis::Parti])
            ->whereHas('lignes', fn (Builder $q) => $q->where('statut', ColisEnvoiLigne::CHARGE));
    }

    public function scopeAvecCompteurs(Builder $query): Builder
    {
        return $query->withCount([
            'lignes',
            'lignes as recus_count' => fn (Builder $q) => $q->where('statut', ColisEnvoiLigne::RECU),
            'lignes as manquants_count' => fn (Builder $q) => $q->where('statut', ColisEnvoiLigne::MANQUANT),
        ]);
    }

    public function numero(): string
    {
        return 'ENV-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    public function transport(): string
    {
        $instance = $this->voyageInstance;

        return $instance
            ? 'Car de '.$instance->getHeureDepart()->format('H\hi').($instance->care ? ', '.$instance->care->immatrculation : '')
            : ($this->vehicule ?: 'Véhicule non précisé');
    }
}
