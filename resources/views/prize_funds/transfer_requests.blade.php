@extends('layouts.layout')

@section('title', 'Solicitudes de Transferencia y Remesas SEPA')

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
    .pl-btn-dark {
        background-color: #212529;
        border-color: #212529;
        color: #ffffff;
        font-weight: 600;
        border-radius: 999px;
    }
    .pl-btn-dark:hover {
        background-color: #343a40;
        border-color: #343a40;
        color: #ffffff;
    }
    .pl-tabs {
        display: flex !important;
        flex-direction: row !important;
        flex-wrap: wrap;
        gap: 10px;
        background: transparent;
        padding: 0;
        margin: 0;
        list-style: none;
        border: 0;
    }
    .pl-tabs .nav-item {
        display: inline-flex;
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
        overflow: visible;
    }
    .pl-table {
        margin-bottom: 0;
    }
    .pl-table thead th {
        background: #f8f9fb;
        color: #495057;
        font-size: 0.78rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.03em;
        border-bottom: 1px solid #e6eaf0;
        padding: 0.78rem 0.85rem;
        white-space: nowrap;
        vertical-align: middle;
    }
    .pl-table tbody td {
        padding: 0.78rem 0.85rem;
        vertical-align: middle;
        border-bottom: 1px solid #f1f3f7;
        font-size: 0.88rem;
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
    /* Excel-style column filter trigger & popover */
    .excel-th {
        position: relative;
    }
    .excel-filter-btn {
        border: 1px solid #dde2ea;
        background: #ffffff;
        color: #5c6672;
        border-radius: 6px;
        padding: 2px 6px;
        font-size: 0.75rem;
        line-height: 1.2;
        display: inline-flex;
        align-items: center;
        gap: 3px;
        margin-left: 6px;
        cursor: pointer;
        transition: all 0.12s ease;
    }
    .excel-filter-btn:hover {
        border-color: #212529;
        color: #212529;
    }
    .excel-filter-btn.is-active {
        background: #e78307;
        border-color: #e78307;
        color: #ffffff;
    }
    .excel-popover {
        position: fixed;
        z-index: 1080;
        width: 280px;
        background: #ffffff;
        border: 1px solid #dee3ec;
        border-radius: 12px;
        box-shadow: 0 12px 30px rgba(17, 24, 39, 0.14);
        padding: 12px;
        display: none;
        text-transform: none;
        letter-spacing: normal;
        font-weight: 400;
        color: #212529;
    }
    .excel-popover.show {
        display: block;
    }
    .excel-popover-list {
        max-height: 210px;
        overflow-y: auto;
        border: 1px solid #eef0f4;
        border-radius: 8px;
        padding: 6px;
        background: #fafbfc;
    }
    .excel-option-item {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        padding: 4px 6px;
        border-radius: 6px;
        font-size: 0.82rem;
        cursor: pointer;
        margin-bottom: 2px;
    }
    .excel-option-item:hover {
        background: #eef2f6;
    }
    .excel-option-label {
        display: flex;
        align-items: center;
        gap: 7px;
        min-width: 0;
        flex: 1;
    }
    .excel-option-text {
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .excel-chip {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        background: #fff4e6;
        color: #b45d00;
        border: 1px solid #f7d5a8;
        border-radius: 999px;
        padding: 3px 10px;
        font-size: 0.78rem;
        font-weight: 600;
    }
    .excel-chip button {
        border: 0;
        background: transparent;
        color: #b45d00;
        padding: 0;
        line-height: 1;
        cursor: pointer;
        font-weight: 700;
    }
</style>

<div class="container-fluid">
    {{-- Cabecera --}}
    <div class="row mb-3">
        <div class="col-12">
            <div class="page-title-box d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <h4 class="page-title mb-0">Solicitudes de transferencia</h4>
                    <small class="text-muted">Bandeja global de pagos de Partilot: cobros por transferencia de usuarios y códigos de recarga a Administraciones de Lotería.</small>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <button type="button" id="btn-open-batch-modal" class="btn pl-btn-orange px-4 py-2" disabled>
                        <i class="ri-bank-card-line me-1"></i>
                        Generar remesa SEPA
                        <span id="selected-badge" class="badge bg-white text-dark rounded-pill ms-2 pl-tabular">0</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- Alertas de sesión --}}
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

    {{-- Tarjeta principal --}}
    @php
        $activeTab = in_array(request('tab'), ['pending', 'processed', 'remittances'], true)
            ? request('tab')
            : 'pending';
    @endphp
    <div class="pl-page-card p-3 p-md-4">
        {{-- Navegación de 3 secciones + resumen rápido --}}
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
            <div class="pl-tabs" id="transferTabs" role="tablist">
                <button class="nav-link {{ $activeTab === 'pending' ? 'active' : '' }}" id="tab-pending-btn" data-bs-toggle="tab" data-bs-target="#tab-pending" type="button" role="tab" aria-selected="{{ $activeTab === 'pending' ? 'true' : 'false' }}">
                    <i class="ri-time-line"></i>
                    <span>Transferencias pendientes</span>
                    <span class="pl-tab-pill pl-tabular">{{ $kpis['pending_count'] }}</span>
                </button>
                <button class="nav-link {{ $activeTab === 'processed' ? 'active' : '' }}" id="tab-processed-btn" data-bs-toggle="tab" data-bs-target="#tab-processed" type="button" role="tab" aria-selected="{{ $activeTab === 'processed' ? 'true' : 'false' }}">
                    <i class="ri-checkbox-circle-line"></i>
                    <span>Transferencias procesadas</span>
                    <span class="pl-tab-pill pl-tabular">{{ $kpis['processed_count'] }}</span>
                </button>
                <button class="nav-link {{ $activeTab === 'remittances' ? 'active' : '' }}" id="tab-remittances-btn" data-bs-toggle="tab" data-bs-target="#tab-remittances" type="button" role="tab" aria-selected="{{ $activeTab === 'remittances' ? 'true' : 'false' }}">
                    <i class="ri-file-list-3-line"></i>
                    <span>Historial de remesas</span>
                    <span class="pl-tab-pill pl-tabular">{{ $kpis['remittances_count'] }}</span>
                </button>
            </div>

            <div class="d-flex flex-wrap align-items-center gap-3">
                {{-- KPIs para la pestaña Pendientes --}}
                <div id="kpis-pending" class="d-flex flex-wrap align-items-center gap-3 {{ $activeTab === 'pending' ? '' : 'd-none' }}">
                    <div class="pl-soft-box px-3 py-2 d-flex align-items-center gap-2">
                        <span class="text-muted small">Pendiente global:</span>
                        <strong class="text-dark pl-tabular">{{ number_format($kpis['pending_amount'], 2, ',', '.') }} €</strong>
                    </div>
                    <div class="pl-soft-box px-3 py-2 d-flex align-items-center gap-2" id="selection-summary-pill">
                        <span class="text-muted small">Seleccionado:</span>
                        <strong class="text-dark pl-tabular" id="selected-amount-label">0,00 €</strong>
                    </div>
                </div>

                {{-- KPIs para Procesadas / Historial --}}
                <div id="kpis-processed" class="d-flex flex-wrap align-items-center gap-3 {{ $activeTab !== 'pending' ? '' : 'd-none' }}">
                    <div class="pl-soft-box px-3 py-2 d-flex align-items-center gap-2">
                        <span class="text-muted small">Total procesadas:</span>
                        <strong class="text-dark pl-tabular">{{ $kpis['processed_count'] }}</strong>
                    </div>
                    <div class="pl-soft-box px-3 py-2 d-flex align-items-center gap-2">
                        <span class="text-muted small">Importe global pagado:</span>
                        <strong class="text-success pl-tabular">{{ number_format($kpis['paid_amount'], 2, ',', '.') }} €</strong>
                    </div>
                </div>
            </div>
        </div>

        <div class="tab-content" id="transferTabsContent">
            {{-- ============================================================ --}}
            {{-- 1. TRANSFERENCIAS PENDIENTES                                 --}}
            {{-- ============================================================ --}}
            <div class="tab-pane fade {{ $activeTab === 'pending' ? 'show active' : '' }}" id="tab-pending" role="tabpanel">
                <div class="pl-soft-box px-3 py-2 mb-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="small text-muted">
                        <i class="ri-information-line text-warning me-1"></i>
                        Todas las entidades juntas por orden de petición.
                        <strong>Usuarios:</strong> 1 transferencia por solicitud.
                        <strong>Administraciones (códigos de recarga):</strong> se agrupan automáticamente en 1 único ingreso por Administración al generar la remesa.
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <span class="small text-muted pl-tabular" id="visible-rows-counter">
                            Mostrando {{ count($pendingRows) }} de {{ count($pendingRows) }}
                        </span>
                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3 d-none" id="btn-clear-all-filters">
                            <i class="ri-filter-off-line me-1"></i> Limpiar filtros
                        </button>
                    </div>
                </div>

                {{-- Chips de filtros activos --}}
                <div id="active-filter-chips" class="d-flex flex-wrap gap-2 mb-3 d-none"></div>

                <div class="pl-table-wrap">
                    <div class="table-responsive">
                        <table class="table pl-table align-middle" id="pending-transfers-table">
                            <thead>
                                <tr>
                                    <th style="width: 40px;" class="text-center">
                                        <input type="checkbox" class="form-check-input" id="check-all-visible" title="Seleccionar todas las visibles">
                                    </th>
                                    <th>ID Orden</th>
                                    <th class="excel-th" data-col="issuer" data-type="text" data-label="ID Emisor">
                                        <span>ID Emisor</span>
                                        <button type="button" class="excel-filter-btn" data-filter-trigger="issuer" title="Filtrar u ordenar ID Emisor">
                                            <i class="ri-filter-3-line"></i><span class="sort-indicator"></span>
                                        </button>
                                    </th>
                                    <th class="excel-th" data-col="beneficiary" data-type="text" data-label="Beneficiario">
                                        <span>Beneficiario</span>
                                        <button type="button" class="excel-filter-btn" data-filter-trigger="beneficiary" title="Filtrar u ordenar Beneficiario">
                                            <i class="ri-filter-3-line"></i><span class="sort-indicator"></span>
                                        </button>
                                    </th>
                                    <th>Cuenta (últ. 4)</th>
                                    <th class="excel-th text-end" data-col="amount" data-type="number" data-label="Importe">
                                        <span>Importe</span>
                                        <button type="button" class="excel-filter-btn" data-filter-trigger="amount" title="Filtrar u ordenar Importe">
                                            <i class="ri-filter-3-line"></i><span class="sort-indicator"></span>
                                        </button>
                                    </th>
                                    <th class="excel-th" data-col="date" data-type="date" data-label="Fecha petición">
                                        <span>Fecha petición</span>
                                        <button type="button" class="excel-filter-btn" data-filter-trigger="date" title="Filtrar u ordenar Fecha">
                                            <i class="ri-filter-3-line"></i><span class="sort-indicator"></span>
                                        </button>
                                    </th>
                                    <th>Estado</th>
                                </tr>
                            </thead>
                            <tbody id="pending-tbody">
                                @forelse($pendingRows as $row)
                                    @php
                                        $amountFormatted = number_format($row['amount'], 2, ',', '.').' €';
                                    @endphp
                                    <tr class="pending-row"
                                        data-row-key="{{ $row['row_key'] }}"
                                        data-type="{{ $row['type'] }}"
                                        data-has-iban="{{ $row['has_iban'] ? '1' : '0' }}"
                                        data-issuer="{{ $row['issuer_id'] }}"
                                        data-beneficiary="{{ $row['beneficiary_name'] }}"
                                        data-amount="{{ number_format($row['amount'], 2, '.', '') }}"
                                        data-amount-label="{{ $amountFormatted }}"
                                        data-date="{{ $row['date_day'] }}"
                                        data-date-iso="{{ $row['date_iso'] }}">
                                        <td class="text-center">
                                            <input type="checkbox"
                                                   class="form-check-input row-selector"
                                                   value="{{ $row['row_key'] }}"
                                                   data-amount="{{ number_format($row['amount'], 2, '.', '') }}"
                                                   data-type="{{ $row['type'] }}"
                                                   data-beneficiary="{{ $row['beneficiary_name'] }}"
                                                   @checked($row['has_iban'])
                                                   @disabled(!$row['has_iban'])
                                                   title="{{ $row['has_iban'] ? 'Incluir en remesa SEPA' : 'Falta IBAN en la ficha de la Administración' }}">
                                        </td>
                                        <td>
                                            <div class="fw-bold text-dark pl-tabular">{{ $row['order_code'] }}</div>
                                            <span class="badge {{ $row['type'] === 'admin_code' ? 'bg-info-subtle text-info' : 'bg-light text-secondary border' }} fw-normal" style="font-size: 0.72rem;">
                                                {{ $row['type_label'] }}
                                            </span>
                                        </td>
                                        <td>
                                            <span class="badge bg-light text-dark border pl-tabular fw-semibold">{{ $row['issuer_id'] }}</span>
                                        </td>
                                        <td>
                                            <div class="fw-semibold text-dark">{{ $row['beneficiary_name'] }}</div>
                                            <div class="small text-muted">
                                                <span>NIF/CIF: {{ $row['beneficiary_nif'] }}</span>
                                                <span class="mx-1">·</span>
                                                <span>{{ $row['beneficiary_email'] }}</span>
                                            </div>
                                        </td>
                                        <td class="pl-tabular">
                                            @if($row['iban_last4'])
                                                <span class="badge bg-light text-dark border px-2 py-1">•••• {{ $row['iban_last4'] }}</span>
                                            @else
                                                <span class="badge bg-danger-subtle text-danger">Sin IBAN</span>
                                            @endif
                                        </td>
                                        <td class="text-end fw-bold text-dark pl-tabular">
                                            {{ $amountFormatted }}
                                        </td>
                                        <td class="text-muted small pl-tabular">
                                            {{ $row['date_label'] }}
                                        </td>
                                        <td>
                                            <span class="badge {{ $row['status_badge'] }} rounded-pill px-2 py-1 fw-semibold">
                                                {{ $row['status_label'] }}
                                            </span>
                                        </td>
                                    </tr>
                                @empty
                                    <tr id="empty-pending-row">
                                        <td colspan="8" class="text-center py-5 text-muted">
                                            <i class="ri-checkbox-circle-line fs-2 d-block mb-2 text-success"></i>
                                            No hay transferencias ni códigos de recarga pendientes de remesa.
                                        </td>
                                    </tr>
                                @endforelse
                                <tr id="no-filter-matches-row" class="d-none">
                                    <td colspan="8" class="text-center py-4 text-muted">
                                        <i class="ri-filter-off-line fs-3 d-block mb-1"></i>
                                        Ninguna solicitud coincide con los filtros seleccionados.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            {{-- ============================================================ --}}
            {{-- 2. TRANSFERENCIAS PROCESADAS                                 --}}
            {{-- ============================================================ --}}
            <div class="tab-pane fade {{ $activeTab === 'processed' ? 'show active' : '' }}" id="tab-processed" role="tabpanel">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div class="small text-muted">
                        Solicitudes ya incluidas en una remesa SEPA o marcadas como pagadas. Estas órdenes no suman en el contador de pendientes del menú.
                    </div>
                    <div style="min-width: 260px;">
                        <input type="text" id="processed-search" class="form-control form-control-sm rounded-pill px-3" placeholder="Buscar por ID, beneficiario, NIF o remesa...">
                    </div>
                </div>

                <div class="pl-table-wrap">
                    <div class="table-responsive">
                        <table class="table pl-table align-middle" id="processed-transfers-table">
                            <thead>
                                <tr>
                                    <th>ID Orden</th>
                                    <th>ID Emisor</th>
                                    <th>Beneficiario</th>
                                    <th>Cuenta (últ. 4)</th>
                                    <th class="text-end">Importe</th>
                                    <th>Fecha petición</th>
                                    <th>Fecha remesa</th>
                                    <th>Remesa SEPA</th>
                                    <th>Estado</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($processedRows as $prow)
                                    <tr class="processed-row">
                                        <td>
                                            <div class="fw-bold text-dark pl-tabular">{{ $prow['order_code'] }}</div>
                                            <span class="badge bg-light text-secondary border fw-normal" style="font-size: 0.72rem;">
                                                {{ $prow['type_label'] }}
                                            </span>
                                        </td>
                                        <td>
                                            <span class="badge bg-light text-dark border pl-tabular fw-semibold">{{ $prow['issuer_id'] }}</span>
                                        </td>
                                        <td>
                                            <div class="fw-semibold text-dark">{{ $prow['beneficiary_name'] }}</div>
                                            <div class="small text-muted">
                                                <span>NIF/CIF: {{ $prow['beneficiary_nif'] }}</span>
                                                <span class="mx-1">·</span>
                                                <span>{{ $prow['beneficiary_email'] }}</span>
                                            </div>
                                        </td>
                                        <td class="pl-tabular">
                                            @if($prow['iban_last4'])
                                                <span class="badge bg-light text-dark border px-2 py-1">•••• {{ $prow['iban_last4'] }}</span>
                                            @else
                                                <span class="text-muted">—</span>
                                            @endif
                                        </td>
                                        <td class="text-end fw-bold text-dark pl-tabular">
                                            {{ number_format($prow['amount'], 2, ',', '.') }} €
                                        </td>
                                        <td class="text-muted small pl-tabular">
                                            {{ $prow['date_label'] }}
                                        </td>
                                        <td class="text-dark small pl-tabular fw-semibold">
                                            {{ $prow['sepa_generated_label'] ?? '—' }}
                                        </td>
                                        <td>
                                            @if($prow['sepa_order_id'])
                                                <span class="badge bg-dark text-white rounded-pill px-2 py-1 pl-tabular">
                                                    Remesa #{{ $prow['sepa_order_id'] }}
                                                </span>
                                            @else
                                                <span class="text-muted small">—</span>
                                            @endif
                                        </td>
                                        <td>
                                            <span class="badge {{ $prow['status_badge'] }} rounded-pill px-2 py-1">
                                                {{ $prow['status_label'] }}
                                            </span>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="9" class="text-center py-5 text-muted">
                                            Aún no hay transferencias procesadas.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                {{-- Subsección: Órdenes eliminadas durante la edición de remesas --}}
                <div class="mt-4 pt-3 border-top">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <div class="d-flex align-items-center gap-2">
                            <h6 class="fw-bold text-dark mb-0">
                                <i class="ri-history-line text-danger me-1"></i>
                                Órdenes eliminadas en edición de remesas
                            </h6>
                            <span class="badge bg-danger-subtle text-danger rounded-pill pl-tabular">{{ $kpis['removed_count'] }}</span>
                        </div>
                        <small class="text-muted">Registro histórico de transferencias retiradas de una remesa (no se pierden y quedan localizables).</small>
                    </div>

                    <div class="pl-table-wrap">
                        <div class="table-responsive">
                            <table class="table pl-table align-middle" id="removed-transfers-table">
                                <thead>
                                    <tr>
                                        <th>ID Orden</th>
                                        <th>ID Emisor</th>
                                        <th>Beneficiario</th>
                                        <th>Cuenta (últ. 4)</th>
                                        <th class="text-end">Importe</th>
                                        <th>Remesa origen</th>
                                        <th>Fecha eliminación</th>
                                        <th>Resolución</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($removedRows as $rrow)
                                        <tr class="removed-row">
                                            <td>
                                                <div class="fw-bold text-dark pl-tabular">{{ $rrow['order_code'] }}</div>
                                                <span class="badge bg-light text-secondary border fw-normal" style="font-size: 0.72rem;">
                                                    {{ $rrow['type_label'] }}
                                                </span>
                                            </td>
                                            <td>
                                                <span class="badge bg-light text-dark border pl-tabular fw-semibold">{{ $rrow['issuer_id'] }}</span>
                                            </td>
                                            <td>
                                                <div class="fw-semibold text-dark">{{ $rrow['beneficiary_name'] }}</div>
                                                <div class="small text-muted">
                                                    <span>NIF/CIF: {{ $rrow['beneficiary_nif'] }}</span>
                                                    <span class="mx-1">·</span>
                                                    <span>{{ $rrow['beneficiary_email'] }}</span>
                                                </div>
                                            </td>
                                            <td class="pl-tabular">
                                                @if($rrow['iban_last4'])
                                                    <span class="badge bg-light text-dark border px-2 py-1">•••• {{ $rrow['iban_last4'] }}</span>
                                                @else
                                                    <span class="text-muted">—</span>
                                                @endif
                                            </td>
                                            <td class="text-end fw-bold text-dark pl-tabular">
                                                {{ number_format($rrow['amount'], 2, ',', '.') }} €
                                            </td>
                                            <td>
                                                <span class="badge bg-light text-dark border rounded-pill px-2 py-1 pl-tabular">
                                                    Remesa #{{ $rrow['sepa_order_id'] }}
                                                </span>
                                            </td>
                                            <td class="text-muted small pl-tabular">
                                                {{ $rrow['removed_at_label'] }}
                                            </td>
                                            <td>
                                                <span class="badge bg-danger-subtle text-danger rounded-pill px-2 py-1">
                                                    {{ $rrow['resolution_label'] }}
                                                </span>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="8" class="text-center py-4 text-muted small">
                                                No se ha eliminado ninguna transferencia en la edición de remesas.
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
            {{-- 3. HISTORIAL DE REMESAS GENERADAS                            --}}
            {{-- ============================================================ --}}
            <div class="tab-pane fade {{ $activeTab === 'remittances' ? 'show active' : '' }}" id="tab-remittances" role="tabpanel">
                <div class="small text-muted mb-3">
                    Registro de remesas XML SEPA (ISO 20022 pain.001). Puedes exportar el archivo para el banco, editarlo si el banco rechaza alguna transferencia o marcar la remesa como pagada una vez aceptada.
                </div>

                <div class="pl-table-wrap">
                    <div class="table-responsive">
                        <table class="table pl-table align-middle" id="remittances-history-table">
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
                                    <tr data-remittance-row="{{ $order->id }}">
                                        <td>
                                            <div class="fw-bold text-dark pl-tabular">Remesa #{{ $order->id }}</div>
                                            <div class="small text-muted pl-tabular">{{ $order->message_id }}</div>
                                        </td>
                                        <td class="text-center pl-tabular">
                                            <span class="badge bg-light text-dark border px-2 py-1 remittance-tx-count">{{ $txCount }}</span>
                                        </td>
                                        <td class="text-end fw-bold text-dark pl-tabular remittance-control-sum">
                                            {{ number_format((float) $order->control_sum, 2, ',', '.') }} €
                                        </td>
                                        <td class="small text-muted pl-tabular">
                                            {{ optional($order->created_at)->format('d/m/Y H:i') }}
                                        </td>
                                        <td class="small pl-tabular">
                                            @if($order->last_edited_at)
                                                <span class="text-dark fw-semibold">{{ $order->last_edited_at->format('d/m/Y H:i') }}</span>
                                            @else
                                                <span class="text-muted">Sin editar</span>
                                            @endif
                                        </td>
                                        <td class="small pl-tabular remittance-exported-cell">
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
                                                       class="btn btn-sm pl-btn-orange px-3 btn-export-remittance"
                                                       data-order-id="{{ $order->id }}">
                                                        <i class="ri-download-2-line me-1"></i> Exportar
                                                    </a>
                                                @endif

                                                @if($isPaid)
                                                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" disabled title="Remesa ya pagada: edición bloqueada">
                                                        <i class="ri-lock-line me-1"></i> Pagada
                                                    </button>
                                                @else
                                                    <button type="button"
                                                            class="btn btn-sm btn-outline-dark rounded-pill px-3 btn-edit-remittance"
                                                            data-order-id="{{ $order->id }}"
                                                            data-fetch-url="{{ route('transfer-requests.remittance-beneficiaries', $order->id) }}">
                                                        <i class="ri-edit-line me-1"></i> Editar
                                                    </button>
                                                    @if($txCount > 0)
                                                        <form method="POST" action="{{ route('transfer-requests.remittance-mark-paid', $order->id) }}" class="d-inline form-mark-remittance-paid" data-order-id="{{ $order->id }}" data-tx-count="{{ $txCount }}" data-sum="{{ number_format((float) $order->control_sum, 2, ',', '.') }} €">
                                                            @csrf
                                                            <button type="submit" class="btn btn-sm btn-outline-success rounded-pill px-3" title="Marcar remesa como pagada por el banco">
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
                                            Todavía no se ha generado ninguna remesa SEPA.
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

