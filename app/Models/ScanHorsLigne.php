<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;

/**
 * Scan fait sans réseau par l'application agent, une fois traité. Si le téléphone le renvoie
 * parce que la réponse s'est perdue, il reçoit la même réponse et rien n'est refait.
 */
class ScanHorsLigne extends Model
{
    use Prunable;

    public const UPDATED_AT = null;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $table = 'scans_hors_ligne';

    protected $fillable = ['id', 'user_id', 'reponse'];

    protected function casts(): array
    {
        return ['reponse' => 'array', 'created_at' => 'datetime'];
    }

    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDays(30));
    }
}
