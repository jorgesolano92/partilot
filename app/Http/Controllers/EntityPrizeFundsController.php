<?php

namespace App\Http\Controllers;

use App\Models\Entity;
use App\Models\EntityLotteryPrizeSetting;
use App\Rules\SpanishIban;
use App\Services\PrizeFundsReconciliationService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

class EntityPrizeFundsController extends Controller
{
    public function __construct(
        private readonly PrizeFundsReconciliationService $reconciliation
    ) {}

    public function index()
    {
        $user = auth()->user();
        abort_unless($user && ($user->isEntity() || $user->isSuperAdmin()), 403);

        $entityIds = $user->accessibleEntityIds();
        $items = $this->reconciliation->listForEntityIds($entityIds);

        $activeEntityId = method_exists($user, 'activeEntityId')
            ? $user->activeEntityId()
            : ($entityIds[0] ?? null);
        $activeEntity = $activeEntityId
            ? Entity::find($activeEntityId)
            : ($entityIds !== [] ? Entity::find($entityIds[0]) : null);

        $canEditBankAccount = $user->isSuperAdmin()
            || ($user->isEntity() && (
                (method_exists($user, 'isPrimaryManagerOfActiveEntity') && $user->isPrimaryManagerOfActiveEntity())
                || (method_exists($user, 'isPanelAccount') && $user->isPanelAccount())
            ));

        $ibanClean = strtoupper(preg_replace('/\s+/', '', (string) ($activeEntity?->billing_iban ?? '')) ?? '');
        $hasBankAccount = strlen($ibanClean) >= 15;
        $maskedIban = $hasBankAccount ? ('•••• '.substr($ibanClean, -4)) : null;

        return view('prize_funds.entity_index', [
            'items' => $items,
            'activeEntity' => $activeEntity,
            'canEditBankAccount' => $canEditBankAccount,
            'hasBankAccount' => $hasBankAccount,
            'maskedIban' => $maskedIban,
            'formattedIban' => $hasBankAccount ? trim(chunk_split($ibanClean, 4, ' ')) : '',
        ]);
    }

    public function saveBankAccount(Request $request)
    {
        $user = auth()->user();
        abort_unless($user && ($user->isEntity() || $user->isSuperAdmin()), 403);

        $canEdit = $user->isSuperAdmin()
            || ($user->isEntity() && (
                (method_exists($user, 'isPrimaryManagerOfActiveEntity') && $user->isPrimaryManagerOfActiveEntity())
                || (method_exists($user, 'isPanelAccount') && $user->isPanelAccount())
            ));
        abort_unless($canEdit, 403, 'Solo el gestor principal de la entidad puede modificar la cuenta bancaria de ingreso.');

        $validated = $request->validate([
            'entity_id' => 'required|integer|exists:entities,id',
            'billing_account_holder' => 'required|string|max:255',
            'billing_account_nif' => 'required|string|max:50',
            'billing_iban' => 'required|string|max:34',
            'confirm_bank_data' => 'accepted',
        ], [
            'billing_account_holder.required' => 'Indica el nombre o razón social del beneficiario.',
            'billing_account_nif.required' => 'Indica el NIF o CIF del beneficiario.',
            'billing_iban.required' => 'Introduce el IBAN de la cuenta bancaria de ingreso.',
            'confirm_bank_data.accepted' => 'Debes confirmar que los datos bancarios pertenecen a la entidad.',
        ]);

        $entity = Entity::with(['managers.user:id,email'])->findOrFail((int) $validated['entity_id']);
        abort_unless($user->isSuperAdmin() || $user->canAccessEntity((int) $entity->id), 403);

        $ibanClean = strtoupper(preg_replace('/\s+/', '', (string) $validated['billing_iban']) ?? '');
        if ($ibanClean !== '' && ! str_starts_with($ibanClean, 'ES') && ctype_digit($ibanClean) && strlen($ibanClean) === 22) {
            $ibanClean = 'ES'.$ibanClean;
        }

        $ibanValidator = \Validator::make(['billing_iban' => $ibanClean], [
            'billing_iban' => [new SpanishIban],
        ]);
        if ($ibanValidator->fails()) {
            return back()->withErrors(['billing_iban' => 'El IBAN introducido no es un IBAN español válido.'])->withInput();
        }

        $entity->update([
            'billing_iban' => $ibanClean,
            'billing_account_holder' => trim($validated['billing_account_holder']),
            'billing_account_nif' => strtoupper(trim($validated['billing_account_nif'])),
            'billing_iban_confirmed_at' => now(),
            'billing_iban_confirmed_by_user_id' => $user->id,
        ]);

        // Correo de confirmación de seguridad a la entidad, gestor principal y observadores
        $emails = array_filter(array_unique(array_merge(
            [trim((string) ($entity->email ?? ''))],
            $entity->managers->map(fn ($m) => trim((string) ($m->contact_email ?: ($m->user?->email ?? ''))))->all()
        )), fn ($e) => $e !== '' && filter_var($e, FILTER_VALIDATE_EMAIL));

        if ($emails !== []) {
            $last4 = substr($ibanClean, -4);
            $primaryTo = array_shift($emails);
            try {
                Mail::raw(
                    "Hola {$entity->name},\n\n"
                    ."Se han guardado y confirmado los datos de la cuenta bancaria de ingreso para la liquidación de donaciones y premios no cobrados en Partilot:\n\n"
                    ."• Beneficiario: {$entity->billing_account_holder}\n"
                    ."• NIF / CIF: {$entity->billing_account_nif}\n"
                    ."• Cuenta bancaria: **** {$last4}\n"
                    ."• Confirmado por: {$user->name} (".now()->format('d/m/Y H:i').")\n\n"
                    ."Si no reconoces este cambio, contacta de inmediato con soporte de Partilot.\n\n"
                    ."Un saludo,\nEquipo Partilot",
                    function ($m) use ($primaryTo, $emails, $entity) {
                        $m->to($primaryTo)
                            ->subject("Cuenta bancaria de ingreso confirmada - {$entity->name}");
                        if ($emails !== []) {
                            $m->cc($emails);
                        }
                    }
                );
            } catch (\Throwable $e) {
                \Log::warning("Email confirmación IBAN entidad #{$entity->id}: ".$e->getMessage());
            }
        }

        return redirect()->route('entity-prize-funds.index')
            ->with('success', 'Cuenta bancaria de ingreso guardada y confirmada correctamente (•••• '.substr($ibanClean, -4).').');
    }

    public function downloadPdf(EntityLotteryPrizeSetting $prizeFund)
    {
        $user = auth()->user();
        abort_unless($user && ($user->isEntity() || $user->isSuperAdmin()), 403);
        abort_unless($user->isSuperAdmin() || $user->canAccessEntity((int) $prizeFund->entity_id), 403);

        // Estricto resumen agregado sin datos personales ni desglose de movimientos
        $summary = $this->reconciliation->buildEntitySummaryForSetting($prizeFund);
        $safeEntity = preg_replace('/[^A-Za-z0-9_\-]+/', '_', (string) $summary['entity_name']) ?: 'entidad';
        $filename = 'resumen_liquidacion_premios_'.$safeEntity.'_'.$prizeFund->id.'.pdf';

        $pdf = Pdf::loadView('prize_funds.entity_pdf', [
            'summary' => $summary,
            'generatedAt' => now()->format('d/m/Y H:i'),
        ])->setPaper('a4', 'portrait');

        return $pdf->download($filename);
    }
}
