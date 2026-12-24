<?php

namespace App\Http\Controllers;

use App\Models\EntityLotteryPrizeSetting;
use App\Services\EntityLotteryPrizePaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

class PrizePaymentContractController extends Controller
{
    public function __construct(
        private EntityLotteryPrizePaymentService $prizePaymentService
    ) {}

    public function show(string $token)
    {
        $setting = $this->findPendingByToken($token);
        if (! $setting) {
            return view('prize_payments.contract-result', [
                'success' => false,
                'title' => 'Enlace no válido',
                'message' => 'El enlace de firma no es válido o el contrato ya fue gestionado.',
            ]);
        }

        $contractData = $this->prizePaymentService->buildMandateContractData($setting);

        return view('prize_payments.contract-sign', [
            'setting' => $setting,
            'token' => $token,
            'contractData' => $contractData,
        ]);
    }

    public function store(Request $request, string $token)
    {
        $setting = $this->findPendingByToken($token);
        if (! $setting) {
            return view('prize_payments.contract-result', [
                'success' => false,
                'title' => 'Enlace no válido',
                'message' => 'El enlace de firma no es válido o el contrato ya fue gestionado.',
            ]);
        }

        $contractData = $this->prizePaymentService->buildMandateContractData($setting);

        if ($contractData['has_complete_signer_data']) {
            $request->validate([
                'accept_terms' => 'accepted',
            ], [
                'accept_terms.accepted' => 'Debes aceptar el contrato para continuar.',
            ]);
            $signerName = $contractData['signer_name_prefill'];
            $signerNif = $contractData['signer_nif_prefill'];
            $signerRole = $contractData['signer_role_prefill'];
        } else {
            $data = $request->validate([
                'signer_name' => 'required|string|max:255',
                'signer_nif' => 'required|string|max:40',
                'signer_role' => 'required|string|max:120',
                'accept_terms' => 'accepted',
            ], [
                'signer_name.required' => 'Debes indicar el nombre y apellidos del firmante.',
                'signer_nif.required' => 'Debes indicar el DNI/NIE del firmante.',
                'signer_role.required' => 'Debes indicar el cargo o representación del firmante.',
                'accept_terms.accepted' => 'Debes aceptar el contrato para continuar.',
            ]);
            $signerName = $data['signer_name'];
            $signerNif = $data['signer_nif'];
            $signerRole = $data['signer_role'];
        }

        try {
            $signed = $this->prizePaymentService->signContractByToken(
                $token,
                $signerName,
                auth()->id(),
                $request->ip(),
                $signerNif,
                $signerRole
            );
        } catch (\InvalidArgumentException $e) {
            return view('prize_payments.contract-result', [
                'success' => false,
                'title' => 'No se pudo firmar',
                'message' => $e->getMessage(),
            ]);
        }

        $pdfDownloadUrl = $signed->contract_pdf_path
            ? URL::temporarySignedRoute('prize-contract.pdf', now()->addDays(7), ['prizePayment' => $signed->id])
            : null;

        return view('prize_payments.contract-result', [
            'success' => true,
            'title' => 'Acuerdo de Mandato firmado',
            'message' => 'El Acuerdo Específico de Mandato de Pago de Premios ha quedado registrado correctamente. Ya puedes realizar la transferencia con el concepto indicado.',
            'agreementReference' => $signed->contract_reference,
            'signedAt' => $signed->contract_signed_at?->format('d/m/Y H:i:s'),
            'documentHash' => $signed->contract_document_hash,
            'pdfDownloadUrl' => $pdfDownloadUrl,
        ]);
    }

    public function downloadPdf(Request $request, EntityLotteryPrizeSetting $prizePayment)
    {
        if (! $request->hasValidSignature() && ! auth()->user()?->isSuperAdmin()) {
            abort(403);
        }

        if (! $prizePayment->contract_pdf_path || ! Storage::disk('local')->exists($prizePayment->contract_pdf_path)) {
            abort(404, 'No existe PDF firmado para este acuerdo.');
        }

        $filename = ($prizePayment->contract_reference ?: 'acuerdo-mandato-premios').'.pdf';

        return Storage::disk('local')->download($prizePayment->contract_pdf_path, $filename);
    }

    protected function findPendingByToken(string $token)
    {
        return EntityLotteryPrizeSetting::query()
            ->where('contract_token', $token)
            ->where('contract_status', EntityLotteryPrizeSetting::CONTRACT_PENDING)
            ->first();
    }
}
