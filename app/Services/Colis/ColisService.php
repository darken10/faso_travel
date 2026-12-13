<?php

namespace App\Services\Colis;

use App\Enums\StatutColis;
use App\Enums\TypePiece;
use App\Exceptions\ColisException;
use App\Helper\Telephone;
use App\Models\Colis\Colis;
use App\Models\Colis\ColisTarif;
use App\Models\Compagnie\Gare;
use App\Models\Finance\Caisse;
use App\Models\User;
use App\Models\Ville\Ville;
use App\Services\Audit\AuditLogger;
use App\Support\Montant;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Dépôt, retrait et annulation d'un colis au guichet. Les scans au départ et à l'arrivée sont
 * dans {@see ColisEnvoiService}, qui passe aussi par `avancer()`.
 */
class ColisService
{
    private const ESSAIS_CODE_RETRAIT = 5;

    private const BLOCAGE_SECONDES = 900;

    public function __construct(private readonly AuditLogger $audit, private readonly ColisMessageService $messages, private readonly ColisPieceService $pieces, private readonly ColisTarifService $tarifs, private readonly ColisGardeService $garde) {}

    /**
     * Enregistre un colis déposé au guichet et encaisse son prix dans la caisse de l'agent.
     *
     * Le prix vient des tarifs de la compagnie. `montant` n'est lu que si elle n'a pas encore
     * de tarif, ou si elle laisse le guichetier changer le prix.
     *
     * @param  array{gare_depart_id: int, gare_arrivee_id: int, expediteur_nom: string, expediteur_telephone: string, destinataire_nom: string, destinataire_telephone: string, description: string, valeur_declaree: int, colis_tarif_id?: int|null, montant?: int|null, poids?: float|null, expediteur_piece_type?: string|null, expediteur_piece_numero?: string|null}  $donnees
     */
    public function enregistrer(User $agent, array $donnees): Colis
    {
        $compagnieId = (int) $agent->compagnie_id;
        $gares = Gare::withoutGlobalScopes()
            ->whereIn('id', [$donnees['gare_depart_id'], $donnees['gare_arrivee_id']])
            ->where(fn ($q) => $q->where('compagnie_id', $compagnieId)->orWhere('is_default', true))
            ->get()->keyBy('id');
        $depart = $gares->get($donnees['gare_depart_id']);
        $arrivee = $gares->get($donnees['gare_arrivee_id']);

        if (! $depart || ! $arrivee) {
            throw new ColisException('Cette gare n\'appartient pas à votre compagnie.');
        }
        if ($depart->ville_id === $arrivee->ville_id) {
            throw new ColisException('Les gares de départ et d\'arrivée doivent être dans deux villes différentes.');
        }

        $expediteur = Telephone::normaliser($donnees['expediteur_telephone']);
        $destinataire = Telephone::normaliser($donnees['destinataire_telephone']);
        if (! $expediteur || ! $destinataire) {
            throw new ColisException('Les deux numéros de téléphone sont obligatoires.');
        }

        if ((int) ($donnees['valeur_declaree'] ?? 0) < 1) {
            throw new ColisException('La valeur déclarée est obligatoire.');
        }
        $numeroPiece = strtoupper(preg_replace('/\s+/', '', (string) ($donnees['expediteur_piece_numero'] ?? '')));
        if ($numeroPiece === '' && $this->tarifs->pieceExpediteurObligatoire($compagnieId)) {
            throw new ColisException('Votre compagnie demande la pièce d\'identité de l\'expéditeur.');
        }
        $donnees['expediteur_piece_numero'] = $numeroPiece ?: null;
        $donnees['expediteur_piece_type'] = $numeroPiece === '' ? null : ($donnees['expediteur_piece_type'] ?? TypePiece::Cnib->value);
        $donnees = [...$donnees, ...$this->tarifer($compagnieId, $donnees)];

        $colis = DB::transaction(function () use ($agent, $donnees, $compagnieId, $arrivee, $expediteur, $destinataire): Colis {
            $caisse = Caisse::verrouillerOuverte($agent) ?? throw new ColisException('Ouvrez votre caisse avant d\'enregistrer un colis.');

            $colis = Colis::create([
                ...$donnees,
                'expediteur_telephone' => $expediteur,
                'destinataire_telephone' => $destinataire,
                'code' => $this->nouveauCode($arrivee),
                'code_retrait' => str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT),
                'compagnie_id' => $compagnieId,
                'gare_actuelle_id' => $donnees['gare_depart_id'],
                'caisse_id' => $caisse->id,
                'user_id' => $agent->id,
                'statut' => StatutColis::Enregistre,
            ]);
            $this->tracer($colis, $agent, caisse: $caisse);

            return $colis;
        });

