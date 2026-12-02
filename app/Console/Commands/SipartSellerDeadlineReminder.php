<?php

namespace App\Console\Commands;

use App\Services\SellerDeadlineReminderService;
use Illuminate\Console\Command;

class SipartSellerDeadlineReminder extends Command
{
    protected $signature = 'sipart:seller-deadline-reminder
                            {--dry-run : Solo simula destinatarios sin enviar notificaciones ni correos}';

    protected $description = 'Envía avisos push y email a vendedores (y entidad en los 2 últimos avisos) antes de Set.deadline_date';

    public function handle(SellerDeadlineReminderService $service): int
    {
        $dryRun = (bool) $this->option('dry-run');
        if ($dryRun) {
            $this->warn('Modo --dry-run: no se enviarán avisos ni correos.');
        }

        $result = $service->run(null, $dryRun);

        $this->info("Vendedores/sets activos en ventana: {$result['contexts']}");
        $this->info('Push '.($dryRun ? 'simulados' : 'enviados').": {$result['sent_pushes']}");
        $this->info('Emails '.($dryRun ? 'simulados' : 'enviados').": {$result['sent_emails']}");
        $this->line("Omitidos (ya enviados hoy): {$result['skipped']}");

        return self::SUCCESS;
    }
}
