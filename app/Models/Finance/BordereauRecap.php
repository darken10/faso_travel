<?php

namespace App\Models\Finance;

use App\Enums\CircuitVersement;
use App\Enums\StatutBordereauRecap;
use App\Models\Compagnie\Compagnie;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;

/** Récapitulatif des versements qu'une personne a comptés et transmet à l'étape suivante, bordereaux joints. */
class BordereauRecap extends Model
{
    protected $table = 'bordereaux_recap';

    protected $fillable = [
        'compagnie_id', 'numero', 'statut', 'circuit', 'montant_declare', 'montant_recu', 'montant_comptabilise',
        'reference_comptable', 'note', 'emitted_by_id', 'emitted_at', 'accounted_by_id', 'accounted_at',
        'note_comptabilite', 'rejected_by_id', 'rejected_at', 'motif_rejet', 'remplace_id', 'recette_id',
    ];

    protected function casts(): array
    {
        return [
            'statut' => StatutBordereauRecap::class,
            'circuit' => CircuitVersement::class,
            'montant_declare' => 'integer',
            'montant_recu' => 'integer',
            'montant_comptabilise' => 'integer',
            'emitted_at' => 'datetime',
            'accounted_at' => 'datetime',
            'rejected_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope('compagnie', function (Builder $builder) {
            if (Auth::check() && Auth::user()->compagnie_id) {
                $builder->where('bordereaux_recap.compagnie_id', Auth::user()->compagnie_id);
            }
        });
    }

    public function compagnie(): BelongsTo
    {
        return $this->belongsTo(Compagnie::class);
    }

    public function lignes(): HasMany
    {
        return $this->hasMany(BordereauRecapLigne::class, 'recap_id');
    }

    public function emetteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'emitted_by_id');
    }

    public function comptable(): BelongsTo
    {
        return $this->belongsTo(User::class, 'accounted_by_id');
    }

    public function rejeteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by_id');
    }

    /** Récapitulatif rejeté que celui-ci corrige. */
    public function remplace(): BelongsTo
    {
        return $this->belongsTo(self::class, 'remplace_id');
    }

    public function ecart(): int
    {
        return $this->montant_recu - $this->montant_declare;
    }
}