        return $colis;
    }

    /**
     * @param  array<string, mixed>  $donnees
     * @return array{colis_tarif_id: int|null, nature: string|null, prix_calcule: int|null, montant: int}
     */
    private function tarifer(int $compagnieId, array $donnees): array
    {
        $saisi = (int) ($donnees['montant'] ?? 0);
        $tarifs = ColisTarif::ofCompagnie($compagnieId)->where('actif', true)->get()->keyBy('id');

        if ($tarifs->isEmpty()) {
            return $saisi > 0
                ? ['colis_tarif_id' => null, 'nature' => null, 'prix_calcule' => null, 'montant' => $saisi]
                : throw new ColisException('Indiquez le prix de l\'envoi.');
        }

        $tarif = $tarifs->get((int) ($donnees['colis_tarif_id'] ?? 0)) ?? throw new ColisException('Choisissez la catégorie du colis.');
        $prix = $this->tarifs->prix($tarif, (int) $donnees['valeur_declaree']);

        return [
            'colis_tarif_id' => $tarif->id,
            'nature' => $tarif->nom,
            'prix_calcule' => $prix,
            'montant' => $saisi > 0 && $this->tarifs->prixLibre($compagnieId) ? $saisi : $prix,
        ];
    }

    /**
     * Remet le colis contre le code de retrait. Si le code est perdu, le numéro d'une pièce
     * d'identité le remplace : c'est alors la seule preuve de la remise. La compagnie peut
     * aussi exiger la pièce à chaque retrait.
     *
     * La remise se fait caisse ouverte : elle figure sur le bordereau de l'agent, avec les frais de
     * garde qu'il encaisse. La direction, qui ne tient pas de caisse, peut remettre un colis sans frais.
     *
     * @param  array<string, mixed>|null  $piece  champs de {@see ColisPieceService::regles()}
     * @param  int|null  $gardeAnnoncee  Somme affichée au guichet : elle ne doit pas changer dans le dos de l'agent.
     */
    public function remettre(Colis $colis, User $agent, string $retirePar, ?string $code = null, ?array $piece = null, ?int $gardeAnnoncee = null): Colis
    {
        $retirePar = trim($retirePar);
        $piece = $this->pieces->nettoyer($piece);
        $numero = $piece['numero'] ?? '';
        if ($retirePar === '') {
            throw new ColisException('Indiquez le nom de la personne qui retire le colis.');
        }

        $colis = $this->avancer($colis, $agent, [StatutColis::Arrive], StatutColis::Retire,
            function (Colis $colis) use ($agent, $retirePar, $code, $piece, $numero, $gardeAnnoncee): ?Caisse {
                $this->exigerGare($agent, $colis->gare_arrivee_id, 'Ce colis se retire à '.$colis->gareArrivee?->name.'.');

                if (trim((string) $code) !== '') {
                    $this->verifierCodeRetrait($colis, trim($code));
                } elseif ($numero === '') {
                    throw new ColisException('Demandez le code de retrait ou, à défaut, une pièce d\'identité.');
                }
                if ($numero === '' && $this->pieces->obligatoire((int) $colis->compagnie_id)) {
                    throw new ColisException('Votre compagnie demande le numéro de la pièce d\'identité à chaque retrait.');
                }
                if ($piece !== []) {
                    $colis->piece()->create($piece);
                }

                $caisse = Caisse::verrouillerOuverte($agent);
                $this->encaisserGarde($colis, $caisse, $gardeAnnoncee);
                if (! $caisse && $agent->hasPermission('caisse.session.open')) {
                    throw new ColisException('Ouvrez votre caisse avant de remettre un colis.');
                }
                $colis->retire_par = $retirePar;

                return $caisse;
            },
            trim((string) $code) === '' ? 'Remis sur pièce d\'identité, sans code de retrait' : null);

        $this->messages->annoncerRetrait($colis);

        return $colis;
    }

    private function encaisserGarde(Colis $colis, ?Caisse $caisse, ?int $annoncee): void
    {
        $due = $this->garde->due($colis)['montant'];

        if ($annoncee !== null && $annoncee !== $due) {
            throw new ColisException('Les frais de garde ont changé : '.Montant::fcfa($due).' à encaisser. Vérifiez avec le client, puis validez.');
        }
        if ($due < 1) {
            return;
        }

        if (! $caisse) {
            throw new ColisException('Ce colis a '.Montant::fcfa($due).' de frais de garde. Ouvrez votre caisse pour les encaisser.');
        }
        $colis->frais_garde = $due;
        $colis->frais_garde_caisse_id = $caisse->id;
    }

    /** Un responsable offre la garde. Le colis reste à retirer. */
    public function offrirGarde(Colis $colis, User $agent, string $motif): Colis
    {
        $motif = trim($motif);
        if ($motif === '') {
            throw new ColisException('Indiquez pourquoi la garde est offerte.');
        }
        $due = 0;

        $colis = $this->avancer($colis, $agent, [StatutColis::Arrive], StatutColis::Arrive, function (Colis $colis) use ($agent, &$due): void {
            $due = $this->garde->due($colis)['montant'];
            if ($due < 1) {
                throw new ColisException('Ce colis n\'a pas de frais de garde.');
            }
            $colis->garde_exoneree_par = $agent->id;
        }, 'Frais de garde offerts : '.$motif);

        $this->audit->log('colis.garde.offrir', $colis, ['frais_garde' => $due], ['frais_garde' => 0], $motif);

        return $colis;
    }

    /** Annule un colis pas encore chargé. L'agent rend l'argent à l'expéditeur. */
    public function annuler(Colis $colis, User $agent, string $motif): Colis
    {
        if (trim($motif) === '') {
            throw new ColisException('Indiquez le motif de l\'annulation.');
        }

        $colis = $this->avancer($colis, $agent, [StatutColis::Enregistre], StatutColis::Annule,
            function (Colis $colis): Caisse {
                $caisse = Caisse::withoutGlobalScopes()->lockForUpdate()->find($colis->caisse_id);

                // Une caisse fermée a été comptée : en retirer une somme créerait un écart après coup.
                if (! $caisse?->isOuverte()) {
                    throw new ColisException('La caisse qui a encaissé ce colis est fermée : il ne peut plus être annulé.');
                }

                return $caisse;
            }, trim($motif));

        $this->audit->log('colis.envoi.cancel', $colis, ['statut' => StatutColis::Enregistre->value, 'montant' => $colis->montant],
            ['statut' => StatutColis::Annule->value], trim($motif));

        return $colis;
    }

    /**
     * Seule porte par laquelle un colis change d'étape. `$controle` lève une ColisException
     * pour refuser, et peut compléter le colis avant son enregistrement. S'il rend une caisse,
     * le geste est rattaché à cette session.
     *
     * @param  list<StatutColis>  $depuis
     * @param  Closure(Colis): mixed  $controle
     */
    public function avancer(Colis $colis, User $agent, array $depuis, StatutColis $vers, Closure $controle, ?string $note = null): Colis
    {
        return DB::transaction(function () use ($colis, $agent, $depuis, $vers, $controle, $note): Colis {
            $colis = Colis::whereKey($colis->id)->lockForUpdate()->firstOrFail();

            if ((int) $agent->compagnie_id !== (int) $colis->compagnie_id) {
                throw new ColisException('Ce colis n\'appartient pas à votre compagnie.');
            }
            if (! in_array($colis->statut, $depuis, true)) {
                throw new ColisException($this->refusEtape($colis->statut));
            }

            $retour = $controle($colis);
            if ($vers === StatutColis::Arrive && $colis->statut !== StatutColis::Arrive) {
                $colis->arrive_at = now();
            }
            if ($vers === StatutColis::Retire) {
                $colis->retire_at = now();
            }
            $colis->statut = $vers;
            $colis->save();
            $this->tracer($colis, $agent, $note, $retour instanceof Caisse ? $retour : null);

            return $colis;
        }, 3);
    }

    private function refusEtape(StatutColis $statut): string
    {
        return match ($statut) {
            StatutColis::Enregistre => 'Ce colis n\'est pas encore parti.',
            StatutColis::Embarque => 'Ce colis est en route : son arrivée doit d\'abord être scannée.',
            StatutColis::Transit => 'Ce colis attend de repartir vers sa destination.',
            StatutColis::Manquant => 'Ce colis est signalé manquant : il doit d\'abord être scanné.',
            StatutColis::Perdu => 'Ce colis est déclaré perdu. Un responsable doit d\'abord annuler la déclaration.',
            StatutColis::Arrive => 'Ce colis est déjà arrivé à destination.',
            StatutColis::Retire => 'Ce colis a déjà été remis.',
            StatutColis::Annule => 'Cet envoi est annulé.',
        };
    }

    /** Un compte sans gare attribuée (siège) n'est pas bloqué. */
    public function exigerGare(User $agent, int $gareId, string $message): void
    {
        if ($agent->gareIds() !== [] && ! $agent->estAffecteALaGare($gareId)) {
            throw new ColisException($message);
        }
    }

    /** Six chiffres se devinent : les essais sont comptés par colis. */
    private function verifierCodeRetrait(Colis $colis, string $code): void
    {
        $cle = 'colis-retrait:'.$colis->id;

        if (RateLimiter::tooManyAttempts($cle, self::ESSAIS_CODE_RETRAIT)) {
            throw new ColisException('Trop de codes erronés. Réessayez dans 15 minutes ou demandez une pièce d\'identité.');
        }
        if (! hash_equals($colis->code_retrait, $code)) {
            RateLimiter::hit($cle, self::BLOCAGE_SECONDES);
            throw new ColisException('Code de retrait incorrect.');
        }

        RateLimiter::clear($cle);
    }

    /** Trois lettres de destination, puis six chiffres : lisible à l'œil, sans scanner. */
    private function nouveauCode(Gare $arrivee): string
    {
        $prefixe = $this->prefixe($arrivee->ville_id);

        do {
            $code = $prefixe.str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        } while (Colis::where('code', $code)->exists());

        return $code;
    }

    /**
     * Préfixe de la ville, attribué une fois pour toutes : il est imprimé sur les étiquettes.
     * OUA pour Ouagadougou ; si les trois premières lettres sont prises, une autre lettre du
     * nom remplace la dernière, puis un chiffre.
     */
    private function prefixe(int $villeId): string
    {
        $ville = Ville::whereKey($villeId)->lockForUpdate()->firstOrFail();

        if ($ville->code_colis) {
            return $ville->code_colis;
        }

        $lettres = str_pad(preg_replace('/[^A-Z]/', '', strtoupper(Str::ascii($ville->name))), 3, 'X');
        $pris = Ville::whereNotNull('code_colis')->pluck('code_colis')->flip();

        foreach ([...str_split(substr($lettres, 2)), ...range('2', '9'), ...range('A', 'Z')] as $fin) {
            $candidat = substr($lettres, 0, 2).$fin;

            if (! $pris->has($candidat)) {
                Ville::whereKey($villeId)->update(['code_colis' => $candidat]);

                return $candidat;
            }
        }

        throw new ColisException('Aucun code libre pour la ville '.$ville->name.'.');
    }

    private function tracer(Colis $colis, User $agent, ?string $note = null, ?Caisse $caisse = null): void
    {
        $colis->evenements()->create([
            'statut' => $colis->statut,
            'user_id' => $agent->id,
            'caisse_id' => $caisse?->id,
            'gare_id' => $colis->gare_actuelle_id,
            'voyage_instance_id' => $colis->statut === StatutColis::Embarque ? $colis->voyage_instance_id : null,
            'note' => $note,
        ]);
    }
}