{{-- Popover flotante estilo Excel (reutilizado para todas las columnas filtrables) --}}
<div id="excel-filter-popover" class="excel-popover" role="dialog" aria-label="Filtro de columna">
    <div class="d-flex justify-content-between align-items-center mb-2">
        <strong class="small text-dark" id="excel-popover-title">Filtrar columna</strong>
        <button type="button" class="btn-close btn-close-sm" id="excel-popover-close" aria-label="Cerrar" style="font-size: 0.7rem;"></button>
    </div>

    <div class="d-flex gap-1 mb-2">
        <button type="button" class="btn btn-sm btn-light border flex-fill text-start" id="excel-sort-asc" style="font-size: 0.76rem;">
            <i class="ri-sort-asc me-1"></i> Ascendente
        </button>
        <button type="button" class="btn btn-sm btn-light border flex-fill text-start" id="excel-sort-desc" style="font-size: 0.76rem;">
            <i class="ri-sort-desc me-1"></i> Descendente
        </button>
    </div>

    <div class="mb-2">
        <input type="text" class="form-control form-control-sm" id="excel-popover-search" placeholder="Buscar opción...">
    </div>

    <div class="d-flex justify-content-between align-items-center mb-1 px-1">
        <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" id="excel-select-all" style="font-size: 0.76rem;">Seleccionar todo</button>
        <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none text-muted" id="excel-select-none" style="font-size: 0.76rem;">Ninguno</button>
    </div>

    <div class="excel-popover-list mb-2" id="excel-popover-options"></div>

    <div class="d-flex justify-content-between gap-2">
        <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" id="excel-clear-col">Limpiar</button>
        <button type="button" class="btn btn-sm pl-btn-orange px-3" id="excel-apply-col">Aplicar</button>
    </div>
