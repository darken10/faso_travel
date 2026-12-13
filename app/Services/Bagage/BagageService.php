<?php

namespace App\Services\Bagage;

use App\Enums\CompagnieSettingKey;
use App\Enums\StatutTicket;
use App\Enums\StatutVoyageInstance;
use App\Exceptions\BagageException;
use App\Models\Bagage\Bagage;
use App\Models\Bagage\BagagePiece;
use App\Models\Finance\Caisse;
use App\Models\Ticket\Ticket;
use App\Models\User;
use App\Models\Voyage\VoyageInstance;
use App\Services\Audit\AuditLogger;
use App\Services\Compagnie\CompagnieSettingService;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Bagages des passagers : pesés et étiquetés au guichet, scannés au chargement du car, puis
 * quand ils sont rendus.
 */
class BagageService
{
    public const PIECES_MAX = 20;

    public function __construct(private readonly CompagnieSettingService $reglages, private readonly AuditLogger $audit) {}

    /**
     * Billets dont le passager peut encore déposer des bagages.
     *
     * @return Collection<int, Ticket>
     */
    public function chercherBillets(User $agent, string $saisie, int $limite = 8): Collection
    {
        $saisie = trim($saisie);
        if (mb_strlen($saisie) < 3) {
            return collect();
        }
        $chiffres = preg_replace('/\D/', '', $saisie);
        $personne = fn (Builder $q) => $q->where(fn (Builder $q) => $q
            ->where('name', 'like', "%{$saisie}%")
            ->orWhereRaw("concat_ws(' ', first_name, last_name) like ?", ["%{$saisie}%"])
            ->orWhereRaw("concat_ws(' ', last_name, first_name) like ?", ["%{$saisie}%"])
            ->when(strlen($chiffres) >= 6, fn (Builder $q) => $q->orWhere('numero', 'like', "%{$chiffres}%")));

        return $this->billets($agent)
            ->where(fn (Builder $q) => $q->where('numero_ticket', 'like', "%{$saisie}%")->orWhere('code_qr', $saisie)
                ->orWhere(fn (Builder $q) => $q->where('is_my_ticket', true)->whereHas('user', $personne))
                ->orWhereHas('autre_personne', $personne))
            ->limit($limite)->get();
    }

    public function billet(User $agent, int $id): ?Ticket
    {
        return $this->billets($agent)->find($id);
    }

    private function billets(User $agent): Builder
    {
        $gares = $agent->gareIds();

        return Ticket::ofCompagnie((int) $agent->compagnie_id)
            ->whereIn('statut', [StatutTicket::Payer, StatutTicket::Valider])
            ->whereHas('voyageInstance', fn (Builder $q) => $q
                ->whereDate('date', '>=', today()->subDay())
                ->whereNotIn('statut', [StatutVoyageInstance::ANNULE, StatutVoyageInstance::INACTIF])
                ->when($gares !== [], fn (Builder $q) => $q->whereHas('voyage', fn (Builder $q) => $q->whereIn('depart_id', $gares))))
            ->with(['user', 'autre_personne', 'voyageInstance.voyage.trajet.depart', 'voyageInstance.voyage.trajet.arriver', 'voyageInstance.voyage.gareDepart'])
            ->orderBy('date')->orderBy('id');
    }

    /**
     * Supplément pour des bagages de plus. La franchise vaut pour tout le billet : ce que le
     * passager a déjà déposé la consomme.
     *
     * @return array{franchise: float, deja: float, facture: float, prix_kg: int, montant: int}
     */
    public function supplement(Ticket $ticket, int $compagnieId, float $poids): array
    {
        $franchise = (float) $this->reglages->get($compagnieId, CompagnieSettingKey::BAGAGE_GRATUIT_KG);
        $prixKg = (int) $this->reglages->get($compagnieId, CompagnieSettingKey::PRIX_KG_SUPPLEMENTAIRE);
        $deja = Bagage::where('ticket_id', $ticket->id)->enCours()->get();
        $total = (float) $deja->sum('poids') + $poids;
        $facture = round(max(0, $total - $franchise - (float) $deja->sum('poids_facture')), 1);

        return [
            'franchise' => $franchise, 'deja' => (float) $deja->sum('poids'), 'facture' => $facture, 'prix_kg' => $prixKg,
            // Au multiple de 5 F le plus proche : il n'existe pas de plus petite pièce.
            'montant' => (int) (round($facture * $prixKg / 5) * 5),
        ];
    }

