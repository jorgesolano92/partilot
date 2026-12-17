<?php

namespace App\Http\Controllers;

use App\Models\EntityLotteryPrizeSetting;
use App\Services\EntityLotteryPrizePaymentService;
use Illuminate\Http\Request;

class PrizePaymentSuperAdminController extends Controller
{
    public function __construct(
        private EntityLotteryPrizePaymentService $prizePaymentService
    ) {}

    public function index(Request $request)
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);

        $settings = $this->prizePaymentService->listForSuperAdmin(
            $request->query('funds_status'),
            $request->query('mode')
        );

        return view('prize_payments.index', [
            'settings' => $settings,
            'filters' => [
                'funds_status' => $request->query('funds_status'),
                'mode' => $request->query('mode'),
            ],
        ]);
    }

    public function show(EntityLotteryPrizeSetting $prizePayment)
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);

        $prizePayment = $this->prizePaymentService->refreshFundsFromSavedScrutiny($prizePayment);

        $prizePayment->load([
            'entity.administration',
            'lottery',
            'contractSignedBy',
        ]);

        $breakdown = $this->prizePaymentService->buildFundsCalculationBreakdown($prizePayment);

        return view('prize_payments.show', [
            'setting' => $prizePayment,
            'breakdown' => $breakdown,
        ]);
    }

    public function confirmFunds(Request $request, EntityLotteryPrizeSetting $prizePayment)
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);

        $data = $request->validate([
            'funds_deposited_amount' => 'nullable|numeric|min:0',
        ]);

        try {
            $this->prizePaymentService->confirmFunds(
                $prizePayment,
                (int) auth()->id(),
                isset($data['funds_deposited_amount']) ? (float) $data['funds_deposited_amount'] : null
            );
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Ingreso de fondos confirmado.');
    }

    public function markContractSigned(EntityLotteryPrizeSetting $prizePayment)
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);

        try {
            $this->prizePaymentService->markContractSigned($prizePayment, (int) auth()->id());
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Contrato marcado como firmado.');
    }

    public function activateOnline(Request $request, EntityLotteryPrizeSetting $prizePayment)
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);

        $data = $request->validate([
            'unlocked_user_message' => 'nullable|string|max:2000',
        ]);

        try {
            $this->prizePaymentService->activateOnlinePayments(
                $prizePayment,
                (int) auth()->id(),
                $data['unlocked_user_message'] ?? null
            );
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Cobro online activado. Se han enviado notificaciones a los usuarios afectados.');
    }

    public function activatePresencial(EntityLotteryPrizeSetting $prizePayment)
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);

        try {
            $this->prizePaymentService->activatePresencialPayments($prizePayment, (int) auth()->id());
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Pago presencial activado para la entidad.');
    }

    public function updateMessages(Request $request, EntityLotteryPrizeSetting $prizePayment)
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);

        $data = $request->validate([
            'blocked_user_message' => 'nullable|string|max:2000',
            'unlocked_user_message' => 'nullable|string|max:2000',
            'unilateral_block_user_message' => 'nullable|string|max:2000',
            'presencial_contact_address' => 'nullable|string|max:255',
            'presencial_contact_city' => 'nullable|string|max:120',
            'presencial_contact_province' => 'nullable|string|max:120',
            'presencial_contact_schedule' => 'nullable|string|max:1000',
            'presencial_contact_phone' => 'nullable|string|max:60',
            'presencial_contact_email' => 'nullable|email|max:150',
            'presencial_contact_notes' => 'nullable|string|max:1000',
        ]);

        $presencialFields = array_intersect_key($data, array_flip([
            'presencial_contact_address',
            'presencial_contact_city',
            'presencial_contact_province',
            'presencial_contact_schedule',
            'presencial_contact_phone',
            'presencial_contact_email',
            'presencial_contact_notes',
        ]));

        $this->prizePaymentService->updateAdminMessages(
            $prizePayment,
            (int) auth()->id(),
            $data['blocked_user_message'] ?? null,
            $data['unlocked_user_message'] ?? null,
            $data['unilateral_block_user_message'] ?? null,
            $presencialFields !== [] ? $presencialFields : null
        );

        return back()->with('success', 'Mensajes y datos de contacto actualizados correctamente.');
    }

    public function sendContract(EntityLotteryPrizeSetting $prizePayment)
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);

        try {
            $this->prizePaymentService->sendContractInvitation($prizePayment, (int) auth()->id());
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Contrato enviado por email a la entidad.');
    }

    public function resendScrutinyEmail(EntityLotteryPrizeSetting $prizePayment)
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);

        try {
            $result = app(\App\Services\ScrutinyPrizeNotificationService::class)
                ->resendEntitySummary($prizePayment, (int) auth()->id());
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with(
            'success',
            'Email de escrutinio e ingreso reenviado a: '.implode(', ', $result['recipients']).'.'
        );
    }

    public function changeMode(Request $request, EntityLotteryPrizeSetting $prizePayment)
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);

        $data = $request->validate([
            'prize_payment_mode' => 'required|in:presencial,online',
            'online_payer' => 'nullable|in:partilot,entity',
        ]);

        try {
            $this->prizePaymentService->changeModeBySuperAdmin(
                $prizePayment,
                $data['prize_payment_mode'],
                (int) auth()->id(),
                ($data['prize_payment_mode'] ?? '') === 'online'
                    ? ($data['online_payer'] ?? EntityLotteryPrizeSetting::PAYER_PARTILOT)
                    : null
            );
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Modalidad actualizada por superadmin.');
    }

    public function blockPayments(Request $request, EntityLotteryPrizeSetting $prizePayment)
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);

        $data = $request->validate([
            'unilateral_block_user_message' => 'nullable|string|max:2000',
        ]);

        $this->prizePaymentService->blockPaymentsBySuperAdmin(
            $prizePayment,
            (int) auth()->id(),
            $data['unilateral_block_user_message'] ?? null
        );

        return back()->with('success', 'Entidad bloqueada por impago/incidencia. Se ha notificado a los usuarios afectados.');
    }

    public function unblockPayments(EntityLotteryPrizeSetting $prizePayment)
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);

        $this->prizePaymentService->unblockPaymentsBySuperAdmin($prizePayment, (int) auth()->id());

        return back()->with('success', 'Bloqueo levantado. La entidad vuelve a estado en trámite / lista para activar.');
    }
}
