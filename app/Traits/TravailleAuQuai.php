<?php

namespace App\Traits;

use App\Exceptions\ColisException;
use App\Models\Colis\Colis;
use App\Models\Colis\ColisEnvoi;
use App\Models\Compagnie\Gare;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** Ce que partagent les points d'accès de l'application agent pour les colis et les bagages. */
trait TravailleAuQuai
{
    /** @var list<string> */
    private array $relationsColis = ['gareDepart.ville', 'gareArrivee.ville', 'gareActuelle.ville'];

    private function agent(Request $request): User
    {
        abort_if($request->user()->compagnie_id === null, 403, 'Compte non associé à une compagnie.');

        return $request->user();
    }

    /** Un colis égaré peut surgir dans n'importe quelle gare : seule la compagnie borne la recherche. */
    private function trouver(User $agent, string $code): Colis
    {
        return Colis::ofCompagnie((int) $agent->compagnie_id)->where('code', Colis::lireCode($code))->with($this->relationsColis)->first()
            ?? throw new ColisException('Aucun colis de votre compagnie ne porte ce code.', 404);
    }

    private function trouverEnvoi(User $agent, int $id): ColisEnvoi
    {
        $this->exiger($agent, 'colis.envoi.load');
        $envoi = ColisEnvoi::ofCompagnie((int) $agent->compagnie_id)->findOrFail($id);
        abort_unless($agent->hasPermission('colis.envoi.load', $envoi), 403, 'Cet envoi ne concerne pas votre gare.');

        return $envoi;
    }

    private function dansMesGares(Builder $requete, User $agent, string $colonne): Builder
    {
        return $requete->when($agent->gareIds() !== [], fn (Builder $q) => $q->whereIn($colonne, $agent->gareIds()));
    }

    /** @return \Illuminate\Support\Collection<int, Gare> */
    private function garesCompagnie(User $agent)
    {
        return Gare::withoutGlobalScopes()->with('ville')
            ->where(fn ($q) => $q->where('compagnie_id', $agent->compagnie_id)->orWhere('is_default', true))->orderBy('name')->get();
    }

    /** @return \Illuminate\Support\Collection<int, Gare> */
    private function mesGares(User $agent)
    {
        $gares = $this->garesCompagnie($agent);

        return $agent->gareIds() === [] ? $gares : $gares->whereIn('id', $agent->gareIds())
            ->sortByDesc(fn (Gare $g): bool => $g->id === $agent->garePrincipale()?->id);
    }

    /** @return array{id: int, name: string, city: string|null} */
    private function gare(Gare $gare): array
    {
        return ['id' => (int) $gare->id, 'name' => $gare->name, 'city' => $gare->ville?->name];
    }

    /** Ni téléphone ni valeur déclarée : l'agent de quai n'en a pas besoin. @return array<string, mixed> */
    private function presenter(Colis $colis): array
    {
        return [
            'code' => $colis->code,
            'status' => $colis->statut->value,
            'status_label' => $colis->statut->label(),
            'from' => $this->gare($colis->gareDepart),
            'to' => $this->gare($colis->gareArrivee),
            'current' => $colis->gareActuelle ? $this->gare($colis->gareActuelle) : null,
            'description' => $colis->description,
            'kind' => $colis->nature,
            'weight' => $colis->poids,
            'recipient_name' => $colis->destinataire_nom,
        ];
    }

    private function exiger(User $agent, string $permission): void
    {
        abort_unless($agent->hasPermission($permission), 403, 'Votre rôle ne vous permet pas ce geste.');
    }
}
