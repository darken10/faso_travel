<?php

namespace App\Models\Edition;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Exemplaire sorti de la plateforme : une impression ou un envoi. */
class Exemplaire extends Model
{
    /** Au-delà de l'original. Le dernier exige un motif. */
    public const DUPLICATAS_MAX = 3;

    protected $table = 'edition_exemplaires';

    protected $fillable = ['edition_id', 'canal', 'rang', 'jeton', 'resume', 'motif', 'destinataire', 'destinataire_id', 'user_id'];

    protected $hidden = ['jeton'];

    protected function casts(): array
    {
        return ['rang' => 'integer', 'resume' => 'array'];
    }

    public function edition(): BelongsTo
    {
        return $this->belongsTo(Edition::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function mention(): string
    {
        return self::mentionPour($this->rang);
    }

    public static function mentionPour(?int $rang): string
    {
        return match ($rang) {
            null => 'Copie transmise',
            0 => 'Original',
            default => 'Duplicata n° '.$rang,
        };
    }
}
