<?php

namespace App\Services;

use App\Models\Administration;
use App\Models\BackgroundTask;
use App\Models\BillingCharge;
use App\Models\BillingDirectDebitOrder;
use App\Models\Entity;
use App\Models\Manager;
use App\Models\ParticipationDonation;
use App\Models\PartilotBillingSetting;
use App\Models\Reserve;
use App\Models\SepaPaymentBeneficiary;
use App\Models\SepaPaymentOrder;
use App\Models\Set;

class AdministrationDeletionGuard
{
    /**
     * Evalúa todas las dependencias activas o históricas que impiden eliminar una administración.
     *
     * @return array{
     *     can_delete: bool,
     *     blockers: array<int, array{code: string, title: string, detail: string}>,
     *     message: string
     * }
     */
    public function evaluate(Administration $administration): array
    {
        $id = (int) $administration->id;
        $blockers = [];

        // 1. Entidades asociadas (y sus reservas/sets activos)
        $entityIds = Entity::where('administration_id', $id)->pluck('id');
        if ($entityIds->isNotEmpty()) {
            $reservesCount = Reserve::whereIn('entity_id', $entityIds)->count();
            $setsCount = Set::whereIn('entity_id', $entityIds)->count();
            $extra = [];
            if ($reservesCount > 0) {
                $extra[] = "{$reservesCount} reserva(s)";
            }
            if ($setsCount > 0) {
                $extra[] = "{$setsCount} set(s)";
            }
            $extraText = $extra !== [] ? ' (con '.implode(' y ', $extra).' activos)' : '';
            $blockers[] = [
                'code' => 'entities',
                'title' => 'Entidades asociadas',
                'detail' => "Tiene {$entityIds->count()} entidad(es) vinculada(s){$extraText}.",
            ];
        }

        // 2. Gestores vinculados con usuario activo
        $managersCount = Manager::where('administration_id', $id)
            ->whereHas('user')
            ->count();
        if ($managersCount > 0) {
            $blockers[] = [
                'code' => 'managers',
                'title' => 'Gestores asignados',
                'detail' => "Tiene {$managersCount} gestor(es) con usuario vinculado.",
            ];
        }

        // 3. Escrutinios de sorteos
        $scrutiniesCount = $administration->lotteryScrutinies()->count();
        if ($scrutiniesCount > 0) {
            $blockers[] = [
                'code' => 'scrutinies',
                'title' => 'Escrutinios de sorteos',
                'detail' => "Tiene {$scrutiniesCount} escrutinio(s) registrado(s).",
            ];
        }

        // 4. Facturación y adeudos SEPA
        $chargesCount = BillingCharge::where('administration_id', $id)->count();
        $debitsCount = BillingDirectDebitOrder::where('administration_id', $id)->count();
        if ($chargesCount > 0 || $debitsCount > 0) {
            $blockers[] = [
                'code' => 'billing',
                'title' => 'Facturación y cobros',
                'detail' => "Tiene {$chargesCount} cargo(s) de facturación y {$debitsCount} orden(es) de adeudo SEPA.",
            ];
        }

        // 5. Pagos SEPA de premios y beneficiarios
        $sepaOrdersCount = SepaPaymentOrder::where('administration_id', $id)->count();
        $sepaBeneficiariesCount = SepaPaymentBeneficiary::where('administration_id', $id)->count();
        if ($sepaOrdersCount > 0 || $sepaBeneficiariesCount > 0) {
            $blockers[] = [
                'code' => 'sepa_payments',
                'title' => 'Pagos SEPA de premios',
                'detail' => "Tiene {$sepaOrdersCount} orden(es) de pago SEPA y {$sepaBeneficiariesCount} beneficiario(s) registrado(s).",
            ];
        }

        // 6. Donaciones de participaciones
        $donationsCount = ParticipationDonation::where('target_administration_id', $id)->count();
        if ($donationsCount > 0) {
            $blockers[] = [
                'code' => 'donations',
                'title' => 'Donaciones de participaciones',
                'detail' => "Tiene {$donationsCount} donación(es) dirigida(s) a esta administración.",
            ];
        }

        // 7. Procesos en segundo plano en curso
        $activeTasksCount = BackgroundTask::where('administration_id', $id)
            ->whereIn('status', ['pending', 'processing', 'running', 'queued'])
            ->count();
        if ($activeTasksCount > 0) {
            $blockers[] = [
                'code' => 'background_tasks',
                'title' => 'Procesos en curso',
                'detail' => "Tiene {$activeTasksCount} tarea(s) en segundo plano pendiente(s) o en ejecución.",
            ];
        }

        // 8. Configuración global de códigos huérfanos
        $billingSetting = PartilotBillingSetting::query()->first();
        if ($billingSetting) {
            $poolIds = array_map('intval', (array) ($billingSetting->orphan_code_pool_administration_ids ?? []));
            $isBuhoDefault = (int) ($billingSetting->orphan_code_buho_lotero_administration_id ?? 0) === $id;
            if ($isBuhoDefault || in_array($id, $poolIds, true)) {
                $blockers[] = [
                    'code' => 'orphan_pool',
                    'title' => 'Pool de facturación',
                    'detail' => 'Está asignada en la configuración global de códigos huérfanos.',
                ];
            }
        }

        $canDelete = $blockers === [];
        $message = $canDelete
            ? ''
            : 'No se puede eliminar la administración porque incumple los siguientes apartados: '.implode(' ', array_column($blockers, 'detail'));

        return [
            'can_delete' => $canDelete,
            'blockers' => $blockers,
            'message' => $message,
        ];
    }
}
