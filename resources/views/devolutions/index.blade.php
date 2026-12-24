@extends('layouts.layout')

@section('title','Devoluciones')

@section('content')

<style>
    .empty-tables {
        text-align: center;
        padding: 40px 20px;
    }

    /* Anula .empty-tables div global (app.min.css) en el wrapper del botón. */
    .empty-tables .empty-tables-actions {
        border-radius: 0 !important;
        box-shadow: none !important;
        padding: 0 !important;
        width: auto !important;
        height: auto !important;
        background: transparent !important;
        margin-top: 0.5rem;
    }

    .empty-tables img {
        opacity: 0.3;
        filter: grayscale(100%);
    }

    .empty-tables h3 {
        color: #333;
        font-weight: 600;
        margin: 20px 0 10px 0;
    }

    .empty-tables small {
        color: #666;
        font-size: 0.9em;
    }
</style>

<!-- Start Content-->
<div class="container-fluid pl-list-page">
    
    <div class="row">
        <div class="col-12">
            <div class="page-title-box">
                <div class="page-title-right">
                    <ol class="breadcrumb m-0">
                        <li class="breadcrumb-item"><a href="{{ route('devolutions.index') }}">Devoluciones</a></li>
                        <li class="breadcrumb-item active">Lista de Devoluciones</li>
                    </ol>
                </div>
                <h4 class="page-title">Devoluciones</h4>
            </div>
        </div>
    </div>     

    <div class="row pl-list-row">
        <div class="col-12">
            <div class="card pl-list-card">
                <div class="card-body">

                    @if(!empty($fullySoldPendingClosures))
                        <div class="alert alert-warning border-warning mb-3" style="border-radius: 14px; background: #fffbeb; color: #92400e;">
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                                <div>
                                    <strong><i class="ri-checkbox-circle-line me-1"></i> Todo vendido — Pendiente de cerrar juego (Devolución 0):</strong>
                                    <ul class="mb-0 mt-1 ps-3">
                                        @foreach($fullySoldPendingClosures as $pending)
                                            <li>
                                                <strong>{{ $pending['entity_name'] }}</strong> · {{ $pending['lottery_name'] }}:
                                                {{ $pending['sold_count'] }} participaciones vendidas
                                                ({{ $pending['full_decimos_count'] }} décimo(s) completo(s),
                                                importe a pagar: <strong>{{ number_format($pending['liquidation_amount'], 2, ',', '.') }} €</strong>).
                                                <a href="{{ $pending['close_url'] }}" class="btn btn-sm ms-2" style="background: #f49200; color: #fff; border-radius: 999px; font-weight: 600;">
                                                    Confirmar todo vendido y cerrar juego
                                                </a>
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                            </div>
                        </div>
                    @endif

                    @if(($viewMode ?? 'table') === 'choose_reserve')
                        <div class="py-4 px-2">
                            <div class="text-center mb-4">
                                <h4 class="fw-bold mb-1">Selecciona el sorteo o reserva</h4>
                                <p class="text-muted mb-0">Elige sobre qué bloque quieres consultar o realizar devoluciones</p>
                            </div>
                            <div class="d-flex flex-wrap justify-content-center gap-3">
                                @foreach($entityReserves ?? [] as $opt)
                                    <a href="{{ route('devolutions.index', array_filter(['reserve_id' => $opt['reserve_id'], 'tipo' => $selectedTipo ?? null])) }}" class="pl-type-card text-decoration-none">
                                        <div class="pl-type-card-icon">
                                            <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                                <rect x="3" y="5" width="18" height="14" rx="2"/>
                                                <path d="M7 10h10M7 14h6"/>
                                            </svg>
                                        </div>
                                        <div class="pl-type-card-title">{{ $opt['lottery_name'] }}</div>
                                        <div class="small text-muted mt-1">Nº {{ $opt['numero_label'] }}</div>
                                        <div class="small fw-semibold text-dark mt-2">{{ $opt['disponibles'] }} disp. / {{ $opt['total_participaciones'] }}</div>
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @elseif(($viewMode ?? 'table') === 'choose_type')
                        <div class="py-5 px-2">
                            @if(!($isSuperOrAdmin ?? false) && count($entityReserves ?? []) > 1)
                                <div class="mb-3">
                                    <a href="{{ route('devolutions.index') }}" class="btn btn-sm btn-light rounded-pill px-3">
                                        <i class="ri-arrow-left-line"></i> Cambiar sorteo / reserva
                                    </a>
                                </div>
                            @endif
                            <div class="text-center mb-4">
                                <h4 class="fw-bold mb-1">¿Qué tipo de devolución quieres consultar?</h4>
                                <p class="text-muted mb-0">Selecciona el ámbito de devoluciones y liquidaciones</p>
                            </div>
                            <div class="d-flex flex-wrap justify-content-center gap-4">
                                <a href="{{ route('devolutions.index', array_filter(['tipo' => 'vendedor', 'reserve_id' => $selectedReserveId ?? null])) }}" class="pl-type-card text-decoration-none">
                                    <div class="pl-type-card-icon">
                                        <svg width="42" height="42" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                            <circle cx="9" cy="7" r="3"/>
                                            <path d="M3 20c0-3.3 2.7-6 6-6s6 2.7 6 6H3z"/>
                                            <path d="M16 4.5a3 3 0 0 1 0 5.5"/>
                                            <path d="M17.5 14.5c2.2.7 3.5 2.7 3.5 5.5h-4"/>
                                        </svg>
                                    </div>
                                    <div class="pl-type-card-title">Devolución<br>Vendedor</div>
                                </a>

                                @if(!empty($canAccessAdministracionAmbito))
                                <a href="{{ route('devolutions.index', array_filter(['tipo' => 'administracion', 'reserve_id' => $selectedReserveId ?? null])) }}" class="pl-type-card text-decoration-none">
                                    <div class="pl-type-card-icon">
                                        <svg width="42" height="42" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                            <path d="M4 4h16"/>
                                            <path d="M5 7h14l1 4H4l1-4z"/>
                                            <path d="M5 11v9h14v-9"/>
                                            <path d="M9 20v-5h4v5"/>
                                        </svg>
                                    </div>
                                    <div class="pl-type-card-title">Devolución<br>Administración</div>
                                </a>
                                @endif
                            </div>
                        </div>
                    @else
                    <!-- Barra superior de cambio rápido entre Vendedor / Administración -->
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            @if(!empty($canAccessAdministracionAmbito))
                            <a href="{{ route('devolutions.index', array_filter(['tipo' => 'vendedor', 'reserve_id' => $selectedReserveId ?? null])) }}"
                               class="btn btn-sm rounded-pill px-3 {{ ($selectedTipo ?? '') === 'vendedor' ? 'btn-dark' : 'btn-outline-secondary' }}">
                                Devolución Vendedor
                            </a>
                            <a href="{{ route('devolutions.index', array_filter(['tipo' => 'administracion', 'reserve_id' => $selectedReserveId ?? null])) }}"
                               class="btn btn-sm rounded-pill px-3 {{ ($selectedTipo ?? '') === 'administracion' ? 'btn-dark' : 'btn-outline-secondary' }}">
                                Devolución Administración
                            </a>
                            @else
                            <span class="btn btn-sm rounded-pill px-3 btn-dark disabled" aria-disabled="true">
                                Devolución Vendedor
                            </span>
                            @endif
                        </div>
                        @if(!($isSuperOrAdmin ?? false) && count($entityReserves ?? []) > 1)
                            <a href="{{ route('devolutions.index') }}" class="btn btn-sm btn-light rounded-pill px-3">
                                <i class="ri-arrow-left-line"></i> Cambiar sorteo / reserva
                            </a>
                        @endif
                    </div>

                    <!-- Tabla consolidada de devoluciones y liquidación -->
                    <div class="pl-list-body {{ count($consolidatedRows ?? []) > 0 ? '' : 'd-none' }}">
                        <div class="pl-list-toolbar">
                            <div class="pl-list-filters">
                                @if($isSuperOrAdmin ?? false)
                                    <select id="filter-province" class="form-select pl-filter-select" aria-label="Filtrar por provincia">
                                        <option value="">Provincia</option>
                                    </select>
                                    <select id="filter-city" class="form-select pl-filter-select" aria-label="Filtrar por localidad">
                                        <option value="">Localidad</option>
                                    </select>
                                    <select class="form-select pl-filter-select" data-pl-filter-col="2" data-placeholder="Entidad" aria-label="Filtrar por entidad">
                                        <option value="">Entidad</option>
                                    </select>
                                @endif
                                <select class="form-select pl-filter-select" data-pl-filter-col="12" data-placeholder="Estatus" aria-label="Filtrar por estatus">
                                    <option value="">Estatus</option>
                                </select>
                                <div class="pl-list-search-wrap">
                                    <i class="ri-search-line"></i>
                                    <input type="search" class="form-control pl-list-search" data-pl-search placeholder="Búsqueda" aria-label="Buscar devoluciones">
                                </div>
                            </div>
                            @unless(Auth::user()->isEntityPanelReadOnly())
                            <div class="pl-list-actions">
                                @if(!empty($canLiquidateToAdministration))
                                <a href="{{ route('devolutions.liquidate') }}" class="btn pl-add-btn pl-add-btn-outline">
                                    <i class="ri-money-dollar-circle-line"></i> Liquidar
                                </a>
                                @endif
                                <a href="{{ route('devolutions.create', $createDevolutionParams ?? []) }}" class="btn pl-add-btn">
                                    <i class="ri-add-line"></i> Añadir
                                </a>
                            </div>
                            @endunless
                        </div>

                        <div class="pl-table-wrap">
                            <table id="tabla-devoluciones" class="table pl-table nowrap w-100">
                                <thead>
                                    <tr>
                                        <th class="pl-col-check no-sort"><input type="checkbox" class="form-check-input pl-check-all" aria-label="Seleccionar todas"></th>
                                        <th>Orden ID</th>
                                        <th>{{ ($isEntitySellerDirectMode ?? false) ? 'Vendedor' : 'Entidad' }}</th>
                                        <th>Sorteo</th>
                                        <th>Número</th>
                                        <th>Importe. Num</th>
                                        <th>Participaciones</th>
                                        <th>Part. Vendidas</th>
                                        <th>Part. Disponibles</th>
                                        <th>Part. Devueltas</th>
                                        <th>Part. Anuladas</th>
                                        <th>Liquidación</th>
                                        <th>Estado</th>
                                        <th class="no-sort text-end"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($consolidatedRows ?? [] as $row)
                                        @php
                                            $saldoClass = match($row['saldo_color']) {
                                                'debt' => 'pl-liq-debt',
                                                'surplus' => 'pl-liq-surplus',
                                                default => 'pl-liq-zero',
                                            };
                                            $saldoFormatted = number_format(abs($row['saldo']), 2, ',', '.') . '€';
                                            if ($row['saldo_color'] === 'surplus') {
                                                $saldoFormatted = '-' . $saldoFormatted;
                                            }
                                        @endphp
                                        <tr class="{{ $row['is_attention'] ? 'pl-row-attention' : '' }}"
                                            data-province="{{ $row['province'] }}"
                                            data-city="{{ $row['city'] }}">
                                            <td class="pl-col-check no-click" onclick="event.stopPropagation();">
                                                <input type="checkbox" class="form-check-input pl-row-check" value="{{ $row['anchor_reserve_id'] }}" aria-label="Seleccionar fila">
                                            </td>
                                            <td>
                                                @if($row['latest_devolution_id'])
                                                    <a href="{{ route('devolutions.show', $row['latest_devolution_id']) }}" class="pl-id-link">{{ $row['orden_id'] }}</a>
                                                @else
                                                    <span class="pl-id-link">{{ $row['orden_id'] }}</span>
                                                @endif
                                            </td>
                                            <td>{{ ($isEntitySellerDirectMode ?? false) ? ($row['seller_name'] ?? $row['entity_name']) : $row['entity_name'] }}</td>
                                            <td>{{ $row['lottery_name'] }}</td>
                                            <td>{{ $row['numero_label'] }}</td>
                                            <td>{{ number_format((float) $row['importe_num'], 2, ',', '.') }}€</td>
                                            <td>{{ $row['total_participaciones'] }}</td>
                                            <td>{{ $row['vendidas'] }}</td>
                                            <td>{{ $row['disponibles'] }}</td>
                                            <td>{{ $row['devueltas'] }}</td>
                                            <td>{{ $row['anuladas'] }}</td>
                                            <td>
                                                <span class="{{ $saldoClass }}">{{ $saldoFormatted }}</span>
                                            </td>
                                            <td>
                                                <span class="pl-status-pill {{ $row['estado_class'] }}">{{ $row['estado'] }}</span>
                                            </td>
                                            <td class="no-click text-end">
                                                <div class="pl-row-actions">
                                                    @if($isEntitySellerDirectMode ?? false)
                                                        @unless(Auth::user()->isEntityPanelReadOnly())
                                                            @if($row['can_devolution'])
                                                                <a href="{{ $row['devolution_url'] }}" class="pl-row-action-btn" title="Realizar devolución de vendedor">
                                                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                                        <rect x="3" y="6" width="18" height="12" rx="2"/>
                                                                        <path d="M9 10h6M9 14h4"/>
                                                                        <line x1="4" y1="20" x2="20" y2="4"/>
                                                                    </svg>
                                                                </a>
                                                            @else
                                                                <span class="pl-row-action-btn is-disabled" title="Sin participaciones disponibles">
                                                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                                        <rect x="3" y="6" width="18" height="12" rx="2"/>
                                                                        <path d="M9 10h6M9 14h4"/>
                                                                        <line x1="4" y1="20" x2="20" y2="4"/>
                                                                    </svg>
                                                                </span>
                                                            @endif

                                                            @if(!empty($row['can_liquidate']) && !empty($row['liquidate_url']))
                                                                <a href="{{ $row['liquidate_url'] }}" class="pl-row-action-btn" title="Liquidar vendedor">
                                                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                                        <path d="M9 6h6l-1 3h-4L9 6z"/>
                                                                        <path d="M7 9h10c2 2.5 3 5.5 3 8a4 4 0 0 1-4 4H8a4 4 0 0 1-4-4c0-2.5 1-5.5 3-8z"/>
                                                                        <path d="M12 12v5"/>
                                                                        <path d="M10.5 13.5c0-.8.7-1.5 1.5-1.5s1.5.7 1.5 1.5-.7 1.5-1.5 1.5-1.5.7-1.5 1.5.7 1.5 1.5 1.5 1.5-.7 1.5-1.5"/>
                                                                    </svg>
                                                                </a>
                                                            @else
                                                                <span class="pl-row-action-btn is-disabled" title="Sin importe pendiente">
                                                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                                        <path d="M9 6h6l-1 3h-4L9 6z"/>
                                                                        <path d="M7 9h10c2 2.5 3 5.5 3 8a4 4 0 0 1-4 4H8a4 4 0 0 1-4-4c0-2.5 1-5.5 3-8z"/>
                                                                        <path d="M12 12v5"/>
                                                                        <path d="M10.5 13.5c0-.8.7-1.5 1.5-1.5s1.5.7 1.5 1.5-.7 1.5-1.5 1.5-1.5.7-1.5 1.5.7 1.5 1.5 1.5 1.5-.7 1.5-1.5"/>
                                                                    </svg>
                                                                </span>
                                                            @endif
                                                        @endunless

                                                        <button type="button"
                                                            class="pl-row-action-btn btn-documents-modal"
                                                            data-entity-id="{{ $row['entity_id'] }}"
                                                            data-lottery-id="{{ $row['lottery_id'] }}"
                                                            data-reserve-id="{{ $row['anchor_reserve_id'] }}"
                                                            data-tipo="vendedor"
                                                            data-seller-id="{{ $row['seller_id'] }}"
                                                            data-entity-name="{{ $row['seller_name'] }}"
                                                            data-lottery-name="{{ $row['lottery_name'] }}"
                                                            data-numero-label="{{ $row['numero_label'] }}"
                                                            title="Documentos y justificantes PDF">
                                                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#dc2626" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                                                <polyline points="14 2 14 8 20 8"/>
                                                                <line x1="9" y1="13" x2="15" y2="13"/>
                                                                <line x1="9" y1="17" x2="13" y2="17"/>
                                                            </svg>
                                                        </button>
                                                    @else
                                                    @unless(Auth::user()->isEntityPanelReadOnly())
                                                        @if(($selectedTipo ?? 'administracion') === 'vendedor')
                                                            @if($row['can_devolution'])
                                                                <button type="button"
                                                                    class="pl-row-action-btn btn-sellers-breakdown"
                                                                    data-entity-id="{{ $row['entity_id'] }}"
                                                                    data-lottery-id="{{ $row['lottery_id'] }}"
                                                                    data-reserve-id="{{ $row['anchor_reserve_id'] }}"
                                                                    data-entity-name="{{ $row['entity_name'] }}"
                                                                    data-lottery-name="{{ $row['lottery_name'] }}"
                                                                    data-numero-label="{{ $row['numero_label'] }}"
                                                                    title="Ver vendedores y devolver">
                                                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                                        <rect x="3" y="6" width="18" height="12" rx="2"/>
                                                                        <path d="M9 10h6M9 14h4"/>
                                                                        <line x1="4" y1="20" x2="20" y2="4"/>
                                                                    </svg>
                                                                </button>
                                                            @else
                                                                <span class="pl-row-action-btn is-disabled" title="Sin participaciones disponibles">
                                                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                                        <rect x="3" y="6" width="18" height="12" rx="2"/>
                                                                        <path d="M9 10h6M9 14h4"/>
                                                                        <line x1="4" y1="20" x2="20" y2="4"/>
                                                                    </svg>
                                                                </span>
                                                            @endif
                                                        @elseif($row['can_devolution'])
                                                            <a href="{{ $row['devolution_url'] }}" class="pl-row-action-btn" title="Realizar devolución">
                                                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                                    <rect x="3" y="6" width="18" height="12" rx="2"/>
                                                                    <path d="M9 10h6M9 14h4"/>
                                                                    <line x1="4" y1="20" x2="20" y2="4"/>
                                                                </svg>
                                                            </a>
                                                        @else
                                                            <span class="pl-row-action-btn is-disabled" title="Sin participaciones disponibles">
                                                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                                    <rect x="3" y="6" width="18" height="12" rx="2"/>
                                                                    <path d="M9 10h6M9 14h4"/>
                                                                    <line x1="4" y1="20" x2="20" y2="4"/>
                                                                </svg>
                                                            </span>
                                                        @endif
                                                    @endunless

                                                    @if(($selectedTipo ?? 'administracion') === 'vendedor')
                                                        @unless(Auth::user()->isEntityPanelReadOnly())
                                                            <button type="button"
                                                                class="pl-row-action-btn btn-sellers-breakdown {{ $row['economic_enabled'] ? '' : 'is-disabled' }}"
                                                                data-entity-id="{{ $row['entity_id'] }}"
                                                                data-lottery-id="{{ $row['lottery_id'] }}"
                                                                data-reserve-id="{{ $row['anchor_reserve_id'] }}"
                                                                data-entity-name="{{ $row['entity_name'] }}"
                                                                data-lottery-name="{{ $row['lottery_name'] }}"
                                                                data-numero-label="{{ $row['numero_label'] }}"
                                                                title="Liquidar vendedores">
                                                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                                    <path d="M9 6h6l-1 3h-4L9 6z"/>
                                                                    <path d="M7 9h10c2 2.5 3 5.5 3 8a4 4 0 0 1-4 4H8a4 4 0 0 1-4-4c0-2.5 1-5.5 3-8z"/>
                                                                    <path d="M12 12v5"/>
                                                                    <path d="M10.5 13.5c0-.8.7-1.5 1.5-1.5s1.5.7 1.5 1.5-.7 1.5-1.5 1.5-1.5.7-1.5 1.5.7 1.5 1.5 1.5 1.5-.7 1.5-1.5"/>
                                                                </svg>
                                                            </button>
                                                        @endunless
                                                    @elseif($canManageEconomicEntries)
                                                        @if($row['economic_enabled'])
                                                            <a href="{{ route('devolutions.create', ['entity_id' => $row['entity_id'], 'lottery_id' => $row['lottery_id'], 'reserve_id' => $row['anchor_reserve_id'], 'tipo' => 'administracion', 'step' => 'liquidacion']) }}"
                                                                class="pl-row-action-btn"
                                                                title="Liquidación económica">
                                                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                                    <path d="M9 6h6l-1 3h-4L9 6z"/>
                                                                    <path d="M7 9h10c2 2.5 3 5.5 3 8a4 4 0 0 1-4 4H8a4 4 0 0 1-4-4c0-2.5 1-5.5 3-8z"/>
                                                                    <path d="M12 12v5"/>
                                                                    <path d="M10.5 13.5c0-.8.7-1.5 1.5-1.5s1.5.7 1.5 1.5-.7 1.5-1.5 1.5-1.5.7-1.5 1.5.7 1.5 1.5 1.5 1.5-.7 1.5-1.5"/>
                                                                </svg>
                                                            </a>
                                                        @else
                                                            <span class="pl-row-action-btn is-disabled" title="Liquidación completada">
                                                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                                    <path d="M9 6h6l-1 3h-4L9 6z"/>
                                                                    <path d="M7 9h10c2 2.5 3 5.5 3 8a4 4 0 0 1-4 4H8a4 4 0 0 1-4-4c0-2.5 1-5.5 3-8z"/>
                                                                    <path d="M12 12v5"/>
                                                                    <path d="M10.5 13.5c0-.8.7-1.5 1.5-1.5s1.5.7 1.5 1.5-.7 1.5-1.5 1.5-1.5.7-1.5 1.5.7 1.5 1.5 1.5 1.5-.7 1.5-1.5"/>
                                                                </svg>
                                                            </span>
                                                        @endif
                                                    @elseif(!Auth::user()->isEntityPanelReadOnly() && ($selectedTipo ?? 'administracion') === 'administracion')
                                                        @if($row['can_edit_prize_mode'] ?? true)
                                                            <a href="{{ route('devolutions.create', ['entity_id' => $row['entity_id'], 'lottery_id' => $row['lottery_id'], 'reserve_id' => $row['anchor_reserve_id'], 'tipo' => 'administracion', 'step' => 'liquidacion']) }}"
                                                                class="pl-row-action-btn"
                                                                title="{{ !empty($row['has_prize_mode_locked']) ? 'Cambiar forma de pago de premios (actual: ' . ($row['prize_mode_label'] ?? '') . ') — disponible hasta el día anterior al sorteo' : 'Cierre y modalidad de pago de premios' }}">
                                                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                                    <path d="M9 6h6l-1 3h-4L9 6z"/>
                                                                    <path d="M7 9h10c2 2.5 3 5.5 3 8a4 4 0 0 1-4 4H8a4 4 0 0 1-4-4c0-2.5 1-5.5 3-8z"/>
                                                                    <path d="M12 12v5"/>
                                                                    <path d="M10.5 13.5c0-.8.7-1.5 1.5-1.5s1.5.7 1.5 1.5-.7 1.5-1.5 1.5-1.5.7-1.5 1.5.7 1.5 1.5 1.5 1.5-.7 1.5-1.5"/>
                                                                </svg>
                                                            </a>
                                                        @else
                                                            <span class="pl-row-action-btn is-disabled" title="Plazo cerrado: no se puede modificar la forma de pago desde el día del sorteo (solo Super Admin)">
                                                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                                    <path d="M9 6h6l-1 3h-4L9 6z"/>
                                                                    <path d="M7 9h10c2 2.5 3 5.5 3 8a4 4 0 0 1-4 4H8a4 4 0 0 1-4-4c0-2.5 1-5.5 3-8z"/>
                                                                    <path d="M12 12v5"/>
                                                                    <path d="M10.5 13.5c0-.8.7-1.5 1.5-1.5s1.5.7 1.5 1.5-.7 1.5-1.5 1.5-1.5.7-1.5 1.5.7 1.5 1.5 1.5 1.5-.7 1.5-1.5"/>
                                                                </svg>
                                                            </span>
                                                        @endif
                                                    @endif

                                                    <button type="button"
                                                        class="pl-row-action-btn btn-documents-modal"
                                                        data-entity-id="{{ $row['entity_id'] }}"
                                                        data-lottery-id="{{ $row['lottery_id'] }}"
                                                        data-reserve-id="{{ $row['anchor_reserve_id'] }}"
                                                        data-tipo="{{ $selectedTipo ?? 'administracion' }}"
                                                        data-entity-name="{{ $row['entity_name'] }}"
                                                        data-lottery-name="{{ $row['lottery_name'] }}"
                                                        data-numero-label="{{ $row['numero_label'] }}"
                                                        title="Documentos y justificantes PDF">
                                                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#dc2626" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                                            <polyline points="14 2 14 8 20 8"/>
                                                            <line x1="9" y1="13" x2="15" y2="13"/>
                                                            <line x1="9" y1="17" x2="13" y2="17"/>
                                                        </svg>
                                                    </button>
                                                    @endif
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        <div class="pl-table-footer">
                            <span>Page</span>
                            <div class="pl-page-nav"></div>
                            <select class="pl-page-size" aria-label="Registros por página">
                                <option value="10">10</option>
                                <option value="20">20</option>
                                <option value="30" selected>30</option>
                                <option value="50">50</option>
                                <option value="100">100</option>
                            </select>
                        </div>
                    </div>

                    <div class="{{ count($consolidatedRows ?? []) == 0 ? '' : 'd-none' }}">
                        <div class="d-flex align-items-center gap-1">
                            <div class="empty-tables">
                                <div class="empty-tables-icon" style="padding: 44px 12px">
                                    <img src="{{url('icons_/participaciones.svg')}}" alt="" width="110px">
                                </div>

                                <h3 class="mb-0">No hay Devoluciones</h3>
                                @unless(Auth::user()->isEntityPanelReadOnly())
                                <small>Añade Devoluciones o liquida una entidad/sorteo</small>

                                <br>

                                <div class="d-flex justify-content-center gap-2 mt-2 flex-wrap empty-tables-actions">
                                    @if(!empty($canLiquidateToAdministration))
                                    <a href="{{ route('devolutions.liquidate') }}" style="border-radius: 30px; min-width: 150px;" class="btn btn-md btn-outline-dark"><i style="position: relative; top: 2px;" class="ri-money-dollar-circle-line"></i> Liquidar</a>
                                    @endif
                                    <a href="{{ route('devolutions.create', $createDevolutionParams ?? []) }}" style="border-radius: 30px; width: 150px;" class="btn btn-md btn-dark"><i style="position: relative; top: 2px;" class="ri-add-line"></i> Añadir</a>
                                </div>
                                @else
                                <small class="text-muted">Puede consultar aquí las devoluciones registradas por el gestor.</small>
                                @endunless
                            </div>
                        </div>
                    </div>
                    @endif

                </div>
            </div>
        </div>
    </div>

