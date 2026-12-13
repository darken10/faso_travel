<?php

namespace App\Models\Finance;

use App\Models\Compagnie\Compagnie;
use App\Models\Document;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\Auth;
use Illuminate\Database\Eloquent\Builder;

class Recette extends Model
{
    protected $fillable = [
        'compagnie_id',
        'libelle',
        'montant',
        'date_recette',
        'source',
        'reference',
        'note',
        'user_id',
    ];

    protected function casts(): array
    {
        return [
            'date_recette' => 'date',
            'montant' => 'integer',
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

    /** Versements de caisse : l'argent de ventes déjà comptées, qui entre en comptabilité. */
    public function scopeVersements(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereIn('recettes.id', self::idsVersements(BordereauVersement::class))
            ->orWhereIn('recettes.id', self::idsVersements(BordereauRecap::class)));
    }

    /** Recettes que rien d'autre ne compte : subvention, location, vente annexe. */
    public function scopeHorsVersements(Builder $query): Builder
    {
        return $query->whereNotIn('recettes.id', self::idsVersements(BordereauVersement::class))
            ->whereNotIn('recettes.id', self::idsVersements(BordereauRecap::class));
    }

    /** @param class-string<Model> $bordereau */
    private static function idsVersements(string $bordereau): Builder
    {
        return $bordereau::withoutGlobalScopes()->whereNotNull('recette_id')->select('recette_id');
    }

    public function compagnie(): BelongsTo
    {
        return $this->belongsTo(Compagnie::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }
}
