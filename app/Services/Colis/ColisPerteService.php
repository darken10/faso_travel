<?php

namespace App\Services\Colis;

use App\Enums\StatutColis;
use App\Enums\TypePiece;
use App\Exceptions\ColisException;
use App\Models\Colis\Colis;
use App\Models\Colis\ColisPerte;
use App\Models\Finance\Caisse;
use App\Models\Finance\CategorieDepense;
use App\Models\Finance\Depense;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Montant;
use Illuminate\Support\Facades\DB;

/**
 * Clôture d'un colis manquant qu'on ne retrouve pas : un responsable le déclare perdu et fixe
 * le dédommagement, puis un guichetier le verse au client depuis sa caisse.
 */
class ColisPerteService
{
    public const CATEGORIE = 'Dédommagement colis';

    public function __construct(private readonly ColisService $colis, private readonly AuditLogger $audit) {}

    /** Au plus ce que le client a perdu : la valeur déclarée et le prix de l'envoi. Null si rien n'a été déclaré. */
    public function plafond(Colis $colis): ?int
    {
        return $colis->valeur_declaree ? $colis->valeur_declaree + $colis->montant : null;
    }

    public function declarer(Colis $colis, User $agent, string $motif, int $montant): Colis
    {
        $motif = trim($motif);
        if (mb_strlen($motif) < 5) {
            throw new ColisException('Expliquez ce qui s\'est passé.');
        }
        if ($montant < 0) {
            throw new ColisException('Le dédommagement ne peut pas être négatif.');
        }

        $colis = $this->colis->avancer($colis, $agent, [StatutColis::Manquant], StatutColis::Perdu,
            function (Colis $colis) use ($agent, $motif, $montant): void {
                $plafond = $this->plafond($colis);
                if ($plafond !== null && $montant > $plafond) {
                    throw new ColisException('Le dédommagement ne peut pas dépasser '.Montant::fcfa($plafond).' : la valeur déclarée et le prix de l\'envoi.');
                }
                $colis->perte()->create(['motif' => $motif, 'montant' => $montant, 'decide_par' => $agent->id]);
            }, $motif);

        $this->audit->log('colis.perte.declarer', $colis, ['statut' => StatutColis::Manquant->value],
            ['statut' => StatutColis::Perdu->value, 'dedommagement' => $montant], $motif);

        return $colis;
    }

    /** Colis retrouvé, ou déclaration faite par erreur : possible tant que rien n'est versé. */
    public function retablir(Colis $colis, User $agent, string $motif): Colis
    {
        $motif = trim($motif);
        if (mb_strlen($motif) < 5) {
            throw new ColisException('Indiquez pourquoi la déclaration est annulée.');
        }

        $colis = $this->colis->avancer($colis, $agent, [StatutColis::Perdu], StatutColis::Manquant,
            function (Colis $colis): void {
                $perte = $colis->perte()->lockForUpdate()->first();
                if ($perte?->paye_at) {
                    throw new ColisException('Le client a déjà été dédommagé : la déclaration ne s\'annule plus.');
                }
                $perte?->delete();
            }, 'Déclaration de perte annulée : '.$motif);

        $this->audit->log('colis.perte.annuler', $colis, ['statut' => StatutColis::Perdu->value], ['statut' => StatutColis::Manquant->value], $motif);

        return $colis;
    }

    /** Verse le dédommagement en espèces. La somme sort de la caisse de l'agent et entre en dépense. */
    public function payer(Colis $colis, User $agent, string $beneficiaire, string $pieceType, string $pieceNumero): ColisPerte
    {
        $beneficiaire = trim($beneficiaire);
        $pieceNumero = strtoupper(preg_replace('/\s+/', '', $pieceNumero));
        if ($beneficiaire === '' || $pieceNumero === '') {
            throw new ColisException('Le nom et la pièce d\'identité du bénéficiaire sont obligatoires.');
        }

        $perte = DB::transaction(function () use ($colis, $agent, $beneficiaire, $pieceType, $pieceNumero): ColisPerte {
            if ((int) $agent->compagnie_id !== (int) $colis->compagnie_id) {
                throw new ColisException('Ce colis n\'appartient pas à votre compagnie.');
            }
            $caisse = Caisse::verrouillerOuverte($agent) ?? throw new ColisException('Ouvrez votre caisse avant de verser un dédommagement.');
            $perte = ColisPerte::where('colis_id', $colis->id)->lockForUpdate()->first()
                ?? throw new ColisException('Ce colis n\'est pas déclaré perdu.');

            if ($perte->paye_at) {
                throw new ColisException('Ce dédommagement a déjà été versé.');
            }
            if ($perte->montant < 1) {
                throw new ColisException('Aucun dédommagement n\'a été accordé pour ce colis.');
            }
            if ($caisse->calculerMontantAttendu() < $perte->montant) {
                throw new ColisException('Votre caisse contient '.Montant::fcfa($caisse->calculerMontantAttendu()).', ce n\'est pas assez pour verser '.Montant::fcfa($perte->montant).'.');
            }

            $depense = Depense::create([
                'compagnie_id' => $colis->compagnie_id,
                'categorie_depense_id' => CategorieDepense::firstOrCreate(['compagnie_id' => $colis->compagnie_id, 'nom' => self::CATEGORIE])->id,
                'libelle' => 'Colis perdu '.$colis->codeLisible(),
                'montant' => $perte->montant,
                'date_depense' => today()->toDateString(),
                'reference' => $perte->numero(),
                'note' => $perte->motif,
                'user_id' => $agent->id,
            ]);
            $perte->update([
                'beneficiaire' => $beneficiaire, 'piece_type' => TypePiece::from($pieceType), 'piece_numero' => $pieceNumero,
                'caisse_id' => $caisse->id, 'depense_id' => $depense->id, 'paye_par' => $agent->id, 'paye_at' => now(),
            ]);

            return $perte;
        }, 3);

        $this->audit->log('colis.perte.payer', $colis, [], ['montant' => $perte->montant, 'caisse_id' => $perte->caisse_id, 'depense_id' => $perte->depense_id]);

        return $perte;
    }
}
