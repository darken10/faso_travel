<?php

namespace App\Services\Colis;

use App\Enums\StatutColis;
use App\Enums\StatutVoyageInstance;
use App\Exceptions\ColisException;
use App\Helper\Telephone;
use App\Models\Colis\Colis;
use App\Models\Compagnie\Gare;
use App\Models\Finance\Caisse;
use App\Models\User;
use App\Models\Ville\Ville;
use App\Models\Voyage\VoyageInstance;
use App\Notifications\Colis\ColisNotification;
use App\Services\Audit\AuditLogger;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Throwable;

/**
 * Seul endroit où un colis change d'étape, pour le panneau comme pour l'application agent.
 */
class ColisService
{
    private const ESSAIS_CODE_RETRAIT = 5;

    private const BLOCAGE_SECONDES = 900;

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Enregistre un colis déposé au guichet et encaisse son prix dans la caisse de l'agent.
     *
     * @param  array{gare_depart_id: int, gare_arrivee_id: int, expediteur_nom: string, expediteur_telephone: string, destinataire_nom: string, destinataire_telephone: string, description: string, montant: int, poids?: float|null, valeur_declaree?: int|null}  $donnees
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

        $colis = DB::transaction(function () use ($agent, $donnees, $compagnieId, $arrivee, $expediteur, $destinataire): Colis {
            // Verrouillée : la caisse ne doit pas se fermer pendant qu'on y ajoute une somme.
            $caisse = Caisse::withoutGlobalScopes()
                ->where('user_id', $agent->id)->where('compagnie_id', $compagnieId)
                ->where('statut', \App\Enums\StatutCaisse::Ouverte->value)
                ->latest('opened_at')->lockForUpdate()->first();

            if (! $caisse) {
                throw new ColisException('Ouvrez votre caisse avant d\'enregistrer un colis.');
            }

            $colis = Colis::create([
                ...$donnees,
                'expediteur_telephone' => $expediteur,
                'destinataire_telephone' => $destinataire,
                'code' => $this->nouveauCode($arrivee),
                'code_retrait' => str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT),
                'compagnie_id' => $compagnieId,
                'caisse_id' => $caisse->id,
                'user_id' => $agent->id,
                'statut' => StatutColis::Enregistre,
            ]);
            $this->tracer($colis, $agent);

            return $colis;
        });

        $this->prevenir($colis, expediteur: true, destinataire: true);

        return $colis;
    }

    /** Charge le colis dans un car. Rescanné sur un autre départ, il change de car. */
    public function embarquer(Colis $colis, VoyageInstance $instance, User $agent): Colis
    {
        $dejaEnRoute = false;

        $colis = $this->avancer($colis, $agent, [StatutColis::Enregistre, StatutColis::Embarque], StatutColis::Embarque,
            function (Colis $colis) use ($instance, $agent, &$dejaEnRoute): void {
                $this->exigerGare($agent, $colis->gare_depart_id, 'Ce colis part de '.$colis->gareDepart?->name.'.');

                if ((int) $instance->voyage?->compagnie_id !== (int) $colis->compagnie_id) {
                    throw new ColisException('Ce départ n\'appartient pas à votre compagnie.');
                }
                if ($instance->villeDepart()?->id !== $colis->gareDepart?->ville_id || $instance->villeArrive()?->id !== $colis->gareArrivee?->ville_id) {
                    throw new ColisException('Ce car ne fait pas le trajet du colis : '.$colis->trajet().'.');
                }
                if (in_array($instance->statut, [StatutVoyageInstance::ANNULE, StatutVoyageInstance::INACTIF], true)) {
                    throw new ColisException('Ce départ est annulé.');
                }
                if ($instance->getHeureDepart()->lt(now()->subDay())) {
                    throw new ColisException('Ce départ est déjà passé.');
                }
                if ($colis->voyage_instance_id === $instance->id && $colis->statut === StatutColis::Embarque) {
                    throw new ColisException('Ce colis est déjà chargé dans ce car.');
                }

                $dejaEnRoute = $colis->statut === StatutColis::Embarque;
                $colis->voyage_instance_id = $instance->id;
            });

        if (! $dejaEnRoute) {
            $this->prevenir($colis, expediteur: true, destinataire: true);
        }

        return $colis;
    }

    public function receptionner(Colis $colis, User $agent): Colis
    {
        $colis = $this->avancer($colis, $agent, [StatutColis::Embarque], StatutColis::Arrive,
            fn (Colis $colis) => $this->exigerGare($agent, $colis->gare_arrivee_id, 'Ce colis est attendu à '.$colis->gareArrivee?->name.'.'));

        $this->prevenir($colis, expediteur: true, destinataire: true);

        return $colis;
    }

    /**
     * Remet le colis contre le code de retrait, ou contre une pièce d'identité si le code
     * est perdu. La pièce est alors conservée : c'est la seule preuve de la remise.
     */
    public function remettre(Colis $colis, User $agent, string $retirePar, ?string $code = null, ?string $piece = null): Colis
    {
        $retirePar = trim($retirePar);
        $piece = trim((string) $piece);
        if ($retirePar === '') {
            throw new ColisException('Indiquez le nom de la personne qui retire le colis.');
        }

        $colis = $this->avancer($colis, $agent, [StatutColis::Arrive], StatutColis::Retire,
            function (Colis $colis) use ($agent, $retirePar, $code, $piece): void {
                $this->exigerGare($agent, $colis->gare_arrivee_id, 'Ce colis se retire à '.$colis->gareArrivee?->name.'.');

                if (trim((string) $code) !== '') {
                    $this->verifierCodeRetrait($colis, trim($code));
                } elseif ($piece === '') {
                    throw new ColisException('Demandez le code de retrait ou, à défaut, une pièce d\'identité.');
                } else {
                    $colis->piece_identite = $piece;
                }

                $colis->retire_par = $retirePar;
            },
            $piece !== '' && trim((string) $code) === '' ? 'Remis sur pièce d\'identité, sans code de retrait' : null);

        $this->prevenir($colis, expediteur: true, destinataire: false);

        return $colis;
    }

    /** Annule un colis pas encore chargé. L'agent rend l'argent à l'expéditeur. */
    public function annuler(Colis $colis, User $agent, string $motif): Colis
    {
        if (trim($motif) === '') {
            throw new ColisException('Indiquez le motif de l\'annulation.');
        }

        $colis = $this->avancer($colis, $agent, [StatutColis::Enregistre], StatutColis::Annule,
            function (Colis $colis): void {
                $caisse = Caisse::withoutGlobalScopes()->lockForUpdate()->find($colis->caisse_id);

                // Une caisse fermée a été comptée : en retirer une somme créerait un écart après coup.
                if (! $caisse?->isOuverte()) {
                    throw new ColisException('La caisse qui a encaissé ce colis est fermée : il ne peut plus être annulé.');
                }
            }, trim($motif));

        $this->audit->log('colis.envoi.cancel', $colis, ['statut' => StatutColis::Enregistre->value, 'montant' => $colis->montant],
            ['statut' => StatutColis::Annule->value], trim($motif));
        $this->prevenir($colis, expediteur: true, destinataire: true);

        return $colis;
    }

    /**
     * @param  list<StatutColis>  $depuis
     * @param  Closure(Colis): mixed  $controle
     */
    private function avancer(Colis $colis, User $agent, array $depuis, StatutColis $vers, Closure $controle, ?string $note = null): Colis
    {
        return DB::transaction(function () use ($colis, $agent, $depuis, $vers, $controle, $note): Colis {
            $colis = Colis::whereKey($colis->id)->lockForUpdate()->firstOrFail();

            if ((int) $agent->compagnie_id !== (int) $colis->compagnie_id) {
                throw new ColisException('Ce colis n\'appartient pas à votre compagnie.');
            }
            if (! in_array($colis->statut, $depuis, true)) {
                throw new ColisException($this->refusEtape($colis->statut));
            }

            $controle($colis);
            $colis->statut = $vers;
            $colis->save();
            $this->tracer($colis, $agent, $note);

            return $colis;
        });
    }

    private function refusEtape(StatutColis $statut): string
    {
        return match ($statut) {
            StatutColis::Enregistre => 'Ce colis n\'a pas encore été chargé dans un car.',
            StatutColis::Embarque => 'Ce colis est en route : signalez d\'abord son arrivée.',
            StatutColis::Arrive => 'Ce colis est déjà arrivé.',
            StatutColis::Retire => 'Ce colis a déjà été remis.',
            StatutColis::Annule => 'Cet envoi est annulé.',
        };
    }

    /** Un compte sans gare attribuée (siège) n'est pas bloqué. */
    private function exigerGare(User $agent, int $gareId, string $message): void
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

    private function tracer(Colis $colis, User $agent, ?string $note = null): void
    {
        $colis->evenements()->create([
            'statut' => $colis->statut,
            'user_id' => $agent->id,
            'voyage_instance_id' => $colis->statut === StatutColis::Embarque ? $colis->voyage_instance_id : null,
            'note' => $note,
        ]);
    }

    /** Prévenir ne doit jamais faire échouer l'étape : elle est déjà enregistrée. */
    private function prevenir(Colis $colis, bool $expediteur, bool $destinataire): void
    {
        $vus = [];

        foreach ([[$destinataire, $colis->destinataire_telephone, true], [$expediteur, $colis->expediteur_telephone, false]] as [$oui, $telephone, $estDestinataire]) {
            if (! $oui) {
                continue;
            }
            foreach ($this->comptes($telephone) as $user) {
                if (isset($vus[$user->id])) {
                    continue;
                }
                $vus[$user->id] = true;

                try {
                    $user->notify(new ColisNotification($colis, $colis->statut, $estDestinataire));
                } catch (Throwable $e) {
                    Log::warning("[colis {$colis->id}] notification : {$e->getMessage()}");
                }
            }
        }
    }

    /** @return iterable<User> */
    private function comptes(string $telephone): iterable
    {
        return User::whereIn('numero', array_unique([(int) $telephone, (int) substr($telephone, 3)]))
            ->whereNotNull('phone_verified_at')
            ->get()
            ->filter(fn (User $user): bool => Colis::telephoneVerifie($user) === $telephone);
    }
}
