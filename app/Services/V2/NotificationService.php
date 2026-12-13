<?php

namespace App\Services\V2;

use App\Models\User;
use App\Support\BoiteNotifications;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Pagination\LengthAwarePaginator;

/** Notifications de l'application des voyageurs. Celles du travail restent dans le panneau. */
class NotificationService
{
    public function liste(User $user, int $parPage = 15): LengthAwarePaginator
    {
        return BoiteNotifications::pour($user, 'client')->paginate(min(max($parPage, 1), 50))->through($this->presenter(...));
    }

    public function nonLues(User $user): int
    {
        return BoiteNotifications::nonLues($user, 'client');
    }

    /** @return array<string, mixed> */
    public function lire(User $user, string $id): array
    {
        $notification = BoiteNotifications::pour($user, 'client')->findOrFail($id);
        $notification->markAsRead();

        return $this->presenter($notification);
    }

    public function toutLire(User $user): int
    {
        return BoiteNotifications::toutLire($user, 'client');
    }

    public function supprimer(User $user, string $id): bool
    {
        return (bool) BoiteNotifications::pour($user, 'client')->findOrFail($id)->delete();
    }

    public function toutSupprimer(User $user): int
    {
        return BoiteNotifications::pour($user, 'client')->delete();
    }

    /** @return array{id: string, title: string, message: string, type: string, kind: string, read: bool, created_at: string|null, ticket_id: string|null, trip_id: string|null} */
    private function presenter(DatabaseNotification $n): array
    {
        $lisible = BoiteNotifications::lisible($n);
        $voyage = $n->data['trip_id'] ?? null;

        return [
            'id' => $n->id,
            'title' => $lisible['titre'],
            'message' => $lisible['message'],
            'type' => BoiteNotifications::ton($n),
            'kind' => (string) ($n->data['type'] ?? ''),
            'read' => $lisible['lue'],
            'created_at' => $n->created_at?->toIso8601String(),
            'ticket_id' => BoiteNotifications::ticketId($n),
            'trip_id' => is_scalar($voyage) ? (string) $voyage : null,
        ];
    }
}
