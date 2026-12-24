<?php

namespace App\Http\Controllers;

use App\Models\EntityCounterPayment;
use App\Services\CounterPrizePaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CounterPrizePaymentsController extends Controller
{
    public function __construct(
        private readonly CounterPrizePaymentService $counterService
    ) {}

    public function index(Request $request)
    {
        $user = auth()->user();
        abort_unless($user && ($user->isEntity() || $user->isSuperAdmin()), 403);

        $showClosed = $request->boolean('show_closed', false);
        $groups = $this->counterService->listPresencialGroupsForUser($user, $showClosed);

        $requestedKey = trim((string) $request->query('group_key', ''));
        $requestedSettingId = (int) $request->query('setting_id', 0);

        $activeGroup = null;
        if ($requestedKey !== '') {
            $activeGroup = $groups->firstWhere('group_key', $requestedKey);
        } elseif ($requestedSettingId > 0) {
            $activeGroup = $groups->firstWhere('setting_id', $requestedSettingId);
        } else {
            $activeGroup = $groups->first();
        }

        if (($requestedKey !== '' || $requestedSettingId > 0) && ! $activeGroup && ! $showClosed) {
            // Si venían de un enlace directo a un sorteo ya cerrado, incluir cerrados automáticamente
            $showClosed = true;
            $groups = $this->counterService->listPresencialGroupsForUser($user, true);
            $activeGroup = $requestedKey !== ''
                ? $groups->firstWhere('group_key', $requestedKey)
                : $groups->firstWhere('setting_id', $requestedSettingId);
        }

        $activeSetting = $activeGroup['setting'] ?? null;
        $dashboard = $activeGroup
            ? $this->counterService->buildDashboardData(
                $activeSetting,
                $activeGroup['reserve_ids'] ?? null,
                (bool) ($activeGroup['is_closed'] ?? false)
            )
            : null;

        return view('counter_payments.index', [
            'groups' => $groups,
            'activeGroup' => $activeGroup,
            'activeSetting' => $activeSetting,
            'showClosed' => $showClosed,
            'dashboard' => $dashboard,
        ]);
    }

    public function resolve(Request $request): JsonResponse
    {
        $user = auth()->user();
        if (! $user || (! $user->isEntity() && ! $user->isSuperAdmin())) {
            return response()->json(['ok' => false, 'message' => 'Sin permisos.'], 403);
        }

        $validated = $request->validate([
            'group_key' => 'required|string|max:120',
            'prefix' => 'nullable|string|max:20',
            'single_code' => 'nullable|string|max:50',
            'range_from' => 'nullable|string|max:50',
            'range_to' => 'nullable|string|max:50',
        ]);

        $group = $this->counterService->listPresencialGroupsForUser($user, false)
            ->firstWhere('group_key', $validated['group_key']);

        if (! $group) {
            return response()->json(['ok' => false, 'message' => 'Sorteo/reserva no disponible para pagos activos.'], 404);
        }

        $result = $this->counterService->resolveParticipationsForCounter(
            $group['setting'],
            (string) ($validated['prefix'] ?? '1/'),
            $validated['single_code'] ?? null,
            $validated['range_from'] ?? null,
            $validated['range_to'] ?? null,
            $group['reserve_ids'] ?? null
        );

        return response()->json($result, $result['ok'] ? 200 : 422);
    }

    public function resolveDigitalCode(Request $request): JsonResponse
    {
        $user = auth()->user();
        if (! $user || (! $user->isEntity() && ! $user->isSuperAdmin())) {
            return response()->json(['ok' => false, 'message' => 'Sin permisos.'], 403);
        }

        $validated = $request->validate([
            'group_key' => 'required|string|max:120',
            'digital_code' => 'required|string|max:80',
        ]);

        $group = $this->counterService->listPresencialGroupsForUser($user, false)
            ->firstWhere('group_key', $validated['group_key']);

        if (! $group) {
            return response()->json(['ok' => false, 'message' => 'Sorteo/reserva no disponible para pagos activos.'], 404);
        }

        $result = $this->counterService->resolveHighPrizeDigitalCode(
            $group['setting'],
            $validated['digital_code'],
            $group['reserve_ids'] ?? null
        );

        return response()->json($result, $result['ok'] ? 200 : 422);
    }

    public function pay(Request $request): JsonResponse
    {
        $user = auth()->user();
        if (! $user || (! $user->isEntity() && ! $user->isSuperAdmin())) {
            return response()->json(['ok' => false, 'message' => 'Sin permisos.'], 403);
        }

        $validated = $request->validate([
            'group_key' => 'required|string|max:120',
            'participation_ids' => 'required|array|min:1',
            'participation_ids.*' => 'integer',
        ]);

        $group = $this->counterService->listPresencialGroupsForUser($user, false)
            ->firstWhere('group_key', $validated['group_key']);

        if (! $group) {
            return response()->json(['ok' => false, 'message' => 'Sorteo/reserva no disponible o ya finalizado.'], 404);
        }

        $result = $this->counterService->payParticipations(
            $group['setting'],
            $validated['participation_ids'],
            (int) $user->id,
            $group['reserve_ids'] ?? null
        );

        return response()->json($result, $result['ok'] ? 200 : 422);
    }

    public function cancel(EntityCounterPayment $payment)
    {
        $user = auth()->user();
        abort_unless($user && ($user->isEntity() || $user->isSuperAdmin()), 403);

        if (! $user->isSuperAdmin() && ! in_array((int) $payment->entity_id, $user->accessibleEntityIds(), true)) {
            abort(403);
        }

        $this->counterService->cancelPayment($payment, (int) $user->id);

        return back()->with('success', "Pago {$payment->participation_code} anulado correctamente.");
    }
}
