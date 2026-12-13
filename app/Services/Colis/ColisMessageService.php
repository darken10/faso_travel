<?php

namespace App\Services\Colis;

use App\Enums\CompagnieSettingKey;
use App\Enums\StatutColis;
use App\Models\Colis\Colis;
use App\Models\Colis\ColisMessage;
use App\Services\Compagnie\CompagnieSettingService;
use App\Services\Messagerie\NexoraClient;
use App\Services\Messagerie\NexoraException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * SMS et WhatsApp aux clients, qu'ils aient ou non l'application.
 *
 * L'arrivée s'annonce quand le guichet le demande, en une fois pour tous les colis pointés.
 * Le retrait s'annonce tout seul à l'expéditeur.
 *
 * Les messages sont d'abord écrits en base, puis envoyés après la réponse à l'agent. La
 * commande `colis:envoyer-messages` reprend ceux que Nexora n'a pas pris et relève l'état
 * des autres.
 */
class ColisMessageService
{
    private const TENTATIVES_MAX = 3;

    private const RELANCES_MAX = 3;

    /** Au-delà, un état qui ne bouge plus ne bougera plus. */
    private const SUIVI_HEURES = 48;

    public function __construct(
        private readonly NexoraClient $nexora,
        private readonly CompagnieSettingService $reglages,
        private readonly ColisGardeService $garde,
    ) {}

    /**
     * Annonce l'arrivée de plusieurs colis. Un message déjà préparé ne l'est pas deux fois.
     *
     * @param  iterable<Colis>  $colis
     * @param  list<string>  $roles  'destinataire', 'expediteur'
     * @return int Nombre de messages préparés.
     */
    public function annoncerArrivee(iterable $colis, array $roles = ['destinataire']): int
    {
        $prepares = 0;
        $ids = [];

        foreach ($colis as $c) {
            if ($c->statut === StatutColis::Arrive) {
                $prepares += $this->preparer($c, ColisMessage::ARRIVEE, $roles);
                $ids[] = $c->id;
            }
        }
        if ($prepares > 0) {
            dispatch(fn () => app(self::class)->envoyerEnAttente($ids))->afterResponse();
        }

        return $prepares;
    }

    /** Prévient l'expéditeur que son colis a été retiré. */
    public function annoncerRetrait(Colis $colis): void
    {
        try {
            if ($this->preparer($colis, ColisMessage::RETRAIT, ['expediteur']) > 0) {
                $id = $colis->id;
                dispatch(fn () => app(self::class)->envoyerEnAttente([$id]))->afterResponse();
            }
        } catch (Throwable $e) {
            // Le colis est déjà dans les mains du client : la remise ne doit pas échouer pour un message.
            Log::warning("[colis {$colis->id}] message de retrait : {$e->getMessage()}");
        }
    }

    /**
     * Rappelle aux clients les colis qui attendent. Un colis arrivé depuis longtemps reçoit la
     * relance de son ancienneté, pas toutes celles qu'il a manquées.
     *
     * @return int Nombre de messages préparés. `envoyerEnAttente` les transmet ensuite.
     */
    public function relancerNonRetires(): int
    {
        $prepares = 0;

        foreach (Colis::where('statut', StatutColis::Arrive)->distinct()->pluck('compagnie_id') as $compagnieId) {
            $tousLes = (int) $this->reglages->get((int) $compagnieId, CompagnieSettingKey::COLIS_RELANCE_JOURS);
            if ($tousLes < 1 || ! $this->actif((int) $compagnieId)) {
                continue;
            }

            Colis::ofCompagnie((int) $compagnieId)->where('statut', StatutColis::Arrive)
                ->where('arrive_at', '<=', today()->subDays($tousLes - 1))
                ->chunkById(200, function ($colis) use ($tousLes, &$prepares): void {
                    foreach ($colis as $c) {
                        $jours = (int) $c->arrive_at->copy()->startOfDay()->diffInDays(today());
                        $rang = min(self::RELANCES_MAX, intdiv($jours, $tousLes));

                        if ($rang > 0) {
                            $prepares += $this->preparer($c, ColisMessage::RELANCE.$rang, $rang === self::RELANCES_MAX ? ['destinataire', 'expediteur'] : ['destinataire']);
                        }
                    }
                });
        }

        return $prepares;
    }

    /** La compagnie peut-elle envoyer des messages ? */
    public function actif(int $compagnieId): bool
    {
        return $this->canaux($compagnieId) !== [];
    }

