<?php

namespace App\Http\Controllers;

use App\Models\Administration;
use App\Models\Entity;
use App\Models\User;
use App\Models\UserActivityAuditLog;
use App\Services\AuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ImpersonationController extends Controller
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {
    }

    public function startAdministration(Request $request, Administration $administration): RedirectResponse
    {
        $actor = Auth::user();
        if (! $actor || ! $actor->isSuperAdmin() || $request->session()->has('impersonator_user_id')) {
            abort(403);
        }

        $targetUser = User::query()
            ->where('panel_account_type', 'administration')
            ->where('panel_account_id', $administration->id)
            ->first();

        if (! $targetUser) {
            return redirect()->back()->with('error', 'Esta administración no tiene una cuenta de acceso al panel configurada.');
        }

        return $this->beginImpersonation(
            $request,
            $actor,
            $targetUser,
            'Administración: '.$administration->name,
            route('administrations.show', $administration->id),
            $administration->id,
            null
        );
    }

    public function startEntity(Request $request, Entity $entity): RedirectResponse
    {
        $actor = Auth::user();
        if (! $actor || ! $actor->isSuperAdmin() || $request->session()->has('impersonator_user_id')) {
            abort(403);
        }

        $targetUser = User::query()
            ->where('panel_account_type', 'entity')
            ->where('panel_account_id', $entity->id)
            ->first();

        if (! $targetUser) {
            $targetUser = $entity->managers()
                ->orderByDesc('is_primary')
                ->with('user')
                ->first()?->user;
        }

        if (! $targetUser) {
            return redirect()->back()->with('error', 'Esta entidad no tiene una cuenta de acceso o gestor configurado.');
        }

        $request->session()->put('active_entity_id', $entity->id);

        return $this->beginImpersonation(
            $request,
            $actor,
            $targetUser,
            'Entidad: '.$entity->name,
            route('entities.show', $entity->id),
            $entity->administration_id,
            $entity->id
        );
    }

    public function stop(Request $request): RedirectResponse
    {
        $impersonatorId = (int) $request->session()->get('impersonator_user_id', 0);
        if ($impersonatorId <= 0) {
            return redirect()->route('dashboard');
        }

        $superAdmin = User::query()->find($impersonatorId);
        $currentUser = Auth::user();
        $label = (string) $request->session()->get('impersonated_label', '');
        $returnUrl = (string) $request->session()->get('impersonated_return_url', '');

        if ($superAdmin && $currentUser) {
            $adminId = $currentUser->panel_account_type === 'administration' ? (int) $currentUser->panel_account_id : null;
            $entityId = $currentUser->panel_account_type === 'entity' ? (int) $currentUser->panel_account_id : null;
            $this->auditLogService->logImpersonation(
                $superAdmin,
                $currentUser,
                UserActivityAuditLog::EVENT_IMPERSONATION_STOP,
                $label ?: 'Fin de suplantación',
                $request,
                $adminId,
                $entityId
            );
        }

        $request->session()->forget([
            'impersonator_user_id',
            'impersonator_name',
            'impersonator_email',
            'impersonated_label',
            'impersonated_return_url',
            'active_entity_id',
        ]);

        if (! $superAdmin || ! $superAdmin->isSuperAdmin()) {
            Auth::logout();

            return redirect()->route('login');
        }

        Auth::login($superAdmin);

        return redirect()->to($returnUrl !== '' ? $returnUrl : route('dashboard'))
            ->with('success', 'Has vuelto a tu sesión de Super Administrador.');
    }

    private function beginImpersonation(
        Request $request,
        User $superAdmin,
        User $targetUser,
        string $scopeLabel,
        string $returnUrl,
        ?int $administrationId,
        ?int $entityId
    ): RedirectResponse {
        $request->session()->put([
            'impersonator_user_id' => $superAdmin->id,
            'impersonator_name' => $superAdmin->name ?: $superAdmin->email,
            'impersonator_email' => $superAdmin->email,
            'impersonated_label' => $scopeLabel,
            'impersonated_return_url' => $returnUrl,
        ]);

        $this->auditLogService->logImpersonation(
            $superAdmin,
            $targetUser,
            UserActivityAuditLog::EVENT_IMPERSONATION_START,
            $scopeLabel,
            $request,
            $administrationId,
            $entityId
        );

        Auth::login($targetUser);

        return redirect()->route('dashboard')
            ->with('info', 'Estás viendo el panel como '.$scopeLabel.' (registrado en auditoría como '.$superAdmin->email.').');
    }
}
