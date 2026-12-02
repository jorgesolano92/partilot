@extends('layouts.layout')

@section('title', 'Liquidación de Premios por Entidad (3m)')

@section('content')
<style>
    .pl-page-card {
        background: #ffffff;
        border: 1px solid #eef0f4;
        border-radius: 16px;
        box-shadow: 0 2px 12px rgba(17, 24, 39, 0.04);
    }
    .pl-soft-box {
        background: #f8f9fb;
        border: 1px solid #eceff4;
        border-radius: 12px;
    }
    .pl-btn-orange {
        background-color: #e78307;
        border-color: #e78307;
        color: #ffffff;
        font-weight: 600;
        border-radius: 999px;
    }
    .pl-btn-orange:hover, .pl-btn-orange:focus {
        background-color: #cf7305;
        border-color: #cf7305;
        color: #ffffff;
    }
    .pl-btn-orange:disabled {
        background-color: #f3c68f;
        border-color: #f3c68f;
        color: #ffffff;
        cursor: not-allowed;
    }
    .pl-tabs {
        display: flex !important;
        flex-direction: row !important;
        flex-wrap: wrap;
        gap: 10px;
        background: transparent;
        padding: 0;
        margin: 0;
        border: 0;
    }
    .pl-tabs .nav-link {
        border: 1px solid #dfe4ec;
        border-radius: 10px;
        background: #f8f9fb;
        color: #343a40;
        font-weight: 600;
        font-size: 0.88rem;
        padding: 0.6rem 1.15rem;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        white-space: nowrap;
        transition: all 0.15s ease;
    }
    .pl-tabs .nav-link:hover {
        background: #ffffff;
        border-color: #212529;
        color: #212529;
    }
    .pl-tabs .nav-link.active {
        background: #212529;
        border-color: #212529;
        color: #ffffff;
        box-shadow: 0 3px 10px rgba(33, 37, 41, 0.14);
    }
    .pl-tabs .nav-link .pl-tab-pill {
        background: #e9edf3;
        color: #343a40;
        font-size: 0.76rem;
        padding: 2px 8px;
        border-radius: 6px;
        font-weight: 700;
    }
    .pl-tabs .nav-link.active .pl-tab-pill {
        background: #e78307;
        color: #ffffff;
    }
    .pl-table-wrap {
        background: #ffffff;
        border: 1px solid #e9edf3;
        border-radius: 12px;
        overflow: hidden;
    }
    .pl-table {
        margin-bottom: 0;
    }
    .pl-table thead th {
        background: #f8f9fb;
        color: #495057;
        font-size: 0.74rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.03em;
        border-bottom: 1px solid #e6eaf0;
        padding: 0.75rem 0.7rem;
        white-space: nowrap;
        vertical-align: middle;
    }
    .pl-table tbody td {
        padding: 0.75rem 0.7rem;
        vertical-align: middle;
        border-bottom: 1px solid #f1f3f7;
        font-size: 0.85rem;
    }
    .pl-table tbody tr:last-child td {
        border-bottom: 0;
    }
    .pl-table tbody tr:hover {
        background-color: #fcfcfd;
    }
    .pl-tabular {
        font-variant-numeric: tabular-nums;
    }
</style>

@php
    $activeTab = in_array(request('tab'), ['pending', 'emitted', 'remittances'], true)
        ? request('tab')
        : 'pending';
@endphp

