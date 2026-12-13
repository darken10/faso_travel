<?php

namespace App\Services\V2;

use App\Enums\MoyenPayment;
use App\Enums\StatutPayement;
use App\Enums\StatutTicket;
use App\Enums\StatutVoyageInstance;
use App\Enums\TypeNotification;
use App\Enums\TypeTicket;
use App\Events\PayementEffectuerEvent;
use App\Events\SendClientTicketByMailEvent;
use App\Exceptions\AchatImpossibleException;
use App\Helper\Payement\OrangePayementHelper;
use App\Models\Finance\PromoCode;
use App\Models\Ticket\Payement;
use App\Models\Ticket\Ticket;
use App\Models\User;
use App\Models\Voyage\VoyageInstance;
use App\Notifications\Ticket\AchatConfirmeNotification;
use App\Services\Loyalty\LoyaltyService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Achat de plusieurs billets en un seul paiement.
 *
 * Les sièges sont réservés avant tout débit : un client n'est jamais facturé pour
 * une place déjà prise. Si le paiement échoue, les réservations sont annulées.
 */
class AchatGroupeService
{
    public const MAX_PASSAGERS = 8;

    public function __construct(
        private readonly TicketService $tickets,
        private readonly LoyaltyService $fidelite,
    ) {}

    /**
     * @param  array<string, mixed>  $donnees  données validées par AchatGroupeRequest
     * @return array{tickets: Collection<int, Ticket>, montant: int, transaction_id: string}
     */
    public function acheterParOrangeMoney(User $acheteur, array $donnees): array
    {
        $type = $donnees['trip_type'] === 'round-trip' ? TypeTicket::AllerRetour : TypeTicket::AllerSimple;

        [$tickets, $montants, $promo] = DB::transaction(
            fn (): array => $this->reserver($donnees, $type)
        );
        $total = array_sum($montants);

        try {
            $paiement = new OrangePayementHelper($donnees['phone_number'], $donnees['otp'], $total);
            $transaction = $paiement->payement();
        } catch (\Throwable $e) {
            $this->liberer($tickets, $promo);
            Log::error('[achat-groupe] fournisseur injoignable', ['exception' => $e::class]);
            throw new AchatImpossibleException('Le service de paiement ne répond pas. Vos places ont été libérées, réessayez.', 503);
        }

        if (! $transaction) {
            $this->liberer($tickets, $promo);
            throw new AchatImpossibleException('Code OTP invalide ou numéro Orange Money incorrect. Veuillez réessayer.', 422);
        }

        try {
            $this->confirmer($tickets, $montants, $donnees, $transaction, $paiement->payementStatut());
        } catch (\Throwable $e) {
            // Le client est débité : la trace doit permettre de rapprocher à la main.
            Log::critical('[achat-groupe] paiement encaissé mais billets non confirmés', [
                'transaction_id' => $transaction['transaction_id'],
                'tickets' => $tickets->pluck('id')->all(),
                'montant' => $total,
                'exception' => $e->getMessage(),
            ]);
            throw new AchatImpossibleException(
                "Votre paiement est passé, mais les billets n'ont pas pu être confirmés. Contactez le support avec la référence {$transaction['transaction_id']}.",
                500,
            );
        }

        $this->apresVente($acheteur, $tickets, $total);

        return ['tickets' => $tickets, 'montant' => $total, 'transaction_id' => $transaction['transaction_id']];
    }

    /** @return array{0: Collection<int, Ticket>, 1: list<int>, 2: ?PromoCode} */
    private function reserver(array $donnees, TypeTicket $type): array
    {
        // Le verrou sérialise les achats simultanés sur un même départ.
        $instance = VoyageInstance::with(['voyage', 'care'])->lockForUpdate()->findOrFail($donnees['trip_id']);
        $passagers = $donnees['passengers'];

        if ($instance->statut === StatutVoyageInstance::ANNULE || $instance->statut === StatutVoyageInstance::INACTIF) {
            throw new AchatImpossibleException("Ce voyage n'est plus en vente.");
        }
        if ($instance->getHeureDepart()->isPast()) {
            throw new AchatImpossibleException('Ce voyage est déjà parti.');
        }

        $occupes = Ticket::where('voyage_instance_id', $instance->id)
            ->where('statut', '!=', StatutTicket::Annuler)
            ->pluck('numero_chaise');
        $capacite = $instance->nb_place ?: ($instance->care?->number_place ?? 50);
        $restantes = max(0, $capacite - $occupes->count());

        if (count($passagers) > $restantes) {
            throw new AchatImpossibleException($restantes === 0
                ? "Désolé, ce voyage n'a plus de places disponibles."
                : "Il ne reste que {$restantes} place(s) sur ce voyage.");
        }

        $sieges = array_column($passagers, 'seat_number');
        $pris = $occupes->intersect($sieges)->unique();
        if ($pris->isNotEmpty()) {
            throw new AchatImpossibleException('Siège(s) déjà réservé(s) : '.$pris->implode(', ').'. Choisissez-en d\'autres.');
        }
        if (max($sieges) > $capacite) {
            throw new AchatImpossibleException("Ce véhicule n'a que {$capacite} sièges.", 422);
        }

        $prixUnitaire = (int) $instance->getPrix($type);
        $brut = $prixUnitaire * count($passagers);
        $promo = $this->promo($donnees['promo_code'] ?? null, $instance, $brut);
        $reduction = $promo?->reductionPour($brut) ?? 0;

        // Le code OTP est généré pour un montant précis : celui que l'application a affiché.
        if (isset($donnees['expected_total']) && (int) $donnees['expected_total'] !== $brut - $reduction) {
            throw new AchatImpossibleException('Le prix de ce voyage a changé. Reprenez la réservation pour voir le nouveau montant.');
        }

        $reductions = $this->repartir($reduction, count($passagers));
        $promo?->increment('used_count');

        $tickets = collect($passagers)->map(function (array $passager, int $i) use ($instance, $type, $promo, $reductions): Ticket {
            $ticket = $this->tickets->createTicket(
                ['voyage_instance_id' => $instance->id, 'type' => $type->value, 'statut' => StatutTicket::EnAttente]
                + $this->donneesPassager($passager)
            );
            if ($promo) {
                $ticket->update(['promo_code_id' => $promo->id, 'reduction' => $reductions[$i]]);
            }

            return $ticket;
        });

        return [$tickets, array_map(fn (int $r): int => $prixUnitaire - $r, $reductions), $promo];
    }