</div>

{{-- Modal para confirmar y generar la remesa SEPA global --}}
<div class="modal fade" id="generateBatchModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow" style="border-radius: 16px;">
            <form method="POST" action="{{ route('transfer-requests.generate-batch') }}" id="generate-batch-form">
                @csrf
                <div id="batch-hidden-keys"></div>

                <div class="modal-header border-bottom-0 pb-1">
                    <div>
                        <h5 class="modal-title fw-bold mb-0">Generar remesa SEPA</h5>
                        <small class="text-muted">Se creará una única remesa bancaria con las solicitudes seleccionadas.</small>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>

                <div class="modal-body pt-2">
                    <div class="pl-soft-box p-3 mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="small text-muted">Solicitudes seleccionadas</span>
                            <strong class="pl-tabular" id="modal-selected-count">0</strong>
                        </div>
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="small text-muted">Transferencias resultantes en XML</span>
                            <strong class="pl-tabular text-dark" id="modal-effective-transfers">0</strong>
                        </div>
                        <div class="d-flex justify-content-between align-items-center pt-2 mt-2 border-top">
                            <span class="fw-semibold text-dark">Importe total remesa</span>
                            <strong class="fs-5 text-dark pl-tabular" id="modal-total-amount">0,00 €</strong>
                        </div>
                        <div class="small text-muted mt-2" id="modal-grouping-hint"></div>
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
                            <input type="text" name="debtor_iban" class="form-control form-control-sm pl-tabular" value="{{ old('debtor_iban', $debtorDefaults['iban']) }}" placeholder="ES00..." required>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Dirección ordenante</label>
                            <input type="text" name="debtor_address" class="form-control form-control-sm" value="{{ old('debtor_address', $debtorDefaults['address']) }}">
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Notas internas (opcional)</label>
                            <textarea name="notes" rows="2" class="form-control form-control-sm" placeholder="Ej. Remesa semanal martes"></textarea>
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-top-0 pt-0">
                    <button type="button" class="btn btn-outline-secondary rounded-pill px-3" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn pl-btn-orange px-4">
                        <i class="ri-check-line me-1"></i> Crear remesa SEPA
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Modal 2: Editar remesa SEPA (buscar por cuenta, cantidad o beneficiario y eliminar transferencias rechazadas) --}}
<div class="modal fade" id="editRemittanceModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow" style="border-radius: 16px;">
            <div class="modal-header border-bottom pb-3">
                <div>
                    <h5 class="modal-title fw-bold mb-0" id="edit-remittance-title">Editar remesa SEPA</h5>
                    <small class="text-muted" id="edit-remittance-subtitle">Busca por número de cuenta (IBAN), importe o beneficiario para eliminar la transferencia rechazada por el banco.</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div class="d-flex align-items-center gap-2">
                        <span class="pl-soft-box px-3 py-1 small">
                            Transferencias: <strong id="edit-remittance-count" class="pl-tabular">0</strong>
                        </span>
                        <span class="pl-soft-box px-3 py-1 small">
                            Total remesa: <strong id="edit-remittance-sum" class="pl-tabular">0,00 €</strong>
                        </span>
                    </div>
                    <div style="min-width: 320px; flex: 1; max-width: 440px;">
                        <input type="text" id="edit-remittance-search" class="form-control form-control-sm rounded-pill px-3" placeholder="Buscar por IBAN / cuenta, importe o beneficiario...">
                    </div>
                </div>

                <div class="pl-table-wrap">
                    <div class="table-responsive">
                        <table class="table pl-table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Beneficiario</th>
                                    <th>Cuenta IBAN</th>
                                    <th class="text-end">Importe</th>
                                    <th class="text-end">Acción</th>
                                </tr>
                            </thead>
                            <tbody id="edit-remittance-tbody">
                                <tr>
                                    <td colspan="4" class="text-center py-4 text-muted">Cargando transferencias...</td>
                                </tr>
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