<div class="container-fluid">
    {{-- Cabecera --}}
    <div class="row mb-3">
        <div class="col-12">
            <div class="page-title-box d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <h4 class="page-title mb-0">Liquidación de premios por entidad (3m)</h4>
                    <small class="text-muted">Situación en tiempo real de todas las entidades con pagos en Partilot. Al emitir el pago, si existen donaciones y sobrante no cobrado se generan 2 transferencias separadas.</small>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <button type="button" id="btn-emit-general" class="btn pl-btn-orange px-4 py-2" disabled>
                        <i class="ri-bank-card-line me-1"></i>
                        Emitir pago general
                        <span id="selected-entities-badge" class="badge bg-white text-dark rounded-pill ms-2 pl-tabular">0</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- Alertas --}}
    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show rounded-3 border-0 shadow-sm" role="alert">
            <i class="ri-checkbox-circle-line me-1"></i> {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
        </div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show rounded-3 border-0 shadow-sm" role="alert">
            <i class="ri-error-warning-line me-1"></i> {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
        </div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger alert-dismissible fade show rounded-3 border-0 shadow-sm" role="alert">
            <ul class="mb-0 ps-3">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
        </div>
    @endif

    <div class="pl-page-card p-3 p-md-4">
        {{-- 3 botones rectangulares de sección + KPIs contextuales --}}
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
            <div class="pl-tabs" id="settlementTabs" role="tablist">
                <button class="nav-link {{ $activeTab === 'pending' ? 'active' : '' }}" id="tab-liq-pending-btn" data-bs-toggle="tab" data-bs-target="#tab-liq-pending" type="button" role="tab">
                    <i class="ri-time-line"></i>
                    <span>Liquidaciones pendientes</span>
                    <span class="pl-tab-pill pl-tabular">{{ $kpis['pending_count'] }}</span>
                </button>
                <button class="nav-link {{ $activeTab === 'emitted' ? 'active' : '' }}" id="tab-liq-emitted-btn" data-bs-toggle="tab" data-bs-target="#tab-liq-emitted" type="button" role="tab">
                    <i class="ri-checkbox-circle-line"></i>
                    <span>Liquidaciones emitidas</span>
                    <span class="pl-tab-pill pl-tabular">{{ $kpis['emitted_count'] }}</span>
                </button>
                <button class="nav-link {{ $activeTab === 'remittances' ? 'active' : '' }}" id="tab-liq-remittances-btn" data-bs-toggle="tab" data-bs-target="#tab-liq-remittances" type="button" role="tab">
                    <i class="ri-file-list-3-line"></i>
                    <span>Historial de remesas</span>
                    <span class="pl-tab-pill pl-tabular">{{ $kpis['remittances_count'] }}</span>
                </button>
            </div>

            <div class="d-flex flex-wrap align-items-center gap-3">
                <div id="liq-kpis-pending" class="d-flex flex-wrap align-items-center gap-3 {{ $activeTab === 'pending' ? '' : 'd-none' }}">
                    <div class="pl-soft-box px-3 py-2 d-flex align-items-center gap-2">
                        <span class="text-muted small">Pendiente global:</span>
                        <strong class="text-dark pl-tabular">{{ number_format($kpis['pending_amount'], 2, ',', '.') }} €</strong>
                    </div>
                    <div class="pl-soft-box px-3 py-2 d-flex align-items-center gap-2">
                        <span class="text-muted small">Seleccionado:</span>
                        <strong class="text-dark pl-tabular" id="selected-liq-amount">0,00 €</strong>
                    </div>
                </div>
                <div id="liq-kpis-emitted" class="d-flex flex-wrap align-items-center gap-3 {{ $activeTab !== 'pending' ? '' : 'd-none' }}">
                    <div class="pl-soft-box px-3 py-2 d-flex align-items-center gap-2">
                        <span class="text-muted small">Total emitidas:</span>
                        <strong class="text-dark pl-tabular">{{ $kpis['emitted_count'] }}</strong>
                    </div>
                    <div class="pl-soft-box px-3 py-2 d-flex align-items-center gap-2">
                        <span class="text-muted small">Importe global pagado:</span>
                        <strong class="text-success pl-tabular">{{ number_format($kpis['paid_amount'], 2, ',', '.') }} €</strong>
                    </div>
                </div>
            </div>
        </div>

        <div class="tab-content">
            {{-- ============================================================ --}}
            {{-- 1. LIQUIDACIONES PENDIENTES (TIEMPO REAL)                    --}}
            {{-- ============================================================ --}}
            <div class="tab-pane fade {{ $activeTab === 'pending' ? 'show active' : '' }}" id="tab-liq-pending" role="tabpanel">
                <div class="pl-soft-box px-3 py-2 mb-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="small text-muted">
                        <i class="ri-information-line text-warning me-1"></i>
                        <strong>Total a pagar = No cobrado + Donaciones.</strong>
                        Si una entidad tiene ambos importes &gt; 0 €, la remesa desglosa automáticamente el pago en <strong>2 transferencias</strong> (1 de Donaciones + 1 de No cobrado).
                    </div>
                    <div style="min-width: 250px;">
                        <input type="text" id="liq-pending-search" class="form-control form-control-sm rounded-pill px-3 bg-white" placeholder="Buscar entidad, sorteo o tipo...">
                    </div>
                </div>

                <div class="pl-table-wrap">
                    <div class="table-responsive">
                        <table class="table pl-table align-middle" id="liq-pending-table">
                            <thead>
                                <tr>
                                    <th style="width: 36px;" class="text-center">
                                        <input type="checkbox" class="form-check-input" id="liq-check-all" title="Seleccionar todas las elegibles">
                                    </th>
                                    <th>Entidad / Tipo</th>
                                    <th>Fin periodo (3m)</th>
                                    <th class="text-end">Ingresado</th>
                                    <th class="text-end">Transferencias</th>
                                    <th class="text-end">Códigos</th>
                                    <th class="text-end">Donaciones</th>
                                    <th class="text-end">No cobrado</th>
                                    <th class="text-end">Total a pagar</th>
                                    <th>Estado</th>
                                    <th class="text-end">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($pendingRows as $row)
                                    <tr class="liq-pending-row">
                                        <td class="text-center">
                                            <input type="checkbox"
                                                   class="form-check-input liq-selector"
                                                   value="{{ $row['setting_id'] }}"
                                                   data-amount="{{ number_format($row['total_to_pay'], 2, '.', '') }}"
                                                   data-split="{{ $row['split_transfers_count'] }}"
                                                   data-entity="{{ $row['entity_name'] }}"
                                                   @checked($row['can_emit'])
                                                   @disabled(!$row['can_emit'])
                                                   title="{{ $row['can_emit'] ? 'Incluir en pago general' : (!$row['has_iban'] ? 'Falta IBAN en la ficha de la entidad' : 'Importe a pagar 0,00 €') }}">
                                        </td>
                                        <td>
                                            <div class="fw-bold text-dark">{{ $row['entity_name'] }}</div>
                                            <div class="small text-muted">{{ $row['lottery_name'] }}</div>
                                            <span class="badge {{ $row['is_digital_only'] ? 'bg-info-subtle text-info' : 'bg-light text-secondary border' }} fw-normal mt-1" style="font-size: 0.7rem;">
                                                {{ $row['scope_label'] }}
                                            </span>
                                        </td>
                                        <td class="pl-tabular small">
                                            <div class="fw-semibold text-dark">{{ $row['expiry_date_label'] }}</div>
                                            @if($row['is_expired'])
                                                <span class="badge bg-success-subtle text-success mt-1" style="font-size: 0.7rem;">Plazo vencido</span>
                                            @else
                                                <span class="badge bg-warning-subtle text-warning mt-1" style="font-size: 0.7rem;">En plazo</span>
                                            @endif
                                        </td>
                                        <td class="text-end fw-semibold text-dark pl-tabular">
                                            {{ number_format($row['initial_deposited'], 2, ',', '.') }} €
                                        </td>
                                        <td class="text-end pl-tabular">
                                            <div class="fw-semibold text-dark">{{ number_format($row['transfers_amount'], 2, ',', '.') }} €</div>
                                            <div class="small text-muted">{{ $row['transfers_count'] }} transf.</div>
                                        </td>
                                        <td class="text-end pl-tabular">
                                            <div class="fw-semibold text-dark">{{ number_format($row['codes_amount'], 2, ',', '.') }} €</div>
                                            <div class="small text-muted">{{ $row['codes_count'] }} cód.</div>
                                        </td>
                                        <td class="text-end pl-tabular">
                                            <div class="fw-semibold text-primary">{{ number_format($row['donations_amount'], 2, ',', '.') }} €</div>
                                            <div class="small text-muted">{{ $row['donations_count'] }} don.</div>
                                        </td>
                                        <td class="text-end fw-semibold text-dark pl-tabular">
                                            {{ number_format($row['unclaimed_amount'], 2, ',', '.') }} €
                                        </td>
                                        <td class="text-end pl-tabular">
                                            <div class="fw-bold text-success">{{ number_format($row['total_to_pay'], 2, ',', '.') }} €</div>
                                            @if($row['split_transfers_count'] === 2)
                                                <div class="small text-muted" style="font-size: 0.72rem;">2 transf. (Don. + Sobr.)</div>
                                            @elseif($row['split_transfers_count'] === 1)
                                                <div class="small text-muted" style="font-size: 0.72rem;">1 transferencia</div>
                                            @endif
                                        </td>
                                        <td>
                                            @if(!$row['has_iban'])
                                                <span class="badge bg-danger-subtle text-danger rounded-pill px-2 py-1">Sin IBAN</span>
                                            @elseif($row['total_to_pay'] <= 0)
                                                <span class="badge bg-light text-muted border rounded-pill px-2 py-1">Sin saldo</span>
                                            @else
                                                <span class="badge bg-warning text-dark rounded-pill px-2 py-1">Pendiente</span>
                                            @endif
                                        </td>
                                        <td class="text-end text-nowrap">
                                            <div class="d-inline-flex gap-1">
                                                <a href="{{ route('prize-funds.show', $row['setting_id']) }}" class="btn btn-sm btn-outline-dark rounded-pill px-2" title="Ver detalle completo">
                                                    Detalle
                                                </a>
                                                <a href="{{ route('prize-funds.pdf', $row['setting_id']) }}" class="btn btn-sm btn-outline-secondary rounded-pill px-2" title="Generar PDF completo">
                                                    PDF
                                                </a>
                                                @if(!$row['has_iban'] && $row['total_to_pay'] > 0)
                                                    <form method="POST" action="{{ route('prize-funds.request-iban', $row['setting_id']) }}" class="d-inline">
                                                        @csrf
                                                        <button type="submit" class="btn btn-sm btn-outline-warning text-dark rounded-pill px-2" title="Enviar email y push a la entidad para que configure su cuenta bancaria">
                                                            <i class="ri-mail-send-line"></i> Solicitar IBAN
                                                        </button>
                                                    </form>
                                                @else
                                                    <button type="button"
                                                            class="btn btn-sm pl-btn-orange px-2 btn-emit-single"
                                                            data-setting-id="{{ $row['setting_id'] }}"
                                                            data-entity="{{ $row['entity_name'] }}"
                                                            data-amount="{{ number_format($row['total_to_pay'], 2, '.', '') }}"
                                                            data-split="{{ $row['split_transfers_count'] }}"
                                                            @disabled(!$row['can_emit'])>
                                                        Emitir pago
                                                    </button>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="11" class="text-center py-5 text-muted">
                                            <i class="ri-checkbox-circle-line fs-2 d-block mb-2 text-success"></i>
                                            No hay liquidaciones pendientes de emitir.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            {{-- ============================================================ --}}
            {{-- 2. LIQUIDACIONES EMITIDAS + ÓRDENES ELIMINADAS               --}}
            {{-- ============================================================ --}}
            <div class="tab-pane fade {{ $activeTab === 'emitted' ? 'show active' : '' }}" id="tab-liq-emitted" role="tabpanel">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div class="small text-muted">
                        Liquidaciones ya emitidas en remesa SEPA o marcadas como pagadas.
                    </div>
                    <div style="min-width: 260px;">
                        <input type="text" id="liq-emitted-search" class="form-control form-control-sm rounded-pill px-3" placeholder="Buscar entidad, sorteo, NIF o remesa...">
                    </div>
                </div>

                <div class="pl-table-wrap">
                    <div class="table-responsive">
                        <table class="table pl-table align-middle" id="liq-emitted-table">
                            <thead>
                                <tr>
                                    <th>Entidad / Tipo</th>
                                    <th>Fin periodo</th>
                                    <th>Fecha remesa</th>
                                    <th class="text-end">Ingresado</th>
                                    <th class="text-end">Donaciones</th>
                                    <th class="text-end">No cobrado</th>
                                    <th class="text-end">Total pagado</th>
                                    <th>Remesa</th>
                                    <th>Estado</th>
                                    <th class="text-end">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($emittedRows as $erow)
                                    <tr class="liq-emitted-row">
                                        <td>
                                            <div class="fw-bold text-dark">{{ $erow['entity_name'] }}</div>
                                            <div class="small text-muted">{{ $erow['lottery_name'] }} · {{ $erow['scope_label'] }}</div>
                                        </td>
                                        <td class="small text-muted pl-tabular">{{ $erow['expiry_date_label'] }}</td>
                                        <td class="small fw-semibold text-dark pl-tabular">{{ $erow['emitted_at_label'] }}</td>
                                        <td class="text-end pl-tabular">{{ number_format($erow['initial_deposited'], 2, ',', '.') }} €</td>
                                        <td class="text-end text-primary pl-tabular">{{ number_format($erow['donations_amount'], 2, ',', '.') }} €</td>
                                        <td class="text-end pl-tabular">{{ number_format($erow['unclaimed_amount'], 2, ',', '.') }} €</td>
                                        <td class="text-end fw-bold text-dark pl-tabular">{{ number_format($erow['total_to_pay'], 2, ',', '.') }} €</td>
                                        <td>
                                            @if($erow['sepa_order_id'])
                                                <span class="badge bg-dark text-white rounded-pill px-2 py-1 pl-tabular">Remesa #{{ $erow['sepa_order_id'] }}</span>
                                            @else
                                                <span class="text-muted">—</span>
                                            @endif
                                        </td>
                                        <td>
                                            @if($erow['settlement_status'] === 'paid')
                                                <span class="badge bg-success rounded-pill px-2 py-1">Pagado</span>
                                            @else
                                                <span class="badge bg-info text-dark rounded-pill px-2 py-1">En remesa SEPA</span>
                                            @endif
                                        </td>
                                        <td class="text-end text-nowrap">
                                            <a href="{{ route('prize-funds.show', $erow['setting_id']) }}" class="btn btn-sm btn-outline-dark rounded-pill px-2">Detalle</a>
                                            <a href="{{ route('prize-funds.pdf', $erow['setting_id']) }}" class="btn btn-sm btn-outline-secondary rounded-pill px-2">PDF</a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="10" class="text-center py-5 text-muted">
                                            Aún no se ha emitido ninguna liquidación.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                {{-- Subsección: Órdenes eliminadas en edición de remesas de liquidación --}}
                <div class="mt-4 pt-3 border-top">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <div class="d-flex align-items-center gap-2">
                            <h6 class="fw-bold text-dark mb-0">
                                <i class="ri-history-line text-danger me-1"></i>
                                Órdenes eliminadas en edición de remesas
                            </h6>
                            <span class="badge bg-danger-subtle text-danger rounded-pill pl-tabular">{{ $kpis['removed_count'] }}</span>
                        </div>
                        <small class="text-muted">Transferencias retiradas de remesas de liquidación (devueltas a Pendientes para corregir IBAN).</small>
                    </div>

                    <div class="pl-table-wrap">
                        <div class="table-responsive">
                            <table class="table pl-table align-middle" id="liq-removed-table">
                                <thead>
                                    <tr>
                                        <th>ID Orden</th>
                                        <th>Entidad</th>
                                        <th>Concepto</th>
                                        <th>Cuenta (últ. 4)</th>
                                        <th class="text-end">Importe</th>
                                        <th>Remesa origen</th>
                                        <th>Fecha eliminación</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($removedRows as $rrow)
                                        <tr class="liq-removed-row">
                                            <td class="fw-bold pl-tabular">{{ $rrow['order_code'] }}</td>
                                            <td>
                                                <div class="fw-semibold text-dark">{{ $rrow['entity_name'] }}</div>
                                                <div class="small text-muted">NIF/CIF: {{ $rrow['entity_nif'] }} · {{ $rrow['entity_email'] }}</div>
                                            </td>
                                            <td>
                                                <span class="badge bg-light text-dark border">{{ $rrow['concept_label'] }}</span>
                                            </td>
                                            <td class="pl-tabular">
                                                @if($rrow['iban_last4'])
                                                    <span class="badge bg-light text-dark border px-2 py-1">•••• {{ $rrow['iban_last4'] }}</span>
                                                @else
                                                    <span class="text-muted">—</span>
                                                @endif
                                            </td>
                                            <td class="text-end fw-bold pl-tabular">{{ number_format($rrow['amount'], 2, ',', '.') }} €</td>
                                            <td><span class="badge bg-light text-dark border rounded-pill px-2 py-1 pl-tabular">Remesa #{{ $rrow['sepa_order_id'] }}</span></td>
                                            <td class="small text-muted pl-tabular">{{ $rrow['removed_at_label'] }}</td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="7" class="text-center py-4 text-muted small">
                                                No se ha eliminado ninguna orden de liquidación.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            {{-- ============================================================ --}}
            {{-- 3. HISTORIAL DE REMESAS DE LIQUIDACIÓN                       --}}
            {{-- ============================================================ --}}
            <div class="tab-pane fade {{ $activeTab === 'remittances' ? 'show active' : '' }}" id="tab-liq-remittances" role="tabpanel">
                <div class="small text-muted mb-3">
                    Remesas SEPA de liquidación a entidades. Al editar y eliminar una transferencia de una entidad, se eliminan automáticamente todas las órdenes de esa misma entidad en la remesa.
                </div>

                <div class="pl-table-wrap">
                    <div class="table-responsive">
                        <table class="table pl-table align-middle">
                            <thead>
                                <tr>
                                    <th>ID Orden / Remesa</th>
                                    <th class="text-center">Transferencias</th>
                                    <th class="text-end">Importe total</th>
                                    <th>Fecha generación</th>
                                    <th>Última edición</th>
                                    <th>Fecha exportación</th>
                                    <th>Estado</th>
                                    <th class="text-end">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($sepaOrders as $order)
                                    @php
                                        $isPaid = in_array($order->status, ['listo', 'paid'], true);
                                        $isModified = $order->modified_after_export_at !== null;
                                        $txCount = (int) ($order->number_of_transactions ?? $order->beneficiaries_count);
                                    @endphp
                                    <tr>
                                        <td>
                                            <div class="fw-bold text-dark pl-tabular">Remesa #{{ $order->id }}</div>
                                            <div class="small text-muted pl-tabular">{{ $order->message_id }}</div>
                                        </td>
                                        <td class="text-center pl-tabular">
                                            <span class="badge bg-light text-dark border px-2 py-1">{{ $txCount }}</span>
                                        </td>
                                        <td class="text-end fw-bold text-dark pl-tabular">
                                            {{ number_format((float) $order->control_sum, 2, ',', '.') }} €
                                        </td>
                                        <td class="small text-muted pl-tabular">{{ optional($order->created_at)->format('d/m/Y H:i') }}</td>
                                        <td class="small pl-tabular">
                                            @if($order->last_edited_at)
                                                <span class="text-dark fw-semibold">{{ $order->last_edited_at->format('d/m/Y H:i') }}</span>
                                            @else
                                                <span class="text-muted">Sin editar</span>
                                            @endif
                                        </td>
                                        <td class="small pl-tabular">
                                            @if($order->exported_at)
                                                <div class="text-dark fw-semibold">{{ $order->exported_at->format('d/m/Y H:i') }}</div>
                                                @if($isModified)
                                                    <span class="badge bg-warning text-dark mt-1" style="font-size: 0.7rem;">
                                                        <i class="ri-alert-line"></i> Modificada · re-exportar
                                                    </span>
                                                @endif
                                            @else
                                                <span class="text-muted">Sin exportar</span>
                                            @endif
                                        </td>
                                        <td>
                                            @if($isPaid)
                                                <span class="badge bg-success rounded-pill px-2 py-1">Pagada</span>
                                            @elseif($isModified)
                                                <span class="badge bg-warning text-dark rounded-pill px-2 py-1">Pendiente re-exportar</span>
                                            @elseif($order->exported_at)
                                                <span class="badge bg-info text-dark rounded-pill px-2 py-1">Exportada · pend. pago</span>
                                            @else
                                                <span class="badge bg-light text-dark border rounded-pill px-2 py-1">Generada</span>
                                            @endif
                                        </td>
                                        <td class="text-end">
                                            <div class="d-inline-flex flex-wrap justify-content-end gap-1">
                                                @if($txCount > 0)
                                                    <a href="{{ route('sepa-payments.generate-xml', $order->id) }}"
                                                       class="btn btn-sm pl-btn-orange px-3 btn-export-liq-remittance">
                                                        <i class="ri-download-2-line me-1"></i> Exportar
                                                    </a>
                                                @endif

                                                @if($isPaid)
                                                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" disabled>
                                                        <i class="ri-lock-line me-1"></i> Pagada
                                                    </button>
                                                @else
                                                    <button type="button"
                                                            class="btn btn-sm btn-outline-dark rounded-pill px-3 btn-edit-liq-remittance"
                                                            data-order-id="{{ $order->id }}"
                                                            data-fetch-url="{{ route('prize-funds.remittance-beneficiaries', $order->id) }}">
                                                        <i class="ri-edit-line me-1"></i> Editar
                                                    </button>
                                                    @if($txCount > 0)
                                                        <form method="POST" action="{{ route('prize-funds.remittance-mark-paid', $order->id) }}" class="d-inline form-mark-liq-paid" data-order-id="{{ $order->id }}" data-tx-count="{{ $txCount }}" data-sum="{{ number_format((float) $order->control_sum, 2, ',', '.') }} €">
                                                            @csrf
                                                            <button type="submit" class="btn btn-sm btn-outline-success rounded-pill px-3">
                                                                <i class="ri-check-double-line me-1"></i> Marcar pagada
                                                            </button>
                                                        </form>
                                                    @endif
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="8" class="text-center py-5 text-muted">
                                            Todavía no se ha generado ninguna remesa de liquidación a entidades.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Modal 1: Emitir pago de liquidación (individual o general) --}}
