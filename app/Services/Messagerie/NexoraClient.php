<?php

namespace App\Services\Messagerie;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** API machine de Nexora, qui transmet les SMS et WhatsApp aux opérateurs. */
class NexoraClient
{
    private const DELAI_SECONDES = 10;

    public function configure(): bool
    {
        return filled(config('services.nexora.url')) && filled(config('services.nexora.key'));
    }

    /**
     * Soumet un message et renvoie son identifiant Nexora. L'acceptation n'est pas une
     * livraison : celle-ci se lit ensuite avec `etat()`.
     *
     * @param  'SMS'|'WHATSAPP'  $canal
     * @param  string  $telephone  Chiffres seuls, indicatif compris.
     * @param  array<string, string>  $variables
     */
    public function envoyer(string $canal, string $telephone, string $texte, string $cleIdempotence, ?string $modele = null, array $variables = []): string
    {
        $reponse = $this->appeler(fn (PendingRequest $http) => $http->withHeaders(['Idempotency-Key' => $cleIdempotence])
            ->post('/api/v1/messages', [
                'channel' => $canal,
                'to' => '+'.$telephone,
                ...($modele ? ['templateCode' => $modele, 'locale' => 'fr', 'variables' => $variables] : ['body' => $texte]),
            ]));

        return (string) ($reponse->json('id') ?? throw new NexoraException('Réponse de Nexora illisible.', true));
    }

    /** @return array{status: string, error: ?string} */
    public function etat(string $id): array
    {
        $reponse = $this->appeler(fn (PendingRequest $http) => $http->get('/api/v1/messages/'.$id));

        return ['status' => (string) $reponse->json('status'), 'error' => $reponse->json('lastError')];
    }

    /** @param Closure(PendingRequest): Response $requete */
    private function appeler(Closure $requete): Response
    {
        if (! $this->configure()) {
            throw new NexoraException('Nexora n\'est pas configuré : renseignez NEXORA_URL et NEXORA_API_KEY.', false);
        }

        try {
            $reponse = $requete(Http::baseUrl(rtrim((string) config('services.nexora.url'), '/'))
                ->withHeaders(['X-Nexora-Api-Key' => config('services.nexora.key')])
                ->acceptJson()
                ->timeout(self::DELAI_SECONDES));
        } catch (ConnectionException) {
            throw new NexoraException('Nexora ne répond pas.', true);
        }

        if ($reponse->failed()) {
            throw new NexoraException(
                (string) ($reponse->json('message') ?? "Nexora a répondu par une erreur {$reponse->status()}."),
                $reponse->serverError() || $reponse->status() === 429,
            );
        }

        return $reponse;
    }
}
