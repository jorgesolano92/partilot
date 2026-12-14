<?php

namespace App\Jobs;

use App\Services\DevolutionSinglePdfService;
use App\Support\GeneratedPdfCatalog;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class GenerateDevolutionPdfJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(
        private readonly int $devolutionId,
        private readonly string $jobId
    ) {
    }

    public static function cacheKey(string $jobId): string
    {
        return 'devolution_pdf_job:'.$jobId;
    }

    public function handle(DevolutionSinglePdfService $pdfs): void
    {
        @set_time_limit(0);
        @ini_set('memory_limit', '1024M');

        try {
            $built = $pdfs->build($this->devolutionId);
            $dir = storage_path('app/generated_pdfs');
            if (! is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            $path = $dir.DIRECTORY_SEPARATOR.$this->jobId.'.pdf';
            file_put_contents($path, $built['binary']);
            GeneratedPdfCatalog::writeMeta($this->jobId, $built['filename']);

            $current = Cache::get(self::cacheKey($this->jobId), []);
            $current['status'] = 'completed';
            $current['filename'] = $built['filename'];
            Cache::put(self::cacheKey($this->jobId), $current, now()->addHours(6));
        } catch (\Throwable $e) {
            Log::error('Devolution PDF job failed', [
                'devolution_id' => $this->devolutionId,
                'job_id' => $this->jobId,
                'message' => $e->getMessage(),
            ]);
            $current = Cache::get(self::cacheKey($this->jobId), []);
            $current['status'] = 'failed';
            $current['message'] = 'No se pudo generar el PDF.';
            Cache::put(self::cacheKey($this->jobId), $current, now()->addHours(2));
        }
    }
}