</div>

<!-- Modal recoger firma de vendedor offline -->
<div class="modal fade" id="modal-sign-devolution" tabindex="-1" aria-labelledby="modalSignDevolutionLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius: 20px; border: 1px solid #e5e7eb; box-shadow: 0 18px 40px rgba(15, 23, 42, 0.14);">
            <div class="modal-header border-0 pb-2 pt-4 px-4">
                <div>
                    <h5 class="modal-title fw-bold mb-0" id="modalSignDevolutionLabel">Firma del vendedor offline</h5>
                    <div class="small text-muted" id="sign-devolution-subtitle"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body px-4 pt-2 pb-3">
                <div class="p-2 bg-light border rounded-3 text-center">
                    <canvas id="seller-signature-pad" width="420" height="160" style="width:100%; height:160px; background:#fff; border-radius:8px; border:1px dashed #cbd5e1; touch-action:none; cursor:crosshair;"></canvas>
                </div>
                <div class="d-flex justify-content-between align-items-center mt-2">
                    <small class="text-muted">El vendedor debe firmar dentro del recuadro.</small>
                    <button type="button" class="btn btn-sm btn-light rounded-pill px-3" id="btn-clear-signature-pad">Limpiar</button>
                </div>
            </div>
            <div class="modal-footer border-0 px-4 pb-4 pt-1">
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn rounded-pill px-4 fw-bold" id="btn-save-signature-pad" style="background-color: #e78307; color: #111827;">Guardar firma</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Documentos y Justificantes PDF -->
<div class="modal fade" id="modal-documents" tabindex="-1" aria-labelledby="modalDocumentsLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content" style="border-radius: 20px; border: 1px solid #e5e7eb;">
            <div class="modal-header border-0 pb-2">
                <div>
                    <h5 class="modal-title fw-bold mb-0" id="modalDocumentsLabel">Documentos y Justificantes (PDF)</h5>
                    <small class="text-muted" id="documents-modal-subtitle"></small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body pt-2">
                <div class="d-flex align-items-center justify-content-between p-3 rounded-3 bg-light border mb-3">
                    <div>
                        <div class="fw-bold text-dark">Liquidación Económica Final</div>
                        <small class="text-muted">Resumen consolidado de inventario, apuntes económicos y saldo</small>
                    </div>
                    <a href="#" target="_blank" id="btn-download-final-settlement-pdf" class="btn btn-sm btn-dark rounded-pill px-3">
                        <i class="ri-file-pdf-line me-1"></i> Descargar PDF
                    </a>
                </div>

                <div class="mb-3">
                    <h6 class="fw-bold mb-2">Justificantes de Devoluciones</h6>
                    <div id="documents-devolutions-list" class="border rounded-3 p-2" style="max-height: 170px; overflow-y: auto;">
                        <div class="text-muted small text-center py-2">Cargando...</div>
                    </div>
                </div>

                <div>
                    <h6 class="fw-bold mb-2">Justificantes de Apuntes Económicos</h6>
                    <div id="documents-economic-list" class="border rounded-3 p-2" style="max-height: 170px; overflow-y: auto;">
                        <div class="text-muted small text-center py-2">Cargando...</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal Foto Finish de Vendedores (Devolución Vendedor) -->
