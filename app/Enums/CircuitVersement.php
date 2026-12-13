<?php

namespace App\Enums;

/**
 * Chemin des espèces après la clôture d'une caisse. Il dépend de l'organisation de la compagnie.
 *
 * Deux questions le décrivent : qui compte les espèces en premier, et qui clôt le versement.
 */
enum CircuitVersement: string
{
    case Finance = 'finance';
    case ChefCaisse = 'chef_caisse';
    case ChefCaisseFinance = 'chef_caisse_finance';
    case Direct = 'direct';
    case FinanceDirect = 'finance_direct';

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $c): array => [$c->value, $c->label()], self::cases()), 1, 0);
    }

    public function label(): string
    {
        return match ($this) {
            self::Finance => 'Guichetier, puis direction financière (DAF), puis comptabilité',
            self::ChefCaisse => 'Guichetier, puis chef de caisse, puis comptabilité',
            self::ChefCaisseFinance => 'Guichetier, puis chef de caisse, puis direction financière (DAF)',
            self::Direct => 'Guichetier, puis directement la comptabilité',
            self::FinanceDirect => 'Guichetier, puis directement la direction financière (DAF)',
        };
    }

    /** Personne ne compte les espèces entre le guichetier et celui qui clôt le versement. */
    public function estDirect(): bool
    {
        return $this === self::Direct || $this === self::FinanceDirect;
    }

    private function parChefCaisse(): bool
    {
        return $this === self::ChefCaisse || $this === self::ChefCaisseFinance;
    }

    public function finitEnFinance(): bool
    {
        return $this === self::ChefCaisseFinance || $this === self::FinanceDirect;
    }

    /** Celui qui compte les espèces, avec son article. */
    public function receveur(): string
    {
        return $this->parChefCaisse() ? 'le chef de caisse' : 'la direction financière';
    }

    /** Celui qui clôt le versement, avec son article. */
    public function valideur(): string
    {
        return $this->finitEnFinance() ? 'la direction financière' : 'la comptabilité';
    }

    /** « à la comptabilité », « au chef de caisse » */
    public static function a(string $qui): string
    {
        return str_starts_with($qui, 'le ') ? 'au '.substr($qui, 3) : 'à '.$qui;
    }

    /** Personne à qui le guichetier remet son bordereau et ses espèces. */
    public function premier(): string
    {
        return $this->estDirect() ? $this->valideur() : $this->receveur();
    }

    public function permissionReception(): string
    {
        return $this->parChefCaisse() ? 'caisse.bordereau.collect' : 'caisse.bordereau.receive';
    }

    public function permissionValidation(): string
    {
        return $this->finitEnFinance() ? 'caisse.bordereau.receive' : 'caisse.bordereau.account';
    }
}
