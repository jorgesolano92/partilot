<?php

namespace App\Http\Controllers;

use App\Models\Administration;
use App\Models\Entity;
use App\Models\EntityLotteryPrizeSetting;
use App\Models\PartilotBillingSetting;
use App\Models\SepaPaymentBeneficiary;
use App\Models\SepaPaymentOrder;
use App\Services\AppInboxNotificationService;
use App\Services\PrizeFundsReconciliationService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class PrizeFundsSuperAdminController extends Controller
{
    public function __construct(
        private readonly PrizeFundsReconciliationService $reconciliation
    ) {}

    public function index(Request $request)
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);

        $allItems = $this->reconciliation->listAllForSuperAdmin();

        $sepaOrderIds = $allItems
            ->map(fn ($row) => $row['setting']->settlement_sepa_order_id)
            ->filter()
            ->unique()
            ->values()
            ->all();

        $ordersById = $sepaOrderIds !== []
            ? SepaPaymentOrder::whereIn('id', $sepaOrderIds)->get(['id', 'created_at', 'creation_date', 'status'])->keyBy('id')
            : collect();

        $pendingRows = [];
        $emittedRows = [];

        foreach ($allItems as $row) {
            /** @var EntityLotteryPrizeSetting $setting */
            $setting = $row['setting'];
            $entity = $setting->entity;
            $ibanClean = $this->normalizeIban((string) ($entity?->billing_iban ?? ''));
            $hasIban = strlen($ibanClean) >= 15;
            $donationsAmt = round((float) $row['donations_amount'], 2);
            $unclaimedAmt = round((float) $row['remaining_unclaimed'], 2);
            $totalToPay = round((float) $row['total_to_return_to_entity'], 2);

            $splitCount = ($donationsAmt > 0 ? 1 : 0) + ($unclaimedAmt > 0 ? 1 : 0);
            $scopeLabel = $setting->prize_payment_mode === 'presencial'
                ? 'Solo participaciones digitales'
                : 'Todas las participaciones';

            $settlementStatus = (string) ($setting->settlement_status ?: 'pending');
            $linkedOrder = $setting->settlement_sepa_order_id ? $ordersById->get($setting->settlement_sepa_order_id) : null;
            $emittedDate = $linkedOrder?->creation_date ?? $linkedOrder?->created_at;

            $enriched = [
                'setting_id' => (int) $setting->id,
                'entity_id' => (int) $setting->entity_id,
                'entity_name' => $row['entity_name'],
                'entity_nif' => trim((string) ($entity?->nif_cif ?? '')) ?: '—',
                'entity_email' => trim((string) ($entity?->email ?? '')) ?: '—',
                'lottery_name' => $row['lottery_name'],
                'scope_label' => $scopeLabel,
                'is_digital_only' => $setting->prize_payment_mode === 'presencial',
                'expiry_date_label' => $row['expiry_date_label'] ?? '—',
                'expiry_iso' => (($row['expiry_date'] ?? null) instanceof \DateTimeInterface) ? $row['expiry_date']->format('Y-m-d') : '9999-12-31',
                'is_expired' => (bool) $row['is_expired_for_settlement'],
                'initial_deposited' => round((float) $row['initial_deposited_amount'], 2),
                'transfers_count' => (int) $row['transfers_total_count'],
                'transfers_amount' => round((float) $row['transfers_committed_amount'], 2),
                'codes_count' => (int) $row['codes_count'],
                'codes_amount' => round((float) $row['codes_amount'], 2),
                'donations_count' => (int) $row['donations_count'],
                'donations_amount' => $donationsAmt,
                'unclaimed_amount' => $unclaimedAmt,
                'total_to_pay' => $totalToPay,
                'split_transfers_count' => $splitCount,
                'iban_last4' => $hasIban ? substr($ibanClean, -4) : null,
                'has_iban' => $hasIban,
                'can_emit' => $hasIban && $totalToPay > 0,
                'settlement_status' => $settlementStatus,
                'sepa_order_id' => $setting->settlement_sepa_order_id,
                'emitted_at_label' => $emittedDate ? $emittedDate->format('d/m/Y H:i') : '—',
                'paid_at_label' => $setting->settlement_paid_at?->format('d/m/Y H:i'),
            ];

            if ($settlementStatus === 'pending') {
                $pendingRows[] = $enriched;
            } else {
                $emittedRows[] = $enriched;
            }
        }

        // Órdenes eliminadas en edición de remesas de liquidación
        $removedBeneficiaries = SepaPaymentBeneficiary::query()
            ->where('status', SepaPaymentBeneficiary::STATUS_REVERTED)
            ->whereHas('paymentOrder', fn ($q) => $q->where('order_type', SepaPaymentOrder::TYPE_ENTITY_SETTLEMENT))
            ->with(['paymentOrder:id,message_id,created_at'])
            ->orderByDesc('removed_at')
            ->orderByDesc('updated_at')
            ->limit(200)
            ->get();

        $removedEntityIds = $removedBeneficiaries->pluck('entity_id')->filter()->unique()->values()->all();
        $removedEntitiesById = $removedEntityIds !== []
            ? Entity::whereIn('id', $removedEntityIds)->get(['id', 'name', 'email', 'nif_cif'])->keyBy('id')
            : collect();

        $removedRows = [];
        foreach ($removedBeneficiaries as $rb) {
            $ent = $rb->entity_id ? $removedEntitiesById->get($rb->entity_id) : null;
            $ibanClean = $this->normalizeIban((string) ($rb->creditor_iban ?? ''));
            $when = $rb->removed_at ?? $rb->updated_at ?? $rb->created_at;
            $conceptLabel = match ($rb->settlement_concept) {
                'donations' => 'Donaciones',
                'unclaimed' => 'No cobrado / sobrante',
                default => 'Liquidación entidad',
            };

            $removedRows[] = [
                'order_code' => 'LIQ-#'.$rb->id,
                'concept_label' => $conceptLabel,
                'entity_name' => $rb->creditor_name ?: ($ent?->name ?? 'Entidad'),
                'entity_nif' => trim((string) ($rb->creditor_nif_cif ?: ($ent?->nif_cif ?? ''))) ?: '—',
                'entity_email' => trim((string) ($ent?->email ?? '')) ?: '—',
                'iban_last4' => $ibanClean !== '' ? substr($ibanClean, -4) : null,
                'amount' => round((float) $rb->amount, 2),
                'sepa_order_id' => $rb->sepa_payment_order_id,
                'removed_at_label' => $when ? $when->format('d/m/Y H:i') : '—',
            ];
        }

        // Historial de remesas de liquidación a entidades
        $sepaOrders = SepaPaymentOrder::query()
            ->where('order_type', SepaPaymentOrder::TYPE_ENTITY_SETTLEMENT)
            ->withCount(['beneficiaries' => fn ($q) => $q->exportableToSepa()])
            ->orderByDesc('created_at')
            ->limit(150)
            ->get();

        $billing = PartilotBillingSetting::query()->first();
        $debtorDefaults = [
            'name' => $billing?->legal_name ?? config('partilot.sepa_debtor.name', 'PARTILOT S.L.'),
            'nif_cif' => $billing?->nif_cif ?? config('partilot.sepa_debtor.nif_cif', ''),
            'iban' => $this->normalizeIban((string) ($billing?->iban ?? config('partilot.sepa_debtor.iban', ''))),
            'address' => $billing?->address ?? config('partilot.sepa_debtor.address', ''),
        ];

        $pendingAmount = round(array_sum(array_column($pendingRows, 'total_to_pay')), 2);
        $paidAmount = round(
            array_sum(array_map(
                fn ($r) => $r['settlement_status'] === 'paid' ? $r['total_to_pay'] : 0.0,
                $emittedRows
            )),
            2
        );

        return view('prize_funds.admin_index', [
            'pendingRows' => $pendingRows,
            'emittedRows' => $emittedRows,
            'removedRows' => $removedRows,
            'sepaOrders' => $sepaOrders,
            'debtorDefaults' => $debtorDefaults,
            'kpis' => [
                'pending_count' => count($pendingRows),
                'pending_amount' => $pendingAmount,
                'emitted_count' => count($emittedRows),
                'paid_amount' => $paidAmount,
                'removed_count' => count($removedRows),
                'remittances_count' => $sepaOrders->count(),
            ],
        ]);
    }

    public function show(EntityLotteryPrizeSetting $prizeFund)
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);

        $data = $this->reconciliation->buildForSetting($prizeFund, true);

        return view('prize_funds.admin_show', [
            'data' => $data,
        ]);
    }

    public function downloadPdf(EntityLotteryPrizeSetting $prizeFund)
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);

        $data = $this->reconciliation->buildForSetting($prizeFund, true);
        $safeEntity = preg_replace('/[^A-Za-z0-9_\-]+/', '_', (string) $data['entity_name']) ?: 'entidad';
        $filename = 'liquidacion_fondos_completa_'.$safeEntity.'_'.$prizeFund->id.'.pdf';

        $pdf = Pdf::loadView('prize_funds.admin_pdf', [
            'data' => $data,
            'generatedAt' => now()->format('d/m/Y H:i'),
        ])->setPaper('a4', 'landscape');

        return $pdf->download($filename);
    }

    /**
     * Emite una remesa SEPA de liquidación (individual o general).
     * Desglosa automáticamente el pago de cada entidad en 2 transferencias si procede:
     *  1) Transferencia por Donaciones recibidas (si > 0)
     *  2) Transferencia por Dinero no cobrado / sobrante (si > 0)
     */
    public function emitBatch(Request $request)
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);

        $validated = $request->validate([
            'setting_ids' => 'required|array|min:1',
            'setting_ids.*' => 'required|integer|exists:entity_lottery_prize_settings,id',
            'execution_date' => 'required|date|after_or_equal:today',
            'debtor_name' => 'required|string|max:255',
            'debtor_nif_cif' => 'nullable|string|max:50',
            'debtor_iban' => 'required|string|max:34',
            'debtor_address' => 'nullable|string|max:500',
            'notes' => 'nullable|string|max:1000',
        ]);

        $debtorIban = $this->normalizeIban($validated['debtor_iban']);
        if (strlen($debtorIban) < 15) {
            return back()->with('error', 'El IBAN ordenante de Partilot no es válido.');
        }

        $settings = EntityLotteryPrizeSetting::query()
            ->whereIn('id', $validated['setting_ids'])
            ->where(fn ($q) => $q->whereNull('settlement_status')->orWhere('settlement_status', 'pending'))
            ->with(['entity', 'lottery'])
            ->get();

        if ($settings->isEmpty()) {
            return back()->with('error', 'No hay liquidaciones pendientes válidas en la selección.');
        }

        $beneficiariesToCreate = [];
        $validSettings = [];

        foreach ($settings as $setting) {
            $entity = $setting->entity;
            if (! $entity) {
                continue;
            }

            $iban = $this->normalizeIban((string) ($entity->billing_iban ?? ''));
            if (strlen($iban) < 15) {
                return back()->with('error', "La entidad «{$entity->name}» no tiene un IBAN bancario válido en su ficha.");
            }

            $row = $this->reconciliation->buildForSetting($setting, false);
            $donationsAmt = round((float) $row['donations_amount'], 2);
            $unclaimedAmt = round((float) $row['remaining_unclaimed'], 2);

            if ($donationsAmt <= 0 && $unclaimedAmt <= 0) {
                continue;
            }

            $creditorName = trim((string) ($entity->billing_account_holder ?: $entity->name));
            $creditorNif = trim((string) ($entity->billing_account_nif ?: $entity->nif_cif));

            if ($donationsAmt > 0) {
                $beneficiariesToCreate[] = [
                    'entity_id' => $entity->id,
                    'entity_lottery_prize_setting_id' => $setting->id,
                    'settlement_concept' => 'donations',
                    'amount' => $donationsAmt,
                    'creditor_name' => $creditorName,
                    'creditor_nif_cif' => $creditorNif,
                    'creditor_iban' => $iban,
                    'remittance_info' => mb_substr("Donaciones {$row['lottery_name']} - {$entity->name}", 0, 140),
                ];
            }

            if ($unclaimedAmt > 0) {
                $beneficiariesToCreate[] = [
                    'entity_id' => $entity->id,
                    'entity_lottery_prize_setting_id' => $setting->id,
                    'settlement_concept' => 'unclaimed',
                    'amount' => $unclaimedAmt,
                    'creditor_name' => $creditorName,
                    'creditor_nif_cif' => $creditorNif,
                    'creditor_iban' => $iban,
                    'remittance_info' => mb_substr("Premios no cobrados {$row['lottery_name']} - {$entity->name}", 0, 140),
                ];
            }

            $validSettings[] = $setting;
        }

        if ($beneficiariesToCreate === []) {
            return back()->with('error', 'Las entidades seleccionadas tienen importe 0,00 € a pagar.');
        }

        $defaultAdminId = Administration::query()->orderBy('id')->value('id');
        if (! $defaultAdminId) {
            return back()->with('error', 'No existe ninguna Administración base para asociar la remesa SEPA.');
        }

        try {
            $order = DB::transaction(function () use ($validated, $debtorIban, $beneficiariesToCreate, $validSettings, $defaultAdminId) {
                $controlSum = round(array_sum(array_column($beneficiariesToCreate, 'amount')), 2);

                $sepaOrder = SepaPaymentOrder::create([
                    'administration_id' => $defaultAdminId,
                    'order_type' => SepaPaymentOrder::TYPE_ENTITY_SETTLEMENT,
                    'message_id' => SepaPaymentOrder::generateMessageId(),
                    'creation_date' => now(),
                    'execution_date' => $validated['execution_date'],
                    'number_of_transactions' => count($beneficiariesToCreate),
                    'control_sum' => $controlSum,
                    'payment_info_id' => SepaPaymentOrder::generateMessageId(),
                    'batch_booking' => true,
                    'charge_bearer' => 'SLEV',
                    'debtor_name' => $validated['debtor_name'],
                    'debtor_nif_cif' => $validated['debtor_nif_cif'] ?: null,
                    'debtor_iban' => $debtorIban,
                    'debtor_address' => $validated['debtor_address'] ?: null,
                    'status' => 'draft',
                    'notes' => $validated['notes'] ?: 'Remesa de liquidación de premios a entidades',
                ]);

                foreach ($beneficiariesToCreate as $b) {
                    SepaPaymentBeneficiary::create([
                        'sepa_payment_order_id' => $sepaOrder->id,
                        'participation_collection_id' => null,
                        'beneficiary_type' => 'entity_settlement',
                        'administration_id' => null,
                        'entity_id' => $b['entity_id'],
                        'entity_lottery_prize_setting_id' => $b['entity_lottery_prize_setting_id'],
                        'settlement_concept' => $b['settlement_concept'],
                        'donation_ids' => null,
                        'end_to_end_id' => SepaPaymentBeneficiary::generateEndToEndId(),
                        'amount' => $b['amount'],
                        'currency' => 'EUR',
                        'creditor_name' => $b['creditor_name'],
                        'creditor_nif_cif' => $b['creditor_nif_cif'],
                        'creditor_iban' => $b['creditor_iban'],
                        'purpose_code' => 'CASH',
                        'remittance_info' => $b['remittance_info'],
                        'status' => SepaPaymentBeneficiary::STATUS_PENDING,
                    ]);
                }

                $settingIds = array_map(fn ($s) => $s->id, $validSettings);
                EntityLotteryPrizeSetting::whereIn('id', $settingIds)->update([
                    'settlement_sepa_order_id' => $sepaOrder->id,
                    'settlement_status' => 'in_remittance',
                ]);

                return $sepaOrder;
            });

            return redirect()->route('prize-funds.index', ['tab' => 'remittances'])
                ->with('success', "Remesa de liquidación #{$order->id} generada correctamente ({$order->number_of_transactions} transferencias · ".number_format((float) $order->control_sum, 2, ',', '.').' €).');
        } catch (\Throwable $e) {
            return back()->with('error', 'No se pudo generar la remesa de liquidación: '.$e->getMessage());
        }
    }

    /**
     * Lista en JSON las transferencias activas de una remesa de liquidación.
     */
    public function remittanceBeneficiaries(SepaPaymentOrder $sepaPaymentOrder)
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);

        $sepaPaymentOrder->load([
            'beneficiaries' => fn ($q) => $q->exportableToSepa()->orderBy('entity_id')->orderBy('id'),
        ]);

        $entityCounts = $sepaPaymentOrder->beneficiaries->groupBy('entity_id')->map->count();
        $entityIds = $sepaPaymentOrder->beneficiaries->pluck('entity_id')->filter()->unique()->values()->all();
        $entitiesById = $entityIds !== []
            ? Entity::whereIn('id', $entityIds)->get(['id', 'name', 'email', 'nif_cif'])->keyBy('id')
            : collect();

        $items = $sepaPaymentOrder->beneficiaries->map(function (SepaPaymentBeneficiary $b) use ($entityCounts, $entitiesById) {
            $ent = $b->entity_id ? $entitiesById->get($b->entity_id) : null;
            $ibanClean = $this->normalizeIban((string) ($b->creditor_iban ?? ''));
            $conceptLabel = match ($b->settlement_concept) {
                'donations' => 'Donaciones',
                'unclaimed' => 'No cobrado / sobrante',
                default => 'Liquidación entidad',
            };

            return [
                'id' => $b->id,
                'entity_id' => $b->entity_id,
                'entity_tx_count' => (int) ($entityCounts->get($b->entity_id) ?? 1),
                'concept' => $b->settlement_concept,
                'concept_label' => $conceptLabel,
                'creditor_name' => $b->creditor_name,
                'creditor_nif_cif' => $b->creditor_nif_cif ?: ($ent?->nif_cif ?? '—'),
                'creditor_iban' => $ibanClean,
                'amount' => round((float) $b->amount, 2),
                'amount_formatted' => number_format((float) $b->amount, 2, ',', '.').' €',
                'email' => trim((string) ($ent?->email ?? '')),
                'remittance_info' => $b->remittance_info,
            ];
        })->values();

        return response()->json([
            'order' => [
                'id' => $sepaPaymentOrder->id,
                'message_id' => $sepaPaymentOrder->message_id,
                'status' => $sepaPaymentOrder->status,
                'is_paid' => in_array($sepaPaymentOrder->status, ['listo', 'paid'], true),
                'number_of_transactions' => (int) $sepaPaymentOrder->number_of_transactions,
                'control_sum_formatted' => number_format((float) $sepaPaymentOrder->control_sum, 2, ',', '.').' €',
            ],
            'beneficiaries' => $items,
        ]);
    }

    /**
     * Elimina TODAS las transferencias activas de esa entidad en la remesa (cascada automática por entidad),
     * devuelve la liquidación a Pendientes, recalcula totales, guarda last_edited_at y devuelve los 4 borradores de aviso
     * (Email entidad+gestor+observadores, mensaje App gestor, mensaje App observadores y Push móvil).
     */
    public function removeEntityFromRemittance(Request $request, SepaPaymentOrder $sepaPaymentOrder, SepaPaymentBeneficiary $beneficiary)
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);

        if ((int) $beneficiary->sepa_payment_order_id !== (int) $sepaPaymentOrder->id) {
            return response()->json(['error' => 'La transferencia no pertenece a esta remesa.'], 422);
        }
        if (in_array($sepaPaymentOrder->status, ['listo', 'paid'], true)) {
            return response()->json(['error' => 'Esta remesa ya está marcada como pagada y no puede editarse.'], 422);
        }

        $targetEntityId = $beneficiary->entity_id;
        $entity = $targetEntityId ? Entity::with(['managers.user:id,name,email'])->find($targetEntityId) : null;

        // Buscar TODAS las transferencias activas de esta misma entidad en esta remesa
        $toRemove = $sepaPaymentOrder->beneficiaries()
            ->exportableToSepa()
            ->when($targetEntityId, fn ($q) => $q->where('entity_id', $targetEntityId), fn ($q) => $q->whereKey($beneficiary->id))
            ->get();

        $removedLines = [];
        $removedTotal = 0.0;
        $ibanClean = $this->normalizeIban((string) ($beneficiary->creditor_iban ?? ''));
        $ibanLast4 = $ibanClean !== '' ? substr($ibanClean, -4) : '****';

        DB::transaction(function () use ($sepaPaymentOrder, $toRemove, &$removedLines, &$removedTotal) {
            $settingIdsToReset = [];
            foreach ($toRemove as $rb) {
                $conceptLabel = match ($rb->settlement_concept) {
                    'donations' => 'Donaciones',
                    'unclaimed' => 'Premios no cobrados / sobrante',
                    default => 'Liquidación entidad',
                };
                $amt = round((float) $rb->amount, 2);
                $removedTotal += $amt;
                $removedLines[] = "• {$conceptLabel}: ".number_format($amt, 2, ',', '.').' €';

                if ($rb->entity_lottery_prize_setting_id) {
                    $settingIdsToReset[] = (int) $rb->entity_lottery_prize_setting_id;
                }

                $rb->update([
                    'status' => SepaPaymentBeneficiary::STATUS_REVERTED,
                    'removed_at' => now(),
                    'removed_by_user_id' => auth()->id(),
                ]);
            }

            if ($settingIdsToReset !== []) {
                EntityLotteryPrizeSetting::whereIn('id', array_unique($settingIdsToReset))->update([
                    'settlement_sepa_order_id' => null,
                    'settlement_status' => 'pending',
                    'settlement_paid_at' => null,
                ]);
            }

            $remaining = $sepaPaymentOrder->beneficiaries()->exportableToSepa()->get();
            $updates = [
                'number_of_transactions' => $remaining->count(),
                'control_sum' => round((float) $remaining->sum('amount'), 2),
                'last_edited_at' => now(),
            ];
            if ($sepaPaymentOrder->exported_at !== null) {
                $updates['modified_after_export_at'] = now();
            }
            $sepaPaymentOrder->update($updates);
        });

        // Resolver destinatarios: entidad, gestor principal y observadores (gestores secundarios)
        $entityName = $entity?->name ?: $beneficiary->creditor_name;
        $entityEmail = trim((string) ($entity?->email ?? ''));
        $primaryManager = $entity?->managers->firstWhere('is_primary', true) ?? $entity?->managers->first();
        $observers = $entity?->managers->filter(fn ($m) => ! $primaryManager || $m->id !== $primaryManager->id)->values() ?? collect();

        $primaryManagerEmail = trim((string) ($primaryManager?->contact_email ?: ($primaryManager?->user?->email ?? '')));
        $primaryManagerUserId = $primaryManager?->user_id ? (int) $primaryManager->user_id : null;
        $primaryManagerName = trim((string) (($primaryManager?->contact_name ?? '').' '.($primaryManager?->contact_last_name ?? ''))) ?: ($primaryManager?->user?->name ?? 'Gestor');

        $observerEmails = [];
        $observerUserIds = [];
        foreach ($observers as $obs) {
            $e = trim((string) ($obs->contact_email ?: ($obs->user?->email ?? '')));
            if ($e !== '' && filter_var($e, FILTER_VALIDATE_EMAIL)) {
                $observerEmails[] = $e;
            }
            if ($obs->user_id) {
                $observerUserIds[] = (int) $obs->user_id;
            }
        }
        $observerEmails = array_values(array_unique($observerEmails));
        $observerUserIds = array_values(array_unique($observerUserIds));

        $ccEmails = array_values(array_unique(array_filter(array_merge(
            [$primaryManagerEmail],
            $observerEmails
        ), fn ($e) => $e !== '' && $e !== $entityEmail && filter_var($e, FILTER_VALIDATE_EMAIL))));

        $totalFormatted = number_format($removedTotal, 2, ',', '.').' €';
        $linesBlock = "\nTransferencias retiradas de la remesa #{$sepaPaymentOrder->id} (cuenta ****{$ibanLast4}):\n".implode("\n", $removedLines)."\n";

        $draft = [
            'entity_id' => $targetEntityId,
            'entity_name' => $entityName,
            'removed_count' => $toRemove->count(),
            'email_to' => $entityEmail ?: $primaryManagerEmail,
            'email_cc' => implode(', ', $ccEmails),
            'email_subject' => "Incidencia bancaria en la liquidación de premios ({$totalFormatted}) - {$entityName}",
            'email_body' => "Hola {$entityName},\n\n"
                ."El banco ha rechazado la orden de transferencia correspondiente a la liquidación de premios por importe total de {$totalFormatted} hacia la cuenta terminada en {$ibanLast4}.\n"
                .$linesBlock
                ."\nHemos retirado todas las órdenes de vuestra entidad de esta remesa y la liquidación vuelve a quedar pendiente para que reviséis y confirméis el IBAN de la entidad antes de emitir el nuevo pago.\n\n"
                ."Un saludo,\nEquipo Partilot",
            'manager_user_id' => $primaryManagerUserId,
            'manager_name' => $primaryManagerName,
            'manager_title' => "Incidencia en la liquidación de {$entityName} ({$totalFormatted})",
            'manager_message' => "Hola {$primaryManagerName},\n\n"
                ."Hemos retirado de la remesa #{$sepaPaymentOrder->id} las transferencias de liquidación de {$entityName} por una incidencia bancaria con la cuenta ****{$ibanLast4}.\n"
                .$linesBlock
                ."\nPor favor, revisa el IBAN en la ficha de la entidad para volver a emitir el pago.",
            'observer_user_ids' => $observerUserIds,
            'observer_count' => count($observerUserIds),
            'observer_emails_count' => count($observerEmails),
            'observer_title' => "Aviso liquidación {$entityName} ({$totalFormatted})",
            'observer_message' => "Te informamos como observador de {$entityName} de que se han retirado de la remesa #{$sepaPaymentOrder->id} las transferencias de liquidación ({$totalFormatted}, cuenta ****{$ibanLast4}) por incidencia bancaria.\n"
                .$linesBlock
                ."\nLa liquidación queda pendiente hasta confirmar los datos bancarios de la entidad.",
            'push_title' => "Incidencia liquidación {$entityName}",
            'push_message' => "Se han retirado {$toRemove->count()} transferencia(s) de liquidación ({$totalFormatted}, cuenta ****{$ibanLast4}) de la remesa #{$sepaPaymentOrder->id}. Revisa el IBAN de la entidad.",
        ];

        return response()->json([
            'ok' => true,
            'removed_count' => $toRemove->count(),
            'notification_draft' => $draft,
        ]);
    }

    /**
     * Envía los avisos configurados tras retirar las transferencias de una entidad de una remesa de liquidación:
     *  1) Email a la entidad (+ CC gestor principal y observadores)
     *  2) Mensaje interno en la App al gestor principal
     *  3) Mensaje interno en la App a los observadores de la entidad
     *  4) Notificación Push móvil a gestor principal y observadores
     */
    public function notifyRemovedEntity(Request $request)
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);

        $validated = $request->validate([
            'entity_id' => 'nullable|integer',
            'email_to' => 'nullable|email|max:255',
            'email_cc' => 'nullable|string|max:1000',
            'email_subject' => 'required|string|max:255',
            'email_body' => 'required|string|max:5000',
            'send_email' => 'nullable|boolean',
            'send_manager_app' => 'nullable|boolean',
            'manager_user_id' => 'nullable|integer|exists:users,id',
            'manager_title' => 'nullable|string|max:255',
            'manager_message' => 'nullable|string|max:5000',
            'send_observers_app' => 'nullable|boolean',
            'observer_user_ids' => 'nullable|array',
            'observer_user_ids.*' => 'integer|exists:users,id',
            'observer_title' => 'nullable|string|max:255',
            'observer_message' => 'nullable|string|max:5000',
            'send_push' => 'nullable|boolean',
            'push_title' => 'nullable|string|max:255',
            'push_message' => 'nullable|string|max:300',
        ]);

        $sentParts = [];
        $wantPush = $request->boolean('send_push', false);

        // 1. Email a entidad + CC gestor y observadores
        if ($request->boolean('send_email', true) && !empty($validated['email_to'])) {
            $ccList = [];
            if (!empty($validated['email_cc'])) {
                foreach (explode(',', $validated['email_cc']) as $rawCc) {
                    $cc = trim($rawCc);
                    if ($cc !== '' && filter_var($cc, FILTER_VALIDATE_EMAIL)) {
                        $ccList[] = $cc;
                    }
                }
            }
            try {
                Mail::raw($validated['email_body'], function ($message) use ($validated, $ccList) {
                    $message->to($validated['email_to'])
                        ->subject($validated['email_subject']);
                    if ($ccList !== []) {
                        $message->cc($ccList);
                    }
                });
                $sentParts[] = 'email';
            } catch (\Throwable $e) {
                \Log::warning('Error enviando email de liquidación retirada: '.$e->getMessage());
            }
        }

        $inbox = app(AppInboxNotificationService::class);
        $entityId = !empty($validated['entity_id']) ? (int) $validated['entity_id'] : null;

        // 2. Mensaje interno App al Gestor principal (+ Push si está activo)
        if ($request->boolean('send_manager_app', false) && !empty($validated['manager_user_id'])) {
            try {
                $inbox->notifyUser(
                    recipientUserId: (int) $validated['manager_user_id'],
                    entityId: $entityId,
                    administrationId: null,
                    senderId: (int) (auth()->id() ?? $validated['manager_user_id']),
                    kind: 'liquidacion_entidad_revertida',
                    title: $validated['manager_title'] ?: 'Incidencia en liquidación de premios',
                    message: $validated['manager_message'] ?: $validated['email_body'],
                    meta: [
                        'entity_id' => $entityId,
                        'role' => 'manager',
                        'push_title' => $validated['push_title'] ?: ($validated['manager_title'] ?: 'Incidencia en liquidación'),
                        'push_body' => $validated['push_message'] ?: null,
                    ],
                    sendPush: $wantPush,
                );
                $sentParts[] = 'App gestor';
            } catch (\Throwable $e) {
                \Log::warning('Error enviando aviso App gestor liquidación: '.$e->getMessage());
            }
        }

        // 3. Mensaje interno App a los Observadores de la entidad (+ Push si está activo)
        $observerIds = $validated['observer_user_ids'] ?? [];
        if ($request->boolean('send_observers_app', false) && $observerIds !== []) {
            foreach ($observerIds as $obsUserId) {
                try {
                    $inbox->notifyUser(
                        recipientUserId: (int) $obsUserId,
                        entityId: $entityId,
                        administrationId: null,
                        senderId: (int) (auth()->id() ?? $obsUserId),
                        kind: 'liquidacion_entidad_revertida_observador',
                        title: $validated['observer_title'] ?: 'Aviso liquidación de premios',
                        message: $validated['observer_message'] ?: $validated['email_body'],
                        meta: [
                            'entity_id' => $entityId,
                            'role' => 'observer',
                            'push_title' => $validated['push_title'] ?: ($validated['observer_title'] ?: 'Aviso liquidación'),
                            'push_body' => $validated['push_message'] ?: null,
                        ],
                        sendPush: $wantPush,
                    );
                } catch (\Throwable $e) {
                    \Log::warning("Error enviando aviso App observador #{$obsUserId}: ".$e->getMessage());
                }
            }
            $sentParts[] = count($observerIds).' observador(es)';
        }

        return response()->json([
            'ok' => true,
            'message' => $sentParts !== []
                ? 'Avisos enviados correctamente ('.implode(', ', $sentParts).').'
                : 'No se seleccionó ningún canal de aviso.',
        ]);
    }

    /**
     * Marca una remesa de liquidación como pagada por el banco (bloquea ediciones futuras).
     */
    public function markRemittancePaid(SepaPaymentOrder $sepaPaymentOrder)
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);

        if (in_array($sepaPaymentOrder->status, ['listo', 'paid'], true)) {
            return redirect()->route('prize-funds.index', ['tab' => 'remittances'])
                ->with('success', "La remesa de liquidación #{$sepaPaymentOrder->id} ya estaba marcada como pagada.");
        }

        $sepaPaymentOrder->load(['beneficiaries' => fn ($q) => $q->exportableToSepa()]);
        $paidCount = 0;

        DB::transaction(function () use ($sepaPaymentOrder, &$paidCount) {
            $settingIds = [];
            foreach ($sepaPaymentOrder->beneficiaries as $b) {
                if ($b->status !== SepaPaymentBeneficiary::STATUS_PENDING) {
                    continue;
                }
                $b->update([
                    'status' => SepaPaymentBeneficiary::STATUS_PAID,
                    'paid_at' => now(),
                ]);
                $paidCount++;
                if ($b->entity_lottery_prize_setting_id) {
                    $settingIds[] = (int) $b->entity_lottery_prize_setting_id;
                }
            }

            if ($settingIds !== []) {
                EntityLotteryPrizeSetting::whereIn('id', array_unique($settingIds))->update([
                    'settlement_status' => 'paid',
                    'settlement_paid_at' => now(),
                ]);
            }

            $sepaPaymentOrder->update([
                'status' => 'listo',
                'modified_after_export_at' => null,
            ]);
        });

        return redirect()->route('prize-funds.index', ['tab' => 'remittances'])
            ->with('success', "Remesa de liquidación #{$sepaPaymentOrder->id} marcada como pagada ({$paidCount} transferencia(s) confirmada(s)).");
    }

    /**
     * Envía manualmente email + push + aviso App al gestor principal y gerencia de la entidad
     * para solicitar que introduzcan la cuenta bancaria de ingreso en «Liquidación premios».
     */
    public function requestIban(EntityLotteryPrizeSetting $prizeFund, \App\Services\EntityMissingIbanNotificationService $notifier)
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);

        $result = $notifier->notify($prizeFund, (int) auth()->id());

        return redirect()->route('prize-funds.index')
            ->with('success', "Solicitud de cuenta bancaria enviada a «{$prizeFund->entity?->name}» ({$result['emails_sent']} email(s) · {$result['app_notified']} aviso(s) App/Push).");
    }

    private function normalizeIban(string $raw): string
    {
        $clean = strtoupper(preg_replace('/\s+/', '', $raw) ?? '');
        if ($clean !== '' && ! str_starts_with($clean, 'ES') && ctype_digit($clean) && strlen($clean) === 22) {
            $clean = 'ES'.$clean;
        }

        return $clean;
    }
}
