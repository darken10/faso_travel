<?php

namespace App\Console\Commands;

use App\Models\Compagnie\Care;
use App\Models\Document;
use App\Models\Parc\EntretienPlan;
use App\Models\User;
use App\Notifications\ParcNotification;
use App\Services\Parc\EntretienService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/** Prévient deux fois par échéance : quand elle approche, puis quand elle est dépassée. */
class AlerterEntretiens extends Command
{
    protected $signature = 'parc:alerter';

    protected $description = 'Prévient des entretiens et des documents de cars ou de chauffeurs qui arrivent à échéance.';

    /** @var array<string, \Illuminate\Support\Collection<int, User>> */
    private array $equipes = [];

    public function handle(EntretienService $entretien): int
    {
        $envois = 0;

        EntretienPlan::with('care')->each(function (EntretienPlan $plan) use (&$envois): void {
            $niveau = $plan->niveau();
            if ($niveau > $plan->alerte_niveau && $plan->care) {
                $this->prevenir((int) $plan->compagnie_id, 'reseau.entretien.manage',
                    ($niveau === EntretienPlan::DEPASSE ? 'Entretien dépassé : ' : 'Entretien à prévoir : ').$plan->nom(),
                    "Car {$plan->care->immatrculation}, {$plan->echeance()}.", 'cares/'.$plan->care_id);
                $envois++;
            }
            if ($niveau !== $plan->alerte_niveau) {
                $plan->update(['alerte_niveau' => $niveau]);
            }
        });

        // Un document renouvelé redescend de niveau, et pourra de nouveau prévenir l'année prochaine.
        Document::where('alerte_niveau', '>', 0)->with('rappels')->get()
            ->filter(fn (Document $d): bool => ! $d->date_expiration || EntretienService::niveauDocument($d) < $d->alerte_niveau)
            ->each(fn (Document $d) => $d->forceFill(['alerte_niveau' => $d->date_expiration ? EntretienService::niveauDocument($d) : 0])->save());

        foreach ($entretien->documentsAPrevoir() as $document) {
            $niveau = EntretienService::niveauDocument($document);
            if ($niveau <= $document->alerte_niveau) {
                continue;
            }
            $care = $document->documentable instanceof Care;
            $this->prevenir((int) $document->compagnie_id, $care ? 'reseau.entretien.manage' : 'reseau.chauffeur.update',
                ($niveau === EntretienPlan::DEPASSE ? 'Document expiré : ' : 'Document à renouveler : ').$document->titre,
                ($care ? 'Car '.$document->documentable->immatrculation : $document->documentable->fullName())
                    .', '.($niveau === EntretienPlan::DEPASSE ? 'expiré depuis le ' : 'valable jusqu\'au ').$document->date_expiration->format('d/m/Y').'.',
                ($care ? 'cares/' : 'chauffeurs/').$document->documentable_id);
            $document->forceFill(['alerte_niveau' => $niveau])->save();
            $envois++;
        }

        $this->info("{$envois} alerte(s) envoyée(s).");

        return self::SUCCESS;
    }

    private function prevenir(int $compagnieId, string $permission, string $titre, string $message, string $chemin): void
    {
        $equipe = $this->equipes[$compagnieId.$permission] ??= User::where('compagnie_id', $compagnieId)->get()
            ->filter(fn (User $u): bool => ! $u->estSuspendu() && $u->hasPermission($permission));

        Notification::send($equipe, new ParcNotification('entretien', $titre, $message, $chemin));
    }
}