<div class="modal fade" id="emitSettlementModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow" style="border-radius: 16px;">
            <form method="POST" action="{{ route('prize-funds.emit-batch') }}" id="emit-settlement-form">
                @csrf
                <div id="emit-hidden-ids"></div>

                <div class="modal-header border-bottom-0 pb-1">
                    <div>
                        <h5 class="modal-title fw-bold mb-0" id="emit-modal-title">Emitir remesa de liquidación</h5>
                        <small class="text-muted">Desglosa automáticamente en 2 transferencias (Donaciones + No cobrado) si procede.</small>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>

                <div class="modal-body pt-2">
                    <div class="pl-soft-box p-3 mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="small text-muted">Entidades seleccionadas</span>
                            <strong class="pl-tabular" id="emit-modal-entities-count">0</strong>
                        </div>
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="small text-muted">Transferencias resultantes en XML</span>
                            <strong class="pl-tabular text-dark" id="emit-modal-tx-count">0</strong>
                        </div>
                        <div class="d-flex justify-content-between align-items-center pt-2 mt-2 border-top">
                            <span class="fw-semibold text-dark">Importe total a liquidar</span>
                            <strong class="fs-5 text-success pl-tabular" id="emit-modal-total">0,00 €</strong>
                        </div>
                    </div>

                    <div class="row g-2">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Fecha de ejecución *</label>
                            <input type="date" name="execution_date" class="form-control form-control-sm" value="{{ now()->format('Y-m-d') }}" min="{{ now()->format('Y-m-d') }}" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">NIF / CIF ordenante</label>
                            <input type="text" name="debtor_nif_cif" class="form-control form-control-sm" value="{{ old('debtor_nif_cif', $debtorDefaults['nif_cif']) }}">
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Ordenante (Partilot) *</label>
                            <input type="text" name="debtor_name" class="form-control form-control-sm" value="{{ old('debtor_name', $debtorDefaults['name']) }}" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">IBAN ordenante *</label>
                            <input type="text" name="debtor_iban" class="form-control form-control-sm pl-tabular" value="{{ old('debtor_iban', $debtorDefaults['iban']) }}" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Dirección ordenante</label>
                            <input type="text" name="debtor_address" class="form-control form-control-sm" value="{{ old('debtor_address', $debtorDefaults['address']) }}">
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Notas (opcional)</label>
                            <textarea name="notes" rows="2" class="form-control form-control-sm" placeholder="Ej. Liquidación 3 meses Sorteo Navidad"></textarea>
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-top-0 pt-0">
                    <button type="button" class="btn btn-outline-secondary rounded-pill px-3" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn pl-btn-orange px-4">
                        <i class="ri-check-line me-1"></i> Generar remesa de liquidación
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Modal 2: Editar remesa de liquidación (cascada por entidad) --}}
<div class="modal fade" id="editLiqRemittanceModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow" style="border-radius: 16px;">
            <div class="modal-header border-bottom pb-3">
                <div>
                    <h5 class="modal-title fw-bold mb-0" id="edit-liq-title">Editar remesa de liquidación</h5>
                    <small class="text-muted">Al eliminar una transferencia de una entidad, se eliminan automáticamente todas las órdenes de esa misma entidad en la remesa.</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div class="d-flex align-items-center gap-2">
                        <span class="pl-soft-box px-3 py-1 small">Transferencias: <strong id="edit-liq-count" class="pl-tabular">0</strong></span>
                        <span class="pl-soft-box px-3 py-1 small">Total remesa: <strong id="edit-liq-sum" class="pl-tabular">0,00 €</strong></span>
                    </div>
                    <div style="min-width: 320px; flex: 1; max-width: 440px;">
                        <input type="text" id="edit-liq-search" class="form-control form-control-sm rounded-pill px-3" placeholder="Buscar por IBAN / cuenta, importe o entidad...">
                    </div>
                </div>

                <div class="pl-table-wrap">
                    <div class="table-responsive">
                        <table class="table pl-table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Entidad / Concepto</th>
                                    <th>Cuenta IBAN</th>
                                    <th class="text-end">Importe</th>
                                    <th class="text-end">Acción</th>
                                </tr>
                            </thead>
                            <tbody id="edit-liq-tbody">
                                <tr><td colspan="4" class="text-center py-4 text-muted">Cargando...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-top-0">
                <button type="button" class="btn btn-outline-secondary rounded-pill px-4" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

