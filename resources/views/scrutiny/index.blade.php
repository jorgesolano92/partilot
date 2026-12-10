@extends('layouts.layout')

@section('title','Escrutinio de Sorteos')

@section('content')

<style>
    .scrutiny-panel-card {
        border: 1px solid #eef2f6;
        border-radius: 18px;
        box-shadow: 0 4px 18px rgba(15, 23, 42, 0.04);
        background: #ffffff;
    }
    .scrutiny-filter-control {
        border-radius: 30px !important;
        border: 1px solid #e2e8f0;
        background-color: #f8fafc;
        height: 42px;
        padding-left: 16px;
        padding-right: 16px;
        font-size: 13.5px;
    }
    .scrutiny-filter-control:focus {
        background-color: #ffffff;
        border-color: #f39c12;
        box-shadow: 0 0 0 3px rgba(243, 156, 18, 0.12);
    }
    .scrutiny-search-wrap {
        position: relative;
    }
    .scrutiny-search-wrap .ri-search-line {
        position: absolute;
        left: 16px;
        top: 50%;
        transform: translateY(-50%);
        color: #94a3b8;
        font-size: 16px;
        pointer-events: none;
    }
    .scrutiny-search-wrap input {
        padding-left: 42px !important;
    }
    .scrutiny-table-wrap {
        border: 1px solid #eef2f6;
        border-radius: 14px;
        overflow-x: auto;
        background: #ffffff;
    }
    .scrutiny-table {
        margin-bottom: 0;
        font-size: 13px;
        vertical-align: middle;
    }
    .scrutiny-table thead th {
        background: #ffffff;
        color: #94a3b8;
        font-weight: 600;
        font-size: 12px;
        border-bottom: 1px solid #eef2f6;
        padding: 13px 12px;
        white-space: nowrap;
    }
    .scrutiny-table tbody tr {
        transition: background-color 0.12s ease;
    }
    .scrutiny-table tbody tr:nth-child(even) {
        background-color: #fafbfc;
    }
    .scrutiny-table tbody tr:hover {
        background-color: #f1f5f9;
    }
    .scrutiny-table tbody td {
        padding: 11px 12px;
        border-bottom: 1px solid #f1f5f9;
        color: #334155;
        white-space: nowrap;
    }
    .scrutiny-num-strong {
        font-weight: 700;
        color: #0f172a;
        font-variant-numeric: tabular-nums;
    }
    .scrutiny-status-pill {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 72px;
        padding: 3px 12px;
        border-radius: 8px;
        font-size: 11.5px;
        font-weight: 700;
        border: 1px solid transparent;
    }
    .scrutiny-status-ready {
        background: #ecfdf5;
        color: #16a34a;
        border-color: #86efac;
    }
    .scrutiny-status-pending {
        background: #fef2f2;
        color: #dc2626;
        border-color: #fca5a5;
    }
    .scrutiny-status-draft {
        background: #fffbeb;
        color: #d97706;
        border-color: #fcd34d;
    }
    .scrutiny-action-btn {
        width: 32px;
        height: 32px;
        padding: 0;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-radius: 8px;
        border: 1px solid #e2e8f0;
        background: #ffffff;
        color: #334155;
        transition: all 0.14s ease;
    }
    .scrutiny-action-btn:hover:not(:disabled) {
        background: #212529;
        border-color: #212529;
        color: #ffffff;
    }
    .scrutiny-action-btn:disabled {
        opacity: 0.45;
        cursor: not-allowed;
    }
    .btn-partilot-primary {
        background-color: #212529;
        border-color: #212529;
        color: #ffffff;
        border-radius: 30px;
        padding: 8px 18px;
        font-weight: 600;
        font-size: 13px;
    }
    .btn-partilot-primary:hover {
        background-color: #f39c12;
        border-color: #f39c12;
        color: #ffffff;
    }
    .btn-partilot-clear {
        border-radius: 30px;
        height: 42px;
        border: 1px solid #e2e8f0;
        background: #ffffff;
        color: #64748b;
    }
    .btn-partilot-clear:hover {
        background: #f1f5f9;
        color: #0f172a;
    }
</style>

