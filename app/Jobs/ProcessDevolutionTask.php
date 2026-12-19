<?php

namespace App\Jobs;

use App\Http\Controllers\DevolutionsController;
use App\Models\BackgroundTask;
use App\Models\User;
use App\Services\BackgroundTaskService;
use App\Support\ActiveEntityContext;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

class ProcessDevolutionTask implements ShouldQueue
{
    use Batchable, Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 120;

    /**
     * Create a new job instance.
     */
    public function __construct(private readonly string $taskUuid)
    {
    }

    /**
     * Execute the job.
     */
    public function handle(BackgroundTaskService $backgroundTaskService): void
    {
        $lock = Cache::lock('process-devolution-task:'.$this->taskUuid, 180);
        if (! $lock->get()) {
            return;
        }

        try {
            $this->runTask($backgroundTaskService);
        } finally {
            optional($lock)->release();
        }
    }

    private function runTask(BackgroundTaskService $backgroundTaskService): void
    {
        $task = BackgroundTask::query()->where('uuid', $this->taskUuid)->first();
        if (! $task) {
            return;
        }

        if (in_array($task->status, [BackgroundTask::STATUS_COMPLETED, BackgroundTask::STATUS_CANCELLED], true)) {
            return;
        }

        $backgroundTaskService->markRunning($task, 1);

        $payload = (array) ($task->payload ?? []);
        $user = User::find((int) $task->requested_by_user_id);
        if (! $user) {
            throw new \RuntimeException('Usuario solicitante no encontrado para ejecutar la devolución.');
        }

        $previousUser = Auth::user();
        $previousRequest = app()->bound('request') ? app('request') : null;
        Auth::setUser($user);
        try {
            $request = Request::create('/devolutions', 'POST', $payload);
            $request->setUserResolver(fn () => $user);
            $this->attachEntitySession($request, $payload);
            app()->instance('request', $request);

            $response = app(DevolutionsController::class)->store($request);
            $status = method_exists($response, 'getStatusCode') ? $response->getStatusCode() : 200;
            $data = method_exists($response, 'getData') ? (array) $response->getData(true) : [];

            if ($status >= 400 || !($data['success'] ?? false)) {
                $message = (string) ($data['message'] ?? 'Error procesando devolución en background.');
                throw new \RuntimeException($message);
            }

            $backgroundTaskService->updateProgress($task, 1, 1);
            $backgroundTaskService->complete($task, [
                'devolution_id' => $data['devolution_id'] ?? null,
                'message' => $data['message'] ?? 'Devolución procesada en segundo plano.',
            ]);
        } finally {
            if ($previousRequest) {
                app()->instance('request', $previousRequest);
            }
            if ($previousUser) {
                Auth::setUser($previousUser);
            } else {
                Auth::forgetUser();
            }
        }
    }

    /**
     * El worker no tiene la sesión web. Sin ella, un gestor con varias entidades
     * revienta al leer la entidad activa.
     *
     * @param  array<string, mixed>  $payload
     */
    private function attachEntitySession(Request $request, array $payload): void
    {
        $session = app('session')->driver('array');
        $session->start();
        $entityId = (int) ($payload['entity_id'] ?? 0);
        if ($entityId > 0) {
            $session->put(ActiveEntityContext::SESSION_KEY, $entityId);
        }
        $request->setLaravelSession($session);
    }

    public function failed(\Throwable $exception): void
    {
        $task = BackgroundTask::query()->where('uuid', $this->taskUuid)->first();
        if (! $task) {
            return;
        }
        app(BackgroundTaskService::class)->fail($task, $exception->getMessage());
    }
}