{{-- Modal 3: 4 avisos editables tras retirar una entidad (Email + App Gestor + App Observadores + Push) --}}
<div class="modal fade" id="notifyRemovedEntityModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow" style="border-radius: 16px;">
            <form id="notify-removed-entity-form">
                <input type="hidden" id="liq-notify-entity-id">
                <input type="hidden" id="liq-notify-manager-user-id">
                <input type="hidden" id="liq-notify-observer-user-ids">

                <div class="modal-header border-bottom pb-3">
                    <div>
                        <h5 class="modal-title fw-bold mb-0">
                            <i class="ri-mail-send-line text-warning me-1"></i>
                            Revisar y enviar avisos a la entidad, gestor y observadores
                        </h5>
                        <small class="text-muted">Todas las transferencias de la entidad han sido retiradas de la remesa y devueltas a Pendientes.</small>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>

                <div class="modal-body">
                    <div class="alert alert-success border-0 rounded-3 py-2 px-3 small mb-3" id="liq-notify-banner"></div>

                    <div class="row g-3">
                        {{-- 1. Email (Entidad + CC gestor y observadores) --}}
                        <div class="col-12">
                            <div class="pl-soft-box p-3">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="fw-bold text-dark small">
                                        <i class="ri-mail-line text-warning me-1"></i>
                                        1. Correo electrónico (Entidad + copia a gestor y observadores)
                                    </span>
                                    <div class="form-check form-switch m-0">
                                        <input class="form-check-input" type="checkbox" id="liq-send-email" checked>
                                        <label class="form-check-label small fw-semibold" for="liq-send-email">Enviar email</label>
                                    </div>
                                </div>
                                <div class="row g-2">
                                    <div class="col-md-6">
                                        <label class="form-label small text-muted mb-1">Destinatario principal (Entidad)</label>
                                        <input type="email" id="liq-email-to" class="form-control form-control-sm bg-white">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label small text-muted mb-1">CC (Gestor y observadores, separados por coma)</label>
                                        <input type="text" id="liq-email-cc" class="form-control form-control-sm bg-white">
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label small text-muted mb-1">Asunto *</label>
                                        <input type="text" id="liq-email-subject" class="form-control form-control-sm bg-white" required>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label small text-muted mb-1">Mensaje *</label>
                                        <textarea id="liq-email-body" rows="5" class="form-control form-control-sm bg-white" required></textarea>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {{-- 2. Mensaje interno App al Gestor principal --}}
                        <div class="col-lg-6">
                            <div class="pl-soft-box p-3 h-100">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="fw-bold text-dark small">
                                        <i class="ri-user-star-line text-warning me-1"></i>
                                        2. Mensaje App · Gestor principal
                                    </span>
                                    <div class="form-check form-switch m-0">
                                        <input class="form-check-input" type="checkbox" id="liq-send-manager-app" checked>
                                        <label class="form-check-label small fw-semibold" for="liq-send-manager-app">Enviar al gestor</label>
                                    </div>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label small text-muted mb-1">Título</label>
                                    <input type="text" id="liq-manager-title" class="form-control form-control-sm bg-white">
                                </div>
                                <div>
                                    <label class="form-label small text-muted mb-1">Mensaje interno</label>
                                    <textarea id="liq-manager-message" rows="4" class="form-control form-control-sm bg-white"></textarea>
                                </div>
                            </div>
                        </div>

                        {{-- 3. Mensaje interno App a los Observadores de la entidad --}}
                        <div class="col-lg-6">
                            <div class="pl-soft-box p-3 h-100">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="fw-bold text-dark small">
                                        <i class="ri-eye-line text-warning me-1"></i>
                                        3. Mensaje App · Observadores (<span id="liq-observers-count">0</span>)
                                    </span>
                                    <div class="form-check form-switch m-0">
                                        <input class="form-check-input" type="checkbox" id="liq-send-observers-app" checked>
                                        <label class="form-check-label small fw-semibold" for="liq-send-observers-app">Enviar a observadores</label>
                                    </div>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label small text-muted mb-1">Título</label>
                                    <input type="text" id="liq-observer-title" class="form-control form-control-sm bg-white">
                                </div>
                                <div>
                                    <label class="form-label small text-muted mb-1">Mensaje interno</label>
                                    <textarea id="liq-observer-message" rows="4" class="form-control form-control-sm bg-white"></textarea>
                                </div>
                            </div>
                        </div>

                        {{-- 4. Notificación Push (Móvil) --}}
                        <div class="col-12">
                            <div class="pl-soft-box p-3">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="fw-bold text-dark small">
                                        <i class="ri-smartphone-line text-warning me-1"></i>
                                        4. Notificación Push móvil (gestor y observadores)
                                    </span>
                                    <div class="form-check form-switch m-0">
                                        <input class="form-check-input" type="checkbox" id="liq-send-push" checked>
                                        <label class="form-check-label small fw-semibold" for="liq-send-push">Enviar Push</label>
                                    </div>
                                </div>
                                <div class="row g-2">
                                    <div class="col-md-5">
                                        <label class="form-label small text-muted mb-1">Título Push</label>
                                        <input type="text" id="liq-push-title" class="form-control form-control-sm bg-white">
                                    </div>
                                    <div class="col-md-7">
                                        <div class="d-flex justify-content-between align-items-center mb-1">
                                            <label class="form-label small text-muted mb-0">Texto corto Push</label>
                                            <small class="text-muted pl-tabular" id="liq-push-counter">0 / 220</small>
                                        </div>
                                        <input type="text" id="liq-push-message" maxlength="220" class="form-control form-control-sm bg-white">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-top-0">
                    <button type="button" class="btn btn-outline-secondary rounded-pill px-3" id="btn-liq-skip-notify">Cerrar sin enviar aviso</button>
                    <button type="submit" class="btn pl-btn-orange px-4" id="btn-liq-submit-notify">
                        <i class="ri-send-plane-line me-1"></i> Enviar avisos seleccionados
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Modal 4: Confirmación / Aviso personalizado estética Partilot --}}
<div class="modal fade" id="partilotLiqConfirmModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static" style="z-index: 1070;">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 460px;">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 18px; overflow: hidden;">
            <div class="modal-body p-4 text-center">
                <div id="pl-liq-icon-wrap" class="mx-auto mb-3 d-flex align-items-center justify-content-center" style="width: 56px; height: 56px; border-radius: 16px; background: #fff4e6; color: #e78307; font-size: 1.6rem;">
                    <i id="pl-liq-icon" class="ri-error-warning-line"></i>
                </div>
                <h5 class="fw-bold text-dark mb-2" id="pl-liq-title">Confirmar acción</h5>
                <p class="text-muted small mb-3" id="pl-liq-msg" style="line-height: 1.5;"></p>
                <div id="pl-liq-detail" class="pl-soft-box px-3 py-2 small text-start mb-4 d-none"></div>
                <div class="d-flex justify-content-center gap-2">
                    <button type="button" class="btn btn-outline-secondary rounded-pill px-4" id="pl-liq-cancel" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn pl-btn-orange px-4" id="pl-liq-ok">Confirmar</button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';

    function formatEur(val) {
        return val.toLocaleString('es-ES', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €';
    }
    function escapeHtml(str) {
        return String(str ?? '').replace(/[&<>"']/g, s => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[s]));
    }

    // Modal personalizado de confirmación Partilot
    const confirmEl = document.getElementById('partilotLiqConfirmModal');
    function showLiqConfirm({ title, message, detailHtml = '', confirmText = 'Confirmar', tone = 'orange', showCancel = true }) {
        return new Promise(resolve => {
            document.getElementById('pl-liq-title').textContent = title;
            document.getElementById('pl-liq-msg').textContent = message;
            const detail = document.getElementById('pl-liq-detail');
            if (detailHtml) { detail.innerHTML = detailHtml; detail.classList.remove('d-none'); }
            else { detail.innerHTML = ''; detail.classList.add('d-none'); }

            document.getElementById('pl-liq-cancel').classList.toggle('d-none', !showCancel);
            const okBtn = document.getElementById('pl-liq-ok');
            const iconWrap = document.getElementById('pl-liq-icon-wrap');
            const icon = document.getElementById('pl-liq-icon');
            okBtn.textContent = confirmText;
            okBtn.className = 'btn rounded-pill px-4 fw-semibold';

            if (tone === 'danger') {
                iconWrap.style.background = '#fef2f2'; iconWrap.style.color = '#dc3545';
                icon.className = 'ri-delete-bin-line'; okBtn.classList.add('btn-danger');
            } else if (tone === 'success') {
                iconWrap.style.background = '#ecfdf5'; iconWrap.style.color = '#198754';
                icon.className = 'ri-check-double-line'; okBtn.classList.add('btn-success');
            } else {
                iconWrap.style.background = '#fff4e6'; iconWrap.style.color = '#e78307';
                icon.className = 'ri-error-warning-line'; okBtn.classList.add('pl-btn-orange');
            }

            const modal = bootstrap.Modal.getOrCreateInstance(confirmEl);
            let settled = false;
            const cleanup = () => { okBtn.removeEventListener('click', onOk); confirmEl.removeEventListener('hidden.bs.modal', onHidden); };
            const onOk = () => { settled = true; cleanup(); modal.hide(); resolve(true); };
            const onHidden = () => { if (!settled) { cleanup(); resolve(false); } };
            okBtn.addEventListener('click', onOk);
            confirmEl.addEventListener('hidden.bs.modal', onHidden);
            modal.show();
        });
    }

    // KPIs contextuales por pestaña
    const kpisPending = document.getElementById('liq-kpis-pending');
    const kpisEmitted = document.getElementById('liq-kpis-emitted');
    document.querySelectorAll('#settlementTabs button[data-bs-toggle="tab"]').forEach(btn => {
        btn.addEventListener('shown.bs.tab', e => {
            const isPend = e.target.id === 'tab-liq-pending-btn';
            kpisPending?.classList.toggle('d-none', !isPend);
            kpisEmitted?.classList.toggle('d-none', isPend);
        });
    });

    // Selección en pendientes + Emitir pago general / individual
    const checkAll = document.getElementById('liq-check-all');
    const btnEmitGeneral = document.getElementById('btn-emit-general');
    const badgeSelected = document.getElementById('selected-entities-badge');
    const labelAmount = document.getElementById('selected-liq-amount');

    function updateLiqSelection() {
        const enabled = Array.from(document.querySelectorAll('.liq-selector:not(:disabled)')).filter(cb => !cb.closest('tr')?.classList.contains('d-none'));
        const checked = enabled.filter(cb => cb.checked);
        if (checkAll) {
            checkAll.checked = enabled.length > 0 && checked.length === enabled.length;
            checkAll.indeterminate = checked.length > 0 && checked.length < enabled.length;
        }
        const total = checked.reduce((s, cb) => s + parseFloat(cb.dataset.amount || '0'), 0);
        badgeSelected.textContent = checked.length;
        labelAmount.textContent = formatEur(total);
        btnEmitGeneral.disabled = checked.length === 0;
    }

    checkAll?.addEventListener('change', () => {
        document.querySelectorAll('.liq-selector:not(:disabled)').forEach(cb => {
            if (!cb.closest('tr')?.classList.contains('d-none')) cb.checked = checkAll.checked;
        });
        updateLiqSelection();
    });
    document.querySelectorAll('.liq-selector').forEach(cb => cb.addEventListener('change', updateLiqSelection));

    function openEmitModal(items, titleText) {
        const hidden = document.getElementById('emit-hidden-ids');
        hidden.innerHTML = '';
        let total = 0;
        let txCount = 0;
        items.forEach(it => {
            const inp = document.createElement('input');
            inp.type = 'hidden';
            inp.name = 'setting_ids[]';
            inp.value = it.id;
            hidden.appendChild(inp);
            total += parseFloat(it.amount || '0');
            txCount += parseInt(it.split || '1', 10);
        });
        document.getElementById('emit-modal-title').textContent = titleText;
        document.getElementById('emit-modal-entities-count').textContent = items.length;
        document.getElementById('emit-modal-tx-count').textContent = txCount;
        document.getElementById('emit-modal-total').textContent = formatEur(total);
        bootstrap.Modal.getOrCreateInstance(document.getElementById('emitSettlementModal')).show();
    }

    btnEmitGeneral?.addEventListener('click', () => {
        const checked = Array.from(document.querySelectorAll('.liq-selector:checked')).filter(cb => !cb.closest('tr')?.classList.contains('d-none'));
        if (checked.length === 0) return;
        openEmitModal(
            checked.map(cb => ({ id: cb.value, amount: cb.dataset.amount, split: cb.dataset.split })),
            'Emitir pago general de liquidaciones'
        );
    });

    document.querySelectorAll('.btn-emit-single').forEach(btn => {
        btn.addEventListener('click', () => {
            openEmitModal(
                [{ id: btn.dataset.settingId, amount: btn.dataset.amount, split: btn.dataset.split }],
                `Emitir pago · ${btn.dataset.entity}`
            );
        });
    });

    // Buscadores rápidos
    document.getElementById('liq-pending-search')?.addEventListener('input', e => {
        const q = e.target.value.trim().toLowerCase();
        document.querySelectorAll('#liq-pending-table tbody tr.liq-pending-row').forEach(tr => {
            tr.classList.toggle('d-none', q !== '' && !tr.textContent.toLowerCase().includes(q));
        });
        updateLiqSelection();
    });
    document.getElementById('liq-emitted-search')?.addEventListener('input', e => {
        const q = e.target.value.trim().toLowerCase();
        document.querySelectorAll('#liq-emitted-table tbody tr.liq-emitted-row, #liq-removed-table tbody tr.liq-removed-row').forEach(tr => {
            tr.classList.toggle('d-none', q !== '' && !tr.textContent.toLowerCase().includes(q));
        });
    });

    // Marcar remesa pagada con modal Partilot
    document.querySelectorAll('.form-mark-liq-paid').forEach(form => {
        form.addEventListener('submit', async e => {
            if (form.dataset.confirmed === '1') return;
            e.preventDefault();
            const ok = await showLiqConfirm({
                title: `¿Marcar Remesa #${form.dataset.orderId} como pagada?`,
                message: 'Confirma que el banco ha ejecutado esta remesa de liquidación. Quedará bloqueada y no se podrá editar.',
                detailHtml: `<div class="d-flex justify-content-between"><span class="text-muted">Transferencias:</span><strong>${escapeHtml(form.dataset.txCount)}</strong></div><div class="d-flex justify-content-between mt-1"><span class="text-muted">Importe total:</span><strong class="text-success">${escapeHtml(form.dataset.sum)}</strong></div>`,
                confirmText: 'Sí, marcar pagada',
                tone: 'success',
            });
            if (ok) { form.dataset.confirmed = '1'; form.submit(); }
        });
    });

    // Editar remesa de liquidación (cascada por entidad + 4 avisos)
    const editModalEl = document.getElementById('editLiqRemittanceModal');
    const notifyModalEl = document.getElementById('notifyRemovedEntityModal');
    const editTbody = document.getElementById('edit-liq-tbody');
    const editSearch = document.getElementById('edit-liq-search');
    let currentOrderId = null;
    let currentItems = [];

    function renderEditLiq() {
        const q = (editSearch?.value || '').trim().toLowerCase();
        const filtered = currentItems.filter(b => !q || `${b.creditor_name} ${b.creditor_nif_cif} ${b.creditor_iban} ${b.amount_formatted} ${b.concept_label}`.toLowerCase().includes(q));
        if (filtered.length === 0) {
            editTbody.innerHTML = '<tr><td colspan="4" class="text-center py-4 text-muted">No se encontraron transferencias.</td></tr>';
            return;
        }
        editTbody.innerHTML = filtered.map(b => `
            <tr>
                <td>
                    <div class="fw-semibold text-dark">${escapeHtml(b.creditor_name)}</div>
                    <div class="small text-muted">
                        <span class="badge ${b.concept === 'donations' ? 'bg-primary-subtle text-primary' : 'bg-light text-secondary border'} me-1">${escapeHtml(b.concept_label)}</span>
                        NIF/CIF: ${escapeHtml(b.creditor_nif_cif)}
                        ${b.entity_tx_count > 1 ? `<span class="badge bg-warning-subtle text-warning ms-1">${b.entity_tx_count} transferencias de esta entidad</span>` : ''}
                    </div>
                </td>
                <td class="pl-tabular small"><span class="badge bg-light text-dark border px-2 py-1">${escapeHtml(b.creditor_iban)}</span></td>
                <td class="text-end fw-bold pl-tabular">${escapeHtml(b.amount_formatted)}</td>
                <td class="text-end">
                    <button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-3 btn-remove-liq-entity"
                            data-ben-id="${b.id}" data-name="${escapeHtml(b.creditor_name)}" data-count="${b.entity_tx_count}">
                        <i class="ri-delete-bin-line me-1"></i> Eliminar
                    </button>
                </td>
            </tr>
        `).join('');
    }
    editSearch?.addEventListener('input', renderEditLiq);

    document.querySelectorAll('.btn-edit-liq-remittance').forEach(btn => {
        btn.addEventListener('click', async () => {
            currentOrderId = btn.dataset.orderId;
            editSearch.value = '';
            document.getElementById('edit-liq-title').textContent = `Editar Remesa de Liquidación #${currentOrderId}`;
            editTbody.innerHTML = '<tr><td colspan="4" class="text-center py-4 text-muted">Cargando transferencias...</td></tr>';
            bootstrap.Modal.getOrCreateInstance(editModalEl).show();
            try {
                const res = await fetch(btn.dataset.fetchUrl, { headers: { 'Accept': 'application/json' } });
                const data = await res.json();
                if (!res.ok) throw new Error(data.error || 'Error cargando remesa.');
                currentItems = data.beneficiaries || [];
                document.getElementById('edit-liq-count').textContent = data.order.number_of_transactions;
                document.getElementById('edit-liq-sum').textContent = data.order.control_sum_formatted;
                renderEditLiq();
            } catch (err) {
                editTbody.innerHTML = `<tr><td colspan="4" class="text-center py-4 text-danger">${escapeHtml(err.message)}</td></tr>`;
            }
        });
    });

    editTbody?.addEventListener('click', async e => {
        const btn = e.target.closest('.btn-remove-liq-entity');
        if (!btn || !currentOrderId) return;
        const count = parseInt(btn.dataset.count || '1', 10);
        const name = btn.dataset.name;

        const ok = await showLiqConfirm({
            title: 'Eliminar entidad de la remesa',
            message: count > 1
                ? `Esta entidad tiene ${count} transferencias en la Remesa #${currentOrderId} (Donaciones y No cobrado). Al eliminar una, se eliminarán automáticamente TODAS las de ${name} y su liquidación volverá a Pendientes.`
                : `Se eliminará la transferencia de ${name} de la Remesa #${currentOrderId} y su liquidación volverá a Pendientes.`,
            detailHtml: `<div class="d-flex justify-content-between"><span class="text-muted">Entidad:</span><strong>${escapeHtml(name)}</strong></div><div class="d-flex justify-content-between mt-1"><span class="text-muted">Transferencias a retirar:</span><strong class="text-danger">${count}</strong></div>`,
            confirmText: count > 1 ? `Sí, eliminar las ${count} transferencias` : 'Sí, eliminar transferencia',
            tone: 'danger',
        });
        if (!ok) return;

        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
        try {
            const url = `{{ url('/prize-funds/remittances') }}/${currentOrderId}/beneficiaries/${btn.dataset.benId}/remove`;
            const res = await fetch(url, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json', 'Content-Type': 'application/json' },
                body: JSON.stringify({}),
            });
            const data = await res.json();
            if (!res.ok || !data.ok) throw new Error(data.error || 'No se pudo eliminar.');

            bootstrap.Modal.getOrCreateInstance(editModalEl).hide();
            const d = data.notification_draft;
            document.getElementById('liq-notify-entity-id').value = d.entity_id || '';
            document.getElementById('liq-notify-manager-user-id').value = d.manager_user_id || '';
            document.getElementById('liq-notify-observer-user-ids').value = JSON.stringify(d.observer_user_ids || []);
            document.getElementById('liq-notify-banner').innerHTML = `<i class="ri-checkbox-circle-line me-1"></i> Retirada(s) <strong>${d.removed_count} transferencia(s)</strong> de <strong>${escapeHtml(d.entity_name)}</strong>. La liquidación vuelve a estar en <strong>Pendientes</strong>.`;
            document.getElementById('liq-email-to').value = d.email_to || '';
            document.getElementById('liq-email-cc').value = d.email_cc || '';
            document.getElementById('liq-email-subject').value = d.email_subject || '';
            document.getElementById('liq-email-body').value = d.email_body || '';
            document.getElementById('liq-send-email').checked = Boolean(d.email_to);
            document.getElementById('liq-manager-title').value = d.manager_title || '';
            document.getElementById('liq-manager-message').value = d.manager_message || '';
            document.getElementById('liq-send-manager-app').checked = Boolean(d.manager_user_id);
            document.getElementById('liq-observers-count').textContent = d.observer_count || 0;
            document.getElementById('liq-observer-title').value = d.observer_title || '';
            document.getElementById('liq-observer-message').value = d.observer_message || '';
            document.getElementById('liq-send-observers-app').checked = (d.observer_count || 0) > 0;
            document.getElementById('liq-push-title').value = d.push_title || '';
            const pushInput = document.getElementById('liq-push-message');
            pushInput.value = d.push_message || '';
            document.getElementById('liq-push-counter').textContent = `${pushInput.value.length} / 220`;
            document.getElementById('liq-send-push').checked = Boolean(d.manager_user_id) || (d.observer_count || 0) > 0;

            setTimeout(() => bootstrap.Modal.getOrCreateInstance(notifyModalEl).show(), 220);
        } catch (err) {
            await showLiqConfirm({ title: 'Error', message: err.message, confirmText: 'Entendido', showCancel: false });
            btn.disabled = false;
            btn.innerHTML = '<i class="ri-delete-bin-line me-1"></i> Eliminar';
        }
    });

    document.getElementById('liq-push-message')?.addEventListener('input', e => {
        document.getElementById('liq-push-counter').textContent = `${e.target.value.length} / 220`;
    });

    document.getElementById('notify-removed-entity-form')?.addEventListener('submit', async e => {
        e.preventDefault();
        const submitBtn = document.getElementById('btn-liq-submit-notify');
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Enviando...';
        try {
            const obsIds = JSON.parse(document.getElementById('liq-notify-observer-user-ids').value || '[]');
            const res = await fetch('{{ route("prize-funds.remittance-notify-removed") }}', {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json', 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    entity_id: document.getElementById('liq-notify-entity-id').value || null,
                    email_to: document.getElementById('liq-email-to').value.trim() || null,
                    email_cc: document.getElementById('liq-email-cc').value.trim() || null,
                    email_subject: document.getElementById('liq-email-subject').value.trim(),
                    email_body: document.getElementById('liq-email-body').value.trim(),
                    send_email: document.getElementById('liq-send-email').checked,
                    send_manager_app: document.getElementById('liq-send-manager-app').checked,
                    manager_user_id: document.getElementById('liq-notify-manager-user-id').value || null,
                    manager_title: document.getElementById('liq-manager-title').value.trim() || null,
                    manager_message: document.getElementById('liq-manager-message').value.trim() || null,
                    send_observers_app: document.getElementById('liq-send-observers-app').checked,
                    observer_user_ids: obsIds,
                    observer_title: document.getElementById('liq-observer-title').value.trim() || null,
                    observer_message: document.getElementById('liq-observer-message').value.trim() || null,
                    send_push: document.getElementById('liq-send-push').checked,
                    push_title: document.getElementById('liq-push-title').value.trim() || null,
                    push_message: document.getElementById('liq-push-message').value.trim() || null,
                }),
            });
            const data = await res.json();
            if (!res.ok) throw new Error(data.message || 'Error enviando avisos.');
            window.location.href = '{{ route("prize-funds.index", ["tab" => "remittances"]) }}';
        } catch (err) {
            await showLiqConfirm({ title: 'Error al enviar', message: err.message, confirmText: 'Entendido', showCancel: false });
            submitBtn.disabled = false;
            submitBtn.innerHTML = '<i class="ri-send-plane-line me-1"></i> Enviar avisos seleccionados';
        }
    });

    document.getElementById('btn-liq-skip-notify')?.addEventListener('click', () => {
        window.location.href = '{{ route("prize-funds.index", ["tab" => "remittances"]) }}';
    });

    document.querySelectorAll('.btn-export-liq-remittance').forEach(link => {
        link.addEventListener('click', () => {
            setTimeout(() => { window.location.href = '{{ route("prize-funds.index", ["tab" => "remittances"]) }}'; }, 1200);
        });
    });

    updateLiqSelection();
});
</script>
@endsection
