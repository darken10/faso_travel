<?php

namespace App\Services\Colis;

use App\Enums\CompagnieSettingKey;
use App\Enums\StatutColis;
use App\Enums\TypePiece;
use App\Exceptions\ColisException;
use App\Models\Colis\Colis;
use App\Models\Colis\ColisPiece;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Compagnie\CompagnieSettingService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Pièce d'identité relevée au retrait : ce qu'on demande, ce qu'on garde, qui la relit.
 *
 * Une future lecture de la bande MRZ n'aura qu'à fournir les mêmes champs à `nettoyer()`.
 */
class ColisPieceService
{
    private const DISQUE = 'local';

    public const FACES = ['recto', 'verso'];

    private const EPHEMERES = ['photo_recto', 'photo_verso', 'date_naissance', 'lieu_naissance', 'date_delivrance', 'date_expiration'];

    /** L'agent peut compléter les photos peu après la remise, si le réseau a manqué. */
    private const DELAI_PHOTO_HEURES = 24;

    public function __construct(private readonly CompagnieSettingService $parametres, private readonly AuditLogger $audit) {}

    public function obligatoire(int $compagnieId): bool
    {
        return (bool) $this->parametres->get($compagnieId, CompagnieSettingKey::COLIS_PIECE_OBLIGATOIRE);
    }

    public function photoActive(int $compagnieId): bool
    {
        return (bool) $this->parametres->get($compagnieId, CompagnieSettingKey::COLIS_PHOTO_PIECE);
    }

    /** @return array<string, mixed> */
    public static function regles(string $prefixe): array
    {
        return [
            $prefixe.'.type' => ['nullable', Rule::enum(TypePiece::class)],
            $prefixe.'.numero' => ['nullable', 'string', 'min:4', 'max:30'],
            $prefixe.'.nom' => ['nullable', 'string', 'max:100'],
            $prefixe.'.prenoms' => ['nullable', 'string', 'max:100'],
            $prefixe.'.date_naissance' => ['nullable', 'date_format:Y-m-d', 'before:today'],
            $prefixe.'.lieu_naissance' => ['nullable', 'string', 'max:100'],
            $prefixe.'.date_delivrance' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            $prefixe.'.date_expiration' => ['nullable', 'date_format:Y-m-d', 'after:'.$prefixe.'.date_delivrance'],
        ];
    }

    /** @return array<int, mixed> */
    public static function reglesPhoto(): array
    {
        return ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:8192'];
    }

    /**
     * Ne garde que les champs remplis. Un type seul ne dit rien : c'est une pièce absente.
     *
     * @param  array<string, mixed>|null  $saisie
     * @return array<string, mixed>
     */
    public function nettoyer(?array $saisie): array
    {
        $champs = ['numero', 'nom', 'prenoms', 'date_naissance', 'lieu_naissance', 'date_delivrance', 'date_expiration'];
        $piece = array_filter(
            array_map(fn ($v) => is_string($v) ? trim($v) : $v, array_intersect_key($saisie ?? [], array_flip($champs))),
            fn ($v): bool => $v !== null && $v !== '',
        );

        if ($piece === []) {
            return [];
        }
        if (isset($piece['numero'])) {
            $piece['numero'] = strtoupper(preg_replace('/\s+/', '', $piece['numero']));
        }

        return ['type' => ($saisie['type'] ?? null) ?: TypePiece::Cnib->value] + $piece;
    }

    /** Photos chiffrées, hors du dossier public : seule `lirePhoto` sait les relire. */
    public function ajouterPhotos(Colis $colis, User $agent, ?UploadedFile $recto, ?UploadedFile $verso): void
    {
        $fichiers = array_filter(['recto' => $recto, 'verso' => $verso]);
        if ($fichiers === []) {
            return;
        }
        if (! $this->photoActive((int) $colis->compagnie_id)) {
            throw new ColisException('Votre compagnie ne photographie pas les pièces d\'identité.');
        }
        if ($colis->statut !== StatutColis::Retire || $colis->updated_at->lt(now()->subHours(self::DELAI_PHOTO_HEURES))) {
            throw new ColisException('La photo s\'ajoute au moment de la remise.');
        }

        $piece = $colis->piece()->firstOrCreate([], ['type' => TypePiece::Cnib]);

        foreach ($fichiers as $face => $fichier) {
            // La preuve enregistrée ne se remplace pas après coup.
            if ($piece->{'photo_'.$face}) {
                throw new ColisException('La photo du '.$face.' est déjà enregistrée.');
            }
        }
        foreach ($fichiers as $face => $fichier) {
            $chemin = 'colis-pieces/'.$colis->compagnie_id.'/'.Str::uuid().'.enc';
            Storage::disk(self::DISQUE)->put($chemin, Crypt::encryptString($fichier->getContent()));
            $piece->{'photo_'.$face} = $chemin;
        }

        $piece->save();
        $this->audit->log('colis.piece.photographier', $colis, [], ['faces' => array_keys($fichiers), 'agent_id' => $agent->id]);
    }

    /**
     * Efface ce qui n'a plus à être gardé : photos, naissance et dates de la pièce. Le type, le
     * numéro et le nom restent, ils prouvent à qui le colis a été remis.
     *
     * @return int Nombre de pièces allégées.
     */
    public function effacerAnciennes(): int
    {
        $effacees = 0;

        foreach (Colis::whereHas('piece')->distinct()->pluck('compagnie_id') as $compagnieId) {
            $jours = (int) $this->parametres->get((int) $compagnieId, CompagnieSettingKey::COLIS_PIECE_CONSERVATION_JOURS);
            if ($jours < 1) {
                continue;
            }

            ColisPiece::whereHas('colis', fn ($q) => $q->ofCompagnie((int) $compagnieId)->where('retire_at', '<', now()->subDays($jours)))
                ->where(function ($q): void {
                    foreach (self::EPHEMERES as $champ) {
                        $q->orWhereNotNull($champ);
                    }
                })
                ->with('colis')
                ->chunkById(100, function ($pieces) use (&$effacees): void {
                    foreach ($pieces as $piece) {
                        $photos = array_values(array_filter([$piece->photo_recto, $piece->photo_verso]));
                        // Le fichier d'abord : s'il résiste, la fiche garde son chemin et on réessaie demain.
                        if ($photos !== [] && ! Storage::disk(self::DISQUE)->delete($photos)) {
                            Log::warning("[colis {$piece->colis_id}] photo de pièce non effacée.");

                            continue;
                        }
                        $piece->update(array_fill_keys(self::EPHEMERES, null));
                        $this->audit->log('colis.piece.effacer', $piece->colis, [], ['photos' => count($photos)]);
                        $effacees++;
                    }
                });
        }

        return $effacees;
    }

    /** Contenu de la photo. Chaque consultation laisse une trace. */
    public function lirePhoto(Colis $colis, string $face): ?string
    {
        $chemin = in_array($face, self::FACES, true) ? $colis->piece?->{'photo_'.$face} : null;
        $chiffre = $chemin ? Storage::disk(self::DISQUE)->get($chemin) : null;

        if ($chiffre === null) {
            return null;
        }

        $this->audit->log('colis.piece.consulter', $colis, [], ['face' => $face]);

        return Crypt::decryptString($chiffre);
    }
}