    /**
     * Enregistre une pesée et encaisse le supplément.
     *
     * @param  list<string>  $descriptions  Une par bagage, vide si l'agent n'a rien précisé.
     * @param  int|null  $annonce  Supplément affiché au guichet : il ne doit pas changer dans le dos de l'agent.
     */
    public function enregistrer(User $agent, Ticket $ticket, array $descriptions, float $poids, ?int $annonce = null): Bagage
    {
        $descriptions = array_values(array_map(fn ($d): string => trim((string) $d), $descriptions));
        $poids = round($poids, 1);

        if ($descriptions === [] || count($descriptions) > self::PIECES_MAX) {
            throw new BagageException('Indiquez entre 1 et '.self::PIECES_MAX.' bagages.');
        }
        if ($poids < 0.1 || $poids > 999) {
            throw new BagageException('Indiquez le poids total des bagages.');
        }

        return DB::transaction(function () use ($agent, $ticket, $descriptions, $poids, $annonce): Bagage {
            // Verrou sur le billet : deux pesées simultanées compteraient deux fois la franchise.
            Ticket::whereKey($ticket->id)->lockForUpdate()->first();
            $ticket = $this->billet($agent, $ticket->id)
                ?? throw new BagageException('Ce billet n\'est pas valable pour un départ de votre gare.');

            $s = $this->supplement($ticket, (int) $agent->compagnie_id, $poids);
            if ($annonce !== null && $annonce !== $s['montant']) {
                throw new BagageException('Le supplément a changé : '.number_format($s['montant'], 0, ',', ' ').' F. Vérifiez, puis validez.');
            }

            $caisse = null;
            if ($s['montant'] > 0) {
                $caisse = Caisse::verrouillerOuverte($agent)
                    ?? throw new BagageException('Ouvrez votre caisse pour encaisser le supplément.');
            }

            $bagage = Bagage::create([
                'compagnie_id' => $agent->compagnie_id, 'ticket_id' => $ticket->id,
                'gare_id' => $ticket->voyageInstance->voyage->depart_id, 'user_id' => $agent->id, 'caisse_id' => $caisse?->id,
                'poids' => $poids, 'poids_facture' => $s['facture'], 'prix_kg' => $s['prix_kg'], 'montant' => $s['montant'],
            ]);
            foreach ($descriptions as $i => $description) {
                $bagage->pieces()->create(['code' => $this->nouveauCode(), 'rang' => $i + 1, 'description' => mb_substr($description, 0, 120) ?: null]);
            }
            if (! $ticket->a_bagage) {
                $ticket->update(['a_bagage' => true]);
            }

            return $bagage;
        }, 3);
    }

    /** Annule une pesée dont aucun bagage n'est encore en soute. Le supplément est rendu au passager. */
    public function annuler(Bagage $bagage, User $agent, string $motif): Bagage
    {
        $motif = trim($motif);
        if (mb_strlen($motif) < 5) {
            throw new BagageException('Indiquez le motif de l\'annulation.');
        }

        $bagage = DB::transaction(function () use ($bagage, $agent, $motif): Bagage {
            $bagage = $this->verrouiller($bagage->id, $agent);
            if ($bagage->annule_at) {
                throw new BagageException('Cette pesée est déjà annulée.');
            }
            if ($bagage->pieces()->where(fn ($q) => $q->whereNotNull('charge_at')->orWhereNotNull('remis_at'))->exists()) {
                throw new BagageException('Un de ces bagages est déjà chargé : la pesée ne s\'annule plus.');
            }
            if ($bagage->montant > 0 && ! Caisse::withoutGlobalScopes()->lockForUpdate()->find($bagage->caisse_id)?->isOuverte()) {
                // Une caisse fermée a été comptée : en retirer une somme créerait un écart après coup.
                throw new BagageException('La caisse qui a encaissé ce supplément est fermée : la pesée ne s\'annule plus.');
            }
            $bagage->update(['annule_at' => now(), 'annule_par' => $agent->id, 'annule_motif' => mb_substr($motif, 0, 255)]);

            return $bagage;
        });

        $this->audit->log('bagage.annuler', $bagage, ['montant' => $bagage->montant], ['annule' => true], $motif);

        return $bagage;
    }