<!-- Start Content-->
<div class="container-fluid">
    <div class="row">
        <div class="col-12">
            <div class="page-title-box">
                <div class="page-title-right">
                    <ol class="breadcrumb m-0">
                        <li class="breadcrumb-item"><a href="{{url('/')}}">Inicio</a></li>
                        <li class="breadcrumb-item active">Escrutinio</li>
                    </ol>
                </div>
                <h4 class="page-title">Escrutinio de Sorteos</h4>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-12">
            <div class="card scrutiny-panel-card">
                <div class="card-body p-4">
                    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
                        <div>
                            <h4 class="header-title mb-1" style="font-weight: 700; color: #0f172a;">Sorteos y Escrutinios</h4>
                            <p class="text-muted mb-0" style="font-size: 13px;">
                                @if(!empty($isSuperAdmin))
                                    Listado de sorteos con estado de resultados. Al guardar resultados, los borradores de escrutinio se generan automáticamente para cada administración.
                                @else
                                    Listado de sorteos para revisar y confirmar el escrutinio de tu administración.
                                @endif
                            </p>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <span class="badge rounded-pill bg-light text-dark border px-3 py-2" style="font-size: 12.5px;">
                                {{ $lotteries->count() }} {{ $lotteries->count() === 1 ? 'sorteo' : 'sorteos' }}
                            </span>
                            <button type="button" class="btn btn-light border rounded-pill px-3" id="openHeaderCalculatorBtn" style="font-size: 13px; font-weight: 600;">
                                <i class="ri-calculator-line me-1"></i> Calculadora 0–99999
                            </button>
                            @if(!empty($isSuperAdmin) && $administrations->isNotEmpty())
                                <button type="button" class="btn btn-partilot-primary" data-bs-toggle="modal" data-bs-target="#newAdminScrutinyModal">
                                    <i class="ri-add-line me-1"></i> Nuevo
                                </button>
                            @endif
                        </div>
                    </div>

                    <!-- Buscador de sorteos -->
                    <div class="row g-2 mb-4 align-items-center">
                        <div class="col-md-5">
                            <div class="scrutiny-search-wrap">
                                <i class="ri-search-line"></i>
                                <input type="text" class="form-control scrutiny-filter-control" id="lotterySearch" placeholder="Buscar por número, fecha o tipo de sorteo...">
                            </div>
                        </div>
                        <div class="col-md-3">
                            <select class="form-select scrutiny-filter-control" id="lotteryTypeFilter">
                                <option value="">Todos los tipos</option>
                                @foreach($lotteryTypes as $type)
                                    <option value="{{ $type->name }}">{{ $type->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <input type="date" class="form-control scrutiny-filter-control" id="lotteryDateFilter" placeholder="Filtrar por fecha">
                        </div>
                        <div class="col-md-1">
                            <button class="btn btn-partilot-clear w-100" type="button" id="clearFiltersBtn" title="Limpiar filtros">
                                <i class="ri-close-line"></i>
                            </button>
                        </div>
                    </div>

                    @if($lotteries->count() > 0)
                        <div class="scrutiny-table-wrap">
                            <table class="table scrutiny-table">
                                <thead>
                                    <tr>
                                        <th>Número</th>
                                        <th>Fecha Sorteo</th>
                                        <th class="text-center">1º</th>
                                        <th class="text-center">2º</th>
                                        <th class="text-center">3º</th>
                                        <th class="text-center">Fracción</th>
                                        <th class="text-center">Serie</th>
                                        <th class="text-center">Reintegro</th>
                                        <th class="text-center">{{ !empty($isSuperAdmin) ? 'Resultados' : 'Escrutado' }}</th>
                                        <th>Tipo de Sorteo</th>
                                        <th class="text-end">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody id="lotteriesContainer">
                                    @foreach($lotteries as $lottery)
                                        @php
                                            $res = $lottery->result;
                                            $p1 = $res?->primer_premio['decimo'] ?? null;
                                            $p2 = $res?->segundo_premio['decimo'] ?? null;
                                            $p3 = (is_array($res?->terceros_premios) && !empty($res->terceros_premios[0]['decimo']))
                                                ? $res->terceros_premios[0]['decimo']
                                                : null;
                                            $fraccion = $res?->premio_especial['fraccion'] ?? ($res?->primer_premio['fraccion'] ?? null);
                                            $serie = $res?->premio_especial['serie'] ?? ($res?->primer_premio['serie'] ?? null);
                                            $reintegrosList = [];
                                            if ($res && is_array($res->reintegros)) {
                                                foreach ($res->reintegros as $rItem) {
                                                    if (isset($rItem['decimo']) && $rItem['decimo'] !== '') {
                                                        $reintegrosList[] = $rItem['decimo'];
                                                    }
                                                }
                                            }
                                            $reintegrosStr = count($reintegrosList) > 0 ? implode('-', $reintegrosList) : '—';
                                            $admScrutiny = ($adminScrutinyStatusByLottery ?? [])[$lottery->id] ?? null;
                                        @endphp
                                        <tr class="lottery-card"
                                            data-name="{{ strtolower($lottery->name . ' ' . ($lottery->description ?? '')) }}"
                                            data-date="{{ $lottery->draw_date ? \Carbon\Carbon::parse($lottery->draw_date)->format('d/m/Y') : '' }}"
                                            data-date-iso="{{ $lottery->draw_date ? \Carbon\Carbon::parse($lottery->draw_date)->format('Y-m-d') : '' }}"
                                            data-type="{{ strtolower($lottery->lotteryType->name ?? '') }}">
                                            <td class="scrutiny-num-strong">{{ $lottery->name }}</td>
                                            <td>{{ $lottery->draw_date ? \Carbon\Carbon::parse($lottery->draw_date)->format('d/m/Y') : '—' }}</td>
                                            <td class="text-center scrutiny-num-strong">{{ $p1 ?? '—' }}</td>
                                            <td class="text-center scrutiny-num-strong">{{ $p2 ?? '—' }}</td>
                                            <td class="text-center scrutiny-num-strong">{{ $p3 ?? '—' }}</td>
                                            <td class="text-center scrutiny-num-strong">{{ $fraccion ?? '' }}</td>
                                            <td class="text-center scrutiny-num-strong">{{ $serie ?? '' }}</td>
                                            <td class="text-center scrutiny-num-strong">{{ $reintegrosStr }}</td>
                                            <td class="text-center">
                                                @if(!empty($isSuperAdmin))
                                                    @php
                                                        $expectedAdm = (int) (($expectedAdminsByLottery ?? [])[$lottery->id] ?? 0);
                                                        $generatedAdm = (int) (($generatedScrutiniesByLottery ?? [])[$lottery->id] ?? 0);
                                                        $savedAdm = (int) (($savedScrutiniesByLottery ?? [])[$lottery->id] ?? 0);
                                                    @endphp
                                                    @if(!$res)
                                                        <span class="scrutiny-status-pill scrutiny-status-pending">Pendiente resultados</span>
                                                    @elseif($expectedAdm === 0)
                                                        <span class="scrutiny-status-pill scrutiny-status-ready">Listo · Sin reservas</span>
                                                    @elseif($generatedAdm >= $expectedAdm)
                                                        <span class="scrutiny-status-pill scrutiny-status-ready" title="{{ $savedAdm }}/{{ $expectedAdm }} confirmados por administración">
                                                            Auto OK ({{ $generatedAdm }}/{{ $expectedAdm }})
                                                        </span>
                                                    @else
                                                        <span class="scrutiny-status-pill scrutiny-status-draft" title="Faltan borradores por generar">
                                                            Faltan borradores ({{ $generatedAdm }}/{{ $expectedAdm }})
                                                        </span>
                                                    @endif
                                                @else
                                                    @if($admScrutiny && $admScrutiny->is_saved)
                                                        <span class="scrutiny-status-pill scrutiny-status-ready">SI</span>
                                                    @elseif($admScrutiny && $admScrutiny->is_scrutinized)
                                                        <span class="scrutiny-status-pill scrutiny-status-draft">Borrador</span>
                                                    @else
                                                        <span class="scrutiny-status-pill scrutiny-status-pending">NO</span>
                                                    @endif
                                                @endif
                                            </td>
                                            <td>{{ $lottery->lotteryType->name ?? '—' }}</td>
                                            <td class="text-end">
                                                <div class="d-inline-flex gap-1 align-items-center">
                                                    @if(!empty($isSuperAdmin))
                                                        @if($res && ($expectedAdm ?? 0) > 0 && ($generatedAdm ?? 0) < ($expectedAdm ?? 0))
                                                            <form action="{{ route('lottery.generate-draft-scrutinies', $lottery->id) }}" method="POST" class="d-inline">
                                                                @csrf
                                                                <button type="submit"
                                                                        class="scrutiny-action-btn"
                                                                        title="Faltan borradores: forzar generación manual">
                                                                    <i class="ri-refresh-line text-warning"></i>
                                                                </button>
                                                            </form>
                                                        @endif
                                                        <button type="button"
                                                                class="scrutiny-action-btn open-admin-scrutiny-btn"
                                                                data-lottery-id="{{ $lottery->id }}"
                                                                title="{{ $res ? 'Escrutinio de Administración' : 'Pendiente de resultados' }}"
                                                                {{ $res ? '' : 'disabled' }}>
                                                            <i class="ri-building-2-line"></i>
                                                        </button>
                                                    @else
                                                        <a href="{{ $res ? route('lottery.scrutiny', $lottery->id) : '#' }}"
                                                           class="scrutiny-action-btn text-decoration-none {{ $res ? '' : 'disabled opacity-50' }}"
                                                           title="{{ $res ? 'Ver / Confirmar escrutinio' : 'Pendiente de resultados' }}">
                                                            <i class="ri-file-list-3-line"></i>
                                                        </a>
                                                    @endif
                                                    @if($res)
                                                        <a href="{{ route('lottery.official-list-pdf', $lottery->id) }}"
                                                           target="_blank"
                                                           rel="noopener"
                                                           class="scrutiny-action-btn text-decoration-none"
                                                           title="Lista Oficial PDF">
                                                            <i class="ri-file-pdf-line text-danger"></i>
                                                        </a>
                                                    @endif
                                                    <a href="{{ route('lottery.show-results', $lottery->id) }}"
                                                       class="scrutiny-action-btn text-decoration-none"
                                                       title="Ver / cargar resultados">
                                                        <i class="ri-eye-line"></i>
                                                    </a>
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else
                        <div class="text-center py-5">
                            <div class="mb-3">
                                <i class="ri-inbox-line" style="font-size: 48px; color: #cbd5e1;"></i>
                            </div>
                            <h5 class="text-muted">No hay sorteos disponibles</h5>
                            <p class="text-muted mb-0">No se encontraron sorteos registrados en el sistema.</p>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>

@if(!empty($isSuperAdmin) && $administrations->isNotEmpty())
<!-- Modal para iniciar escrutinio de una Administración como SuperAdmin -->
<div class="modal fade" id="newAdminScrutinyModal" tabindex="-1" aria-labelledby="newAdminScrutinyModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0" style="border-radius: 20px; box-shadow: 0 20px 50px rgba(15, 23, 42, 0.16); overflow: hidden;">
            <div class="modal-header border-0 px-4 pt-4 pb-2">
                <div class="d-flex align-items-center gap-3">
                    <div class="d-flex align-items-center justify-content-center" style="width: 42px; height: 42px; border-radius: 12px; background: #fef3c7; color: #b45309;">
                        <i class="ri-building-2-line" style="font-size: 20px;"></i>
                    </div>
                    <div>
                        <h5 class="modal-title fw-bold text-dark mb-0" id="newAdminScrutinyModalLabel">Escrutinio por Administración</h5>
                        <p class="text-muted small mb-0">Selecciona el sorteo y la administración a revisar.</p>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <form id="newAdminScrutinyForm">
                <div class="modal-body px-4 py-3">
                    <div class="mb-3">
                        <label for="superAdminLotterySelect" class="form-label fw-semibold text-dark small">Sorteo (con resultados listos)</label>
                        <select class="form-select scrutiny-filter-control" id="superAdminLotterySelect" required>
                            <option value="">Selecciona un sorteo...</option>
                            @foreach($lotteries->filter(fn($l) => (bool) $l->result) as $readyLottery)
                                <option value="{{ $readyLottery->id }}">
                                    {{ $readyLottery->name }} — {{ $readyLottery->draw_date ? \Carbon\Carbon::parse($readyLottery->draw_date)->format('d/m/Y') : '' }} ({{ $readyLottery->lotteryType->name ?? '' }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-1">
                        <label for="superAdminAdministrationSelect" class="form-label fw-semibold text-dark small">Administración de Lotería</label>
                        <select class="form-select scrutiny-filter-control" id="superAdminAdministrationSelect" required>
                            <option value="">Selecciona una administración...</option>
                            @foreach($administrations as $adm)
                                <option value="{{ $adm->id }}">{{ $adm->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="modal-footer border-0 px-4 pb-4 pt-2 gap-2">
                    <button type="button" class="btn btn-light border rounded-pill px-4" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-partilot-primary px-4">
                        <i class="ri-arrow-right-line me-1"></i> Ir al Escrutinio
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif

<!-- Modal de configuración de escrutinio (00000-99999) -->
<div class="modal fade" id="scrutinyConfigModal" tabindex="-1" aria-labelledby="scrutinyConfigModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0" style="border-radius: 20px; box-shadow: 0 20px 50px rgba(15, 23, 42, 0.16); overflow: hidden;">
            <div class="modal-header border-0 px-4 pt-4 pb-2">
                <div class="d-flex align-items-center gap-3">
                    <div class="d-flex align-items-center justify-content-center" style="width: 42px; height: 42px; border-radius: 12px; background: #f1f5f9; color: #0f172a;">
                        <i class="ri-calculator-line" style="font-size: 20px;"></i>
                    </div>
                    <div>
                        <h5 class="modal-title fw-bold text-dark mb-0" id="scrutinyConfigModalLabel">Calculadora de Escrutinio (00000–99999)</h5>
                        <p class="text-muted small mb-0">Sorteo: <strong class="text-dark" id="config-lottery-name">—</strong></p>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body px-4 py-3">
                <div class="mb-3" id="config-lottery-select-wrap">
                    <label class="form-label fw-semibold text-dark small">Sorteo (con resultados listos)</label>
                    <select class="form-select scrutiny-filter-control" id="config-lottery-select">
                        <option value="">Selecciona un sorteo...</option>
                        @foreach($lotteries->filter(fn($l) => (bool) $l->result) as $readyLottery)
                            <option value="{{ $readyLottery->id }}" data-name="{{ $readyLottery->name }}">
                                {{ $readyLottery->name }} — {{ $readyLottery->draw_date ? \Carbon\Carbon::parse($readyLottery->draw_date)->format('d/m/Y') : '' }} ({{ $readyLottery->lotteryType->name ?? '' }})
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold text-dark small">Rango de números a analizar</label>
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label text-muted small mb-1">Desde</label>
                            <input type="number" class="form-control scrutiny-filter-control" id="config-start-range" value="0" min="0" max="99999" placeholder="0">
                        </div>
                        <div class="col-6">
                            <label class="form-label text-muted small mb-1">Hasta</label>
                            <input type="number" class="form-control scrutiny-filter-control" id="config-end-range" value="99999" min="0" max="99999" placeholder="99999">
                        </div>
                    </div>
                    <small class="text-muted d-block mt-1">Rango completo: 0 - 99999 (100.000 números)</small>

                    <div class="mt-2 d-flex flex-wrap align-items-center gap-1">
                        <small class="text-muted me-1">Rangos rápidos:</small>
                        <button type="button" class="btn btn-sm btn-light border rounded-pill px-3" onclick="setQuickRange(0, 9999)">0-9K</button>
                        <button type="button" class="btn btn-sm btn-light border rounded-pill px-3" onclick="setQuickRange(10000, 19999)">10-19K</button>
                        <button type="button" class="btn btn-sm btn-light border rounded-pill px-3" onclick="setQuickRange(20000, 29999)">20-29K</button>
                        <button type="button" class="btn btn-sm btn-light border rounded-pill px-3" onclick="setQuickRange(26000, 26999)">26K</button>
                        <button type="button" class="btn btn-sm btn-light border rounded-pill px-3" onclick="setQuickRange(0, 99999)">Completo</button>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold text-dark small">Elementos por página</label>
                    <select class="form-select scrutiny-filter-control" id="config-per-page">
                        <option value="50">50 por página</option>
                        <option value="100" selected>100 por página</option>
                        <option value="200">200 por página</option>
                        <option value="500">500 por página</option>
                    </select>
                </div>

                <div class="p-3" style="background: #f8fafc; border: 1px solid #eef2f6; border-radius: 12px;">
                    <div class="small text-muted">
                        <strong class="text-dark">Consejos de rendimiento:</strong><br>
                        • Rango pequeño (ej: 26000-26999): Muy rápido<br>
                        • Rango medio (ej: 0-9999): Rápido<br>
                        • Rango completo (0-99999): Más lento pero completo
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0 px-4 pb-4 pt-2 gap-2">
                <button type="button" class="btn btn-light border rounded-pill px-4" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-partilot-primary px-4" id="start-scrutiny-btn">
                    <i class="ri-play-line me-1"></i> Iniciar Escrutinio
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal para mostrar resultados del escrutinio -->
<div class="modal fade" id="scrutinyResultsModal" tabindex="-1" aria-labelledby="scrutinyResultsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content border-0" style="border-radius: 20px; box-shadow: 0 20px 50px rgba(15, 23, 42, 0.16); overflow: hidden;">
            <div class="modal-header border-0 px-4 pt-4 pb-2">
                <h5 class="modal-title fw-bold text-dark" id="scrutinyResultsModalLabel">Escrutinio de Sorteo</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body px-4 pb-4">
                <div id="scrutiny-loading" class="text-center py-4" style="display: none;">
                    <div class="spinner-border text-warning" role="status">
                        <span class="visually-hidden">Cargando...</span>
                    </div>
                    <p class="mt-2 fw-semibold text-dark">Generando escrutinio completo...</p>
                    <small class="text-muted">Analizando números con premios potenciales</small>
                    <div class="progress mt-3 rounded-pill" style="height: 16px;">
                        <div class="progress-bar progress-bar-striped progress-bar-animated bg-warning text-dark fw-bold"
                             role="progressbar" style="width: 0%" id="progress-bar">
                            <span id="progress-text">0%</span>
                        </div>
                    </div>
                    <small class="text-muted mt-2 d-block">Esto puede tomar unos segundos...</small>
                </div>

                <div id="scrutiny-results" style="display: none;">
                    <!-- Información del Sorteo - Diseño Compacto -->
                    <div class="row mb-3">
                        <div class="col-md-8">
                            <div class="card border shadow-none" style="border-radius: 14px; border-color: #eef2f6 !important;">
                                <div class="card-header bg-light border-0 py-2" style="border-radius: 14px 14px 0 0;">
                                    <h6 class="card-title fw-bold text-dark mb-0">
                                        <i class="ri-trophy-line text-warning me-2"></i>Resumen del Sorteo
                                    </h6>
                                </div>
                                <div class="card-body py-2">
                                    <div class="row">
                                        <div class="col-4">
                                            <div class="text-center">
                                                <h5 class="text-dark fw-bold mb-0" id="total-winning-numbers">0</h5>
                                                <small class="text-muted">Con premios</small>
                                            </div>
                                        </div>
                                        <div class="col-4">
                                            <div class="text-center">
                                                <h5 class="text-success fw-bold mb-0" id="numbers-analyzed">100,000</h5>
                                                <small class="text-muted">Analizados</small>
                                            </div>
                                        </div>
                                        <div class="col-4">
                                            <div class="text-center">
                                                <h5 class="text-info mb-0" id="range-info">0-99999</h5>
                                                <small class="text-muted">Rango</small>
                                            </div>
                                        </div>
                                    </div>
                                    <hr class="my-2">
                                    <p class="mb-0 small"><strong>Sorteo:</strong> <span id="lottery-name" class="text-primary"></span></p>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="card border-success">
                                <div class="card-header bg-success text-white py-2">
                                    <h6 class="card-title mb-0">
                                        <i class="ri-settings-3-line me-2"></i>Controles
                                    </h6>
                                </div>
                                <div class="card-body py-2">
                                    <div class="row g-2">
                                        <div class="col-6">
                                            <label class="form-label small mb-1">Por página:</label>
                                            <select class="form-select form-select-sm" id="per-page-select">
                                                <option value="50">50</option>
                                                <option value="100" selected>100</option>
                                                <option value="200">200</option>
                                                <option value="500">500</option>
                                            </select>
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label small mb-1">Orden:</label>
                                            <select class="form-select form-select-sm" id="sort-order-select">
                                                <option value="desc" selected>↓ Mayor</option>
                                                <option value="asc">↑ Menor</option>
                                            </select>
                                        </div>
                                        <div class="col-12">
                                            <div class="d-flex align-items-center justify-content-center">
                                                <button class="btn btn-outline-secondary btn-sm" id="prev-page-btn" disabled>
                                                    <i class="ri-arrow-left-line"></i>
                                                </button>
                                                <input type="number" class="form-control form-control-sm text-center mx-2" id="page-input" min="1" value="1" style="width: 50px;">
                                                <button class="btn btn-outline-secondary btn-sm" id="next-page-btn" disabled>
                                                    <i class="ri-arrow-right-line"></i>
                                                </button>
                                            </div>
                                            <small class="text-muted text-center d-block" id="total-pages">de 1</small>
                                        </div>
                                        <div class="col-12">
                                            <button class="btn btn-success btn-sm w-100" id="export-results-btn" style="display: none;">
                                                <i class="ri-download-line me-1"></i> Exportar CSV
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="table-responsive" style="max-height: 600px; overflow-y: auto;">
                        <table class="table table-striped table-hover" id="scrutiny-table">
                            <thead class="table-dark sticky-top">
                                <tr>
                                    <th>Número</th>
                                    <th>Premio Total</th>
                                    <th>Categorías</th>
                                    <th>Detalle</th>
                                </tr>
                            </thead>
                            <tbody id="scrutiny-table-body">
                                <!-- Los resultados se cargarán aquí -->
                            </tbody>
                        </table>
                    </div>
                    
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

@endsection

@section('scripts')
<script>
$(document).ready(function() {
    // Variables globales para mantener el rango de búsqueda
    let currentStartRange = null;
    let currentEndRange = null;
    
    // Funcionalidad del buscador de sorteos
    function filterLotteries() {
        const searchTerm = $('#lotterySearch').val().toLowerCase();
        const typeFilter = $('#lotteryTypeFilter').val().toLowerCase();
        const dateFilter = $('#lotteryDateFilter').val();
        
        $('.lottery-card').each(function() {
            const $card = $(this);
            const name = $card.data('name');
            const date = $card.data('date');
            const dateIso = $card.data('date-iso');
            const type = $card.data('type');
            
            let showCard = true;
            
            // Filtro por texto de búsqueda
            if (searchTerm) {
                showCard = name.includes(searchTerm) || 
                          date.includes(searchTerm) || 
                          type.includes(searchTerm);
            }
            
            // Filtro por tipo
            if (typeFilter && showCard) {
                showCard = type.includes(typeFilter);
            }
            
            // Filtro por fecha
            if (dateFilter && showCard) {
                showCard = dateIso === dateFilter;
            }
            
            // Mostrar/ocultar tarjeta
            if (showCard) {
                $card.show();
            } else {
                $card.hide();
            }
        });
        
        // Mostrar mensaje si no hay resultados
        const visibleCards = $('.lottery-card:visible').length;
        if (visibleCards === 0) {
            if ($('#noResultsMessage').length === 0) {
                $('#lotteriesContainer').append(`
                    <tr id="noResultsMessage">
                        <td colspan="11" class="text-center py-5">
                            <div class="mb-2">
                                <i class="ri-search-line" style="font-size: 36px; color: #cbd5e1;"></i>
                            </div>
                            <h6 class="text-muted mb-1">No se encontraron sorteos</h6>
                            <p class="text-muted small mb-0">Intenta con otros términos de búsqueda o filtros.</p>
                        </td>
                    </tr>
                `);
            }
        } else {
            $('#noResultsMessage').remove();
        }
    }
    
    // Eventos del buscador
    $('#lotterySearch').on('input', filterLotteries);
    $('#lotteryTypeFilter').on('change', filterLotteries);
    $('#lotteryDateFilter').on('change', filterLotteries);
    
    // Limpiar filtros
    function clearFilters() {
        $('#lotterySearch').val('');
        $('#lotteryTypeFilter').val('');
        $('#lotteryDateFilter').val('');
        $('.lottery-card').show();
        $('#noResultsMessage').remove();
    }
    
    $('#clearFiltersBtn').on('click', clearFilters);
    
    // Función para cargar página específica
    function loadScrutinyPage(lotteryId, page, perPage, startRange = null, endRange = null, sortOrder = 'desc') {
        const data = {
            lottery_id: lotteryId,
            page: page,
            per_page: perPage,
            sort_order: sortOrder,
            _token: '{{ csrf_token() }}'
        };
        
        // Usar rangos proporcionados o los rangos globales almacenados
        const useStartRange = startRange !== null ? startRange : currentStartRange;
        const useEndRange = endRange !== null ? endRange : currentEndRange;
        
        // Agregar rangos si están disponibles
        if (useStartRange !== null && useEndRange !== null) {
            data.start_range = useStartRange;
            data.end_range = useEndRange;
        }
        
        $.ajax({
            url: '{{ url("scrutiny/generate") }}',
            method: 'POST',
            data: data,
            success: function(response) {
                if (response.success) {
                    displayScrutinyResults(response);
                } else {
                    alert('Error: ' + response.message);
                }
            },
            error: function(xhr) {
                const error = xhr.responseJSON ? xhr.responseJSON.message : 'Error desconocido';
                alert('Error: ' + error);
            },
            complete: function() {
                $('#scrutiny-loading').hide();
                $(document).trigger('scrutinyComplete');
            }
        });
    }

    // Función para mostrar resultados
    function displayScrutinyResults(response) {
        console.log('Respuesta completa:', response); // Debug
        const results = response.results;
        const totalWinning = response.total_numbers_with_prizes;
        const currentPage = response.current_page;
        const totalPages = response.total_pages;
        const perPage = response.per_page;
        const searchRange = response.search_range;
        
        $('#total-winning-numbers').text(totalWinning.toLocaleString());
        $('#total-pages').text(`de ${totalPages}`);
        $('#page-input').val(currentPage).attr('max', totalPages);
        $('#per-page-select').val(perPage);
        $('#scrutiny-results').show();
        $('#export-results-btn').show();
        
        // Mostrar total de premios si está disponible
        if (response.total_prizes) {
            // Limpiar contenido anterior y añadir el total de premios
            const totalNumbersText = $('#total-winning-numbers').text();
            $('#total-winning-numbers').parent().html(`<span id="total-winning-numbers">${totalNumbersText}</span><br><small class="text-info">Total premios: ${response.total_prizes.toLocaleString()}</small>`);
        }
        
        // Mostrar información del rango de búsqueda
        if (searchRange && !searchRange.is_full_range) {
            $('#range-info').text(`${searchRange.start} - ${searchRange.end}`);
            $('#numbers-analyzed').text((searchRange.end - searchRange.start + 1).toLocaleString());
        } else {
            $('#range-info').text('Completo (0-99999)');
            $('#numbers-analyzed').text('100,000');
        }
        
        // Habilitar/deshabilitar botones de navegación
        $('#prev-page-btn').prop('disabled', currentPage <= 1);
        $('#next-page-btn').prop('disabled', currentPage >= totalPages);
        
        // Limpiar tabla
        $('#scrutiny-table-body').empty();
        
        // Mostrar resultados de la página actual
        results.forEach(function(result) {
            const row = `
                <tr>
                    <td><strong>${result.number}</strong></td>
                    <td><strong class="text-success">${formatCurrency(result.total_prize)}</strong></td>
                    <td>
                        ${result.prizes.map(prize => 
                            `<span class="badge bg-${getBadgeColor(prize.type)} me-1">${prize.category}</span>`
                        ).join('')}
                    </td>
                    <td>
                        <button class="btn btn-sm btn-outline-info" onclick="showPrizeDetails('${result.number}', ${JSON.stringify(result.prizes).replace(/"/g, '&quot;')})">
                            <i class="ri-eye-line"></i> Ver
                        </button>
                    </td>
                </tr>
            `;
            $('#scrutiny-table-body').append(row);
        });
        
        // Mostrar información de paginación
        const startResult = (currentPage - 1) * perPage + 1;
        const endResult = Math.min(currentPage * perPage, totalWinning);
        
        // Añadir información de paginación
        $('#scrutiny-table-body').append(`
            <tr>
                <td colspan="4" class="text-center text-muted">
                    <em>Mostrando resultados ${startResult.toLocaleString()} - ${endResult.toLocaleString()} de ${totalWinning.toLocaleString()} números con premios</em>
                    ${response.total_prizes ? `<br><strong>Total de premios: ${response.total_prizes.toLocaleString()}</strong>` : ''}
                </td>
            </tr>
        `);
    }
    
    // Función para formatear moneda
    function formatCurrency(amount) {
        return new Intl.NumberFormat('es-ES', {
            style: 'currency',
            currency: 'EUR'
        }).format(amount);
    }
    
    // Función para obtener color del badge
    function getBadgeColor(type) {
        const colors = {
            'main': 'danger',
            'derived': 'warning',
            'extraction': 'info',
            'reintegro': 'success'
        };
        return colors[type] || 'secondary';
    }

    // Variables globales para almacenar configuración
    let currentLotteryId = null;
    let currentLotteryName = null;

    // Abrir calculadora desde cabecera
    $('#openHeaderCalculatorBtn').click(function() {
        const select = $('#config-lottery-select');
        if (select.val()) {
            currentLotteryId = select.val();
            currentLotteryName = select.find('option:selected').data('name') || '—';
        } else {
            currentLotteryId = null;
            currentLotteryName = 'Selecciona un sorteo';
        }
        $('#config-lottery-name').text(currentLotteryName);
        $('#scrutinyConfigModal').modal('show');
    });

    $('#config-lottery-select').on('change', function() {
        currentLotteryId = $(this).val() || null;
        currentLotteryName = $(this).find('option:selected').data('name') || 'Selecciona un sorteo';
        $('#config-lottery-name').text(currentLotteryName);
    });

    // Generar escrutinio - mostrar modal de configuración
    $('.generate-scrutiny-btn').click(function() {
        currentLotteryId = $(this).data('lottery-id');
        currentLotteryName = $(this).data('lottery-name');
        $('#config-lottery-select').val(String(currentLotteryId));

        // Mostrar modal de configuración
        $('#config-lottery-name').text(currentLotteryName);
        $('#scrutinyConfigModal').modal('show');
    });
    
    // Iniciar escrutinio desde modal de configuración
    $('#start-scrutiny-btn').click(function() {
        if (!currentLotteryId) {
            alert('Selecciona primero un sorteo con resultados.');
            return;
        }
        const startRange = parseInt($('#config-start-range').val()) || 0;
        const endRange = parseInt($('#config-end-range').val()) || 99999;
        const perPage = parseInt($('#config-per-page').val()) || 100;
        
        if (startRange > endRange) {
            alert('El rango inicial no puede ser mayor al rango final');
            return;
        }
        
        // Cerrar modal de configuración
        $('#scrutinyConfigModal').modal('hide');
        
        // Mostrar modal de resultados
        $('#scrutinyResultsModalLabel').text('Escrutinio: ' + currentLotteryName);
        $('#lottery-name').text(currentLotteryName);
        $('#scrutinyResultsModal').modal('show');
        
        // Mostrar loading
        $('#scrutiny-loading').show();
        $('#scrutiny-results').hide();
        
        // Simular progreso
        simulateProgress();
        
        // Almacenar rangos globalmente para usar en paginación
        currentStartRange = startRange;
        currentEndRange = endRange;
        
        // Realizar petición AJAX con configuración
        const sortOrder = $('#sort-order-select').val();
        loadScrutinyPage(currentLotteryId, 1, perPage, startRange, endRange, sortOrder);
    });
    
    // Event listeners para paginación y ordenamiento
    $('#per-page-select').on('change', function() {
        if (!currentLotteryId) return;
        const perPage = $(this).val();
        const sortOrder = $('#sort-order-select').val();
        loadScrutinyPage(currentLotteryId, 1, perPage, currentStartRange, currentEndRange, sortOrder);
    });
    
    $('#sort-order-select').on('change', function() {
        if (!currentLotteryId) return;
        const sortOrder = $(this).val();
        const perPage = $('#per-page-select').val();
        loadScrutinyPage(currentLotteryId, 1, perPage, currentStartRange, currentEndRange, sortOrder);
    });
    
    $('#page-input').on('change', function() {
        if (!currentLotteryId) return;
        const page = $(this).val();
        const perPage = $('#per-page-select').val();
        const sortOrder = $('#sort-order-select').val();
        loadScrutinyPage(currentLotteryId, page, perPage, currentStartRange, currentEndRange, sortOrder);
    });
    
    // Botones de navegación
    $('#prev-page-btn').on('click', function() {
        if (!currentLotteryId) return;
        const currentPage = parseInt($('#page-input').val());
        const perPage = $('#per-page-select').val();
        const sortOrder = $('#sort-order-select').val();
        if (currentPage > 1) {
            loadScrutinyPage(currentLotteryId, currentPage - 1, perPage, currentStartRange, currentEndRange, sortOrder);
        }
    });
    
    $('#next-page-btn').on('click', function() {
        if (!currentLotteryId) return;
        const currentPage = parseInt($('#page-input').val());
        const totalPages = parseInt($('#total-pages').text().split('de ')[1]);
        const perPage = $('#per-page-select').val();
        const sortOrder = $('#sort-order-select').val();
        if (currentPage < totalPages) {
            loadScrutinyPage(currentLotteryId, currentPage + 1, perPage, currentStartRange, currentEndRange, sortOrder);
        }
    });
    
    // Exportar resultados
    $('#export-results-btn').on('click', function() {
        if (!currentLotteryId) return;
        
        // Crear formulario para descarga
        const form = $('<form>', {
            method: 'POST',
            action: '{{ url("scrutiny/export") }}'
        });
        
        form.append($('<input>', {
            type: 'hidden',
            name: 'lottery_id',
            value: currentLotteryId
        }));
        
        form.append($('<input>', {
            type: 'hidden',
            name: '_token',
            value: '{{ csrf_token() }}'
        }));
        
        $('body').append(form);
        form.submit();
        form.remove();
    });
    
    // Filtros
    $('#min-prize-filter, #max-prize-filter').on('input', function() {
        // Implementar filtros si es necesario
    });
});

// Función global para mostrar detalles de premios
function showPrizeDetails(number, prizes) {
    let details = `Número: ${number}\n\n`;
    prizes.forEach(prize => {
        details += `${prize.category}: ${formatCurrency(prize.amount)}\n`;
    });
    
    // Mostrar en un modal o alert
    alert(details);
}

// Función para formatear moneda (global)
function formatCurrency(amount) {
    return new Intl.NumberFormat('es-ES', {
        style: 'currency',
        currency: 'EUR'
    }).format(amount);
}

// Función para establecer rangos rápidos
function setQuickRange(start, end) {
    $('#config-start-range').val(start);
    $('#config-end-range').val(end);
}

// Función para simular progreso
function simulateProgress() {
    let progress = 0;
    const progressBar = $('#progress-bar');
    const progressText = $('#progress-text');
    
    const interval = setInterval(function() {
        progress += Math.random() * 15; // Incremento aleatorio entre 0-15%
        if (progress > 90) progress = 90; // No llegar al 100% hasta que termine
        
        progressBar.css('width', progress + '%');
        progressText.text(Math.round(progress) + '%');
        
        if (progress >= 90) {
            clearInterval(interval);
        }
    }, 200);
    
    // Limpiar intervalo cuando se complete la carga
    $(document).on('scrutinyComplete', function() {
        clearInterval(interval);
        progressBar.css('width', '100%');
        progressText.text('100%');
    });
}

$('.open-admin-scrutiny-btn').on('click', function() {
    const lotteryId = $(this).data('lottery-id');
    if (!lotteryId) return;
    $('#superAdminLotterySelect').val(String(lotteryId));
    new bootstrap.Modal(document.getElementById('newAdminScrutinyModal')).show();
});

$('#newAdminScrutinyForm').on('submit', function(e) {
    e.preventDefault();
    const lotteryId = $('#superAdminLotterySelect').val();
    const adminId = $('#superAdminAdministrationSelect').val();
    if (!lotteryId || !adminId) return;

    const btn = $(this).find('button[type="submit"]');
    btn.prop('disabled', true);

    $.ajax({
        url: '{{ route("lottery.select-administration") }}',
        method: 'POST',
        data: {
            _token: '{{ csrf_token() }}',
            administration_id: adminId
        },
        success: function() {
            const urlTemplate = '{{ route("lottery.scrutiny", "__LOTTERY_ID__") }}';
            window.location.href = urlTemplate.replace('__LOTTERY_ID__', lotteryId);
        },
        error: function() {
            btn.prop('disabled', false);
            alert('No se pudo seleccionar la administración.');
        }
    });
});
</script>
@endsection