<div class="modal fade" id="modal-sellers-breakdown" tabindex="-1" aria-labelledby="modalSellersBreakdownLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content" style="border-radius: 20px; border: 1px solid #e5e7eb;">
            <div class="modal-header border-0 pb-2">
                <div>
                    <h5 class="modal-title fw-bold mb-0" id="modalSellersBreakdownLabel">Situación Individual de Vendedores</h5>
                    <small class="text-muted" id="sellers-modal-subtitle"></small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body pt-2">
                <div class="table-responsive">
                    <table class="table pl-table align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Vendedor</th>
                                <th>Asignadas</th>
                                <th>Vendidas</th>
                                <th>Disponibles</th>
                                <th>Devueltas</th>
                                <th>Pendiente Liquidar</th>
                                <th>Estado</th>
                                <th class="text-end">Acción</th>
                            </tr>
                        </thead>
                        <tbody id="sellers-breakdown-tbody">
                            <tr><td colspan="8" class="text-center text-muted py-4">Cargando vendedores...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
<!-- Modal confirmación irreversible de apunte económico -->
<div class="modal fade" id="modal-confirm-economic-entry" tabindex="-1" aria-labelledby="modalConfirmEconomicEntryLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius: 20px; border: 1px solid #e5e7eb; box-shadow: 0 18px 40px rgba(15, 23, 42, 0.14);">
            <div class="modal-header border-0 pb-2 pt-4 px-4">
                <div class="d-flex align-items-center gap-3">
                    <div class="d-flex align-items-center justify-content-center flex-shrink-0" style="width: 42px; height: 42px; border-radius: 12px; background: #fee2e2; color: #dc2626;">
                        <i class="ri-alert-line fs-4"></i>
                    </div>
                    <div>
                        <h5 class="modal-title fw-bold mb-0 text-dark" id="modalConfirmEconomicEntryLabel">Confirmar apunte económico</h5>
                        <div class="small text-muted">Operación irreversible</div>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body px-4 pt-2 pb-3">
                <div id="confirm-economic-entry-body" class="p-3 mb-3" style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 14px; font-size: 0.9rem; color: #334155;"></div>
                <div class="p-3" style="background: #fef2f2; border: 1px solid #fecaca; border-radius: 12px; font-size: 0.85rem; color: #991b1b;">
                    <strong>Acción definitiva:</strong> este apunte no podrá modificarse ni eliminarse bajo ningún concepto. ¿Está seguro de continuar?
                </div>
            </div>
            <div class="modal-footer border-0 px-4 pb-4 pt-1">
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn rounded-pill px-4 fw-bold" id="btn-confirm-economic-entry-accept" style="background-color: #e78307; color: #111827;">Sí, registrar apunte</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modal-economic-entries" tabindex="-1" aria-labelledby="modalEconomicEntriesLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content" style="border-radius: 20px; border: 1px solid #e5e7eb;">
            <div class="modal-header border-0 pb-2">
                <div>
                    <h5 class="modal-title fw-bold mb-0" id="modalEconomicEntriesLabel">Apuntes Económicos</h5>
                    <small class="text-muted" id="economic-modal-subtitle"></small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body pt-2">
                <div class="row g-2 mb-3">
                    <div class="col-md-4">
                        <div class="p-3 rounded-3 bg-light border">
                            <div class="small text-muted">Importe jugado vendido</div>
                            <div class="fs-5 fw-bold" id="economic-summary-expected">0,00€</div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="p-3 rounded-3 bg-light border">
                            <div class="small text-muted">Pagos netos registrados</div>
                            <div class="fs-5 fw-bold" id="economic-summary-paid">0,00€</div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="p-3 rounded-3 bg-light border">
                            <div class="small text-muted">Saldo actual</div>
                            <div class="fs-5 fw-bold" id="economic-summary-saldo">0,00€</div>
                        </div>
                    </div>
                </div>

                <form id="form-economic-entry" class="border rounded-3 p-3 mb-3">
                    <input type="hidden" id="economic-entity-id">
                    <input type="hidden" id="economic-lottery-id">
                    <input type="hidden" id="economic-reserve-id">

                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small" for="economic-entry-type">Tipo de apunte</label>
                            <select id="economic-entry-type" class="form-select" required>
                                <option value="payment">Pago Entidad → Administración</option>
                                <option value="surplus_refund">Devolución superávit Admin → Entidad</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small" for="economic-amount">Importe (€)</label>
                            <input type="number" id="economic-amount" class="form-control" step="0.01" min="0.01" required placeholder="0.00">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small" for="economic-method">Método de pago</label>
                            <select id="economic-method" class="form-select" required>
                                <option value="transferencia">Transferencia</option>
                                <option value="efectivo">Efectivo</option>
                                <option value="bizum">Bizum</option>
                                <option value="otro">Otro</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold small" for="economic-notes">Concepto / Notas</label>
                            <input type="text" id="economic-notes" class="form-control" maxlength="500" placeholder="Ej: Ingreso parcial en cuenta o devolución por donativo incluido">
                        </div>
                    </div>

                    <div class="d-flex justify-content-end gap-2 mt-3">
                        <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-dark rounded-pill px-4" id="btn-save-economic-entry">Guardar apunte</button>
                    </div>
                </form>

                <div>
                    <h6 class="fw-bold mb-2">Historial de apuntes</h6>
                    <div id="economic-entries-history" class="border rounded-3 p-2" style="max-height: 220px; overflow-y: auto;">
                        <div class="text-muted small text-center py-3">Cargando apuntes...</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

