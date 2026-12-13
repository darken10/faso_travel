<?php

namespace App\Console\Commands;

use App\Services\Colis\ColisPieceService;
use Illuminate\Console\Command;

class EffacerPiecesColis extends Command
{
    protected $signature = 'colis:effacer-pieces';

    protected $description = 'Efface les photos de pièces d\'identité et les données de naissance passé le délai fixé par chaque compagnie.';

    public function handle(ColisPieceService $pieces): int
    {
        $this->info($pieces->effacerAnciennes().' pièce(s) allégée(s).');

        return self::SUCCESS;
    }
}
