<?php

namespace App\Models\Compagnie;

use App\Enums\StatutCare;
use App\Models\Document;
use App\Models\User;
use App\Models\Voyage\Voyage;
use App\Models\Voyage\VoyageInstance;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\Auth;

class Care extends Model
{
    use HasFactory;

    protected $fillable = [
        'immatrculation',
        'numero',
        'number_place',
        'statut',
        'etat',
        'image_uri',
        'compagnie_id',
        'km_actuel',
        'km_releve_at',
    ];


    protected static function boot(): void
    {
        parent::boot();

        static::creating(callback: function (Care $care) {
            if (Auth::check()) {
                $care->compagnie_id = Auth::user()->compagnie_id;
            }
        });
    }

    protected $casts = [
        'statut' => StatutCare::class,
        'km_releve_at' => 'datetime',
    ];


    protected static function booted(): void
    {
        // Un véhicule appartient toujours à une seule compagnie : un compte
        // rattaché à une compagnie ne voit jamais la flotte d'une autre.
        //
        // Le filtre porte sur l'utilisateur, jamais sur l'URL : la version
        // précédente testait `request()->is('compagnie/compagnie/cares*')`,
        // un chemin qui n'existe plus depuis le passage aux sous-domaines —
        // le scope ne s'appliquait donc jamais et exposait toute la flotte.
        static::addGlobalScope('careCompany', function (Builder $builder) {
            if (Auth::check() && Auth::user()->compagnie_id) {
                $builder->where('compagnie_id', Auth::user()->compagnie_id);
            }
        });
    }
    /** Un car en panne ne s'affecte pas. Celui qui l'était déjà sur ce départ ne bloque pas les autres modifications. */
    public static function enPanneHorsDe(?int $careId, ?int $dejaAffecte): bool
    {
        return $careId !== null && $careId !== $dejaAffecte && self::find($careId)?->statut === StatutCare::EnPanne;
    }

    function voyages():HasMany
    {
        return  $this->hasMany(Voyage::class);
    }

    function compagnie():BelongsTo
    {
        return  $this->belongsTo(Compagnie::class);
    }

    function voyageInstances():HasMany
    {
        return $this->hasMany(VoyageInstance::class);
    }

    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

}
