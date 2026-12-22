<?php

namespace App\Console\Commands;

use App\Services\LotteryResultSyncService;
use Illuminate\Console\Command;

class SyncLotteryResultsCommand extends Command
{
    protected $signature = 'lotteries:sync-results {--force : Ignorar backoff y consultar todos los sorteos pendientes}';

    protected $description = 'Descarga automáticamente desde SELAE los resultados oficiales de sorteos celebrados pendientes';

    public function handle(LotteryResultSyncService $syncService): int
    {
        $stats = $syncService->syncPendingLotteries((bool) $this->option('force'));

        $this->info(sprintf(
            'Sincronización SELAE: consultados=%d, guardados=%d, sin_publicar=%d, backoff=%d, errores=%d, pedreas=%d',
            $stats['checked'],
            $stats['saved'],
            $stats['not_published'],
            $stats['skipped_backoff'],
            $stats['errors'],
            $stats['pedreas_filled'] ?? 0
        ));

        return self::SUCCESS;
    }
}
