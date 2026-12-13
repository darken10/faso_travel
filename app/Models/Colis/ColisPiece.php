<?php

namespace App\Models\Colis;

use App\Enums\TypePiece;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pièce d'identité relevée à la remise. Donnée personnelle : jamais dans une liste ni un journal. */
class ColisPiece extends Model
{
    protected $table = 'colis_pieces';

    protected $fillable = [
        'type', 'numero', 'nom', 'prenoms', 'date_naissance', 'lieu_naissance',
        'date_delivrance', 'date_expiration', 'photo_recto', 'photo_verso',
    ];

    protected $hidden = ['numero', 'photo_recto', 'photo_verso'];

    protected function casts(): array
    {
        return [
            'type' => TypePiece::class,
            'numero' => 'encrypted',
            'date_naissance' => 'date',
            'date_delivrance' => 'date',
            'date_expiration' => 'date',
        ];
    }

    public function colis(): BelongsTo
    {
        return $this->belongsTo(Colis::class);
    }
}
