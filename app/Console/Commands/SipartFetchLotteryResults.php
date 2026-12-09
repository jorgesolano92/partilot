<?php

namespace App\Console\Commands;

use App\Services\LotteryResultsFetchService;
use Illuminate\Console\Command;

class SipartFetchLotteryResults extends Command
{
    protected $signature = 'sipart:fetch-lottery-results
                            {--dry-run : Solo lista sorteos pendientes sin llamar a SELAE}
                            {--lottery_id= : Procesar un sorteo concreto}
                            {--limit=20 : Máximo de sorteos a procesar}
                            {--since=14 : Solo sorteos de los últimos N días (ignorado con --lottery_id)}
                            {--pause=750 : Pausa en ms entre llamadas SELAE}';

    protected $description = 'Obtiene y publica automáticamente resultados SELAE de sorteos con fecha pasada sin resultado';

    public function handle(LotteryResultsFetchService $service): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $lotteryId = $this->option('lottery_id') !== null && $this->option('lottery_id') !== ''
            ? (int) $this->option('lottery_id')
            : null;
        $limit = max(1, (int) $this->option('limit'));
        $since = max(1, (int) $this->option('since'));
        $pause = max(0, (int) $this->option('pause'));

        if ($dryRun) {
            $this->warn('Modo --dry-run: no se consultará SELAE ni se guardarán resultados.');
        }

        $stats = $service->fetchPendingPastLotteries($limit, $dryRun, $lotteryId, $pause, $since);

        foreach ($stats['items'] as $item) {
            $line = sprintf(
                '[%s] #%d %s (%s): %s',
                $item['status'],
                $item['lottery_id'],
                $item['name'],
                $item['draw_date'] ?? '—',
                $item['message']
            );
            if (in_array($item['status'], ['failed'], true)) {
                $this->error($line);
            } elseif (in_array($item['status'], ['skipped', 'dry-run'], true)) {
                $this->line($line);
            } else {
                $this->info($line);
            }
        }

        $this->newLine();
        $this->info("Procesados: {$stats['processed']}");
        $this->info("Creados: {$stats['created']}");
        $this->info("Actualizados: {$stats['updated']}");
        $this->line("Omitidos: {$stats['skipped']}");
        $this->line("Fallidos: {$stats['failed']}");

        return $stats['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
