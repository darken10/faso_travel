<?php

namespace App\Models\Finance;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BordereauRecapLigne extends Model
{
    public $timestamps = false;

    protected $table = 'bordereau_recap_lignes';

    protected $fillable = ['recap_id', 'bordereau_id', 'montant_attendu', 'montant_declare', 'montant_recu', 'note'];

    protected function casts(): array
    {
        return ['montant_attendu' => 'integer', 'montant_declare' => 'integer', 'montant_recu' => 'integer'];
    }

    public function bordereau(): BelongsTo
    {
        return $this->belongsTo(BordereauVersement::class, 'bordereau_id');
    }

    public function ecart(): int
    {
        return $this->montant_recu - $this->montant_declare;
    }
}
