<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;

/**
 * Les notifications d'un compte, séparées par espace.
 *
 * Un employé peut aussi voyager avec le même compte : les alertes de son travail restent dans le
 * panneau de la compagnie, celles de ses billets dans l'espace client. L'espace se lit dans les
 * données : `chemin_compagnie` ou `chemin_admin`, sinon c'est une notification de client.
 */
final class BoiteNotifications
{
    /** Nature affichée dans les panneaux. */
    private const NATURES = ['colis' => 'Colis', 'bordereau' => 'Caisse', 'entretien' => 'Entretien', 'incident' => 'Incident en route'];

    /** @return MorphMany<DatabaseNotification, User> */
    public static function pour(User $user, string $espace): MorphMany
    {
        $requete = $user->notifications();

        match ($espace) {
            'compagnie', 'admin' => $requete->whereNotNull('data->chemin_'.$espace),
            default => $requete->where(fn (Builder $q) => $q->whereNull('data->chemin_compagnie')->whereNull('data->chemin_admin')),
        };

        return $requete;
    }

    public static function nonLues(User $user, string $espace): int
    {
        return self::pour($user, $espace)->whereNull('read_at')->count();
    }

    public static function toutLire(User $user, string $espace): int
    {
        return self::pour($user, $espace)->whereNull('read_at')->update(['read_at' => now()]);
    }

    /** Page à ouvrir dans le panneau, ou null si la notification ne mène nulle part. */
    public static function adresse(DatabaseNotification $n, string $espace): ?string
    {
        $chemin = $n->data['chemin_'.$espace] ?? null;

        return is_string($chemin) && $chemin !== '' ? Espaces::url($espace, $chemin) : null;
    }

    /** Les anciennes notifications ont enregistré le ticket entier, ou `{id: …}`, au lieu de son numéro. */
    public static function ticketId(DatabaseNotification $n): ?string
    {
        $ticket = $n->data['ticket_id'] ?? $n->data['ticket'] ?? null;
        $id = is_array($ticket) ? ($ticket['id'] ?? null) : $ticket;

        return $id === null || is_array($id) ? null : (string) $id;
    }

    /** @return array{id: string, titre: string, message: string, nature: string, lue: bool, date: \Illuminate\Support\Carbon} */
    public static function lisible(DatabaseNotification $n): array
    {
        $type = (string) ($n->data['type'] ?? '');

        return [
            'id' => $n->id,
            'titre' => (string) ($n->data['title'] ?? self::titreParDefaut($type)),
            'message' => (string) ($n->data['message'] ?? ''),
            'nature' => self::NATURES[$type] ?? 'Information',
            'lue' => $n->read_at !== null,
            'date' => $n->created_at,
        ];
    }

    /** Ton du message pour l'application des voyageurs : info, success, warning ou error. */
    public static function ton(DatabaseNotification $n): string
    {
        return match ((string) ($n->data['type'] ?? '')) {
            'PAYER', 'Payer Ticket', 'VALIDATED', 'ACTIVE', 'RECEIVED', 'Recevoir Ticket', 'SENDED', 'purchase_confirmed', 'bon_voyage', 'trip_alert' => 'success',
            'MISE PAUSE', 'VOYAGE_RETARDE', 'REPORTED', 'departure_reminder' => 'warning',
            'VOYAGE_ANNULE', 'CLOSED' => 'error',
            default => 'info',
        };
    }

    private static function titreParDefaut(string $type): string
    {
        return match ($type) {
            'PAYER', 'Payer Ticket' => 'Ticket payé',
            'VALIDATED' => 'Ticket validé',
            'MISE PAUSE' => 'Ticket mis en pause',
            'ACTIVE' => 'Ticket réactivé',
            'CLOSED' => 'Ticket fermé',
            'SENDED' => 'Ticket envoyé',
            'RECEIVED', 'Recevoir Ticket' => 'Ticket reçu',
            'VOYAGE_ANNULE' => 'Voyage annulé',
            'VOYAGE_RETARDE' => 'Voyage retardé',
            default => Str::contains($type, 'icket') || $type === 'UPDATED' || $type === 'REPORTED' ? 'Ticket mis à jour' : 'Notification',
        };
    }
}
