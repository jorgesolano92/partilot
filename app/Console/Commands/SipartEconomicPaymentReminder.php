<?php

namespace App\Console\Commands;

use App\Services\EconomicPaymentDeadlineReminderService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class SipartEconomicPaymentReminder extends Command
{
    protected $signature = 'sipart:economic-payment-reminder
                            {--dry-run : Muestra contadores sin enviar emails ni guardar logs}
                            {--date= : Simula fecha YYYY-MM-DD}';

    protected $description = 'Envía avisos de fecha límite de pago económico (2 días antes del sorteo y 2 días antes de dicha fecha límite) a entidad y administración';

    public function handle(EconomicPaymentDeadlineReminderService $service): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $dateOpt = $this->option('date');
        $today = $dateOpt ? Carbon::parse((string) $dateOpt)->startOfDay() : now()->startOfDay();

        $result = $service->runEmailReminders($today, $dryRun);

        $this->info(sprintf(
            'Avisos de pago económico (%s%s): contextos=%d, enviados=%d, omitidos=%d',
            $today->toDateString(),
            $dryRun ? ', dry-run' : '',
            $result['contexts'],
            $result['sent'],
            $result['skipped']
        ));

        return self::SUCCESS;
    }
}
