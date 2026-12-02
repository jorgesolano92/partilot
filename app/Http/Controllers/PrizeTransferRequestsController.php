<?php

namespace App\Http\Controllers;

use App\Models\Administration;
use App\Models\Participation;
use App\Models\ParticipationCollection;
use App\Models\ParticipationCollectionItem;
use App\Models\ParticipationDonation;
use App\Models\PartilotBillingSetting;
use App\Models\SepaPaymentBeneficiary;
use App\Models\SepaPaymentOrder;
use App\Services\AppInboxNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

class PrizeTransferRequestsController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);

        // 1. TRANSFERENCIAS PENDIENTES (todas las entidades juntas, ordenadas por petición)
        $pendingCollections = ParticipationCollection::query()
            ->pending()
            ->with(['user:id,name,email', 'items.entity:id,name'])
            ->orderBy('created_at', 'asc')
            ->get();

        $pendingCodeDonations = ParticipationDonation::query()
            ->pendingCodeTransfer()
            ->with(['user:id,name,email', 'entity.administration', 'targetAdministration'])
            ->orderBy('donated_at', 'asc')
            ->get();

        $pendingRows = [];

        foreach ($pendingCollections as $col) {
            $ibanClean = $this->normalizeIban((string) ($col->iban ?? ''));
            $pendingRows[] = [
                'row_key' => 'col:'.$col->id,
                'type' => 'user_transfer',
                'type_label' => 'Cobro usuario',
                'order_code' => 'T-#'.$col->id,
                'issuer_id' => 'USR-'.((int) ($col->user_id ?? 0)),
                'beneficiary_name' => trim((string) ($col->nombre.' '.$col->apellidos)) ?: ($col->user?->name ?? 'Usuario'),
                'beneficiary_nif' => trim((string) ($col->nif ?? '')) ?: '—',
                'beneficiary_email' => trim((string) ($col->user?->email ?? '')) ?: '—',
                'iban_last4' => $ibanClean !== '' ? substr($ibanClean, -4) : null,
                'has_iban' => $ibanClean !== '',
                'amount' => round((float) $col->importe_total, 2),
                'date_iso' => ($col->created_at ?? now())->format('Y-m-d H:i:s'),
                'date_day' => ($col->created_at ?? now())->format('d/m/Y'),
                'date_label' => ($col->created_at ?? now())->format('d/m/Y H:i'),
                'status_label' => 'Pendiente remesa',
                'status_badge' => 'bg-warning text-dark',
            ];
        }

        foreach ($pendingCodeDonations as $don) {
            /** @var Administration|null $admin */
            $admin = $don->targetAdministration ?? $don->entity?->administration;
            $ibanClean = $this->normalizeIban((string) ($admin?->account ?? ''));
            $when = $don->donated_at ?? $don->created_at ?? now();

            $pendingRows[] = [
                'row_key' => 'don:'.$don->id,
                'type' => 'admin_code',
                'type_label' => 'Código recarga (Adm.)',
                'order_code' => 'C-#'.$don->id,
                'issuer_id' => 'USR-'.((int) ($don->user_id ?? 0)),
                'beneficiary_name' => $admin?->name ?? 'Administración sin asignar',
                'beneficiary_nif' => trim((string) ($admin?->nif_cif ?? '')) ?: '—',
                'beneficiary_email' => trim((string) ($admin?->email ?? '')) ?: '—',
                'iban_last4' => $ibanClean !== '' ? substr($ibanClean, -4) : null,
                'has_iban' => $ibanClean !== '',
                'amount' => round((float) $don->importe_codigo, 2),
                'date_iso' => $when->format('Y-m-d H:i:s'),
                'date_day' => $when->format('d/m/Y'),
                'date_label' => $when->format('d/m/Y H:i'),
                'status_label' => $ibanClean !== '' ? 'Pendiente remesa (Agrupa Adm.)' : 'Sin IBAN en ficha Adm.',
                'status_badge' => $ibanClean !== '' ? 'bg-info-subtle text-info' : 'bg-danger-subtle text-danger',
            ];
        }

        usort($pendingRows, fn ($a, $b) => strcmp($a['date_iso'], $b['date_iso']));

        // 2. TRANSFERENCIAS PROCESADAS (ya incluidas en remesa o pagadas)
        $processedCollections = ParticipationCollection::query()
            ->where(function ($q) {
                $q->where('status', ParticipationCollection::STATUS_PAID)
                    ->orWhere(function ($q2) {
                        $q2->where('status', ParticipationCollection::STATUS_VERIFIED)
                            ->whereNotNull('sepa_payment_order_id');
                    });
            })
            ->with(['user:id,name,email', 'sepaPaymentOrder:id,message_id,status,created_at,creation_date'])
            ->orderByDesc('updated_at')
            ->limit(250)
            ->get();

        $processedDonations = ParticipationDonation::query()
            ->where('importe_codigo', '>', 0)
            ->whereNotNull('sepa_payment_order_id')
            ->with(['user:id,name,email', 'entity.administration', 'targetAdministration', 'sepaPaymentOrder:id,message_id,status,created_at,creation_date'])
            ->orderByDesc('updated_at')
            ->limit(250)
            ->get();

        $processedRows = [];
        foreach ($processedCollections as $col) {
            $ibanClean = $this->normalizeIban((string) ($col->iban ?? ''));
            $sepaDate = $col->sepaPaymentOrder?->creation_date ?? $col->sepaPaymentOrder?->created_at;
            $processedRows[] = [
                'type_label' => 'Cobro usuario',
                'order_code' => 'T-#'.$col->id,
                'issuer_id' => 'USR-'.((int) ($col->user_id ?? 0)),
                'beneficiary_name' => trim((string) ($col->nombre.' '.$col->apellidos)) ?: ($col->user?->name ?? 'Usuario'),
                'beneficiary_nif' => trim((string) ($col->nif ?? '')) ?: '—',
                'beneficiary_email' => trim((string) ($col->user?->email ?? '')) ?: '—',
                'iban_last4' => $ibanClean !== '' ? substr($ibanClean, -4) : null,
                'amount' => round((float) $col->importe_total, 2),
                'date_iso' => ($col->created_at ?? now())->format('Y-m-d H:i:s'),
                'date_label' => ($col->created_at ?? now())->format('d/m/Y H:i'),
                'sepa_generated_label' => $sepaDate ? $sepaDate->format('d/m/Y H:i') : '—',
                'sepa_order_id' => $col->sepa_payment_order_id,
                'status_label' => $col->status === ParticipationCollection::STATUS_PAID ? 'Pagada' : 'En remesa SEPA',
                'status_badge' => $col->status === ParticipationCollection::STATUS_PAID ? 'bg-success' : 'bg-info',
            ];
        }
        foreach ($processedDonations as $don) {
            $admin = $don->targetAdministration ?? $don->entity?->administration;
            $ibanClean = $this->normalizeIban((string) ($admin?->account ?? ''));
            $when = $don->donated_at ?? $don->created_at ?? now();
            $isPaid = $don->code_sepa_paid_at !== null;
            $sepaDate = $don->sepaPaymentOrder?->creation_date ?? $don->sepaPaymentOrder?->created_at;
            $processedRows[] = [
                'type_label' => 'Código recarga (Adm.)',
                'order_code' => 'C-#'.$don->id,
                'issuer_id' => 'USR-'.((int) ($don->user_id ?? 0)),
                'beneficiary_name' => $admin?->name ?? 'Administración',
                'beneficiary_nif' => trim((string) ($admin?->nif_cif ?? '')) ?: '—',
                'beneficiary_email' => trim((string) ($admin?->email ?? '')) ?: '—',
                'iban_last4' => $ibanClean !== '' ? substr($ibanClean, -4) : null,
                'amount' => round((float) $don->importe_codigo, 2),
                'date_iso' => $when->format('Y-m-d H:i:s'),
                'date_label' => $when->format('d/m/Y H:i'),
                'sepa_generated_label' => $sepaDate ? $sepaDate->format('d/m/Y H:i') : '—',
                'sepa_order_id' => $don->sepa_payment_order_id,
                'status_label' => $isPaid ? 'Pagada' : 'En remesa SEPA',
                'status_badge' => $isPaid ? 'bg-success' : 'bg-info',
            ];
        }
        usort($processedRows, fn ($a, $b) => strcmp($b['date_iso'], $a['date_iso']));

        // 2B. ÓRDENES ELIMINADAS EN LA EDICIÓN DE REMESAS (trazabilidad / histórico)
        $removedBeneficiaries = SepaPaymentBeneficiary::query()
            ->where('status', SepaPaymentBeneficiary::STATUS_REVERTED)
            ->whereHas('paymentOrder', fn ($q) => $q->where('order_type', SepaPaymentOrder::TYPE_PAYOUTS))
            ->with([
                'paymentOrder:id,message_id,created_at',
                'participationCollection.user:id,name,email',
            ])
            ->orderByDesc('removed_at')
            ->orderByDesc('updated_at')
            ->limit(200)
            ->get();

        $removedAdminIds = $removedBeneficiaries
            ->pluck('administration_id')
            ->filter()
            ->unique()
            ->values()
            ->all();
        $removedAdminsById = $removedAdminIds !== []
            ? Administration::whereIn('id', $removedAdminIds)->get(['id', 'name', 'email', 'nif_cif'])->keyBy('id')
            : collect();

        $removedRows = [];
        foreach ($removedBeneficiaries as $rb) {
            $isAdmin = ($rb->beneficiary_type ?? 'user') === 'administration_codes';
            $admin = $isAdmin && $rb->administration_id ? $removedAdminsById->get($rb->administration_id) : null;
            $col = !$isAdmin ? $rb->participationCollection : null;
            $user = $col?->user;
            $ibanClean = $this->normalizeIban((string) ($rb->creditor_iban ?? ''));
            $removedWhen = $rb->removed_at ?? $rb->updated_at ?? $rb->created_at;

            $removedRows[] = [
                'order_code' => $isAdmin ? ('ADM-#'.$rb->id) : ($col ? 'T-#'.$col->id : 'B-#'.$rb->id),
                'type_label' => $isAdmin ? 'Códigos recarga (Adm.)' : 'Cobro usuario',
                'issuer_id' => $col && $col->user_id ? ('USR-'.(int) $col->user_id) : '—',
                'beneficiary_name' => $rb->creditor_name ?: ($admin?->name ?? 'Beneficiario'),
                'beneficiary_nif' => trim((string) ($rb->creditor_nif_cif ?: ($admin?->nif_cif ?? ''))) ?: '—',
                'beneficiary_email' => trim((string) ($isAdmin ? ($admin?->email ?? '') : ($user?->email ?? ''))) ?: '—',
                'iban_last4' => $ibanClean !== '' ? substr($ibanClean, -4) : null,
                'amount' => round((float) $rb->amount, 2),
                'sepa_order_id' => $rb->sepa_payment_order_id,
                'removed_at_label' => $removedWhen ? $removedWhen->format('d/m/Y H:i') : '—',
                'resolution_label' => $isAdmin ? 'Códigos devueltos a Pendientes' : 'Participaciones restauradas en App',
            ];
        }

        // 3. HISTORIAL DE REMESAS SEPA GENERADAS
        $sepaOrders = SepaPaymentOrder::query()
            ->where('order_type', SepaPaymentOrder::TYPE_PAYOUTS)
            ->withCount(['beneficiaries' => fn ($q) => $q->exportableToSepa()])
            ->orderByDesc('created_at')
            ->limit(150)
            ->get();

        // Datos ordenante Partilot por defecto para el modal de generación de remesa
        $billing = PartilotBillingSetting::query()->first();
        $debtorDefaults = [
            'name' => $billing?->legal_name ?? config('partilot.sepa_debtor.name', 'PARTILOT S.L.'),
            'nif_cif' => $billing?->nif_cif ?? config('partilot.sepa_debtor.nif_cif', ''),
            'iban' => $this->normalizeIban((string) ($billing?->iban ?? config('partilot.sepa_debtor.iban', ''))),
            'address' => $billing?->address ?? config('partilot.sepa_debtor.address', ''),
        ];

        $pendingAmount = round(array_sum(array_column($pendingRows, 'amount')), 2);
        $processedAmount = round(array_sum(array_column($processedRows, 'amount')), 2);
        $paidAmount = round(
            (float) ParticipationCollection::where('status', ParticipationCollection::STATUS_PAID)->sum('importe_total')
            + (float) ParticipationDonation::where('importe_codigo', '>', 0)->whereNotNull('code_sepa_paid_at')->sum('importe_codigo'),
            2
        );

        return view('prize_funds.transfer_requests', [
            'pendingRows' => $pendingRows,
            'processedRows' => $processedRows,
            'removedRows' => $removedRows,
            'sepaOrders' => $sepaOrders,
            'debtorDefaults' => $debtorDefaults,
            'kpis' => [
                'pending_count' => count($pendingRows),
                'pending_amount' => $pendingAmount,
                'processed_count' => count($processedRows),
                'processed_amount' => $processedAmount,
                'paid_amount' => $paidAmount,
                'removed_count' => count($removedRows),
                'remittances_count' => $sepaOrders->count(),
            ],
        ]);
    }

    /**
     * Genera UNA ÚNICA remesa SEPA global con las solicitudes seleccionadas:
     * - Usuarios: 1 transferencia individual por cada petición.
     * - Administraciones de lotería (códigos de recarga): agrupa todas las peticiones del mismo destinatario en 1 sola transferencia.
     */
    public function generateBatch(Request $request)
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);

        $validated = $request->validate([
            'selected_keys' => 'required|array|min:1',
            'selected_keys.*' => 'required|string|max:40',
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

        $colIds = [];
        $donIds = [];
        foreach ($validated['selected_keys'] as $key) {
            if (str_starts_with($key, 'col:')) {
                $colIds[] = (int) substr($key, 4);
            } elseif (str_starts_with($key, 'don:')) {
                $donIds[] = (int) substr($key, 4);
            }
        }
        $colIds = array_values(array_unique(array_filter($colIds)));
        $donIds = array_values(array_unique(array_filter($donIds)));

        if ($colIds === [] && $donIds === []) {
            return back()->with('error', 'No se ha seleccionado ninguna solicitud válida.');
        }

        try {
            $order = DB::transaction(function () use ($colIds, $donIds, $validated, $debtorIban) {
                $collections = $colIds !== []
                    ? ParticipationCollection::query()->pending()->whereIn('id', $colIds)->lockForUpdate()->get()
                    : collect();

                $donations = $donIds !== []
                    ? ParticipationDonation::query()
                        ->pendingCodeTransfer()
                        ->whereIn('id', $donIds)
                        ->with(['entity.administration', 'targetAdministration'])
                        ->lockForUpdate()
                        ->get()
                    : collect();

                if ($collections->isEmpty() && $donations->isEmpty()) {
                    throw new \RuntimeException('Las solicitudes seleccionadas ya fueron procesadas o no están pendientes.');
                }

                $beneficiariesToCreate = [];

                // 1) Usuarios: 1 transferencia por cada solicitud individual
                foreach ($collections as $col) {
                    $iban = $this->normalizeIban((string) ($col->iban ?? ''));
                    if (strlen($iban) < 15) {
                        throw new \RuntimeException("La solicitud T-#{$col->id} no tiene un IBAN válido.");
                    }
                    $beneficiariesToCreate[] = [
                        'participation_collection_id' => $col->id,
                        'beneficiary_type' => 'user',
                        'administration_id' => null,
                        'donation_ids' => null,
                        'amount' => round((float) $col->importe_total, 2),
                        'creditor_name' => trim((string) ($col->nombre.' '.$col->apellidos)) ?: 'Beneficiario Partilot',
                        'creditor_nif_cif' => $col->nif ?: null,
                        'creditor_iban' => $iban,
                        'remittance_info' => "Premio Partilot solicitud #{$col->id}",
                    ];
                }

                // 2) Administraciones (códigos de recarga): AGRUPAR todas las peticiones de la misma Administración en 1 única transferencia
                $donationsByAdmin = [];
                foreach ($donations as $don) {
                    $admin = $don->targetAdministration ?? $don->entity?->administration;
                    if (! $admin) {
                        throw new \RuntimeException("El código C-#{$don->id} no tiene administración de lotería asignada.");
                    }
                    $iban = $this->normalizeIban((string) ($admin->account ?? ''));
                    if (strlen($iban) < 15) {
                        throw new \RuntimeException("La administración «{$admin->name}» no tiene cuenta bancaria (IBAN) en su ficha.");
                    }
                    $aid = (int) $admin->id;
                    if (! isset($donationsByAdmin[$aid])) {
                        $donationsByAdmin[$aid] = [
                            'admin' => $admin,
                            'iban' => $iban,
                            'amount' => 0.0,
                            'ids' => [],
                        ];
                    }
                    $donationsByAdmin[$aid]['amount'] = round($donationsByAdmin[$aid]['amount'] + (float) $don->importe_codigo, 2);
                    $donationsByAdmin[$aid]['ids'][] = (int) $don->id;
                }

                foreach ($donationsByAdmin as $aid => $group) {
                    /** @var Administration $admin */
                    $admin = $group['admin'];
                    $countCodes = count($group['ids']);
                    $beneficiariesToCreate[] = [
                        'participation_collection_id' => null,
                        'beneficiary_type' => 'administration_codes',
                        'administration_id' => $aid,
                        'donation_ids' => $group['ids'],
                        'amount' => $group['amount'],
                        'creditor_name' => $admin->name,
                        'creditor_nif_cif' => $admin->nif_cif ?: null,
                        'creditor_iban' => $group['iban'],
                        'remittance_info' => "Liquidacion {$countCodes} codigos recarga Partilot",
                    ];
                }

                $controlSum = round(array_sum(array_column($beneficiariesToCreate, 'amount')), 2);
                $numTransactions = count($beneficiariesToCreate);

                $sepaOrder = SepaPaymentOrder::create([
                    'administration_id' => null,
                    'message_id' => SepaPaymentOrder::generateMessageId(),
                    'creation_date' => now(),
                    'execution_date' => $validated['execution_date'],
                    'number_of_transactions' => $numTransactions,
                    'control_sum' => $controlSum,
                    'payment_info_id' => SepaPaymentOrder::generateMessageId(),
                    'batch_booking' => true,
                    'charge_bearer' => 'SLEV',
                    'debtor_name' => $validated['debtor_name'],
                    'debtor_nif_cif' => $validated['debtor_nif_cif'] ?: null,
                    'debtor_iban' => $debtorIban,
                    'debtor_address' => $validated['debtor_address'] ?: null,
                    'status' => 'draft',
                    'notes' => $validated['notes'] ?: 'Remesa global generada desde Bandeja de Solicitudes',
                ]);

                foreach ($beneficiariesToCreate as $b) {
                    SepaPaymentBeneficiary::create([
                        'sepa_payment_order_id' => $sepaOrder->id,
                        'participation_collection_id' => $b['participation_collection_id'],
                        'beneficiary_type' => $b['beneficiary_type'],
                        'administration_id' => $b['administration_id'],
                        'donation_ids' => $b['donation_ids'],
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

                if ($collections->isNotEmpty()) {
                    ParticipationCollection::whereIn('id', $collections->pluck('id')->all())
                        ->update(['sepa_payment_order_id' => $sepaOrder->id]);
                }
                if ($donations->isNotEmpty()) {
                    ParticipationDonation::whereIn('id', $donations->pluck('id')->all())
                        ->update(['sepa_payment_order_id' => $sepaOrder->id]);
                }

                return $sepaOrder;
            });

            return redirect()->route('transfer-requests.index', ['tab' => 'remittances'])
                ->with('success', "Remesa SEPA #{$order->id} creada correctamente ({$order->number_of_transactions} transferencias · ".number_format((float) $order->control_sum, 2, ',', '.').' €). Ya está disponible en Historial de remesas para exportar.');
        } catch (\Throwable $e) {
            return back()->with('error', 'No se pudo generar la remesa: '.$e->getMessage());
        }
    }

    /**
     * Devuelve en JSON las transferencias de una remesa para el modal de edición.
     */
    public function remittanceBeneficiaries(SepaPaymentOrder $sepaPaymentOrder)
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);

        $sepaPaymentOrder->load([
            'beneficiaries' => fn ($q) => $q->exportableToSepa()->orderBy('id'),
            'beneficiaries.participationCollection.user:id,name,email',
        ]);

        $adminIds = $sepaPaymentOrder->beneficiaries
            ->pluck('administration_id')
            ->filter()
            ->unique()
            ->values()
            ->all();
        $adminsById = $adminIds !== []
            ? Administration::whereIn('id', $adminIds)->get(['id', 'name', 'email', 'nif_cif'])->keyBy('id')
            : collect();

        $items = $sepaPaymentOrder->beneficiaries->map(function (SepaPaymentBeneficiary $b) use ($adminsById) {
            $isAdmin = ($b->beneficiary_type ?? 'user') === 'administration_codes';
            $admin = $isAdmin && $b->administration_id ? $adminsById->get($b->administration_id) : null;
            $user = !$isAdmin ? $b->participationCollection?->user : null;
            $email = $isAdmin ? ($admin?->email ?? '') : ($user?->email ?? '');
            $ibanClean = $this->normalizeIban((string) ($b->creditor_iban ?? ''));

            return [
                'id' => $b->id,
                'beneficiary_type' => $b->beneficiary_type ?? 'user',
                'type_label' => $isAdmin ? 'Códigos recarga (Adm.)' : 'Cobro usuario',
                'creditor_name' => $b->creditor_name,
                'creditor_nif_cif' => $b->creditor_nif_cif ?: '—',
                'creditor_iban' => $ibanClean,
                'iban_last4' => $ibanClean !== '' ? substr($ibanClean, -4) : '----',
                'amount' => round((float) $b->amount, 2),
                'amount_formatted' => number_format((float) $b->amount, 2, ',', '.').' €',
                'email' => trim((string) $email),
                'status' => $b->status,
                'end_to_end_id' => $b->end_to_end_id,
            ];
        })->values();

        return response()->json([
            'order' => [
                'id' => $sepaPaymentOrder->id,
                'message_id' => $sepaPaymentOrder->message_id,
                'status' => $sepaPaymentOrder->status,
                'is_paid' => in_array($sepaPaymentOrder->status, ['listo', 'paid'], true),
                'number_of_transactions' => (int) $sepaPaymentOrder->number_of_transactions,
                'control_sum' => round((float) $sepaPaymentOrder->control_sum, 2),
                'control_sum_formatted' => number_format((float) $sepaPaymentOrder->control_sum, 2, ',', '.').' €',
                'exported_at_label' => $sepaPaymentOrder->exported_at?->format('d/m/Y H:i'),
                'modified_after_export' => $sepaPaymentOrder->modified_after_export_at !== null,
            ],
            'beneficiaries' => $items,
        ]);
    }

    /**
     * Elimina una transferencia de la remesa, recalcula totales, restaura participaciones (o códigos a pendientes)
     * y devuelve el borrador de email + push para abrir inmediatamente la ventana de aviso.
     */
    public function removeBeneficiaryFromRemittance(Request $request, SepaPaymentOrder $sepaPaymentOrder, SepaPaymentBeneficiary $beneficiary)
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);

        if ((int) $beneficiary->sepa_payment_order_id !== (int) $sepaPaymentOrder->id) {
            return response()->json(['error' => 'La transferencia no pertenece a esta remesa.'], 422);
        }
        if (in_array($sepaPaymentOrder->status, ['listo', 'paid'], true)) {
            return response()->json(['error' => 'Esta remesa ya está marcada como pagada y no puede editarse.'], 422);
        }

        $isAdmin = ($beneficiary->beneficiary_type ?? 'user') === 'administration_codes';
        $amountFormatted = number_format((float) $beneficiary->amount, 2, ',', '.').' €';
        $ibanClean = $this->normalizeIban((string) ($beneficiary->creditor_iban ?? ''));
        $ibanLast4 = $ibanClean !== '' ? substr($ibanClean, -4) : '****';

        $draft = [
            'recipient_type' => $isAdmin ? 'administration' : 'user',
            'recipient_name' => $beneficiary->creditor_name,
            'recipient_user_id' => null,
            'collection_id' => null,
            'email' => '',
            'subject' => '',
            'body' => '',
            'can_send_in_app' => false,
            'in_app_title' => '',
            'in_app_message' => '',
            'can_send_push' => false,
            'push_title' => '',
            'push_message' => '',
            'affected_participations' => [],
        ];

        DB::transaction(function () use ($sepaPaymentOrder, $beneficiary, $isAdmin, $amountFormatted, $ibanLast4, &$draft) {
            if ($isAdmin) {
                $admin = $beneficiary->administration_id
                    ? Administration::find($beneficiary->administration_id)
                    : null;

                $codesList = [];
                if (is_array($beneficiary->donation_ids) && $beneficiary->donation_ids !== []) {
                    $dons = ParticipationDonation::whereIn('id', $beneficiary->donation_ids)->get(['id', 'codigo_recarga', 'importe_codigo']);
                    foreach ($dons as $d) {
                        $codesList[] = '• Código '.($d->codigo_recarga ?: 'C-#'.$d->id).' · '.number_format((float) $d->importe_codigo, 2, ',', '.').' €';
                    }
                    ParticipationDonation::whereIn('id', $beneficiary->donation_ids)
                        ->update([
                            'sepa_payment_order_id' => null,
                            'code_sepa_paid_at' => null,
                        ]);
                }

                $codesBlock = $codesList !== []
                    ? "\nCódigos incluidos en esta transferencia:\n".implode("\n", $codesList)."\n"
                    : '';

                $draft['affected_participations'] = $codesList;
                $draft['email'] = trim((string) ($admin?->email ?? ''));
                $draft['subject'] = "Incidencia con la transferencia de códigos de recarga ({$amountFormatted}) - Remesa #{$sepaPaymentOrder->id}";
                $draft['body'] = "Hola {$beneficiary->creditor_name},\n\n"
                    ."El banco ha rechazado la transferencia correspondiente a los códigos de recarga por importe de {$amountFormatted} (cuenta terminada en {$ibanLast4}, remesa #{$sepaPaymentOrder->id}).\n"
                    .$codesBlock
                    ."\nHemos devuelto estas órdenes a nuestra bandeja de pendientes para revisar los datos bancarios de vuestra ficha de Administración y volver a incluirlas en la próxima remesa.\n\n"
                    ."Por favor, confirmadnos si el IBAN registrado es correcto.\n\n"
                    ."Un saludo,\nEquipo Partilot";
            } else {
                $collection = $beneficiary->participationCollection()
                    ->with(['user', 'items.participation.set.reserve.lottery', 'items.entity'])
                    ->first();
                $user = $collection?->user;

                $participationsLines = [];
                if ($collection) {
                    foreach ($collection->items as $item) {
                        $p = $item->participation;
                        $code = $p?->participation_code ?? $p?->display_participation_code ?? ('#'.$item->participation_id);
                        $entityName = $item->entity?->name ?? 'Entidad';
                        $lotteryName = $p?->set?->reserve?->lottery?->name;
                        $itemAmt = number_format((float) ($item->amount ?? 0), 2, ',', '.').' €';
                        $line = "• Participación {$code} — {$entityName}";
                        if ($lotteryName) {
                            $line .= " ({$lotteryName})";
                        }
                        $line .= " · {$itemAmt}";
                        $participationsLines[] = $line;
                    }

                    $collection->revertAsCobrable();
                    $draft['collection_id'] = (int) $collection->id;
                }

                $participationsBlock = $participationsLines !== []
                    ? "\nParticipaciones afectadas que vuelven a estar disponibles:\n".implode("\n", $participationsLines)."\n"
                    : "\nSolicitud afectada: T-#".($draft['collection_id'] ?: $beneficiary->id)." ({$amountFormatted}).\n";

                $draft['affected_participations'] = $participationsLines;
                $draft['recipient_user_id'] = $user?->id ? (int) $user->id : null;
                $draft['email'] = trim((string) ($user?->email ?? ''));
                $draft['can_send_in_app'] = $draft['recipient_user_id'] !== null;
                $draft['can_send_push'] = $draft['recipient_user_id'] !== null;

                // 1. Email completo (con participaciones afectadas)
                $draft['subject'] = "Incidencia en tu transferencia de premio ({$amountFormatted}) - Partilot";
                $draft['body'] = "Hola {$beneficiary->creditor_name},\n\n"
                    ."Hemos detectado un problema bancario al tramitar tu transferencia de premio por importe de {$amountFormatted} hacia la cuenta terminada en {$ibanLast4}.\n"
                    .$participationsBlock
                    ."\nHemos procedido a restaurar tu petición y tus participaciones vuelven a estar disponibles en tu cartera de la App Partilot para que revises tus datos bancarios (IBAN y titular) y vuelvas a solicitar el cobro.\n\n"
                    ."Si tienes cualquier duda, puedes responder directamente a este correo.\n\n"
                    ."Un saludo,\nEquipo Partilot";

                // 2. Notificación interna en la App (con participaciones afectadas)
                $draft['in_app_title'] = "Incidencia en tu transferencia de {$amountFormatted}";
                $draft['in_app_message'] = "Hemos detectado un problema bancario con tu transferencia de {$amountFormatted} hacia la cuenta terminada en {$ibanLast4}.\n"
                    .$participationsBlock
                    ."\nTus participaciones vuelven a estar disponibles en tu cartera para que revises tus datos bancarios y vuelvas a solicitar el cobro.";

                // 3. Notificación Push (corta para pantalla móvil, sin listado largo)
                $draft['push_title'] = 'Incidencia en tu transferencia de premio';
                $draft['push_message'] = "Problema bancario con tu transferencia de {$amountFormatted} (cuenta ****{$ibanLast4}). Tus participaciones vuelven a estar disponibles en la App para revisar datos y volver a cobrar.";
            }

            $beneficiary->update([
                'status' => SepaPaymentBeneficiary::STATUS_REVERTED,
                'removed_at' => now(),
                'removed_by_user_id' => auth()->id(),
            ]);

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

        $sepaPaymentOrder->refresh();

        return response()->json([
            'ok' => true,
            'order' => [
                'id' => $sepaPaymentOrder->id,
                'number_of_transactions' => (int) $sepaPaymentOrder->number_of_transactions,
                'control_sum' => round((float) $sepaPaymentOrder->control_sum, 2),
                'control_sum_formatted' => number_format((float) $sepaPaymentOrder->control_sum, 2, ',', '.').' €',
                'modified_after_export' => $sepaPaymentOrder->modified_after_export_at !== null,
            ],
            'notification_draft' => $draft,
        ]);
    }

    /**
     * Envía el email personalizado y/o la notificación push al destinatario cuya transferencia se eliminó de la remesa.
     */
    public function notifyRemovedBeneficiary(Request $request)
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);

        $validated = $request->validate([
            'email' => 'nullable|email|max:255',
            'subject' => 'required|string|max:255',
            'body' => 'required|string|max:5000',
            'send_email' => 'nullable|boolean',
            'send_in_app' => 'nullable|boolean',
            'send_push' => 'nullable|boolean',
            'recipient_user_id' => 'nullable|integer|exists:users,id',
            'collection_id' => 'nullable|integer',
            'in_app_title' => 'nullable|string|max:255',
            'in_app_message' => 'nullable|string|max:5000',
            'push_title' => 'nullable|string|max:255',
            'push_message' => 'nullable|string|max:300',
        ]);

        $sentParts = [];
        $warnings = [];

        if ($request->boolean('send_email', true) && !empty($validated['email'])) {
            try {
                Mail::raw($validated['body'], function ($message) use ($validated) {
                    $message->to($validated['email'])
                        ->subject($validated['subject']);
                });
                $sentParts[] = 'email a '.$validated['email'];
            } catch (\Throwable $e) {
                \Log::warning('Error enviando email de transferencia revertida: '.$e->getMessage());
                $warnings[] = 'No se pudo enviar el email ('.$e->getMessage().')';
            }
        }

        $wantInApp = $request->boolean('send_in_app', false);
        $wantPush = $request->boolean('send_push', false);

        if (($wantInApp || $wantPush) && !empty($validated['recipient_user_id'])) {
            try {
                app(AppInboxNotificationService::class)->notifyUser(
                    recipientUserId: (int) $validated['recipient_user_id'],
                    entityId: null,
                    administrationId: null,
                    senderId: (int) (auth()->id() ?? $validated['recipient_user_id']),
                    kind: 'cobro_transferencia_revertida',
                    title: $validated['in_app_title'] ?: 'Incidencia en tu transferencia de premio',
                    message: $validated['in_app_message'] ?: $validated['body'],
                    meta: [
                        'collection_id' => $validated['collection_id'] ?? null,
                        'status_type' => 'reverted',
                        'push_title' => $validated['push_title'] ?: ($validated['in_app_title'] ?: 'Incidencia en tu transferencia de premio'),
                        'push_body' => $validated['push_message'] ?: null,
                    ],
                    sendPush: $wantPush,
                );
                if ($wantInApp) {
                    $sentParts[] = 'notificación interna en la App';
                }
                if ($wantPush) {
                    $sentParts[] = 'notificación push móvil';
                }
            } catch (\Throwable $e) {
                \Log::warning('Error enviando notificación App/Push de transferencia revertida: '.$e->getMessage());
                $warnings[] = 'No se pudo enviar la notificación App/Push';
            }
        }

        return response()->json([
            'ok' => true,
            'message' => $sentParts !== []
                ? 'Aviso enviado correctamente ('.implode(' y ', $sentParts).').'
                : 'No se seleccionó ningún canal de aviso.',
            'warnings' => $warnings,
        ]);
    }

    /**
     * Marca una remesa completa como pagada por el banco (bloquea ediciones futuras y notifica a los usuarios).
     */
    public function markRemittancePaid(SepaPaymentOrder $sepaPaymentOrder)
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);

        if (in_array($sepaPaymentOrder->status, ['listo', 'paid'], true)) {
            return redirect()->route('transfer-requests.index', ['tab' => 'remittances'])
                ->with('success', "La remesa #{$sepaPaymentOrder->id} ya estaba marcada como pagada.");
        }

        $sepaPaymentOrder->load('beneficiaries');
        $paidCount = 0;

        DB::transaction(function () use ($sepaPaymentOrder, &$paidCount) {
            foreach ($sepaPaymentOrder->beneficiaries as $beneficiary) {
                if ($beneficiary->status !== SepaPaymentBeneficiary::STATUS_PENDING) {
                    continue;
                }

                $beneficiary->update(['status' => SepaPaymentBeneficiary::STATUS_PAID]);
                $paidCount++;

                if (($beneficiary->beneficiary_type ?? 'user') === 'administration_codes' && is_array($beneficiary->donation_ids) && $beneficiary->donation_ids !== []) {
                    ParticipationDonation::whereIn('id', $beneficiary->donation_ids)
                        ->update(['code_sepa_paid_at' => now()]);
                } elseif ($beneficiary->participation_collection_id) {
                    $collectionId = (int) $beneficiary->participation_collection_id;
                    ParticipationCollection::whereKey($collectionId)
                        ->where('status', ParticipationCollection::STATUS_VERIFIED)
                        ->update(['status' => ParticipationCollection::STATUS_PAID]);

                    $partIds = ParticipationCollectionItem::where('collection_id', $collectionId)
                        ->pluck('participation_id')
                        ->unique()
                        ->filter()
                        ->values()
                        ->all();

                    if ($partIds !== [] && Schema::hasColumn('participations', 'status')) {
                        Participation::whereIn('id', $partIds)->update(['status' => 'pagada']);
                    }
                }
            }

            $sepaPaymentOrder->update([
                'status' => 'listo',
                'modified_after_export_at' => null,
            ]);
        });

        return redirect()->route('transfer-requests.index', ['tab' => 'remittances'])
            ->with('success', "Remesa #{$sepaPaymentOrder->id} marcada como pagada ({$paidCount} transferencia(s) confirmada(s)).");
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
