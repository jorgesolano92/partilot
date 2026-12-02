<?php

namespace App\Services;

use App\Models\Administration;
use App\Models\PartilotBillingSetting;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

class PrepagoCodigosService
{
    /**
     * @return array{url: string, apikey: string, prefijo: string, n_codigos: int, tamano_cadena: int, accion: string, source: string}|null
     */
    public function resolveConfig(?Administration $administration): ?array
    {
        if ($administration && $this->hasOwnConfig($administration)) {
            return [
                'url' => trim((string) $administration->prepago_api_url),
                'apikey' => (string) $administration->prepago_api_key,
                'prefijo' => trim((string) $administration->prepago_api_prefix),
                'n_codigos' => (int) config('services.prepago_codigos.n_codigos', 1),
                'tamano_cadena' => (int) config('services.prepago_codigos.tamano_cadena', 8),
                'accion' => (string) config('services.prepago_codigos.accion', 'generarCodigosRnd'),
                'source' => 'administration',
            ];
        }

        if ($administration?->prepago_use_partilot_default && $this->partilotConfigIsComplete()) {
            return $this->partilotConfig();
        }

        return null;
    }

    public function canGenerateCodes(?Administration $administration): bool
    {
        return $this->resolveConfig($administration) !== null;
    }

    /**
     * Administraciones activas que tienen habilitada y completa la generación de códigos.
     *
     * @return Collection<int, Administration>
     */
    public function eligibleAdministrations(): Collection
    {
        return Administration::query()
            ->where('status', 1)
            ->orderBy('name')
            ->get()
            ->filter(fn (Administration $admin) => $this->canGenerateCodes($admin))
            ->values();
    }

    public function hasOrphanFallbackAvailable(): bool
    {
        return $this->partilotConfigIsComplete() || $this->eligibleAdministrations()->isNotEmpty();
    }

    public function resolveBuhoLoteroAdministration(?PartilotBillingSetting $settings = null): ?Administration
    {
        $settings ??= PartilotBillingSetting::current();
        $eligible = $this->eligibleAdministrations();

        if ($settings->orphan_code_buho_lotero_administration_id) {
            $configured = $eligible->firstWhere('id', (int) $settings->orphan_code_buho_lotero_administration_id);
            if ($configured) {
                return $configured;
            }
        }

        $buhoMatch = $eligible->first(function (Administration $admin) {
            $name = mb_strtolower((string) $admin->name);
            return str_contains($name, 'buho') || str_contains($name, 'búho');
        });

        return $buhoMatch ?? $eligible->first();
    }

    /**
     * Modo automático discriminativo: selecciona aleatoriamente una administración elegible
     * que quede en la bolsa actual, la retira de la lista y cuando no queda ninguna
     * vuelve a meter todas las elegibles.
     */
    public function pickDiscriminativeAdministration(): ?Administration
    {
        return DB::transaction(function () {
            $settings = PartilotBillingSetting::query()->orderBy('id')->lockForUpdate()->first();
            if (! $settings) {
                $settings = PartilotBillingSetting::create([]);
            }

            $eligible = $this->eligibleAdministrations();
            if ($eligible->isEmpty()) {
                return null;
            }

            $eligibleIds = $eligible->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
            $currentPool = is_array($settings->orphan_code_pool_administration_ids)
                ? array_values(array_intersect(
                    array_map('intval', $settings->orphan_code_pool_administration_ids),
                    $eligibleIds
                ))
                : [];

            if ($currentPool === []) {
                $currentPool = $eligibleIds;
            }

            $pickedKey = array_rand($currentPool);
            $pickedId = (int) $currentPool[$pickedKey];

            $remainingPool = array_values(array_filter(
                $currentPool,
                fn (int $id) => $id !== $pickedId
            ));

            $settings->orphan_code_pool_administration_ids = $remainingPool;
            $settings->save();

            return $eligible->firstWhere('id', $pickedId);
        });
    }

    public function hasOwnConfig(Administration $administration): bool
    {
        if (! $administration->prepago_integration_enabled) {
            return false;
        }

        return trim((string) $administration->prepago_api_url) !== ''
            && trim((string) $administration->prepago_api_prefix) !== ''
            && trim((string) $administration->prepago_api_key) !== '';
    }

    public function partilotConfigIsComplete(): bool
    {
        $config = $this->partilotConfig();

        return $config !== null;
    }

