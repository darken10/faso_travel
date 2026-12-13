<?php

namespace App\Models\Bagage;

use App\Models\User;
use App\Models\Voyage\VoyageInstance;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un sac, une valise : il porte une étiquette et se scanne au chargement, puis quand il est rendu. */
class BagagePiece extends Model
{
    /** Distingue le QR d'un bagage de celui d'un colis ou d'un billet. */
    public const PREFIXE_QR = 'BAGAGE:';

    protected $table = 'bagage_pieces';

    protected $fillable = ['bagage_id', 'code', 'rang', 'description', 'voyage_instance_id', 'charge_at', 'charge_par', 'remis_at', 'remis_par'];

    protected function casts(): array
    {
        return ['rang' => 'integer', 'charge_at' => 'datetime', 'remis_at' => 'datetime'];
    }

    public function bagage(): BelongsTo
    {
        return $this->belongsTo(Bagage::class);
    }

    /** Le car où il a été chargé. */
    public function voyageInstance(): BelongsTo
    {
        return $this->belongsTo(VoyageInstance::class);
    }

    public function chargePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'charge_par');
    }

    public function remisPar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'remis_par');
    }

    /** @return 'remis'|'charge'|'enregistre' */
    public function etape(): string
    {
        return $this->remis_at ? 'remis' : ($this->charge_at ? 'charge' : 'enregistre');
    }

    public function etapeLisible(): string
    {
        return ['remis' => 'Rendu', 'charge' => 'En soute', 'enregistre' => 'À charger'][$this->etape()];
    }

    public function couleur(): string
    {
        return ['remis' => 'green', 'charge' => 'blue', 'enregistre' => 'gray'][$this->etape()];
    }

    public function contenuQr(): string
    {
        return self::PREFIXE_QR.$this->code;
    }

    public static function lireCode(string $saisie): string
    {
        $saisie = strtoupper(trim($saisie));

        if (str_starts_with($saisie, self::PREFIXE_QR)) {
            $saisie = substr($saisie, strlen(self::PREFIXE_QR));
        }

        return preg_replace('/[^A-Z0-9]/', '', $saisie);
    }

    /** Tel qu'imprimé : BG 482 913. */
    public function codeLisible(): string
    {
        return substr($this->code, 0, 2).' '.substr($this->code, 2, 3).' '.substr($this->code, 5);
    }
}