    public function charger(User $agent, string $code, string $voyageInstanceId): BagagePiece
    {
        return $this->surPiece($agent, $code, function (BagagePiece $piece) use ($agent, $voyageInstanceId): void {
            $ticket = $piece->bagage->ticket;
            $this->exigerGare($agent, $ticket->voyageInstance?->voyage?->depart_id, 'Ce car ne part pas de votre gare.');

            if ($piece->remis_at) {
                throw new BagageException('Ce bagage a déjà été rendu à '.$piece->bagage->passager().'.');
            }
            if ((string) $ticket->voyage_instance_id !== $voyageInstanceId) {
                throw new BagageException('Ce bagage ne part pas dans ce car. Il va '.$this->depart($ticket->voyageInstance).'.');
            }
            if (! in_array($ticket->statut, [StatutTicket::Payer, StatutTicket::Valider], true)) {
                throw new BagageException('Le billet de '.$piece->bagage->passager().' n\'est plus valable : gardez ce bagage à quai.');
            }
            if ($piece->charge_at) {
                throw new BagageException('Ce bagage est déjà chargé.');
            }
            $piece->update(['charge_at' => now(), 'charge_par' => $agent->id, 'voyage_instance_id' => $voyageInstanceId]);
        });
    }

    /** Retire de la soute un bagage scanné par erreur. */
    public function decharger(User $agent, string $code): BagagePiece
    {
        return $this->surPiece($agent, $code, function (BagagePiece $piece) use ($agent): void {
            $this->exigerGare($agent, $piece->voyageInstance?->voyage?->depart_id, 'Ce car ne part pas de votre gare.');
            if (! $piece->charge_at || $piece->remis_at) {
                throw new BagageException('Ce bagage n\'est pas en soute.');
            }
            $piece->update(['charge_at' => null, 'charge_par' => null, 'voyage_instance_id' => null]);
        });
    }

    /** @param bool $confirme L'agent rend un bagage qui n'avait pas été scanné au départ. */
    public function rendre(User $agent, string $code, bool $confirme = false): BagagePiece
    {
        return $this->surPiece($agent, $code, function (BagagePiece $piece) use ($agent, $confirme): void {
            if ($piece->remis_at) {
                throw new BagageException('Ce bagage a déjà été rendu le '.$piece->remis_at->format('d/m à H:i').'.');
            }
            if (! $piece->charge_at && ! $confirme) {
                throw new BagageException('Ce bagage n\'a pas été scanné au départ.', raison: BagageException::NON_CHARGE);
            }
            $piece->update(['remis_at' => now(), 'remis_par' => $agent->id]);
        });
    }

    /** @param Closure(BagagePiece): void $action */
    private function surPiece(User $agent, string $code, Closure $action): BagagePiece
    {
        return DB::transaction(function () use ($agent, $code, $action): BagagePiece {
            $piece = BagagePiece::where('code', BagagePiece::lireCode($code))
                ->whereHas('bagage', fn ($q) => $q->ofCompagnie((int) $agent->compagnie_id))
                ->lockForUpdate()->first() ?? throw new BagageException('Aucun bagage de votre compagnie ne porte ce code.', 404);
            $piece->load(['bagage.ticket.autre_personne', 'bagage.ticket.voyageInstance.voyage', 'voyageInstance.voyage']);

            if ($piece->bagage->annule_at) {
                throw new BagageException('La pesée de ce bagage est annulée : il doit repasser au guichet.');
            }
            $action($piece);

            return $piece;
        }, 3);
    }

    private function verrouiller(int $id, User $agent): Bagage
    {
        return Bagage::ofCompagnie((int) $agent->compagnie_id)->whereKey($id)->lockForUpdate()->first()
            ?? throw new BagageException('Cette pesée est introuvable.', 404);
    }

    /** Un compte sans gare attribuée (siège) n'est pas bloqué. */
    private function exigerGare(User $agent, ?int $gareId, string $message): void
    {
        if ($agent->gareIds() !== [] && ! $agent->estAffecteALaGare((int) $gareId)) {
            throw new BagageException($message);
        }
    }

    private function depart(?VoyageInstance $instance): string
    {
        return $instance
            ? 'à '.($instance->villeArrive()?->name ?? 'une autre ville').', départ du '.$instance->getHeureDepart()->format('d/m à H:i')
            : 'dans un autre car';
    }

    private function nouveauCode(): string
    {
        do {
            $code = 'BG'.str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        } while (BagagePiece::where('code', $code)->exists());

        return $code;
    }
}
