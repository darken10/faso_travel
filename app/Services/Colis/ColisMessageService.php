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
 * Annonce l'arrivée d'un colis par SMS et WhatsApp, à l'expéditeur et au destinataire,
 * qu'ils aient ou non l'application.
 *
 * Les messages sont d'abord écrits en base, puis envoyés après la réponse à l'agent : un
 * service lent ne doit pas bloquer le déchargement du car. La commande
 * `colis:envoyer-messages` reprend ceux que Nexora n'a pas pris et relève l'état des autres.
 */
class ColisMessageService
{
    private const TENTATIVES_MAX = 3;

    /** Au-delà, un état qui ne bouge plus ne bougera plus. */
    private const SUIVI_HEURES = 48;

    public function __construct(
        private readonly NexoraClient $nexora,
        private readonly CompagnieSettingService $reglages,
    ) {}

    public function annoncerArrivee(Colis $colis): void
    {
        try {
            foreach ($this->canaux($colis) as $canal) {
                foreach ($this->personnes($colis) as $role => $telephone) {
                    ColisMessage::firstOrCreate(
                        ['colis_id' => $colis->id, 'role' => $role, 'canal' => $canal],
                        ['telephone' => $telephone, 'statut' => 'en_attente'],
                    );
                }
            }

            $id = $colis->id;
            dispatch(fn () => app(self::class)->envoyerEnAttente($id))->afterResponse();
        } catch (Throwable $e) {
            // L'arrivée est déjà enregistrée : elle ne doit pas échouer pour un message.
            Log::warning("[colis {$colis->id}] messages d'arrivée : {$e->getMessage()}");
        }
    }

    /** Envoie ce qui reste à envoyer. Un colis déjà remis n'intéresse plus personne. */
    public function envoyerEnAttente(?int $colisId = null): int
    {
        $messages = ColisMessage::query()
            ->when($colisId, fn (Builder $q) => $q->where('colis_id', $colisId))
            ->whereIn('statut', ['en_attente', 'echec'])
            ->where('tentatives', '<', self::TENTATIVES_MAX)
            ->whereHas('colis', fn (Builder $q) => $q->where('statut', StatutColis::Arrive))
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

        return $this->envoyerEnAttente($colis->id);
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
        $modele = $message->canal === 'whatsapp' ? config('services.nexora.modeles.colis_arrive_'.$message->role) : null;

        try {
            $id = $this->nexora->envoyer(
                strtoupper($message->canal),
                $message->telephone,
                $message->canal === 'sms' ? $this->texteSms($colis, $message->role) : $this->texte($colis, $message->role),
                // Même clé à chaque essai automatique : si Nexora avait reçu le message malgré une
                // coupure, il ne part pas deux fois. Une relance voulue par l'agent change la clé.
                "colis-message-{$message->id}-{$message->relances}",
                $modele,
                $modele ? $this->variables($colis, $message->role) : [],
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
    private function canaux(Colis $colis): array
    {
        if (! $this->nexora->configure()) {
            return [];
        }

        return array_keys(array_filter([
            'sms' => $this->reglages->get($colis->compagnie_id, CompagnieSettingKey::NOTIF_SMS_ACTIVE),
            'whatsapp' => $this->reglages->get($colis->compagnie_id, CompagnieSettingKey::NOTIF_WHATSAPP_ACTIVE),
        ]));
    }

    /** @return array<string, string> */
    private function personnes(Colis $colis): array
    {
        $personnes = ['destinataire' => $colis->destinataire_telephone, 'expediteur' => $colis->expediteur_telephone];

        // Envoi à soi-même : un seul message, celui qui porte le code.
        return array_unique($personnes);
    }

    private function texte(Colis $colis, string $role): string
    {
        $gare = $colis->gareArrivee?->name;

        return $role === 'destinataire'
            ? "{$colis->compagnie?->name} : votre colis {$colis->codeLisible()} est arrivé à {$gare}. Code de retrait : {$colis->code_retrait}. Ne le donnez qu'au guichet."
            : "{$colis->compagnie?->name} : votre colis {$colis->codeLisible()} est arrivé à {$gare}. {$colis->destinataire_nom} peut le retirer.";
    }

    /** Sans accents : un seul caractère accentué rare fait passer un SMS de 160 à 70 signes, donc le double du prix. */
    private function texteSms(Colis $colis, string $role): string
    {
        $signature = trim((string) $this->reglages->get($colis->compagnie_id, CompagnieSettingKey::SIGNATURE_SMS));

        return Str::ascii(trim($this->texte($colis, $role).' '.$signature));
    }

    /** @return array<string, string> */
    private function variables(Colis $colis, string $role): array
    {
        return [
            'nom' => $role === 'destinataire' ? $colis->destinataire_nom : $colis->expediteur_nom,
            'compagnie' => (string) $colis->compagnie?->name,
            'colis' => $colis->codeLisible(),
            'gare' => (string) $colis->gareArrivee?->name,
            ...($role === 'destinataire' ? ['code_retrait' => $colis->code_retrait] : ['destinataire' => $colis->destinataire_nom]),
        ];
    }
}