    /**
     * @return array{url: string, apikey: string, prefijo: string, n_codigos: int, tamano_cadena: int, accion: string, source: string}|null
     */
    private function partilotConfig(): ?array
    {
        $url = trim((string) config('services.prepago_codigos.url'));
        $apikey = trim((string) config('services.prepago_codigos.apikey'));
        $prefijo = trim((string) config('services.prepago_codigos.prefijo', 'c-'));

        if ($url === '' || $apikey === '' || $prefijo === '') {
            return null;
        }

        return [
            'url' => $url,
            'apikey' => $apikey,
            'prefijo' => $prefijo,
            'n_codigos' => (int) config('services.prepago_codigos.n_codigos', 1),
            'tamano_cadena' => (int) config('services.prepago_codigos.tamano_cadena', 8),
            'accion' => (string) config('services.prepago_codigos.accion', 'generarCodigosRnd'),
            'source' => 'partilot',
        ];
    }

    public function generateCode(?Administration $administration, float $importe): ?string
    {
        $importe = round($importe, 2);
        if ($importe <= 0) {
            return null;
        }

        $maxAmount = (float) config('prize_wallet.max_prepago_code_amount', 10000);
        if ($importe > $maxAmount) {
            Log::warning('Prepago códigos: importe supera el límite permitido', [
                'administration_id' => $administration?->id,
                'importe' => $importe,
                'max' => $maxAmount,
            ]);

            return null;
        }

        $config = $this->resolveConfig($administration);
        if (! $config) {
            Log::warning('Prepago códigos: sin configuración para la administración', [
                'administration_id' => $administration?->id,
            ]);

            return null;
        }

        if (Cache::has('gadmin_prepago_circuit_open')) {
            Log::warning('Prepago códigos: circuit breaker activo, petición omitida', [
                'administration_id' => $administration?->id,
            ]);

            return null;
        }

        $maxPerMinute = max(1, (int) config('prize_wallet.prepago_outbound_per_minute', 30));
        $allowed = RateLimiter::attempt('gadmin-prepago-outbound', $maxPerMinute, static fn () => true, 60);
        if (! $allowed) {
            Log::warning('Prepago códigos: límite saliente por minuto alcanzado', [
                'administration_id' => $administration?->id,
                'limit_per_minute' => $maxPerMinute,
            ]);

            return null;
        }

        $importeStr = number_format($importe, 2, '.', '');
        $importeStr = rtrim(rtrim($importeStr, '0'), '.');

        try {
            $response = Http::timeout(15)->get($config['url'], [
                'apikey' => $config['apikey'],
                'n_codigos' => $config['n_codigos'],
                'tamano_cadena' => $config['tamano_cadena'],
                'importe' => $importeStr,
                'prefijo' => $config['prefijo'],
                'accion' => $config['accion'],
            ]);
        } catch (\Throwable $e) {
            $this->tripCircuitBreaker($administration?->id, $config['source'], $e->getMessage());

            return null;
        }

        if (! $response->successful()) {
            $status = $response->status();
            Log::warning('Prepago códigos: request fallido', [
                'administration_id' => $administration?->id,
                'source' => $config['source'],
                'status' => $status,
                'body' => $response->body(),
            ]);

            if ($status === 429 || $status >= 500) {
                $this->tripCircuitBreaker($administration?->id, $config['source'], 'HTTP '.$status);
            }

            return null;
        }

        $data = $response->json();
        if (empty($data['status']) || (int) $data['status'] !== 1 || empty($data['codigos']) || ! is_array($data['codigos'])) {
            Log::warning('Prepago códigos: respuesta inválida', [
                'administration_id' => $administration?->id,
                'source' => $config['source'],
                'response' => $data,
            ]);

            return null;
        }

        $codigo = $data['codigos'][0] ?? null;

        return is_string($codigo) && $codigo !== '' ? $codigo : null;
    }

    private function tripCircuitBreaker(?int $administrationId, string $source, string $reason): void
    {
        $cooldown = max(10, (int) config('prize_wallet.prepago_circuit_cooldown_seconds', 60));
        Cache::put('gadmin_prepago_circuit_open', true, now()->addSeconds($cooldown));
        Log::warning('Prepago códigos: activado cooldown hacia Gadmin', [
            'administration_id' => $administrationId,
            'source' => $source,
            'reason' => $reason,
            'cooldown_seconds' => $cooldown,
        ]);
    }
}
