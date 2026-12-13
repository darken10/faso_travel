<?php

namespace App\Editions;

use App\Enums\TypeEdition;
use App\Models\Compagnie\Compagnie;
use App\Services\Report\ReportService;
use App\Support\Montant;
use Carbon\Carbon;
use Illuminate\Support\Facades\Validator;

class EditionRapport extends ModeleEdition
{
    /** @param array<string, mixed> $data */
    final public function __construct(private readonly Compagnie $compagnie, private readonly array $data) {}

    public static function depuis(array $parametres, Compagnie $compagnie): static
    {
        abort_if(Validator::make($parametres, ['du' => 'required|date', 'au' => 'required|date|after_or_equal:du'])->fails(), 422, 'Période invalide.');

        return new static($compagnie, app(ReportService::class)->data(
            $compagnie->id, Carbon::parse($parametres['du']), Carbon::parse($parametres['au'])
        ));
    }

    public function type(): TypeEdition
    {
        return TypeEdition::Rapport;
    }

    public function compagnie(): Compagnie
    {
        return $this->compagnie;
    }

    /** @return array<string, mixed> Chiffres du rapport, pour le courriel qui l'accompagne. */
    public function chiffres(): array
    {
        return $this->data;
    }

    public function parametres(): array
    {
        return ['du' => $this->data['start']->toDateString(), 'au' => $this->data['end']->toDateString()];
    }

    protected function empreinte(): string
    {
        return $this->empreinteDesChiffres();
    }

    public function titre(): string
    {
        return 'Rapport d\'activité';
    }

    public function prefixe(): string
    {
        return 'RA';
    }

    public function resume(): array
    {
        return [
            'Période' => 'Du '.$this->data['start']->format('d/m/Y').' au '.$this->data['end']->format('d/m/Y'),
            'Recettes' => Montant::fcfa($this->data['totalRecettes']),
            'Dépenses' => Montant::fcfa($this->data['totalDepenses']),
            'Bénéfice net' => Montant::fcfa($this->data['benefice']),
            'Tickets vendus' => (string) $this->data['ticketsCount'],
        ];
    }

    public function donnees(): array
    {
        return ['data' => $this->data];
    }

    public function vue(): string
    {
        return 'exports.rapport';
    }

    public function permissionVoir(): string
    {
        return 'finance.rapport.export';
    }
}
