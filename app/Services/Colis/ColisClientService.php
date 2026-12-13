<?php

namespace App\Services\Colis;

use App\Enums\TypePiece;
use App\Helper\Telephone;
use App\Models\Colis\Colis;
use App\Models\User;
use Illuminate\Support\Collection;

/** Clients déjà venus au guichet : leur numéro suffit, le reste se remplit. */
class ColisClientService
{
    private const DESTINATAIRES = 5;

    /**
     * Expéditeur connu de la compagnie. Le numéro de sa pièce n'est rendu qu'à la gare qui
     * l'a relevée, comme sur la fiche du colis.
     *
     * @return array{nom: string, piece_type: string|null, piece_numero: string|null}|null
     */
    public function expediteur(User $agent, string $telephone): ?array
    {
        $numero = $this->numero($telephone);
        $colis = $numero ? Colis::ofCompagnie((int) $agent->compagnie_id)->where('expediteur_telephone', $numero)->latest('id')->limit(20)->get() : collect();

        if ($colis->isEmpty()) {
            $nom = $numero ? $this->nomDestinataire($agent, $numero) : null;

            return $nom ? ['nom' => $nom, 'piece_type' => null, 'piece_numero' => null] : null;
        }

        $piece = $colis->first(fn (Colis $c): bool => $c->expediteur_piece_numero !== null && $c->ticketImprimablePar($agent));

        return [
            'nom' => $colis->first()->expediteur_nom,
            'piece_type' => $piece ? ($piece->expediteur_piece_type ?? TypePiece::Cnib)->value : null,
            'piece_numero' => $piece?->expediteur_piece_numero,
        ];
    }

    public function nomDestinataire(User $agent, string $telephone): ?string
    {
        $numero = $this->numero($telephone);

        return $numero ? Colis::ofCompagnie((int) $agent->compagnie_id)->where('destinataire_telephone', $numero)->latest('id')->value('destinataire_nom') : null;
    }

    /**
     * Personnes à qui cet expéditeur envoie d'habitude, la dernière d'abord.
     *
     * @return Collection<int, array{nom: string, telephone: string, gare_id: int, ville: string}>
     */
    public function destinatairesHabituels(User $agent, string $telephone): Collection
    {
        $numero = $this->numero($telephone);
        if (! $numero) {
            return collect();
        }

        return Colis::ofCompagnie((int) $agent->compagnie_id)->where('expediteur_telephone', $numero)
            ->with('gareArrivee.ville')->latest('id')->limit(50)->get()
            ->unique(fn (Colis $c): string => $c->destinataire_telephone.'|'.$c->gare_arrivee_id)
            ->take(self::DESTINATAIRES)
            ->map(fn (Colis $c): array => [
                'nom' => $c->destinataire_nom, 'telephone' => Telephone::afficher($c->destinataire_telephone),
                'gare_id' => (int) $c->gare_arrivee_id, 'ville' => (string) $c->gareArrivee?->ville?->name,
            ])->values();
    }

    /** Un numéro en cours de frappe ne désigne personne. */
    private function numero(string $telephone): ?string
    {
        return strlen(preg_replace('/\D/', '', $telephone)) < 8 ? null : Telephone::normaliser($telephone);
    }
}
