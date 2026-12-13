<?php

namespace App\Console\Commands;

use App\Services\Voyage\AlerteVoyageService;
use Illuminate\Console\Command;

class SendAlertesVoyage extends Command
{
    protected $signature = 'notifications:alertes-voyage';

    protected $description = 'Prévient les voyageurs quand une place se libère ou qu\'un trajet ouvre';

    public function handle(AlerteVoyageService $alertes): int
    {
        $this->info("Alertes envoyées : {$alertes->envoyer()}.");

        return self::SUCCESS;
    }
}
