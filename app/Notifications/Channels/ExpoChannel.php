<?php

namespace App\Notifications\Channels;

use App\Models\PushToken;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ExpoChannel
{
    public function send(object $notifiable, Notification $notification): void
    {
        if (!method_exists($notification, 'toExpo')) {
            return;
        }

        $tokens = method_exists($notifiable, 'routeNotificationForExpo')
            ? $notifiable->routeNotificationForExpo()
            : [];

        // Ne garde que les tokens Expo valides.
        $tokens = array_values(array_filter($tokens, fn ($t) => is_string($t) && str_starts_with($t, 'ExponentPushToken')));

        if (empty($tokens)) {
            return;
        }

        $payload = $notification->toExpo($notifiable); // ['title' => , 'body' => , 'data' => []]

        $messages = array_map(fn ($token) => [
            'to'    => $token,
            'title' => $payload['title'] ?? 'LIPTRA',
            'body'  => $payload['body'] ?? '',
            'data'  => $payload['data'] ?? [],
            'sound' => 'default',
            // Remise immédiate, même téléphone en veille.
            'priority'  => 'high',
            // Canal Android créé par l'application : c'est lui qui porte l'icône LIPTRA.
            'channelId' => 'default',
        ], $tokens);

        try {
            $reponse = Http::withHeaders([
                'Accept'       => 'application/json',
                'Content-Type' => 'application/json',
            ])->timeout(5)->post('https://exp.host/--/api/v2/push/send', $messages);

            $this->traiterRefus((array) $reponse->json('data', []), $tokens, $reponse->status());
        } catch (\Throwable $e) {
            Log::warning('[ExpoChannel] envoi push échoué : ' . $e->getMessage());
        }
    }

    /**
     * Expo répond 200 même quand il refuse un envoi : sans lire chaque accusé,
     * une configuration Firebase manquante passerait inaperçue.
     *
     * @param  array<int, array<string, mixed>>  $accuses  dans l'ordre des jetons envoyés
     * @param  list<string>  $tokens
     */
    private function traiterRefus(array $accuses, array $tokens, int $statut): void
    {
        if ($statut >= 400) {
            Log::warning("[ExpoChannel] Expo a répondu {$statut}");

            return;
        }

        foreach ($accuses as $i => $accuse) {
            if (($accuse['status'] ?? 'ok') !== 'error') {
                continue;
            }

            $erreur = $accuse['details']['error'] ?? 'inconnue';
            if ($erreur === 'DeviceNotRegistered' && isset($tokens[$i])) {
                // Application désinstallée : ce jeton ne servira plus jamais.
                PushToken::where('token', $tokens[$i])->delete();

                continue;
            }

            Log::warning("[ExpoChannel] notification refusée ({$erreur}) : ".($accuse['message'] ?? ''));
        }
    }
}
