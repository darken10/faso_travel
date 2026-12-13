<?php

namespace App\Console\Commands;

use App\Services\Colis\ColisMessageService;
use Illuminate\Console\Command;

class EnvoyerMessagesColis extends Command
{
    protected $signature = 'colis:envoyer-messages';

    protected $description = 'Transmet à Nexora les SMS et WhatsApp d\'arrivée en attente, et relève l\'état des autres.';

    public function handle(ColisMessageService $messages): int
    {
        $this->info($messages->envoyerEnAttente().' message(s) transmis, '.$messages->suivre().' état(s) mis à jour.');

        return self::SUCCESS;
    }
}