@endsection

@section('scripts')

<script>
$(document).ready(function() {
    const $provinceSelect = $('#filter-province');
    const $citySelect = $('#filter-city');
    const provinces = new Set();
    const cities = new Set();

    $('#tabla-devoluciones tbody tr').each(function() {
        const prov = ($(this).data('province') || '').toString().trim();
        const city = ($(this).data('city') || '').toString().trim();
        if (prov) provinces.add(prov);
        if (city) cities.add(city);
});

    Array.from(provinces).sort((a, b) => a.localeCompare(b, 'es')).forEach(function(prov) {
        $provinceSelect.append(new Option(prov, prov));
});
    Array.from(cities).sort((a, b) => a.localeCompare(b, 'es')).forEach(function(city) {
        $citySelect.append(new Option(city, city));
});

    $.fn.dataTable.ext.search.push(function(settings, data, dataIndex) {
        if (settings.nTable.id !== 'tabla-devoluciones') {
            return true;
        }
        const selectedProv = ($provinceSelect.val() || '').trim();
        const selectedCity = ($citySelect.val() || '').trim();
        if (!selectedProv && !selectedCity) {
            return true;
        }
        const rowNode = settings.aoData[dataIndex].nTr;
        if (!rowNode) {
            return true;
        }
        const rowProv = (rowNode.getAttribute('data-province') || '').trim();
        const rowCity = (rowNode.getAttribute('data-city') || '').trim();
        if (selectedProv && rowProv !== selectedProv) {
            return false;
        }
        if (selectedCity && rowCity !== selectedCity) {
            return false;
        }
        return true;
});

    const tablaDevoluciones = initPartilotTable({
        table: '#tabla-devoluciones',
        pageLength: 30
});

    $provinceSelect.on('change', function() {
        if (tablaDevoluciones) tablaDevoluciones.draw();
});
    $citySelect.on('change', function() {
        if (tablaDevoluciones) tablaDevoluciones.draw();
});

    const economicModalEl = document.getElementById('modal-economic-entries');
    const economicModal = economicModalEl ? new bootstrap.Modal(economicModalEl) : null;

    function formatEuro(val) {
        const num = parseFloat(val || 0);
        return num.toLocaleString('es-ES', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + '€';
    }

    function renderEconomicSummary(summary) {
        $('#economic-summary-expected').text(formatEuro(summary.played_expected));
        $('#economic-summary-paid').text(formatEuro(summary.pagos_netos));

        const saldo = parseFloat(summary.saldo || 0);
        const $saldoEl = $('#economic-summary-saldo');
        $saldoEl.removeClass('text-danger text-success text-dark');
        if (saldo > 0.009) {
            $saldoEl.addClass('text-danger').text(formatEuro(saldo));
            $('#economic-entry-type').val('payment');
            $('#economic-amount').val(saldo.toFixed(2));
        } else if (saldo < -0.009) {
            $saldoEl.addClass('text-success').text('-' + formatEuro(Math.abs(saldo)));
            $('#economic-entry-type').val('surplus_refund');
            $('#economic-amount').val(Math.abs(saldo).toFixed(2));
        } else {
            $saldoEl.addClass('text-dark').text('0,00€');
            $('#economic-amount').val('');
        }
    }

    const canManageEconomicEntries = @json((bool) ($canManageEconomicEntries ?? false));
    const deletePaymentUrlTemplate = @json(url('devolutions/__DEV__/payments/__PAY__'));

    function paymentDeleteUrl(devolutionId, paymentId) {
        return deletePaymentUrlTemplate
            .replace('__DEV__', encodeURIComponent(devolutionId))
            .replace('__PAY__', encodeURIComponent(paymentId));
    }

    function renderEconomicEntries(entries) {
        const $container = $('#economic-entries-history');
        if (!entries || entries.length === 0) {
            $container.html('<div class="text-muted small text-center py-3">No hay apuntes económicos registrados todavía.</div>');
            return;
        }

        let html = '<div class="list-group list-group-flush">';
        entries.forEach(function(item) {
            const isRefund = item.type === 'surplus_refund' || Number(item.amount) < 0;
            const badgeClass = isRefund ? 'bg-success-subtle text-success' : 'bg-primary-subtle text-primary';
            const badgeText = item.type_label || (isRefund ? 'Devolución superávit' : 'Pago entidad');
            const amountText = (isRefund ? '-' : '+') + formatEuro(Math.abs(item.amount));
            const canDelete = canManageEconomicEntries && item.can_delete && item.devolution_id && item.id;
            const deleteBtn = canDelete
                ? `<button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-2 py-0 btn-delete-economic-entry" data-devolution-id="${item.devolution_id}" data-payment-id="${item.id}" title="Borrar apunte"><i class="ri-delete-bin-line"></i> Borrar</button>`
                : '';

            html += `
                <div class="list-group-item d-flex justify-content-between align-items-center px-2 py-2">
                    <div>
                        <span class="badge ${badgeClass} me-2">${badgeText}</span>
                        <span class="small fw-semibold">${item.method || ''}</span>
                        <span class="small text-muted ms-2">${item.date || ''}</span>
                        ${item.notes ? `<div class="small text-muted mt-1">${$('<div>').text(item.notes).html()}</div>` : ''}
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <span class="fw-bold ${isRefund ? 'text-success' : 'text-dark'}">${amountText}</span>
                        ${item.pdf_url ? `<a href="${item.pdf_url}" target="_blank" class="btn btn-sm btn-outline-danger rounded-pill px-2 py-0" title="Descargar justificante PDF"><i class="ri-file-pdf-line"></i> PDF</a>` : ''}
                        ${deleteBtn}
                    </div>
                </div>
            `;
        });
        html += '</div>';
        $container.html(html);
    }

    function reloadEconomicEntriesModal() {
        const entityId = $('#economic-entity-id').val();
        const lotteryId = $('#economic-lottery-id').val();
        const reserveId = $('#economic-reserve-id').val();
        if (!entityId || !lotteryId || !reserveId) return;
        $('#economic-entries-history').html('<div class="text-muted small text-center py-3">Cargando apuntes...</div>');
        $.get("{{ route('devolutions.economic-entries') }}", {
            entity_id: entityId,
            lottery_id: lotteryId,
            reserve_id: reserveId
        }).done(function(res) {
            if (res && res.success) {
                renderEconomicSummary(res.summary);
                renderEconomicEntries(res.entries);
            }
        }).fail(function() {
            $('#economic-entries-history').html('<div class="text-danger small text-center py-3">Error al cargar los apuntes.</div>');
        });
    }

    $(document).on('click', '.btn-delete-economic-entry', function() {
        const $btn = $(this);
        const devolutionId = $btn.data('devolution-id');
        const paymentId = $btn.data('payment-id');
        if (!devolutionId || !paymentId) return;
        if (!confirm('¿Borrar este apunte económico? Esta acción no se puede deshacer.')) return;

        $btn.prop('disabled', true).text('Borrando...');
        $.ajax({
            url: paymentDeleteUrl(devolutionId, paymentId),
            method: 'DELETE',
            headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' }
        }).done(function(res) {
            if (res && res.success) {
                window.location.reload();
            } else {
                alert((res && res.message) || 'No se pudo borrar el apunte.');
                $btn.prop('disabled', false).html('<i class="ri-delete-bin-line"></i> Borrar');
            }
        }).fail(function(xhr) {
            const msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Error al borrar el apunte.';
            alert(msg);
            $btn.prop('disabled', false).html('<i class="ri-delete-bin-line"></i> Borrar');
        });
    });

    $(document).on('click', '.btn-economic-entries', function() {
        if (!economicModal) return;
        const $btn = $(this);
        const entityId = $btn.data('entity-id');
        const lotteryId = $btn.data('lottery-id');
        const reserveId = $btn.data('reserve-id');
        const entityName = $btn.data('entity-name');
        const lotteryName = $btn.data('lottery-name');
        const numeroLabel = $btn.data('numero-label');

        $('#economic-entity-id').val(entityId);
        $('#economic-lottery-id').val(lotteryId);
        $('#economic-reserve-id').val(reserveId);
        $('#economic-notes').val('');
        $('#economic-modal-subtitle').text(`${entityName} · Sorteo ${lotteryName} · Nº ${numeroLabel}`);
        $('#economic-entries-history').html('<div class="text-muted small text-center py-3">Cargando apuntes...</div>');

        economicModal.show();

        $.get("{{ route('devolutions.economic-entries') }}", {
            entity_id: entityId,
            lottery_id: lotteryId,
            reserve_id: reserveId
        }).done(function(res) {
            if (res && res.success) {
                renderEconomicSummary(res.summary);
                renderEconomicEntries(res.entries);
            }
        }).fail(function() {
            $('#economic-entries-history').html('<div class="text-danger small text-center py-3">Error al cargar los apuntes.</div>');
});
});

    const confirmEconomicModalEl = document.getElementById('modal-confirm-economic-entry');
    const confirmEconomicModal = confirmEconomicModalEl ? new bootstrap.Modal(confirmEconomicModalEl) : null;
    let economicEntryConfirmed = false;

    let economicEntrySaving = false;

    $('#btn-confirm-economic-entry-accept').on('click', function() {
        if (economicEntrySaving) return;
        if (confirmEconomicModal) confirmEconomicModal.hide();
        economicEntryConfirmed = true;
        $('#form-economic-entry').trigger('submit');
    });

    $('#form-economic-entry').on('submit', function(e) {
        e.preventDefault();
        if (economicEntrySaving) return;
        if (!economicEntryConfirmed && confirmEconomicModal) {
            const amt = parseFloat($('#economic-amount').val()) || 0;
            const typeText = $('#economic-entry-type option:selected').text().trim();
            const methodText = $('#economic-method option:selected').text().trim();
            $('#confirm-economic-entry-body').html(
                `Se va a registrar un apunte de <strong>${formatEuro(amt)}</strong> (${$('<div>').text(typeText).html()} · ${$('<div>').text(methodText).html()}).`
            );
            confirmEconomicModal.show();
            return;
        }
        economicEntryConfirmed = false;
        economicEntrySaving = true;
        const $saveBtn = $('#btn-save-economic-entry');
        const $confirmBtn = $('#btn-confirm-economic-entry-accept');
        $saveBtn.prop('disabled', true).text('Guardando...');
        $confirmBtn.prop('disabled', true);

        $.ajax({
            url: "{{ route('devolutions.economic-entries.store') }}",
            method: 'POST',
            data: {
                _token: '{{ csrf_token() }}',
                entity_id: $('#economic-entity-id').val(),
                lottery_id: $('#economic-lottery-id').val(),
                reserve_id: $('#economic-reserve-id').val(),
                entry_type: $('#economic-entry-type').val(),
                amount: $('#economic-amount').val(),
                payment_method: $('#economic-method').val(),
                notes: $('#economic-notes').val()
            },
            success: function(res) {
                if (res && res.success) {
                    window.location.reload();
                } else {
                    alert(res.message || 'No se pudo guardar el apunte económico.');
                    economicEntrySaving = false;
                    $saveBtn.prop('disabled', false).text('Guardar apunte');
                    $confirmBtn.prop('disabled', false);
                }
            },
            error: function(xhr) {
                const msg = xhr.responseJSON && xhr.responseJSON.message
                    ? xhr.responseJSON.message
                    : 'Error al guardar el apunte económico.';
                alert(msg);
                economicEntrySaving = false;
                $saveBtn.prop('disabled', false).text('Guardar apunte');
                $confirmBtn.prop('disabled', false);
            }
        });
    });

    const sellersModalEl = document.getElementById('modal-sellers-breakdown');
    const sellersModal = sellersModalEl ? new bootstrap.Modal(sellersModalEl) : null;

    $(document).on('click', '.btn-sellers-breakdown', function() {
        if (!sellersModal) return;
        const $btn = $(this);
        const entityId = $btn.data('entity-id');
        const lotteryId = $btn.data('lottery-id');
        const reserveId = $btn.data('reserve-id');
        const entityName = $btn.data('entity-name');
        const lotteryName = $btn.data('lottery-name');
        const numeroLabel = $btn.data('numero-label');

        $('#sellers-modal-subtitle').text(`${entityName} · Sorteo ${lotteryName} · Nº ${numeroLabel}`);
        $('#sellers-breakdown-tbody').html('<tr><td colspan="8" class="text-center text-muted py-4">Cargando vendedores...</td></tr>');
        sellersModal.show();

        $.get("{{ route('devolutions.entity-sellers-breakdown') }}", {
            entity_id: entityId,
            lottery_id: lotteryId,
            reserve_id: reserveId
        }).done(function(res) {
            const sellers = (res && res.sellers) ? res.sellers : [];
            if (sellers.length === 0) {
                $('#sellers-breakdown-tbody').html('<tr><td colspan="8" class="text-center text-muted py-4">No hay vendedores con participaciones asignadas en este bloque.</td></tr>');
                return;
            }
            let rowsHtml = '';
            sellers.forEach(function(s) {
                const isLiq = s.estado === 'Liquidado';
                const pillClass = isLiq ? 'is-active' : 'is-pending';
                const debtClass = s.pending_amount > 0.009 ? 'pl-liq-debt' : 'pl-liq-zero';
                let actionHtml = `<span class="btn btn-sm btn-light rounded-pill px-3 disabled">Liquidado</span>`;
                if (s.can_devolution) {
                    actionHtml = `<a href="${s.devolution_url}" class="btn btn-sm btn-dark rounded-pill px-3">Devolver</a>`;
                } else if (s.can_liquidate) {
                    actionHtml = `<a href="${s.liquidate_url}" class="btn btn-sm rounded-pill px-3 fw-bold" style="background-color: #e78307; color: #333;">Liquidar</a>`;
                }
                const pdfBtnHtml = s.pdf_url
                    ? `<a href="${s.pdf_url}" target="_blank" class="btn btn-sm btn-outline-danger rounded-pill px-2 ms-1" title="Descargar último PDF del vendedor"><i class="ri-file-pdf-line"></i></a>`
                    : '';

                rowsHtml += `
                    <tr>
                        <td class="fw-semibold">${$('<div>').text(s.name).html()}</td>
                        <td>${s.asignadas}</td>
                        <td>${s.vendidas}</td>
                        <td>${s.disponibles}</td>
                        <td>${s.devueltas}</td>
                        <td><span class="${debtClass}">${formatEuro(s.pending_amount)}</span></td>
                        <td><span class="pl-status-pill ${pillClass}">${s.estado}</span></td>
                        <td class="text-end">${actionHtml}${pdfBtnHtml}</td>
                    </tr>
                `;
});
            $('#sellers-breakdown-tbody').html(rowsHtml);
        }).fail(function() {
            $('#sellers-breakdown-tbody').html('<tr><td colspan="8" class="text-center text-danger py-4">Error al cargar la situación de los vendedores.</td></tr>');
});
});

    const documentsModalEl = document.getElementById('modal-documents');
    const documentsModal = documentsModalEl ? new bootstrap.Modal(documentsModalEl) : null;

    $(document).on('click', '.btn-documents-modal', function() {
        if (!documentsModal) return;
        const $btn = $(this);
        const entityId = $btn.data('entity-id');
        const lotteryId = $btn.data('lottery-id');
        const reserveId = $btn.data('reserve-id');
        const tipo = $btn.data('tipo') || 'administracion';
        const sellerId = $btn.data('seller-id') || '';
        const entityName = $btn.data('entity-name');
        const lotteryName = $btn.data('lottery-name');
        const numeroLabel = $btn.data('numero-label');

        $('#documents-modal-subtitle').text(`${entityName} · Sorteo ${lotteryName} · Nº ${numeroLabel}`);
        $('#documents-devolutions-list').html('<div class="text-muted small text-center py-2">Cargando...</div>');
        $('#documents-economic-list').html('<div class="text-muted small text-center py-2">Cargando...</div>');
        $('#btn-download-final-settlement-pdf').attr('href', '#');
        documentsModal.show();

        $.get("{{ route('devolutions.documents') }}", {
            entity_id: entityId,
            lottery_id: lotteryId,
            reserve_id: reserveId,
            tipo: tipo,
            seller_id: sellerId
        }).done(function(res) {
            if (!res || !res.success) return;
            $('#btn-download-final-settlement-pdf').attr('href', res.final_settlement_pdf_url || '#');

            const devs = res.devolutions || [];
            if (devs.length === 0) {
                $('#documents-devolutions-list').html('<div class="text-muted small text-center py-2">Sin devoluciones físicas registradas.</div>');
            } else {
                let html = '<div class="list-group list-group-flush">';
                devs.forEach(function(d) {
                    const who = d.seller_name ? ` · ${$('<div>').text(d.seller_name).html()}` : '';
                    let statusBadge = '';
                    if (d.is_offline_seller) {
                        statusBadge = d.seller_signed_at
                            ? `<span class="badge bg-success-subtle text-success border border-success-subtle ms-2">Firmada</span>`
                            : `<span class="badge bg-warning-subtle text-warning border border-warning-subtle ms-2">Sin firmar</span>`;
                    } else if (d.is_online_seller) {
                        statusBadge = d.seller_accepted_at
                            ? `<span class="badge bg-success-subtle text-success border border-success-subtle ms-2">Aceptada App</span>`
                            : `<span class="badge bg-warning-subtle text-warning border border-warning-subtle ms-2">Pendiente App</span>`;
                    }
                    const signBtn = d.is_offline_seller
                        ? `<button type="button" class="btn btn-sm btn-outline-dark rounded-pill px-3 btn-open-sign-modal" data-dev-id="${d.id}" data-sign-url="${d.sign_url}" data-label="${$('<div>').text(d.code + who).html()}"><i class="ri-quill-pen-line me-1"></i> ${d.seller_signed_at ? 'Refirmar' : 'Firmar'}</button>`
                        : '';
                    const emailBtn = (d.is_offline_seller && d.seller_email)
                        ? `<button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 btn-send-signed-email" data-url="${d.send_email_url}" data-email="${$('<div>').text(d.seller_email).html()}"><i class="ri-mail-send-line me-1"></i> Email</button>`
                        : '';

                    html += `
                        <div class="list-group-item d-flex justify-content-between align-items-center flex-wrap gap-2 px-2 py-2">
                            <div>
                                <span class="fw-bold">${d.code}</span>
                                <span class="small text-muted ms-2">${d.date}${who}</span>
                                <span class="badge bg-light text-dark border ms-2">${d.total_participations} part.</span>
                                ${statusBadge}
                            </div>
                            <div class="d-flex align-items-center gap-1">
                                ${signBtn}
                                ${emailBtn}
                                <a href="${d.pdf_url}" target="_blank" class="btn btn-sm btn-outline-danger rounded-pill px-3">
                                    <i class="ri-file-pdf-line me-1"></i> PDF
                                </a>
                            </div>
                        </div>
                    `;
                });
                html += '</div>';
                $('#documents-devolutions-list').html(html);
            }

            const entries = res.economic_entries || [];
            if (entries.length === 0) {
                $('#documents-economic-list').html('<div class="text-muted small text-center py-2">Sin apuntes económicos registrados.</div>');
            } else {
                let html = '<div class="list-group list-group-flush">';
                entries.forEach(function(e) {
                    const isRefund = e.amount < 0;
                    const amtStr = (isRefund ? '-' : '+') + formatEuro(Math.abs(e.amount));
                    let stBadge = '';
                    if (e.is_offline_seller) {
                        stBadge = e.seller_signed_at
                            ? `<span class="badge bg-success-subtle text-success border border-success-subtle ms-2">Firmada</span>`
                            : `<span class="badge bg-warning-subtle text-warning border border-warning-subtle ms-2">Sin firmar</span>`;
                    } else if (e.is_online_seller) {
                        stBadge = e.seller_accepted_at
                            ? `<span class="badge bg-success-subtle text-success border border-success-subtle ms-2">Aceptada App</span>`
                            : `<span class="badge bg-warning-subtle text-warning border border-warning-subtle ms-2">Pendiente App</span>`;
                    }
                    const signBtnE = (e.is_offline_seller && e.sign_url)
                        ? `<button type="button" class="btn btn-sm btn-outline-dark rounded-pill px-3 btn-open-sign-modal" data-sign-url="${e.sign_url}" data-label="${$('<div>').text((e.code || e.type) + ' · ' + amtStr).html()}"><i class="ri-quill-pen-line me-1"></i> ${e.seller_signed_at ? 'Refirmar' : 'Firmar'}</button>`
                        : '';
                    const emailBtnE = (e.is_offline_seller && e.seller_email && e.send_email_url)
                        ? `<button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 btn-send-signed-email" data-url="${e.send_email_url}" data-email="${$('<div>').text(e.seller_email).html()}"><i class="ri-mail-send-line me-1"></i> Email</button>`
                        : '';
                    const canDeleteEntry = canManageEconomicEntries && e.can_delete && e.devolution_id && e.id && String(e.id).indexOf('SS-') !== 0;
                    const deleteBtnE = canDeleteEntry
                        ? `<button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-3 btn-delete-economic-entry" data-devolution-id="${e.devolution_id}" data-payment-id="${e.id}" title="Borrar apunte"><i class="ri-delete-bin-line me-1"></i>Borrar</button>`
                        : '';
                    html += `
                        <div class="list-group-item d-flex justify-content-between align-items-center flex-wrap gap-2 px-2 py-2">
                            <div>
                                <span class="fw-semibold small">${$('<div>').text(e.type).html()}</span>
                                <span class="small text-muted ms-2">${e.method} · ${e.date}</span>
                                ${stBadge}
                            </div>
                            <div class="d-flex align-items-center gap-1">
                                <span class="fw-bold me-1 ${isRefund ? 'text-success' : 'text-dark'}">${amtStr}</span>
                                ${signBtnE}
                                ${emailBtnE}
                                <a href="${e.pdf_url}" target="_blank" class="btn btn-sm btn-outline-danger rounded-pill px-3">
                                    <i class="ri-file-pdf-line me-1"></i> PDF
                                </a>
                                ${deleteBtnE}
                            </div>
                        </div>
                    `;
                });
                html += '</div>';
                $('#documents-economic-list').html(html);
            }
        }).fail(function() {
            $('#documents-devolutions-list').html('<div class="text-danger small text-center py-2">Error al cargar documentos.</div>');
            $('#documents-economic-list').html('<div class="text-danger small text-center py-2">Error al cargar documentos.</div>');
        });
    });

    const signModalEl = document.getElementById('modal-sign-devolution');
    const signModal = signModalEl ? new bootstrap.Modal(signModalEl) : null;
    const signCanvas = document.getElementById('seller-signature-pad');
    const signCtx = signCanvas ? signCanvas.getContext('2d') : null;
    let isDrawingSig = false;
    let hasDrawnSig = false;
    let currentSignUrl = '';

    function getCanvasPos(e) {
        const rect = signCanvas.getBoundingClientRect();
        const clientX = e.touches ? e.touches[0].clientX : e.clientX;
        const clientY = e.touches ? e.touches[0].clientY : e.clientY;
        return {
            x: (clientX - rect.left) * (signCanvas.width / rect.width),
            y: (clientY - rect.top) * (signCanvas.height / rect.height)
        };
    }

    if (signCanvas && signCtx) {
        const startDraw = (e) => {
            e.preventDefault();
            isDrawingSig = true;
            hasDrawnSig = true;
            const p = getCanvasPos(e);
            signCtx.beginPath();
            signCtx.moveTo(p.x, p.y);
            signCtx.lineWidth = 2.4;
            signCtx.lineCap = 'round';
            signCtx.strokeStyle = '#0f172a';
        };
        const moveDraw = (e) => {
            if (!isDrawingSig) return;
            e.preventDefault();
            const p = getCanvasPos(e);
            signCtx.lineTo(p.x, p.y);
            signCtx.stroke();
        };
        const endDraw = () => { isDrawingSig = false; };
        signCanvas.addEventListener('mousedown', startDraw);
        signCanvas.addEventListener('mousemove', moveDraw);
        window.addEventListener('mouseup', endDraw);
        signCanvas.addEventListener('touchstart', startDraw, { passive: false });
        signCanvas.addEventListener('touchmove', moveDraw, { passive: false });
        signCanvas.addEventListener('touchend', endDraw);
    }

    $('#btn-clear-signature-pad').on('click', function() {
        if (signCtx && signCanvas) {
            signCtx.clearRect(0, 0, signCanvas.width, signCanvas.height);
            hasDrawnSig = false;
        }
    });

    $(document).on('click', '.btn-open-sign-modal', function() {
        if (!signModal) return;
        currentSignUrl = $(this).data('sign-url');
        $('#sign-devolution-subtitle').text($(this).data('label') || '');
        if (signCtx && signCanvas) {
            signCtx.clearRect(0, 0, signCanvas.width, signCanvas.height);
            hasDrawnSig = false;
        }
        signModal.show();
    });

    $('#btn-save-signature-pad').on('click', function() {
        if (!hasDrawnSig || !signCanvas || !currentSignUrl) {
            alert('Por favor, recoge la firma en el recuadro antes de guardar.');
            return;
        }
        const $btn = $(this).prop('disabled', true).text('Guardando...');
        $.post(currentSignUrl, {
            _token: '{{ csrf_token() }}',
            seller_signature: signCanvas.toDataURL('image/png')
        }).done(function(res) {
            if (signModal) signModal.hide();
            if (res && res.pdf_url) {
                window.open(res.pdf_url, '_blank');
            }
            window.location.reload();
        }).fail(function(xhr) {
            alert(xhr.responseJSON?.message || 'Error al guardar la firma.');
        }).always(function() {
            $btn.prop('disabled', false).text('Guardar firma');
        });
    });

    $(document).on('click', '.btn-send-signed-email', function() {
        const $btn = $(this);
        const url = $btn.data('url');
        const email = $btn.data('email');
        if (!confirm(`¿Enviar el justificante PDF de devolución por email a ${email}?`)) return;
        $btn.prop('disabled', true).text('Enviando...');
        $.post(url, { _token: '{{ csrf_token() }}', email: email })
            .done(function(res) { alert(res.message || 'Enviado.'); })
            .fail(function(xhr) { alert(xhr.responseJSON?.message || 'No se pudo enviar el email.'); })
            .always(function() { $btn.prop('disabled', false).html('<i class="ri-mail-send-line me-1"></i> Email'); });
    });
});
</script>

@endsection
