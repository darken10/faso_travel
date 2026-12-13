<?php

namespace App\Console\Commands;

use App\Services\Colis\ColisMessageService;
use Illuminate\Console\Command;

class RelancerColisNonRetires extends Command
{
    protected $signature = 'colis:relancer';

    protected $description = 'Rappelle aux clients les colis arrivés qu\'ils n\'ont pas encore retirés.';

    public function handle(ColisMessageService $messages): int
    {
        $prepares = $messages->relancerNonRetires();
        $this->info($prepares.' relance(s) préparée(s), '.($prepares ? $messages->envoyerEnAttente() : 0).' transmise(s).');

        return self::SUCCESS;
    }
}
