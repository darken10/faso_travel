<?php

namespace App\Models\Parc;

use App\Enums\TypeEntretien;
use App\Models\Compagnie\Care;
use App\Models\Finance\Depense;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Passage au garage : ce qui a été fait, à quel kilométrage, pour quel prix. */
class EntretienIntervention extends Model
{
    protected $fillable = [
        'compagnie_id', 'care_id', 'entretien_plan_id', 'type', 'libelle', 'date', 'km', 'montant', 'garage', 'pieces',
        'depense_id', 'user_id', 'plan_avant',
    ];

    protected function casts(): array
    {
        return ['type' => TypeEntretien::class, 'date' => 'date', 'plan_avant' => 'array'];
    }

    public function care(): BelongsTo
    {
        return $this->belongsTo(Care::class)->withoutGlobalScopes();
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(EntretienPlan::class, 'entretien_plan_id');
    }

    public function depense(): BelongsTo
    {
        return $this->belongsTo(Depense::class)->withoutGlobalScopes();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeOfCompagnie(Builder $query, int $compagnieId): Builder
    {
        return $query->where('entretien_interventions.compagnie_id', $compagnieId);
    }
}
