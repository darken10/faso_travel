<?php

namespace App\Models\Colis;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Prix d'envoi d'une sorte de colis : un téléphone ne coûte pas ce que coûte une moto. */
class ColisTarif extends Model
{
    protected $table = 'colis_tarifs';

    protected $fillable = ['compagnie_id', 'nom', 'prix', 'pourcentage_applicable', 'actif'];

    protected function casts(): array
    {
        return ['prix' => 'integer', 'pourcentage_applicable' => 'boolean', 'actif' => 'boolean'];
    }

    public function scopeOfCompagnie(Builder $query, int $compagnieId): Builder
    {
        return $query->where('compagnie_id', $compagnieId);
    }
}
