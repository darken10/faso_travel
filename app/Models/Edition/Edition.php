<?php

namespace App\Models\Edition;

use App\Enums\TypeEdition;
use App\Models\Compagnie\Compagnie;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Document édité par la plateforme, quel que soit le nombre d'exemplaires sortis. */
class Edition extends Model
{
    protected $table = 'editions';

    protected $fillable = ['compagnie_id', 'type', 'cle', 'reference', 'titre', 'parametres', 'jeton'];

    protected $hidden = ['jeton'];

    protected function casts(): array
    {
        return ['type' => TypeEdition::class, 'parametres' => 'array'];
    }

    public function compagnie(): BelongsTo
    {
        return $this->belongsTo(Compagnie::class);
    }

    public function exemplaires(): HasMany
    {
        return $this->hasMany(Exemplaire::class);
    }

    public function impressions(): HasMany
    {
        return $this->exemplaires()->whereNotNull('rang');
    }
}