    /** @param list<string> $roles */
    private function preparer(Colis $colis, string $evenement, array $roles): int
    {
        $prepares = 0;

        foreach ($this->canaux((int) $colis->compagnie_id) as $canal) {
            foreach (array_intersect_key($this->personnes($colis), array_flip($roles)) as $role => $telephone) {
                $prepares += (int) ColisMessage::firstOrCreate(
                    ['colis_id' => $colis->id, 'evenement' => $evenement, 'role' => $role, 'canal' => $canal],
                    ['telephone' => $telephone, 'statut' => 'en_attente'],
                )->wasRecentlyCreated;
            }
        }

        return $prepares;
    }

    /**
     * Envoie ce qui reste à envoyer. Un message que la situation a dépassé ne part plus.
     *
     * @param  list<int>|null  $colisIds
     */
    public function envoyerEnAttente(?array $colisIds = null): int
    {
        $messages = ColisMessage::query()
            ->when($colisIds !== null, fn (Builder $q) => $q->whereIn('colis_id', $colisIds))
            ->whereIn('statut', ['en_attente', 'echec'])
            ->where('tentatives', '<', self::TENTATIVES_MAX)
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $q) => $q->where('evenement', '!=', ColisMessage::RETRAIT)
                    ->whereHas('colis', fn (Builder $q) => $q->where('statut', StatutColis::Arrive)))
                ->orWhere('evenement', ColisMessage::RETRAIT))
            ->with(['colis.gareArrivee', 'colis.compagnie'])
            ->limit(200)->get();

        return $messages->filter(fn (ColisMessage $m): bool => $this->envoyer($m))->count();
    }

    /** Nouvel essai demandé au guichet, y compris après les trois essais automatiques. */
    public function relancer(Colis $colis): int
    {
        // Ce que Nexora a déjà accepté est en chemin : le relancer l'enverrait deux fois.
        $colis->messages()->whereIn('statut', ['echec', 'en_attente', 'en_cours'])
            ->increment('relances', 1, ['statut' => 'en_attente', 'tentatives' => 0, 'erreur' => null]);

        return $this->envoyerEnAttente([$colis->id]);
    }

    private function envoyer(ColisMessage $message): bool
    {
        // Réservation atomique : la commande planifiée et l'envoi direct peuvent se croiser.
        $reserve = ColisMessage::whereKey($message->id)->whereIn('statut', ['en_attente', 'echec'])
            ->update(['statut' => 'en_cours', 'tentatives' => $message->tentatives + 1]);

        if (! $reserve) {
            return false;
        }

        $colis = $message->colis;
        $modele = $message->canal === 'whatsapp' ? config('services.nexora.modeles.'.match (true) {
            $message->evenement === ColisMessage::RETRAIT => 'colis_retire',
            $message->estRelance() => 'colis_relance',
            default => 'colis_arrive',
        }.'_'.$message->role) : null;

        try {
            $id = $this->nexora->envoyer(
                strtoupper($message->canal),
                $message->telephone,
                $message->canal === 'sms' ? $this->texteSms($colis, $message) : $this->texte($colis, $message),
                // Même clé à chaque essai automatique : si Nexora avait reçu le message malgré une
                // coupure, il ne part pas deux fois. Une relance voulue par l'agent change la clé.
                "colis-message-{$message->id}-{$message->relances}",
                $modele,
                $modele ? $this->variables($colis, $message) : [],
            );
            ColisMessage::whereKey($message->id)->update(['statut' => 'soumis', 'nexora_id' => $id, 'erreur' => null, 'envoye_at' => now()]);

            return true;
        } catch (Throwable $e) {
            $definitif = $e instanceof NexoraException && ! $e->provisoire;
            ColisMessage::whereKey($message->id)->update([
                'statut' => 'echec',
                'erreur' => mb_substr($e instanceof NexoraException ? $e->getMessage() : 'Erreur interne lors de l\'envoi.', 0, 250),
                ...($definitif ? ['tentatives' => self::TENTATIVES_MAX] : []),
            ]);
            Log::warning("[colis {$message->colis_id}] {$message->canal} {$message->role} : {$e->getMessage()}");

            return false;
        }
    }

    /** Relève auprès de Nexora ce que sont devenus les messages acceptés. */
    public function suivre(): int
    {
        $messages = ColisMessage::whereIn('statut', ['soumis', 'envoye'])
            ->whereNotNull('nexora_id')
            ->where('envoye_at', '>=', now()->subHours(self::SUIVI_HEURES))
            ->limit(200)->get();
        $changes = 0;

        foreach ($messages as $message) {
            try {
                $etat = $this->nexora->etat($message->nexora_id);
            } catch (NexoraException $e) {
                Log::warning("[colis] suivi Nexora : {$e->getMessage()}");

                if ($e->provisoire) {
                    break; // Service en panne : inutile d'insister sur les suivants.
                }

                continue;
            }

            $statut = match ($etat['status']) {
                'SENT' => 'envoye',
                'DELIVERED' => 'remis',
                'FAILED', 'CANCELLED' => 'echec',
                default => 'soumis',
            };

            if ($statut !== $message->statut) {
                // Nexora a déjà fait ses propres essais : pas de reprise automatique.
                $message->update(['statut' => $statut] + ($statut === 'echec'
                    ? ['erreur' => mb_substr($etat['error'] ?? 'Message non remis.', 0, 250), 'tentatives' => self::TENTATIVES_MAX] : []));
                $changes++;
            }
        }

        return $changes;
    }

    /** @return list<string> */
    private function canaux(int $compagnieId): array
    {
        if (! $this->nexora->configure()) {
            return [];
        }

        return array_keys(array_filter([
            'sms' => $this->reglages->get($compagnieId, CompagnieSettingKey::NOTIF_SMS_ACTIVE),
            'whatsapp' => $this->reglages->get($compagnieId, CompagnieSettingKey::NOTIF_WHATSAPP_ACTIVE),
        ]));
    }

    /** @return array<string, string> */
    private function personnes(Colis $colis): array
    {
        $personnes = ['destinataire' => $colis->destinataire_telephone, 'expediteur' => $colis->expediteur_telephone];

        // Envoi à soi-même : un seul message, celui qui porte le code.
        return array_unique($personnes);
    }

    private function texte(Colis $colis, ColisMessage $message): string
    {
        $debut = "{$colis->compagnie?->name} : votre colis {$colis->codeLisible()}";
        $gare = $colis->gareArrivee?->name;

        return match (true) {
            $message->evenement === ColisMessage::RETRAIT => "{$debut} a été retiré à {$gare} par {$colis->retire_par}, le {$colis->retire_at?->format('d/m à H:i')}.",
            $message->estRelance() && $message->role === 'destinataire' => "{$debut} vous attend à {$gare} depuis le {$colis->arrive_at?->format('d/m')}. Code de retrait : {$colis->code_retrait}.{$this->texteGarde($colis)}",
            $message->estRelance() => "{$debut} attend toujours à {$gare}. Prévenez {$colis->destinataire_nom}.",
            $message->role === 'destinataire' => "{$debut} est arrivé à {$gare}. Code de retrait : {$colis->code_retrait}. Ne le donnez qu'au guichet.",
            default => "{$debut} est arrivé à {$gare}. {$colis->destinataire_nom} peut le retirer.",
        };
    }

    private function texteGarde(Colis $colis): string
    {
        $due = $this->garde->due($colis);

        return $due['montant'] > 0 ? ' Frais de garde : '.number_format($due['montant'], 0, ',', ' ').' F à ce jour.' : '';
    }

    /** Sans accents : un seul caractère accentué rare fait passer un SMS de 160 à 70 signes, donc le double du prix. */
    private function texteSms(Colis $colis, ColisMessage $message): string
    {
        $signature = trim((string) $this->reglages->get($colis->compagnie_id, CompagnieSettingKey::SIGNATURE_SMS));

        return Str::ascii(trim($this->texte($colis, $message).' '.$signature));
    }

    /** @return array<string, string> */
    private function variables(Colis $colis, ColisMessage $message): array
    {
        return [
            'nom' => $message->role === 'destinataire' ? $colis->destinataire_nom : $colis->expediteur_nom,
            'compagnie' => (string) $colis->compagnie?->name,
            'colis' => $colis->codeLisible(),
            'gare' => (string) $colis->gareArrivee?->name,
            ...match (true) {
                $message->evenement === ColisMessage::RETRAIT => ['retire_par' => (string) $colis->retire_par],
                $message->role === 'destinataire' => ['code_retrait' => $colis->code_retrait],
                default => ['destinataire' => $colis->destinataire_nom],
            },
        ];
    }
}
