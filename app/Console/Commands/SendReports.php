<?php

namespace App\Console\Commands;

use App\Editions\EditionRapport;
use App\Enums\CompagnieSettingKey;
use App\Enums\UserRole;
use App\Mail\RapportMail;
use App\Models\Compagnie\Compagnie;
use App\Models\User;
use App\Services\Compagnie\CompagnieSettingService;
use App\Services\Edition\EditionService;
use App\Services\Report\ReportService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SendReports extends Command
{
    private const DIRECTION = ['compagnie_dg', 'compagnie_admin'];

    public function __construct(private readonly CompagnieSettingService $reglages)
    {
        parent::__construct();
    }

    protected $signature = 'reports:send {period=daily : daily|weekly|monthly|yearly}';

    protected $description = 'Envoie les rapports d\'activité par email aux gérants des compagnies';

    public function handle(ReportService $reports, EditionService $editions): int
    {
        $period = $this->argument('period');
        [$start, $end, $label, $slug] = $this->resolvePeriod($period);

        $this->info("Envoi des rapports {$period} ({$start->format('d/m/Y')} → {$end->format('d/m/Y')})…");

        $sent = 0;
        foreach (Compagnie::query()->get() as $compagnie) {
            $recipients = $this->destinataires($compagnie);

            if (empty($recipients)) {
                continue;
            }

            try {
                $modele = new EditionRapport($compagnie, $reports->data($compagnie->id, $start, $end));
                $data = $modele->chiffres();
                $pdf = $editions->copieAutomatique($modele, implode(', ', $recipients));

                // rapport-<type>-<date>.pdf, la date étant la fin de la période couverte.
                $fileName = sprintf('rapport-%s-%s.pdf', $slug, $end->format('Y-m-d'));

                Mail::to($recipients)->send(new RapportMail($compagnie, $data, $label, $pdf, $fileName));
                $sent++;
            } catch (\Throwable $e) {
                Log::error("[reports:send] Compagnie {$compagnie->id} : " . $e->getMessage());
            }
        }

        $this->info("Terminé : {$sent} rapport(s) envoyé(s).");

        return self::SUCCESS;
    }

    /**
     * Les adresses choisies dans les paramètres ; à défaut, la direction de la compagnie.
     * La plateforme n'est en copie que si RAPPORTS_COPIE est renseigné sur le serveur.
     *
     * @return list<string>
     */
    private function destinataires(Compagnie $compagnie): array
    {
        $choisis = $this->adresses((string) $this->reglages->get($compagnie->id, CompagnieSettingKey::RAPPORT_DESTINATAIRES));

        if ($choisis === []) {
            $choisis = User::where('compagnie_id', $compagnie->id)->whereNotNull('email')->with('roles')->get()
                ->filter(fn (User $u): bool => ! $u->estSuspendu()
                    && ($u->role === UserRole::CompagnieBosse || $u->role === UserRole::Admin || $u->roles->whereIn('name', self::DIRECTION)->isNotEmpty()))
                ->pluck('email')->all();
        }

        return $choisis === [] ? [] : array_values(array_unique([...$choisis, ...$this->adresses((string) config('services.rapports.copie'))]));
    }

    /** @return list<string> */
    private function adresses(string $texte): array
    {
        return array_values(array_filter(preg_split('/[\s,;]+/', $texte), fn (string $a): bool => filter_var($a, FILTER_VALIDATE_EMAIL) !== false));
    }

    /** @return array{0: Carbon, 1: Carbon, 2: string, 3: string} */
    private function resolvePeriod(string $period): array
    {
        $now = now();

        return match ($period) {
            'yearly' => [
                $now->copy()->subYear()->startOfYear(),
                $now->copy()->subYear()->endOfYear(),
                'Annuel — ' . $now->copy()->subYear()->format('Y'),
                'annuel',
            ],
            'monthly' => [
                $now->copy()->subMonthNoOverflow()->startOfMonth(),
                $now->copy()->subMonthNoOverflow()->endOfMonth(),
                'Mensuel — ' . $now->copy()->subMonthNoOverflow()->translatedFormat('F Y'),
                'mensuel',
            ],
            'weekly' => [
                $now->copy()->subWeek()->startOfWeek(),
                $now->copy()->subWeek()->endOfWeek(),
                'Hebdomadaire — semaine du ' . $now->copy()->subWeek()->startOfWeek()->format('d/m/Y'),
                'hebdomadaire',
            ],
            default => [
                $now->copy()->startOfDay(),
                $now->copy()->endOfDay(),
                'Journalier — ' . $now->format('d/m/Y'),
                'journalier',
            ],
        };
    }
}