{{-- Modal 3: Aviso al usuario / Administración tras eliminar su transferencia de la remesa --}}
<div class="modal fade" id="notifyRemovedModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow" style="border-radius: 16px;">
            <form id="notify-removed-form">
                <input type="hidden" id="notify-recipient-user-id">
                <input type="hidden" id="notify-collection-id">

                <div class="modal-header border-bottom pb-3">
                    <div>
                        <h5 class="modal-title fw-bold mb-0">
                            <i class="ri-mail-send-line text-warning me-1"></i>
                            Revisar y enviar avisos de incidencia
                        </h5>
                        <small class="text-muted" id="notify-removed-subtitle">Revisa o edita los mensajes que se enviarán por correo electrónico, bandeja interna de la App y notificación push.</small>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>

                <div class="modal-body">
                    <div class="alert alert-success border-0 rounded-3 py-2 px-3 small mb-3" id="notify-restored-banner">
                        <i class="ri-checkbox-circle-line me-1"></i>
                        Transferencia eliminada de la remesa, totales recalculados y participaciones restauradas correctamente.
                    </div>

                    <div class="row g-3">
                        {{-- 1. Correo electrónico --}}
                        <div class="col-12">
                            <div class="pl-soft-box p-3">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="fw-bold text-dark small">
                                        <i class="ri-mail-line text-warning me-1"></i>
                                        1. Correo electrónico (incluye participaciones afectadas)
                                    </span>
                                    <div class="form-check form-switch m-0">
                                        <input class="form-check-input" type="checkbox" id="notify-send-email" checked>
                                        <label class="form-check-label small fw-semibold" for="notify-send-email">Enviar email</label>
                                    </div>
                                </div>
                                <div class="row g-2">
                                    <div class="col-md-5">
                                        <label class="form-label small text-muted mb-1">Destinatario</label>
                                        <input type="email" id="notify-email" class="form-control form-control-sm bg-white" placeholder="correo@ejemplo.com">
                                    </div>
                                    <div class="col-md-7">
                                        <label class="form-label small text-muted mb-1">Asunto *</label>
                                        <input type="text" id="notify-subject" class="form-control form-control-sm bg-white" required>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label small text-muted mb-1">Cuerpo del email *</label>
                                        <textarea id="notify-body" rows="6" class="form-control form-control-sm bg-white" required></textarea>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {{-- 2. Notificación interna en la App (Bandeja) --}}
                        <div class="col-lg-7" id="notify-in-app-wrapper">
                            <div class="pl-soft-box p-3 h-100">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="fw-bold text-dark small">
                                        <i class="ri-notification-3-line text-warning me-1"></i>
                                        2. Notificación interna en la App (con participaciones)
                                    </span>
                                    <div class="form-check form-switch m-0">
                                        <input class="form-check-input" type="checkbox" id="notify-send-in-app" checked>
                                        <label class="form-check-label small fw-semibold" for="notify-send-in-app">Enviar a bandeja App</label>
                                    </div>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label small text-muted mb-1">Título en la App</label>
                                    <input type="text" id="notify-in-app-title" class="form-control form-control-sm bg-white">
                                </div>
                                <div>
                                    <label class="form-label small text-muted mb-1">Mensaje interno en la App</label>
                                    <textarea id="notify-in-app-message" rows="5" class="form-control form-control-sm bg-white"></textarea>
                                </div>
                            </div>
                        </div>

                        {{-- 3. Notificación Push (Móvil) --}}
                        <div class="col-lg-5" id="notify-push-wrapper">
                            <div class="pl-soft-box p-3 h-100">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="fw-bold text-dark small">
                                        <i class="ri-smartphone-line text-warning me-1"></i>
                                        3. Notificación Push (corta móvil)
                                    </span>
                                    <div class="form-check form-switch m-0">
                                        <input class="form-check-input" type="checkbox" id="notify-send-push" checked>
                                        <label class="form-check-label small fw-semibold" for="notify-send-push">Enviar Push</label>
                                    </div>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label small text-muted mb-1">Título Push</label>
                                    <input type="text" id="notify-push-title" class="form-control form-control-sm bg-white">
                                </div>
                                <div>
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <label class="form-label small text-muted mb-0">Texto breve Push (sin listado)</label>
                                        <small class="text-muted pl-tabular" id="notify-push-char-count">0 / 220</small>
                                    </div>
                                    <textarea id="notify-push-message" rows="5" maxlength="220" class="form-control form-control-sm bg-white"></textarea>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-top-0">
                    <button type="button" class="btn btn-outline-secondary rounded-pill px-3" id="btn-skip-notify">Cerrar sin enviar aviso</button>
                    <button type="submit" class="btn pl-btn-orange px-4" id="btn-submit-notify">
                        <i class="ri-send-plane-line me-1"></i> Enviar avisos seleccionados
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Modal 4: Confirmación / Aviso personalizado estética Partilot (sustituye confirm/alert nativos) --}}
<div class="modal fade" id="partilotConfirmModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static" style="z-index: 1070;">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 460px;">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 18px; overflow: hidden;">
            <div class="modal-body p-4 text-center">
                <div id="pl-confirm-icon-wrap" class="mx-auto mb-3 d-flex align-items-center justify-content-center" style="width: 56px; height: 56px; border-radius: 16px; background: #fff4e6; color: #e78307; font-size: 1.6rem;">
                    <i id="pl-confirm-icon" class="ri-error-warning-line"></i>
                </div>
                <h5 class="fw-bold text-dark mb-2" id="pl-confirm-title">Confirmar acción</h5>
                <p class="text-muted small mb-3" id="pl-confirm-message" style="line-height: 1.5;"></p>
                <div id="pl-confirm-detail" class="pl-soft-box px-3 py-2 small text-start mb-4 d-none"></div>
                <div class="d-flex justify-content-center gap-2">
                    <button type="button" class="btn btn-outline-secondary rounded-pill px-4" id="pl-confirm-cancel" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn pl-btn-orange px-4" id="pl-confirm-ok">Confirmar</button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const tbody = document.getElementById('pending-tbody');
    const allRows = Array.from(document.querySelectorAll('#pending-tbody tr.pending-row'));
    const noMatchRow = document.getElementById('no-filter-matches-row');
    const checkAllVisible = document.getElementById('check-all-visible');
    const btnOpenModal = document.getElementById('btn-open-batch-modal');
    const selectedBadge = document.getElementById('selected-badge');
    const selectedAmountLabel = document.getElementById('selected-amount-label');
    const visibleCounter = document.getElementById('visible-rows-counter');
    const chipsContainer = document.getElementById('active-filter-chips');
    const btnClearAll = document.getElementById('btn-clear-all-filters');

    const popover = document.getElementById('excel-filter-popover');
    const popoverTitle = document.getElementById('excel-popover-title');
    const popoverSearch = document.getElementById('excel-popover-search');
    const popoverOptions = document.getElementById('excel-popover-options');
    const btnSortAsc = document.getElementById('excel-sort-asc');
    const btnSortDesc = document.getElementById('excel-sort-desc');
    const btnSelectAll = document.getElementById('excel-select-all');
    const btnSelectNone = document.getElementById('excel-select-none');
    const btnClearCol = document.getElementById('excel-clear-col');
    const btnApplyCol = document.getElementById('excel-apply-col');
    const btnClosePopover = document.getElementById('excel-popover-close');

    const colMeta = {
        issuer: { label: 'ID Emisor', type: 'text' },
        beneficiary: { label: 'Beneficiario', type: 'text' },
        amount: { label: 'Importe', type: 'number' },
        date: { label: 'Fecha petición', type: 'date' },
    };

    // Estado de filtros activos: { colName: Set<string> } (si no existe la clave, sin filtro)
    const activeFilters = {};
    // Estado de ordenación: { col: string|null, dir: 'asc'|'desc'|null }
    const sortState = { col: null, dir: null };
    let currentPopoverCol = null;

    function formatEur(val) {
        return val.toLocaleString('es-ES', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €';
    }

    function getRowValue(row, col) {
        if (col === 'amount') return row.dataset.amountLabel || '';
        return row.dataset[col] || '';
    }

    function getRowSortValue(row, col) {
        if (col === 'amount') return parseFloat(row.dataset.amount || '0');
        if (col === 'date') return row.dataset.dateIso || '';
        return (row.dataset[col] || '').toLowerCase();
    }

    function applyFiltersAndSort() {
        // 1. Filtrar
        let visibleCount = 0;
        allRows.forEach(row => {
            let visible = true;
            for (const [col, allowedSet] of Object.entries(activeFilters)) {
                const val = getRowValue(row, col);
                if (!allowedSet.has(val)) {
                    visible = false;
                    break;
                }
            }
            row.classList.toggle('d-none', !visible);
            if (visible) visibleCount++;
        });

        // 2. Ordenar
        if (sortState.col && sortState.dir) {
            const col = sortState.col;
            const mult = sortState.dir === 'asc' ? 1 : -1;
            const sorted = [...allRows].sort((a, b) => {
                const va = getRowSortValue(a, col);
                const vb = getRowSortValue(b, col);
                if (typeof va === 'number' && typeof vb === 'number') {
                    return (va - vb) * mult;
                }
                return String(va).localeCompare(String(vb), 'es', { numeric: true }) * mult;
            });
            sorted.forEach(r => tbody.insertBefore(r, noMatchRow));
        }

        if (noMatchRow) {
            noMatchRow.classList.toggle('d-none', !(allRows.length > 0 && visibleCount === 0));
        }

        if (visibleCounter) {
            visibleCounter.textContent = `Mostrando ${visibleCount} de ${allRows.length}`;
        }

        updateFilterHeaderUI();
        updateChipsUI();
        updateSelectionSummary();
    }

    function updateFilterHeaderUI() {
        document.querySelectorAll('.excel-filter-btn').forEach(btn => {
            const col = btn.dataset.filterTrigger;
            const isFiltered = Boolean(activeFilters[col]);
            const isSorted = sortState.col === col && Boolean(sortState.dir);
            btn.classList.toggle('is-active', isFiltered || isSorted);
            const indicator = btn.querySelector('.sort-indicator');
            if (indicator) {
                if (isSorted) {
                    indicator.textContent = sortState.dir === 'asc' ? '↑' : '↓';
                } else {
                    indicator.textContent = '';
                }
            }
        });
    }

    function updateChipsUI() {
        chipsContainer.innerHTML = '';
        const filterCols = Object.keys(activeFilters);
        const hasAny = filterCols.length > 0 || Boolean(sortState.col);

        chipsContainer.classList.toggle('d-none', !hasAny);
        btnClearAll.classList.toggle('d-none', !hasAny);

        filterCols.forEach(col => {
            const values = Array.from(activeFilters[col]);
            const preview = values.length <= 2 ? values.join(', ') : `${values.length} valores`;
            const chip = document.createElement('span');
            chip.className = 'excel-chip';
            chip.innerHTML = `<span>${colMeta[col].label}: ${preview}</span><button type="button" title="Quitar filtro">&times;</button>`;
            chip.querySelector('button').addEventListener('click', () => {
                delete activeFilters[col];
                applyFiltersAndSort();
            });
            chipsContainer.appendChild(chip);
        });

        if (sortState.col && sortState.dir) {
            const chip = document.createElement('span');
            chip.className = 'excel-chip';
            const dirText = sortState.dir === 'asc' ? 'Ascendente ↑' : 'Descendente ↓';
            chip.innerHTML = `<span>Orden: ${colMeta[sortState.col].label} (${dirText})</span><button type="button" title="Quitar orden">&times;</button>`;
            chip.querySelector('button').addEventListener('click', () => {
                sortState.col = null;
                sortState.dir = null;
                applyFiltersAndSort();
            });
            chipsContainer.appendChild(chip);
        }
    }

    function openPopoverForColumn(col, anchorEl) {
        currentPopoverCol = col;
        popoverTitle.textContent = colMeta[col].label;
        popoverSearch.value = '';

        // Obtener únicamente los valores que existen en la tabla (respetando filtros de OTRAS columnas)
        const valueCounts = new Map();
        allRows.forEach(row => {
            let matchesOtherFilters = true;
            for (const [otherCol, allowedSet] of Object.entries(activeFilters)) {
                if (otherCol === col) continue;
                if (!allowedSet.has(getRowValue(row, otherCol))) {
                    matchesOtherFilters = false;
                    break;
                }
            }
            if (!matchesOtherFilters) return;
            const val = getRowValue(row, col);
            valueCounts.set(val, (valueCounts.get(val) || 0) + 1);
        });

        const uniqueValues = Array.from(valueCounts.keys()).sort((a, b) => {
            if (col === 'amount') {
                const na = parseFloat(a.replace(/\./g, '').replace(',', '.'));
                const nb = parseFloat(b.replace(/\./g, '').replace(',', '.'));
                return na - nb;
            }
            return a.localeCompare(b, 'es', { numeric: true });
        });

        const currentAllowed = activeFilters[col] || null;
        popoverOptions.innerHTML = '';

        if (uniqueValues.length === 0) {
            popoverOptions.innerHTML = '<div class="text-muted small text-center py-2">Sin opciones disponibles</div>';
        } else {
            uniqueValues.forEach((val, idx) => {
                const checked = currentAllowed ? currentAllowed.has(val) : true;
                const item = document.createElement('label');
                item.className = 'excel-option-item';
                item.dataset.optionText = val.toLowerCase();
                item.innerHTML = `
                    <span class="excel-option-label">
                        <input type="checkbox" class="form-check-input m-0 excel-opt-cb" value="${val.replace(/"/g, '&quot;')}" ${checked ? 'checked' : ''}>
                        <span class="excel-option-text" title="${val.replace(/"/g, '&quot;')}">${val}</span>
                    </span>
                    <span class="badge bg-light text-muted border pl-tabular">${valueCounts.get(val)}</span>
                `;
                popoverOptions.appendChild(item);
            });
        }

        // Posicionar popover junto al botón de la columna
        const rect = anchorEl.getBoundingClientRect();
        const popWidth = 280;
        let left = rect.left;
        if (left + popWidth > window.innerWidth - 16) {
            left = window.innerWidth - popWidth - 16;
        }
        popover.style.top = `${rect.bottom + 6}px`;
        popover.style.left = `${Math.max(12, left)}px`;
        popover.classList.add('show');
        popoverSearch.focus();
    }

    function closePopover() {
        popover.classList.remove('show');
        currentPopoverCol = null;
    }

    document.querySelectorAll('.excel-filter-btn').forEach(btn => {
        btn.addEventListener('click', (e) => {
            e.stopPropagation();
            const col = btn.dataset.filterTrigger;
            if (currentPopoverCol === col && popover.classList.contains('show')) {
                closePopover();
            } else {
                openPopoverForColumn(col, btn);
            }
        });
    });

    popoverSearch.addEventListener('input', () => {
        const q = popoverSearch.value.trim().toLowerCase();
        popoverOptions.querySelectorAll('.excel-option-item').forEach(item => {
            item.style.display = item.dataset.optionText.includes(q) ? 'flex' : 'none';
        });
    });

    btnSelectAll.addEventListener('click', () => {
        popoverOptions.querySelectorAll('.excel-option-item').forEach(item => {
            if (item.style.display !== 'none') {
                item.querySelector('.excel-opt-cb').checked = true;
            }
        });
    });

    btnSelectNone.addEventListener('click', () => {
        popoverOptions.querySelectorAll('.excel-option-item').forEach(item => {
            if (item.style.display !== 'none') {
                item.querySelector('.excel-opt-cb').checked = false;
            }
        });
    });

    btnSortAsc.addEventListener('click', () => {
        if (!currentPopoverCol) return;
        sortState.col = currentPopoverCol;
        sortState.dir = 'asc';
        applyFiltersAndSort();
        closePopover();
    });

    btnSortDesc.addEventListener('click', () => {
        if (!currentPopoverCol) return;
        sortState.col = currentPopoverCol;
        sortState.dir = 'desc';
        applyFiltersAndSort();
        closePopover();
    });

    btnApplyCol.addEventListener('click', () => {
        if (!currentPopoverCol) return;
        const cbs = Array.from(popoverOptions.querySelectorAll('.excel-opt-cb'));
        const checkedVals = cbs.filter(cb => cb.checked).map(cb => cb.value);
        if (checkedVals.length === cbs.length) {
            delete activeFilters[currentPopoverCol];
        } else {
            activeFilters[currentPopoverCol] = new Set(checkedVals);
        }
        applyFiltersAndSort();
        closePopover();
    });

    btnClearCol.addEventListener('click', () => {
        if (!currentPopoverCol) return;
        delete activeFilters[currentPopoverCol];
        if (sortState.col === currentPopoverCol) {
            sortState.col = null;
            sortState.dir = null;
        }
        applyFiltersAndSort();
        closePopover();
    });

    btnClearAll.addEventListener('click', () => {
        Object.keys(activeFilters).forEach(k => delete activeFilters[k]);
        sortState.col = null;
        sortState.dir = null;
        applyFiltersAndSort();
    });

    btnClosePopover.addEventListener('click', closePopover);
    document.addEventListener('click', (e) => {
        if (popover.classList.contains('show') && !popover.contains(e.target) && !e.target.closest('.excel-filter-btn')) {
            closePopover();
        }
    });

    // Selección de filas para remesa SEPA
    function getSelectedCheckboxes() {
        return Array.from(document.querySelectorAll('.row-selector:checked')).filter(cb => {
            const tr = cb.closest('tr');
            return tr && !tr.classList.contains('d-none');
        });
    }

    function updateSelectionSummary() {
        const visibleEnabled = Array.from(document.querySelectorAll('.row-selector:not(:disabled)')).filter(cb => {
            const tr = cb.closest('tr');
            return tr && !tr.classList.contains('d-none');
        });
        const checkedVisible = visibleEnabled.filter(cb => cb.checked);

        if (checkAllVisible) {
            checkAllVisible.checked = visibleEnabled.length > 0 && checkedVisible.length === visibleEnabled.length;
            checkAllVisible.indeterminate = checkedVisible.length > 0 && checkedVisible.length < visibleEnabled.length;
        }

        const totalAmount = checkedVisible.reduce((sum, cb) => sum + parseFloat(cb.dataset.amount || '0'), 0);
        selectedBadge.textContent = checkedVisible.length;
        selectedAmountLabel.textContent = formatEur(totalAmount);
        btnOpenModal.disabled = checkedVisible.length === 0;
    }

    if (checkAllVisible) {
        checkAllVisible.addEventListener('change', () => {
            const check = checkAllVisible.checked;
            document.querySelectorAll('.row-selector:not(:disabled)').forEach(cb => {
                const tr = cb.closest('tr');
                if (tr && !tr.classList.contains('d-none')) {
                    cb.checked = check;
                }
            });
            updateSelectionSummary();
        });
    }

    document.querySelectorAll('.row-selector').forEach(cb => {
        cb.addEventListener('change', updateSelectionSummary);
    });

    // Abrir modal de generación de remesa SEPA
    btnOpenModal.addEventListener('click', () => {
        const selected = getSelectedCheckboxes();
        if (selected.length === 0) return;

        const hiddenKeys = document.getElementById('batch-hidden-keys');
        hiddenKeys.innerHTML = '';

        let totalAmount = 0;
        let userTransfersCount = 0;
        let adminCodesCount = 0;
        const uniqueAdmins = new Set();

        selected.forEach(cb => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'selected_keys[]';
            input.value = cb.value;
            hiddenKeys.appendChild(input);

            totalAmount += parseFloat(cb.dataset.amount || '0');
            if (cb.dataset.type === 'admin_code') {
                adminCodesCount++;
                uniqueAdmins.add(cb.dataset.beneficiary || 'Adm');
            } else {
                userTransfersCount++;
            }
        });

        const effectiveTransfers = userTransfersCount + uniqueAdmins.size;
        document.getElementById('modal-selected-count').textContent = selected.length;
        document.getElementById('modal-effective-transfers').textContent = effectiveTransfers;
        document.getElementById('modal-total-amount').textContent = formatEur(totalAmount);

        const hintEl = document.getElementById('modal-grouping-hint');
        if (adminCodesCount > 0) {
            hintEl.innerHTML = `<i class="ri-links-line text-warning me-1"></i> ${userTransfersCount} transferencia(s) individual(es) a usuarios + ${adminCodesCount} código(s) agrupados en ${uniqueAdmins.size} transferencia(s) a Administraciones.`;
        } else {
            hintEl.textContent = `${userTransfersCount} transferencia(s) individual(es) a usuarios.`;
        }

        const modalEl = document.getElementById('generateBatchModal');
        const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        modal.show();
    });

    // Buscador rápido en la pestaña de procesadas (filtra procesadas + eliminadas)
    const processedSearch = document.getElementById('processed-search');
    if (processedSearch) {
        processedSearch.addEventListener('input', () => {
            const q = processedSearch.value.trim().toLowerCase();
            document.querySelectorAll('#processed-transfers-table tbody tr.processed-row, #removed-transfers-table tbody tr.removed-row').forEach(tr => {
                tr.classList.toggle('d-none', q !== '' && !tr.textContent.toLowerCase().includes(q));
            });
        });
    }

    // Cambiar KPIs superiores según la pestaña activa
    const kpisPending = document.getElementById('kpis-pending');
    const kpisProcessed = document.getElementById('kpis-processed');
    document.querySelectorAll('#transferTabs button[data-bs-toggle="tab"]').forEach(tabBtn => {
        tabBtn.addEventListener('shown.bs.tab', (e) => {
            const isPending = e.target.id === 'tab-pending-btn';
            kpisPending?.classList.toggle('d-none', !isPending);
            kpisProcessed?.classList.toggle('d-none', isPending);
        });
    });

    // =========================================================================
    // HISTORIAL DE REMESAS: EXPORTAR, EDITAR Y AVISO EMAIL + PUSH
    // =========================================================================
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';
    const editModalEl = document.getElementById('editRemittanceModal');
    const notifyModalEl = document.getElementById('notifyRemovedModal');
    const editTbody = document.getElementById('edit-remittance-tbody');
    const editSearch = document.getElementById('edit-remittance-search');
    let currentEditingOrderId = null;
    let currentBeneficiaries = [];

    function escapeHtml(str) {
        return String(str ?? '').replace(/[&<>"']/g, s => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[s]));
    }

    function renderEditBeneficiaries() {
        const q = (editSearch?.value || '').trim().toLowerCase();
        const filtered = currentBeneficiaries.filter(b => {
            if (!q) return true;
            const hay = `${b.creditor_name} ${b.creditor_nif_cif} ${b.email} ${b.creditor_iban} ${b.amount} ${b.amount_formatted}`.toLowerCase();
            return hay.includes(q);
        });

        if (filtered.length === 0) {
            editTbody.innerHTML = '<tr><td colspan="4" class="text-center py-4 text-muted">No se encontraron transferencias con ese criterio.</td></tr>';
            return;
        }

        editTbody.innerHTML = filtered.map(b => `
            <tr>
                <td>
                    <div class="fw-semibold text-dark">${escapeHtml(b.creditor_name)}</div>
                    <div class="small text-muted">
                        <span class="badge ${b.beneficiary_type === 'administration_codes' ? 'bg-info-subtle text-info' : 'bg-light text-secondary border'} me-1">${escapeHtml(b.type_label)}</span>
                        NIF/CIF: ${escapeHtml(b.creditor_nif_cif)} · ${escapeHtml(b.email || 'Sin email')}
                    </div>
                </td>
                <td class="pl-tabular small">
                    <span class="badge bg-light text-dark border px-2 py-1">${escapeHtml(b.creditor_iban || '—')}</span>
                </td>
                <td class="text-end fw-bold text-dark pl-tabular">${escapeHtml(b.amount_formatted)}</td>
                <td class="text-end">
                    <button type="button"
                            class="btn btn-sm btn-outline-danger rounded-pill px-3 btn-remove-beneficiary"
                            data-beneficiary-id="${b.id}"
                            data-name="${escapeHtml(b.creditor_name)}"
                            data-amount="${escapeHtml(b.amount_formatted)}"
                            data-type="${escapeHtml(b.beneficiary_type)}">
                        <i class="ri-delete-bin-line me-1"></i> Eliminar
                    </button>
                </td>
            </tr>
        `).join('');
    }

    if (editSearch) {
        editSearch.addEventListener('input', renderEditBeneficiaries);
    }

    document.querySelectorAll('.btn-edit-remittance').forEach(btn => {
        btn.addEventListener('click', async () => {
            const orderId = btn.dataset.orderId;
            const url = btn.dataset.fetchUrl;
            currentEditingOrderId = orderId;
            editSearch.value = '';
            document.getElementById('edit-remittance-title').textContent = `Editar Remesa #${orderId}`;
            editTbody.innerHTML = '<tr><td colspan="4" class="text-center py-4 text-muted">Cargando transferencias...</td></tr>';

            bootstrap.Modal.getOrCreateInstance(editModalEl).show();

            try {
                const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
                const data = await res.json();
                if (!res.ok) throw new Error(data.error || 'No se pudo cargar la remesa.');

                currentBeneficiaries = data.beneficiaries || [];
                document.getElementById('edit-remittance-count').textContent = data.order.number_of_transactions;
                document.getElementById('edit-remittance-sum').textContent = data.order.control_sum_formatted;
                renderEditBeneficiaries();
            } catch (err) {
                editTbody.innerHTML = `<tr><td colspan="4" class="text-center py-4 text-danger">${escapeHtml(err.message)}</td></tr>`;
            }
        });
    });

    // =========================================================================
    // MODAL PERSONALIZADO DE CONFIRMACIÓN / AVISO (ESTÉTICA PARTILOT)
    // =========================================================================
    const plConfirmModalEl = document.getElementById('partilotConfirmModal');
    const plConfirmTitle = document.getElementById('pl-confirm-title');
    const plConfirmMsg = document.getElementById('pl-confirm-message');
    const plConfirmDetail = document.getElementById('pl-confirm-detail');
    const plConfirmIconWrap = document.getElementById('pl-confirm-icon-wrap');
    const plConfirmIcon = document.getElementById('pl-confirm-icon');
    const plConfirmOk = document.getElementById('pl-confirm-ok');
    const plConfirmCancel = document.getElementById('pl-confirm-cancel');

    function showPartilotConfirm({ title, message, detailHtml = '', confirmText = 'Confirmar', tone = 'orange', showCancel = true }) {
        return new Promise((resolve) => {
            plConfirmTitle.textContent = title;
            plConfirmMsg.textContent = message;

            if (detailHtml) {
                plConfirmDetail.innerHTML = detailHtml;
                plConfirmDetail.classList.remove('d-none');
            } else {
                plConfirmDetail.innerHTML = '';
                plConfirmDetail.classList.add('d-none');
            }

            plConfirmCancel.classList.toggle('d-none', !showCancel);
            plConfirmOk.textContent = confirmText;
            plConfirmOk.className = 'btn rounded-pill px-4 fw-semibold';

            if (tone === 'danger') {
                plConfirmIconWrap.style.background = '#fef2f2';
                plConfirmIconWrap.style.color = '#dc3545';
                plConfirmIcon.className = 'ri-delete-bin-line';
                plConfirmOk.classList.add('btn-danger');
            } else if (tone === 'success') {
                plConfirmIconWrap.style.background = '#ecfdf5';
                plConfirmIconWrap.style.color = '#198754';
                plConfirmIcon.className = 'ri-check-double-line';
                plConfirmOk.classList.add('btn-success');
            } else {
                plConfirmIconWrap.style.background = '#fff4e6';
                plConfirmIconWrap.style.color = '#e78307';
                plConfirmIcon.className = 'ri-error-warning-line';
                plConfirmOk.classList.add('pl-btn-orange');
            }

            const modal = bootstrap.Modal.getOrCreateInstance(plConfirmModalEl);
            let settled = false;

            const cleanup = () => {
                plConfirmOk.removeEventListener('click', onOk);
                plConfirmModalEl.removeEventListener('hidden.bs.modal', onHidden);
            };
            const onOk = () => {
                settled = true;
                cleanup();
                modal.hide();
                resolve(true);
            };
            const onHidden = () => {
                if (!settled) {
                    cleanup();
                    resolve(false);
                }
            };

            plConfirmOk.addEventListener('click', onOk);
            plConfirmModalEl.addEventListener('hidden.bs.modal', onHidden);
            modal.show();
        });
    }

    // Confirmación personalizada para "Marcar pagada"
    document.querySelectorAll('.form-mark-remittance-paid').forEach(form => {
        form.addEventListener('submit', async (e) => {
            if (form.dataset.confirmed === '1') return;
            e.preventDefault();
            const orderId = form.dataset.orderId;
            const txCount = form.dataset.txCount;
            const sum = form.dataset.sum;

            const ok = await showPartilotConfirm({
                title: `¿Marcar Remesa #${orderId} como pagada?`,
                message: 'Confirma que el banco ha ejecutado esta remesa. Una vez marcada como pagada quedará bloqueada y no se podrá editar.',
                detailHtml: `<div class="d-flex justify-content-between"><span class="text-muted">Transferencias:</span><strong>${escapeHtml(txCount)}</strong></div><div class="d-flex justify-content-between mt-1"><span class="text-muted">Importe total:</span><strong class="text-success">${escapeHtml(sum)}</strong></div>`,
                confirmText: 'Sí, marcar pagada',
                tone: 'success',
            });
            if (ok) {
                form.dataset.confirmed = '1';
                form.submit();
            }
        });
    });

    editTbody?.addEventListener('click', async (e) => {
        const btn = e.target.closest('.btn-remove-beneficiary');
        if (!btn || !currentEditingOrderId) return;

        const benId = btn.dataset.beneficiaryId;
        const name = btn.dataset.name;
        const amount = btn.dataset.amount;
        const isAdmin = btn.dataset.type === 'administration_codes';

        const ok = await showPartilotConfirm({
            title: 'Eliminar transferencia de la remesa',
            message: isAdmin
                ? 'Esta transferencia agrupada saldrá de la remesa y sus códigos de recarga volverán a Pendientes para revisar el IBAN de la Administración.'
                : 'Esta transferencia saldrá de la remesa y se restaurarán las participaciones en la App del usuario para que revise sus datos y vuelva a solicitar el cobro.',
            detailHtml: `<div class="d-flex justify-content-between"><span class="text-muted">Beneficiario:</span><strong>${escapeHtml(name)}</strong></div><div class="d-flex justify-content-between mt-1"><span class="text-muted">Importe:</span><strong class="text-dark">${escapeHtml(amount)}</strong></div><div class="d-flex justify-content-between mt-1"><span class="text-muted">Remesa:</span><strong>#${escapeHtml(currentEditingOrderId)}</strong></div>`,
            confirmText: 'Sí, eliminar y restaurar',
            tone: 'danger',
        });
        if (!ok) return;

        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';

        try {
            const removeUrl = `{{ url('/transfer-requests/remittances') }}/${currentEditingOrderId}/beneficiaries/${benId}/remove`;
            const res = await fetch(removeUrl, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({}),
            });
            const data = await res.json();
            if (!res.ok || !data.ok) throw new Error(data.error || 'No se pudo eliminar la transferencia.');

            // Cerrar modal de edición y abrir modal de aviso Email + Push precargado
            bootstrap.Modal.getOrCreateInstance(editModalEl).hide();

            const draft = data.notification_draft;
            document.getElementById('notify-recipient-user-id').value = draft.recipient_user_id || '';
            document.getElementById('notify-collection-id').value = draft.collection_id || '';
            document.getElementById('notify-email').value = draft.email || '';
            document.getElementById('notify-subject').value = draft.subject || '';
            document.getElementById('notify-body').value = draft.body || '';
            document.getElementById('notify-send-email').checked = Boolean(draft.email);

            const inAppWrapper = document.getElementById('notify-in-app-wrapper');
            const inAppCb = document.getElementById('notify-send-in-app');
            const pushWrapper = document.getElementById('notify-push-wrapper');
            const pushCb = document.getElementById('notify-send-push');
            const pushMsgEl = document.getElementById('notify-push-message');
            const pushCounter = document.getElementById('notify-push-char-count');

            document.getElementById('notify-in-app-title').value = draft.in_app_title || '';
            document.getElementById('notify-in-app-message').value = draft.in_app_message || '';
            document.getElementById('notify-push-title').value = draft.push_title || '';
            pushMsgEl.value = draft.push_message || '';
            if (pushCounter) pushCounter.textContent = `${pushMsgEl.value.length} / 220`;

            if (draft.can_send_in_app) {
                inAppWrapper.classList.remove('d-none');
                inAppCb.checked = true;
            } else {
                inAppWrapper.classList.add('d-none');
                inAppCb.checked = false;
            }

            if (draft.can_send_push) {
                pushWrapper.classList.remove('d-none');
                pushCb.checked = true;
            } else {
                pushWrapper.classList.add('d-none');
                pushCb.checked = false;
            }

            const banner = document.getElementById('notify-restored-banner');
            banner.innerHTML = draft.recipient_type === 'administration'
                ? '<i class="ri-checkbox-circle-line me-1"></i> Transferencia eliminada de la remesa, totales recalculados y códigos devueltos a <strong>Pendientes</strong>.'
                : '<i class="ri-checkbox-circle-line me-1"></i> Transferencia eliminada de la remesa, totales recalculados y <strong>participaciones restauradas</strong> en la App del usuario.';

            setTimeout(() => {
                bootstrap.Modal.getOrCreateInstance(notifyModalEl).show();
            }, 220);
        } catch (err) {
            await showPartilotConfirm({
                title: 'No se pudo eliminar',
                message: err.message,
                confirmText: 'Entendido',
                tone: 'orange',
                showCancel: false,
            });
            btn.disabled = false;
            btn.innerHTML = '<i class="ri-delete-bin-line me-1"></i> Eliminar';
        }
    });

    const pushMsgInput = document.getElementById('notify-push-message');
    const pushCharCount = document.getElementById('notify-push-char-count');
    if (pushMsgInput && pushCharCount) {
        pushMsgInput.addEventListener('input', () => {
            pushCharCount.textContent = `${pushMsgInput.value.length} / 220`;
        });
    }

    const notifyForm = document.getElementById('notify-removed-form');
    if (notifyForm) {
        notifyForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const submitBtn = document.getElementById('btn-submit-notify');
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Enviando...';

            try {
                const res = await fetch('{{ route("transfer-requests.remittance-notify-removed") }}', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({
                        email: document.getElementById('notify-email').value.trim() || null,
                        subject: document.getElementById('notify-subject').value.trim(),
                        body: document.getElementById('notify-body').value.trim(),
                        send_email: document.getElementById('notify-send-email').checked,
                        send_in_app: document.getElementById('notify-send-in-app').checked,
                        send_push: document.getElementById('notify-send-push').checked,
                        recipient_user_id: document.getElementById('notify-recipient-user-id').value || null,
                        collection_id: document.getElementById('notify-collection-id').value || null,
                        in_app_title: document.getElementById('notify-in-app-title').value.trim() || null,
                        in_app_message: document.getElementById('notify-in-app-message').value.trim() || null,
                        push_title: document.getElementById('notify-push-title').value.trim() || null,
                        push_message: document.getElementById('notify-push-message').value.trim() || null,
                    }),
                });
                const data = await res.json();
                if (!res.ok) throw new Error(data.message || 'Error al enviar el aviso.');

                window.location.href = '{{ route("transfer-requests.index", ["tab" => "remittances"]) }}';
            } catch (err) {
                await showPartilotConfirm({
                    title: 'Error al enviar el aviso',
                    message: err.message,
                    confirmText: 'Entendido',
                    tone: 'orange',
                    showCancel: false,
                });
                submitBtn.disabled = false;
                submitBtn.innerHTML = '<i class="ri-send-plane-line me-1"></i> Enviar avisos seleccionados';
            }
        });
    }

    document.getElementById('btn-skip-notify')?.addEventListener('click', () => {
        window.location.href = '{{ route("transfer-requests.index", ["tab" => "remittances"]) }}';
    });

    // Al pulsar Exportar XML, refrescar la pestaña tras 1.2s para mostrar la nueva fecha y hora de exportación
    document.querySelectorAll('.btn-export-remittance').forEach(link => {
        link.addEventListener('click', () => {
            setTimeout(() => {
                window.location.href = '{{ route("transfer-requests.index", ["tab" => "remittances"]) }}';
            }, 1200);
        });
    });

    updateSelectionSummary();
});
</script>
@endsection