    private function promo(?string $code, VoyageInstance $instance, int $montant): ?PromoCode
    {
        if (! $code) {
            return null;
        }

        $promo = PromoCode::where('compagnie_id', $instance->voyage->compagnie_id)
            ->where('code', strtoupper(trim($code)))
            ->lockForUpdate()
            ->first();

        if (! $promo || ! $promo->isValide($montant)) {
            throw new AchatImpossibleException($promo?->raisonInvalide($montant) ?? 'Code promo introuvable.', 422);
        }

        return $promo;
    }

    /**
     * Répartit un montant entier en parts égales, le reste sur les premières.
     *
     * @return list<int>
     */
    private function repartir(int $montant, int $parts): array
    {
        return array_map(
            fn (int $i): int => intdiv($montant, $parts) + ($i < $montant % $parts ? 1 : 0),
            range(0, $parts - 1),
        );
    }

    /** @return array<string, mixed> */
    private function donneesPassager(array $passager): array
    {
        if ($passager['is_for_self']) {
            return ['seat_number' => $passager['seat_number']];
        }

        $telephone = preg_replace('/\D/', '', $passager['phone'] ?? '');

        return [
            'seat_number' => $passager['seat_number'],
            'autre_personne' => true,
            'first_name' => $passager['first_name'],
            'last_name' => $passager['last_name'],
            'sexe' => $passager['sexe'],
            'lien_relation' => $passager['lien_relation'],
            // L'indicatif est conservé à part : la colonne ne garde que le numéro local.
            'numero' => $telephone !== '' ? substr($telephone, -8) : null,
            'numero_identifiant' => $passager['numero_identifiant'] ?? '+226',
            'email' => $passager['email'] ?? null,
            'note' => $passager['note'] ?? null,
        ];
    }

    /** @param Collection<int, Ticket> $tickets */
    private function confirmer(Collection $tickets, array $montants, array $donnees, array $transaction, StatutPayement $statut): void
    {
        DB::transaction(function () use ($tickets, $montants, $donnees, $transaction, $statut): void {
            foreach ($tickets->values() as $i => $ticket) {
                $ticket->update(['statut' => StatutTicket::Payer]);
                Payement::create([
                    'ticket_id' => $ticket->id,
                    'numero_payment' => $donnees['phone_number'],
                    'montant' => $montants[$i],
                    'trans_id' => $transaction['transaction_id'],
                    'token' => $transaction['token'],
                    'code_otp' => $donnees['otp'],
                    'statut' => $statut,
                    'moyen_payment' => MoyenPayment::ORANGE_MONEY,
                ]);
            }
        });
    }

    /** @param Collection<int, Ticket> $tickets */
    private function liberer(Collection $tickets, ?PromoCode $promo): void
    {
        DB::transaction(function () use ($tickets, $promo): void {
            $tickets->each(fn (Ticket $ticket) => $ticket->update(['statut' => StatutTicket::Annuler]));
            $promo?->decrement('used_count');
        });
    }

    /**
     * Confirmation, fidélité, PDF et courriels : leur échec ne remet jamais en cause la vente.
     *
     * @param  Collection<int, Ticket>  $tickets
     */
    private function apresVente(User $acheteur, Collection $tickets, int $total): void
    {
        // En premier : l'acheteur doit voir la confirmation sans attendre les PDF.
        try {
            $acheteur->notify(new AchatConfirmeNotification($tickets, $total));
        } catch (\Throwable $e) {
            Log::warning('[achat-groupe] confirmation : '.$e->getMessage());
        }

        try {
            $this->fidelite->award($acheteur, $total, $tickets->first());
        } catch (\Throwable $e) {
            Log::warning('[achat-groupe] fidélité : '.$e->getMessage());
        }

        foreach ($tickets as $ticket) {
            try {
                $ticket->load(['voyageInstance.voyage.compagnie', 'voyageInstance.care', 'user', 'autre_personne', 'payements']);
                PayementEffectuerEvent::dispatch($ticket);
                SendClientTicketByMailEvent::dispatch($ticket, TypeNotification::TICKET_PAYER);
            } catch (\Throwable $e) {
                Log::error("[achat-groupe] PDF/courriel du ticket {$ticket->id} : {$e->getMessage()}");
            }
        }
    }
}
