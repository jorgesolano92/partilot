@extends('layouts.layout')

@section('title', 'Pago Ventanilla')

@section('content')
<style>
    .vp-card {
        background: #ffffff;
        border: 1px solid #eef0f4;
        border-radius: 22px;
        box-shadow: 0 2px 14px rgba(17, 24, 39, 0.04);
    }
    .vp-soft-box {
        background: #eceeef;
        border-radius: 18px;
    }
    .vp-input-pill {
        border-radius: 999px !important;
        border: 1px solid #e2e6ec;
        background: #ffffff;
        height: 44px;
        padding-left: 16px;
        padding-right: 16px;
        font-weight: 500;
    }
    .vp-prefix-pill {
        border-radius: 999px 0 0 999px !important;
        border: 1px solid #e2e6ec;
        border-right: 0;
        background: #f8f9fa;
        height: 44px;
        max-width: 68px;
        text-align: center;
        font-weight: 700;
        color: #1f2937;
    }
    .vp-num-pill {
        border-radius: 0 999px 999px 0 !important;
        border: 1px solid #e2e6ec;
        background: #ffffff;
        height: 44px;
        font-weight: 600;
    }
    .vp-btn-orange {
        background-color: #f39c12;
        border-color: #f39c12;
        color: #ffffff;
        font-weight: 700;
        border-radius: 999px;
    }
    .vp-btn-orange:hover, .vp-btn-orange:focus {
        background-color: #df8b08;
        border-color: #df8b08;
        color: #ffffff;
    }
    .vp-btn-orange:disabled {
        background-color: #f6c97a;
        border-color: #f6c97a;
        color: #ffffff;
        opacity: 0.9;
    }
    .vp-btn-dark {
        background-color: #1e2329;
        border-color: #1e2329;
        color: #ffffff;
        font-weight: 700;
        border-radius: 999px;
    }
    .vp-btn-dark:hover, .vp-btn-dark:focus {
        background-color: #111519;
        border-color: #111519;
        color: #ffffff;
    }
    .vp-tabular {
        font-variant-numeric: tabular-nums;
    }
    .vp-ticket-preview {
        width: 100%;
        max-width: 240px;
        border-radius: 14px;
        border: 1px solid #e5e7eb;
        object-fit: cover;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
    }
    .vp-summary-list {
        min-height: 210px;
        max-height: 290px;
        overflow-y: auto;
        background: #ffffff;
        border-radius: 18px;
        border: 1px solid #eceff4;
        padding: 12px;
    }
    .vp-queue-item {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding: 10px 12px;
        border: 1px solid #eceff4;
        border-radius: 14px;
        background: #ffffff;
        margin-bottom: 8px;
    }
    .vp-queue-badge {
        width: 34px;
        height: 34px;
        border-radius: 10px;
        background: #1e2329;
        color: #ffffff;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
</style>

<div class="container-fluid py-2">
    {{-- 1. Primero: Selección de Sorteo / Reserva y filtro En curso / Incluir finalizados --}}
    <div class="vp-card p-3 mb-3">
        <form method="GET" action="{{ route('counter-payments.index') }}" class="d-flex flex-wrap align-items-center justify-content-between gap-3">
            <input type="hidden" name="show_closed" value="{{ $showClosed ? 1 : 0 }}">
            <div class="d-flex flex-wrap align-items-center gap-2 flex-grow-1">
                <label for="vpGroupSelect" class="small fw-semibold text-muted mb-0 me-1">Sorteo / Reserva:</label>
                @if($groups->isNotEmpty())
                    <select id="vpGroupSelect" name="group_key" class="form-select form-select-sm rounded-pill px-3" style="max-width: 420px; height: 38px;" onchange="this.form.submit()">
                        @foreach($groups as $opt)
                            <option value="{{ $opt['group_key'] }}" @selected($activeGroup && $activeGroup['group_key'] === $opt['group_key'])>
                                {{ $opt['label'] }}
                            </option>
                        @endforeach
                    </select>
                @else
                    <span class="small text-muted">No hay sorteos en esta vista</span>
                @endif
            </div>

            <div class="d-inline-flex align-items-center gap-2">
                <a href="{{ route('counter-payments.index', ['show_closed' => 0]) }}"
                   class="btn px-4 py-2 {{ !$showClosed ? 'vp-btn-dark' : 'btn-outline-secondary rounded-pill fw-semibold' }}"
                   style="border-radius: 999px !important;">
                    En curso
                </a>
                <a href="{{ route('counter-payments.index', ['show_closed' => 1]) }}"
                   class="btn px-4 py-2 {{ $showClosed ? 'vp-btn-dark' : 'btn-outline-secondary rounded-pill fw-semibold' }}"
                   style="border-radius: 999px !important;">
                    Incluir finalizados
                </a>
            </div>
        </form>
    </div>

    {{-- 2. Debajo (encima de la tarjeta principal, a la derecha): Pago Participaciones y Resumen General --}}
    @if($dashboard)
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <p class="text-muted small mb-0">Registro y control de pagos presenciales por sorteo y número.</p>
            <div class="d-flex flex-wrap align-items-center gap-2 ms-auto">
                @if($activeSetting && $activeSetting->isModePresencial() && !Auth::user()->isEntityPanelReadOnly())
                    <button type="button" class="btn btn-outline-dark rounded-pill px-3 py-2 fw-semibold d-inline-flex align-items-center gap-2" data-bs-toggle="modal" data-bs-target="#vpEditPresencialModal">
                        <i class="ri-calendar-schedule-line"></i>
                        <span>Editar horario y punto de pago</span>
                    </button>
                @endif
                <button type="button" class="btn vp-btn-orange px-4 py-2 d-inline-flex align-items-center gap-2" data-bs-toggle="modal" data-bs-target="#modalPagoParticipaciones">
                    <i class="ri-list-check-2"></i>
                    <span>Pago Participaciones</span>
                    <span class="badge bg-white text-dark rounded-pill vp-tabular">{{ $dashboard['physical_paid_count'] }}</span>
                </button>
                <button type="button" class="btn vp-btn-dark px-4 py-2 d-inline-flex align-items-center gap-2" data-bs-toggle="modal" data-bs-target="#modalResumenGeneral">
                    <i class="ri-bar-chart-box-line"></i>
                    <span>Resumen General</span>
                </button>
            </div>
        </div>
    @endif

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show rounded-4 border-0 shadow-sm" role="alert">
            <i class="ri-checkbox-circle-line me-1"></i> {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
        </div>
    @endif

    @if(!$dashboard)
        <div class="vp-card p-5 text-center text-muted">
            <i class="ri-hand-coin-line fs-1 d-block mb-2"></i>
            <h5 class="fw-bold text-dark">No hay sorteos configurados en modo presencial</h5>
            <p class="mb-0 small">La sección Pago ventanilla solo está disponible para entidades con sorteos en modalidad de pago presencial.</p>
        </div>
    @else
        @if($dashboard['is_read_only'])
            <div class="alert alert-info rounded-4 border-0 shadow-sm mb-3">
                <i class="ri-lock-line me-1"></i>
                <strong>Sorteo finalizado (solo lectura):</strong> puedes consultar <em>Pago Participaciones</em> y <em>Resumen General</em>, pero ya no admite nuevos pagos en ventanilla.
            </div>
        @endif
        @if($dashboard['is_digital_online_mode'] && $dashboard['has_high_decimo_prize'])
            <div class="alert alert-warning rounded-4 border-0 shadow-sm mb-3">
                <i class="ri-vip-crown-line me-1"></i>
                <strong>Pago presencial habilitado por premio superior (&gt; 2.000 €/décimo):</strong> este sorteo está en modalidad digital (Online), pero se habilita en ventanilla para validar participaciones con premio superior.
            </div>
        @endif
        @if(!$dashboard['has_scrutiny'])
            <div class="alert alert-warning rounded-4 border-0 shadow-sm mb-3">
                <i class="ri-time-line me-1"></i>
                Este sorteo todavía no tiene el escrutinio guardado. En cuanto la Administración guarde el escrutinio podrás registrar pagos en ventanilla.
            </div>
        @endif

        <div class="vp-card p-3 p-md-4">
            {{-- Cabecera: Imagen de participación a la izquierda + Resumen físico limpio a la derecha --}}
            <div class="row g-3 align-items-center mb-4">
                <div class="col-lg-3 text-center">
                    @if($dashboard['design_image_url'])
                        <img src="{{ $dashboard['design_image_url'] }}" alt="Participación" class="vp-ticket-preview">
                    @else
                        <div class="vp-soft-box p-4 text-muted small mx-auto" style="max-width: 240px;">
                            <i class="ri-ticket-2-line fs-1 d-block mb-1"></i>
                            Sin imagen de diseño
                        </div>
                    @endif
                </div>
                <div class="col-lg-9">
                    <div class="table-responsive mb-2">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="text-muted small">
                                <tr>
                                    <th>N. Sorteo</th>
                                    <th>Número/s</th>
                                    <th>Importe/Part.</th>
                                    <th>Premio/Part.</th>
                                    <th class="text-end">Físicas Premiadas</th>
                                    <th class="text-end">Físicas Pagadas</th>
                                    <th class="text-end">Físicas Pendientes</th>
                                </tr>
                            </thead>
                            <tbody class="fw-bold vp-tabular">
                                <tr>
                                    <td>{{ $dashboard['lottery_number_label'] }}</td>
                                    <td>{{ $dashboard['numbers_label'] }}</td>
                                    <td>{{ $dashboard['played_amount_label'] }}</td>
                                    <td class="text-primary">{{ $dashboard['prize_per_participation_label'] }}</td>
                                    <td class="text-end">{{ $dashboard['physical_winning_count'] }}</td>
                                    <td class="text-end text-success" id="hdrPhysPaidCount">{{ $dashboard['physical_paid_count'] }}</td>
                                    <td class="text-end text-warning" id="hdrPhysPendingCount">{{ $dashboard['physical_pending_count'] }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="p-3 rounded-4 border bg-light-subtle">
                        <div class="row text-center text-md-start g-2 vp-tabular">
                            <div class="col-md-4">
                                <div class="text-muted small">Total Premios Físicos</div>
                                <div class="fs-5 fw-bold text-dark">{{ number_format($dashboard['physical_total_prize'], 2, ',', '.') }} €</div>
                            </div>
                            <div class="col-md-4">
                                <div class="text-muted small">Pagado en Ventanilla</div>
                                <div class="fs-5 fw-bold text-success" id="hdrPhysPaidAmount">{{ number_format($dashboard['physical_paid_amount'], 2, ',', '.') }} €</div>
                            </div>
                            <div class="col-md-4">
                                <div class="text-muted small">Restante que queda a la Entidad</div>
                                <div class="fs-5 fw-bold text-primary" id="hdrPhysRemainingAmount">{{ number_format($dashboard['physical_remaining_amount'], 2, ',', '.') }} €</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Zona inferior: Asignación izquierda + Resumen Pago derecha --}}
            <div class="row g-4">
                <div class="col-lg-6">
                    <div class="mb-2">
                        <h5 class="fw-bold mb-0">Asigna las participaciones</h5>
                        <small class="text-muted fst-italic">Individual o por rango</small>
                    </div>

                    <div class="vp-soft-box p-3 p-md-4">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <div class="fw-semibold">
                                <i class="ri-stack-line me-1"></i> Participaciones <small class="text-muted fw-normal">Por Rango</small>
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <small class="text-muted">Serie/Set:</small>
                                <input type="text" id="vpPrefixInput" class="form-control form-control-sm text-center fw-bold rounded-pill" style="width: 68px;" value="{{ $dashboard['default_set_prefix'] }}" title="Prefijo de set (ej. 1/)">
                            </div>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label small text-muted mb-1">Desde</label>
                                <div class="input-group">
                                    <span class="input-group-text vp-prefix-pill vp-prefix-mirror">{{ $dashboard['default_set_prefix'] }}</span>
                                    <input type="text" id="vpRangeFrom" class="form-control vp-num-pill" placeholder="0001">
                                </div>
                            </div>
                            <div class="col-6">
                                <label class="form-label small text-muted mb-1">Hasta</label>
                                <div class="input-group">
                                    <span class="input-group-text vp-prefix-pill vp-prefix-mirror">{{ $dashboard['default_set_prefix'] }}</span>
                                    <input type="text" id="vpRangeTo" class="form-control vp-num-pill" placeholder="0010">
                                </div>
                            </div>
                        </div>

                        <div class="fw-semibold mb-2">
                            <i class="ri-ticket-line me-1"></i> Participación <small class="text-muted fw-normal">Participación Unidad</small>
                        </div>

                        <div class="row g-2 align-items-end">
                            <div class="col-sm-7">
                                <label class="form-label small text-muted mb-1">Participación</label>
                                <div class="input-group">
                                    <span class="input-group-text vp-prefix-pill vp-prefix-mirror">{{ $dashboard['default_set_prefix'] }}</span>
                                    <input type="text" id="vpSingleCode" class="form-control vp-num-pill" placeholder="0001">
                                </div>
                            </div>
                            <div class="col-sm-5">
                                <button type="button" id="vpAssignBtn" class="btn vp-btn-orange w-100 py-2" @disabled(!$dashboard['has_scrutiny'] || $dashboard['is_read_only'])>
                                    Asignar
                                </button>
                            </div>
                        </div>

                        <div id="vpAssignFeedback" class="small mt-2 d-none"></div>
                    </div>

                    @if(!empty($dashboard['has_high_decimo_prize']))
                        <div class="vp-soft-box p-3 p-md-4 mt-3 border border-warning-subtle">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <div class="fw-semibold text-dark">
                                    <i class="ri-qr-code-line me-1 text-warning"></i> Participación Digital · Premio Superior (&gt; 2.000 €/décimo)
                                </div>
                            </div>
                            <p class="small text-muted mb-2">
                                Escanea el código QR de la app del usuario o introduce manualmente el código numérico justificativo.
                            </p>
                            <div class="row g-2 align-items-end">
                                <div class="col-sm-6">
                                    <label class="form-label small text-muted mb-1">Código numérico / QR</label>
                                    <input type="text" id="vpDigitalCodeInput" class="form-control vp-input-pill" placeholder="Ej. 000123-4829" autocomplete="off">
                                </div>
                                <div class="col-sm-3">
                                    <button type="button" id="vpDigitalValidateBtn" class="btn vp-btn-orange w-100 py-2" @disabled(!$dashboard['has_scrutiny'] || $dashboard['is_read_only'])>
                                        Validar
                                    </button>
                                </div>
                                <div class="col-sm-3">
                                    <button type="button" id="vpDigitalScanQrBtn" class="btn vp-btn-dark w-100 py-2" @disabled(!$dashboard['has_scrutiny'] || $dashboard['is_read_only'])>
                                        <i class="ri-camera-line me-1"></i> QR
                                    </button>
                                </div>
                            </div>
                            <div id="vpDigitalFeedback" class="small mt-2 d-none"></div>
                        </div>
                    @endif

                    <div class="mt-3">
                        <a href="{{ route('entity-prize-funds.index') }}" class="btn vp-btn-dark px-4 py-2">
                            <i class="ri-arrow-left-circle-line me-1"></i> Atrás
                        </a>
                    </div>
                </div>

                <div class="col-lg-6">
                    <div class="mb-2">
                        <h5 class="fw-bold mb-0">Resumen Pago</h5>
                        <small class="text-muted fst-italic">Individual o por rango</small>
                    </div>

                    <div class="vp-summary-list mb-3" id="vpQueueList">
                        <div class="text-center text-muted small py-5" id="vpQueueEmpty">
                            Asigna participaciones premiadas en el panel izquierdo para añadirlas al pago en ventanilla.
                        </div>
                    </div>

                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div class="vp-soft-box px-3 py-2 d-flex align-items-center gap-3 vp-tabular">
                            <div class="text-center">
                                <div class="small fw-semibold text-dark">Total Asignadas</div>
                                <div class="bg-white rounded-pill px-3 py-1 fw-bold" id="vpQueueCount">0</div>
                            </div>
                            <div class="text-center">
                                <div class="small fw-semibold text-dark">Importe Total</div>
                                <div class="bg-white rounded-pill px-3 py-1 fw-bold" id="vpQueueTotal">0,00 €</div>
                            </div>
                        </div>

                        <button type="button" id="vpPayBtn" class="btn vp-btn-orange px-5 py-3 fs-6" disabled>
                            Pagar
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>

@if($dashboard)
{{-- Modal 1: Pago Participaciones (historial de pagos registrados en ventanilla) --}}
<div class="modal fade" id="modalPagoParticipaciones" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow" style="border-radius: 20px;">
            <div class="modal-header border-bottom">
                <div>
                    <h5 class="modal-title fw-bold mb-0">Pago Participaciones · Registro de Ventanilla</h5>
                    <small class="text-muted">{{ $dashboard['lottery_number_label'] }} · {{ $activeSetting->entity?->name }}</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Participación</th>
                                <th>Número de Control</th>
                                <th>Número de Seguridad</th>
                                <th class="text-end">Importe Premio</th>
                                <th>Fecha y Hora</th>
                                <th>Gestor</th>
                                <th class="text-end">Acción</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($dashboard['counter_payments'] as $cp)
                                <tr>
                                    <td class="fw-bold">{{ $cp->participation_code }}</td>
                                    <td class="font-monospace small">{{ $cp->control_number }}</td>
                                    <td><span class="badge bg-dark font-monospace">{{ $cp->security_code }}</span></td>
                                    <td class="text-end fw-bold text-success vp-tabular">{{ number_format($cp->prize_amount, 2, ',', '.') }} €</td>
                                    <td class="vp-tabular">{{ $cp->paid_at?->format('d/m/Y H:i:s') }}</td>
                                    <td class="small text-muted">{{ trim(($cp->paidByUser?->name ?? '') . ' ' . ($cp->paidByUser?->last_name ?? '')) ?: '—' }}</td>
                                    <td class="text-end">
                                        @if(!$dashboard['is_read_only'])
                                            <form method="POST" action="{{ route('counter-payments.cancel', $cp->id) }}" onsubmit="return confirm('¿Anular este pago de ventanilla ({{ $cp->participation_code }})?');">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-outline-danger rounded-pill px-3">Anular</button>
                                            </form>
                                        @else
                                            <span class="text-muted small">Cerrado</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="text-center text-muted py-4">Aún no se ha registrado ningún pago en ventanilla para este sorteo.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Modal 2: Resumen General (auditoría completa Físicas vs. Digitales) --}}
@php $gs = $dashboard['general_summary']; @endphp
<div class="modal fade" id="modalResumenGeneral" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow" style="border-radius: 20px;">
            <div class="modal-header border-bottom">
                <div>
                    <h5 class="modal-title fw-bold mb-0">Resumen General del Sorteo</h5>
                    <small class="text-muted">{{ $dashboard['lottery_number_label'] }} · Físicas vs. Digitales</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body vp-tabular">
                <h6 class="fw-bold mb-2">1. Distribución de Participaciones (unidades)</h6>
                <div class="table-responsive mb-4">
                    <table class="table table-bordered align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Concepto</th>
                                <th class="text-end">Físicas</th>
                                <th class="text-end">Digitales</th>
                                <th class="text-end">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>Participaciones emitidas</td>
                                <td class="text-end">{{ $gs['phys_total'] }}</td>
                                <td class="text-end">{{ $gs['dig_total'] }}</td>
                                <td class="text-end fw-bold">{{ $gs['total_emitted'] }}</td>
                            </tr>
                            <tr>
                                <td>Vendidas</td>
                                <td class="text-end text-success fw-semibold">{{ $gs['phys_sold'] }}</td>
                                <td class="text-end text-success fw-semibold">{{ $gs['dig_sold'] }}</td>
                                <td class="text-end fw-bold">{{ $gs['total_sold'] }}</td>
                            </tr>
                            <tr>
                                <td>Devueltas</td>
                                <td class="text-end">{{ $gs['phys_returned'] }}</td>
                                <td class="text-end">{{ $gs['dig_returned'] }}</td>
                                <td class="text-end fw-bold">{{ $gs['total_returned'] }}</td>
                            </tr>
                            <tr>
                                <td>Anuladas</td>
                                <td class="text-end text-danger">{{ $gs['phys_cancelled'] }}</td>
                                <td class="text-end text-danger">{{ $gs['dig_cancelled'] }}</td>
                                <td class="text-end fw-bold">{{ $gs['total_cancelled'] }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <h6 class="fw-bold mb-2">2. Balance Económico de Premios</h6>
                <div class="table-responsive">
                    <table class="table table-bordered align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Concepto</th>
                                <th class="text-end">Físicas (Ventanilla)</th>
                                <th class="text-end">Digitales (PARTILOT)</th>
                                <th class="text-end">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>Importe total de premios</td>
                                <td class="text-end fw-semibold">{{ number_format($gs['phys_total_prize'], 2, ',', '.') }} €</td>
                                <td class="text-end fw-semibold">{{ number_format($gs['dig_total_prize'], 2, ',', '.') }} €</td>
                                <td class="text-end fw-bold">{{ number_format($gs['total_prize_all'], 2, ',', '.') }} €</td>
                            </tr>
                            <tr>
                                <td>Participaciones pagadas (uds.)</td>
                                <td class="text-end">{{ $gs['phys_paid_count'] }}</td>
                                <td class="text-end">{{ $gs['dig_paid_count'] }}</td>
                                <td class="text-end fw-bold">{{ $gs['phys_paid_count'] + $gs['dig_paid_count'] }}</td>
                            </tr>
                            <tr>
                                <td>Importe pagado hasta ahora</td>
                                <td class="text-end text-success fw-semibold">{{ number_format($gs['phys_paid_amount'], 2, ',', '.') }} €</td>
                                <td class="text-end text-success fw-semibold">{{ number_format($gs['dig_paid_amount'], 2, ',', '.') }} €</td>
                                <td class="text-end fw-bold text-success">{{ number_format($gs['phys_paid_amount'] + $gs['dig_paid_amount'], 2, ',', '.') }} €</td>
                            </tr>
                            <tr class="table-warning">
                                <td class="fw-bold">Importe pendiente por pagar</td>
                                <td class="text-end fw-bold">{{ number_format($gs['phys_remaining_amount'], 2, ',', '.') }} €</td>
                                <td class="text-end fw-bold">{{ number_format($gs['dig_remaining_amount'], 2, ',', '.') }} €</td>
                                <td class="text-end fw-bold">{{ number_format($gs['phys_remaining_amount'] + $gs['dig_remaining_amount'], 2, ',', '.') }} €</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const groupKey = @json($activeGroup['group_key'] ?? '');
    const csrfToken = @json(csrf_token());
    const resolveUrl = @json(route('counter-payments.resolve'));
    const resolveDigitalUrl = @json(route('counter-payments.resolve-digital-code'));
    const payUrl = @json(route('counter-payments.pay'));
    const hasHighDecimoPrize = @json((bool) ($dashboard['has_high_decimo_prize'] ?? false));

    const prefixInput = document.getElementById('vpPrefixInput');
    const prefixMirrors = document.querySelectorAll('.vp-prefix-mirror');
    const rangeFrom = document.getElementById('vpRangeFrom');
    const rangeTo = document.getElementById('vpRangeTo');
    const singleCode = document.getElementById('vpSingleCode');
    const assignBtn = document.getElementById('vpAssignBtn');
    const feedback = document.getElementById('vpAssignFeedback');
    const queueList = document.getElementById('vpQueueList');
    const queueEmpty = document.getElementById('vpQueueEmpty');
    const queueCountEl = document.getElementById('vpQueueCount');
    const queueTotalEl = document.getElementById('vpQueueTotal');
    const payBtn = document.getElementById('vpPayBtn');

    const queue = new Map();

    const fmtEur = (n) => Number(n || 0).toLocaleString('es-ES', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €';

    prefixInput?.addEventListener('input', function () {
        let v = prefixInput.value.trim();
        if (v && !v.endsWith('/')) v += '/';
        prefixMirrors.forEach(el => el.textContent = v || '—');
    });

    function showFeedback(msg, isError) {
        if (!feedback) return;
        feedback.textContent = msg;
        feedback.className = 'small mt-2 ' + (isError ? 'text-danger fw-semibold' : 'text-success fw-semibold');
        feedback.classList.remove('d-none');
    }

    function renderQueue() {
        if (!queueList) return;
        queueList.innerHTML = '';
        if (queue.size === 0) {
            queueList.appendChild(queueEmpty);
            queueEmpty.classList.remove('d-none');
            queueCountEl.textContent = '0';
            queueTotalEl.textContent = '0,00 €';
            payBtn.disabled = true;
            return;
        }

        let total = 0;
        queue.forEach((item, id) => {
            total += Number(item.prize_amount || 0);
            const row = document.createElement('div');
            row.className = 'vp-queue-item';
            row.innerHTML = `
                <div class="d-flex align-items-center gap-2">
                    <span class="vp-queue-badge"><i class="ri-ticket-2-line"></i></span>
                    <div>
                        <div class="fw-bold small">Participación: ${item.participation_code}</div>
                        <div class="text-muted" style="font-size: 11px;">${item.timestamp_label} · Premio: <strong>${fmtEur(item.prize_amount)}</strong></div>
                    </div>
                </div>
                <button type="button" class="btn btn-sm btn-danger rounded-3" data-remove-id="${id}" title="Quitar">
                    <i class="ri-delete-bin-line"></i>
                </button>
            `;
            row.querySelector('[data-remove-id]')?.addEventListener('click', () => {
                queue.delete(id);
                renderQueue();
            });
            queueList.appendChild(row);
        });

        queueCountEl.textContent = String(queue.size);
        queueTotalEl.textContent = fmtEur(total);
        payBtn.disabled = false;
    }

    assignBtn?.addEventListener('click', async function () {
        assignBtn.disabled = true;
        try {
            const resp = await fetch(resolveUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    group_key: groupKey,
                    prefix: prefixInput?.value || '1/',
                    single_code: singleCode?.value || '',
                    range_from: rangeFrom?.value || '',
                    range_to: rangeTo?.value || ''
                })
            });
            const data = await resp.json();
            if (!resp.ok || !data.ok) {
                showFeedback(data.message || 'No se pudieron asignar las participaciones.', true);
                return;
            }

            let added = 0;
            (data.items || []).forEach(item => {
                if (!queue.has(item.participation_id)) {
                    queue.set(item.participation_id, item);
                    added++;
                }
            });

            renderQueue();
            if (singleCode) singleCode.value = '';
            if (rangeFrom) rangeFrom.value = '';
            if (rangeTo) rangeTo.value = '';

            let msg = `Añadidas ${added} participación(es) al resumen de pago.`;
            if (Array.isArray(data.warnings) && data.warnings.length > 0) {
                msg += ' Avisos: ' + data.warnings.join(' · ');
            }
            showFeedback(msg, false);
        } catch (e) {
            showFeedback('Error de conexión al validar participaciones.', true);
        } finally {
            assignBtn.disabled = false;
        }
    });

    payBtn?.addEventListener('click', async function () {
        if (queue.size === 0) return;
        payBtn.disabled = true;
        payBtn.textContent = 'Pagando...';
        try {
            const resp = await fetch(payUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    group_key: groupKey,
                    participation_ids: Array.from(queue.keys())
                })
            });
            const data = await resp.json();
            if (!resp.ok || !data.ok) {
                showFeedback(data.message || 'Error al registrar el pago en ventanilla.', true);
                payBtn.disabled = false;
                payBtn.textContent = 'Pagar';
                return;
            }
            window.location.reload();
        } catch (e) {
            showFeedback('Error de conexión al registrar el pago.', true);
            payBtn.disabled = false;
            payBtn.textContent = 'Pagar';
        }
    });

    if (hasHighDecimoPrize) {
        const digitalInput = document.getElementById('vpDigitalCodeInput');
        const digitalBtn = document.getElementById('vpDigitalValidateBtn');
        const digitalFeedback = document.getElementById('vpDigitalFeedback');
        const scanQrBtn = document.getElementById('vpDigitalScanQrBtn');
        const qrModalEl = document.getElementById('vpQrScannerModal');
        let html5QrScanner = null;

        function showDigitalFeedback(msg, isError) {
            if (!digitalFeedback) return;
            digitalFeedback.textContent = msg;
            digitalFeedback.className = 'small mt-2 ' + (isError ? 'text-danger fw-semibold' : 'text-success fw-semibold');
            digitalFeedback.classList.remove('d-none');
        }

        async function validateDigitalCode(rawCode) {
            const code = (rawCode || '').trim();
            if (!code) {
                showDigitalFeedback('Introduce o escanea un código justificativo.', true);
                return;
            }
            if (digitalBtn) digitalBtn.disabled = true;
            try {
                const resp = await fetch(resolveDigitalUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({
                        group_key: groupKey,
                        digital_code: code
                    })
                });
                const data = await resp.json();
                if (!resp.ok || !data.ok || !data.item) {
                    showDigitalFeedback(data.message || 'Código justificativo no válido.', true);
                    return;
                }
                if (!queue.has(data.item.participation_id)) {
                    queue.set(data.item.participation_id, data.item);
                    renderQueue();
                    showDigitalFeedback(`Participación digital ${data.item.participation_code} validada y añadida al resumen de pago.`, false);
                } else {
                    showDigitalFeedback(`La participación ${data.item.participation_code} ya está en el resumen de pago.`, false);
                }
                if (digitalInput) digitalInput.value = '';
            } catch (e) {
                showDigitalFeedback('Error de conexión al validar el código digital.', true);
            } finally {
                if (digitalBtn) digitalBtn.disabled = false;
            }
        }

        digitalBtn?.addEventListener('click', () => validateDigitalCode(digitalInput?.value));
        digitalInput?.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                validateDigitalCode(digitalInput.value);
            }
        });

        async function stopQrScanner() {
            if (html5QrScanner) {
                try {
                    await html5QrScanner.stop();
                    await html5QrScanner.clear();
                } catch (_) {}
                html5QrScanner = null;
            }
        }

        scanQrBtn?.addEventListener('click', async () => {
            if (!qrModalEl || typeof bootstrap === 'undefined') return;
            const modal = bootstrap.Modal.getOrCreateInstance(qrModalEl);
            modal.show();
            if (typeof Html5Qrcode === 'undefined') {
                showDigitalFeedback('Lector de cámara no disponible. Introduce el código numérico manualmente.', true);
                return;
            }
            try {
                html5QrScanner = new Html5Qrcode('vpQrReaderBox');
                await html5QrScanner.start(
                    { facingMode: 'environment' },
                    { fps: 10, qrbox: { width: 240, height: 240 } },
                    async (decodedText) => {
                        await stopQrScanner();
                        modal.hide();
                        if (digitalInput) digitalInput.value = decodedText;
                        await validateDigitalCode(decodedText);
                    }
                );
            } catch (err) {
                showDigitalFeedback('No se pudo iniciar la cámara. Introduce el código numérico manualmente.', true);
            }
        });

        qrModalEl?.addEventListener('hidden.bs.modal', stopQrScanner);
    }
});
</script>
@if(!empty($dashboard['has_high_decimo_prize']))
<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
<div class="modal fade" id="vpQrScannerModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow" style="border-radius: 20px;">
            <div class="modal-header border-0 pb-1">
                <h5 class="modal-title fw-bold mb-0">Escanear QR de Participación Digital</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body text-center">
                <div id="vpQrReaderBox" style="width: 100%; min-height: 260px; border-radius: 14px; overflow: hidden;"></div>
                <small class="text-muted d-block mt-2">Si la cámara no puede leer el QR, cierra esta ventana e introduce el código numérico manualmente.</small>
            </div>
        </div>
    </div>
</div>
@endif
@endif

@if($activeSetting && $activeSetting->isModePresencial() && !Auth::user()->isEntityPanelReadOnly())
<div class="modal fade" id="vpEditPresencialModal" tabindex="-1" aria-labelledby="vpEditPresencialModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content" style="border-radius: 20px; border: 1px solid #eef0f4;">
            <form method="POST" action="{{ route('lotteries.update-prize-presencial-contact', $activeSetting->lottery_id) }}">
                @csrf
                @method('PUT')
                <div class="modal-header border-0 pb-1">
                    <div>
                        <h5 class="modal-title fw-bold mb-0" id="vpEditPresencialModalLabel">Editar horario y punto de pago presencial</h5>
                        <small class="text-muted">Los cambios se actualizan al instante para los ganadores en la App.</small>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body pt-2">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label small fw-semibold mb-1">Fecha de inicio, días y horarios de pago</label>
                            <textarea name="presencial_contact_schedule" class="form-control" rows="2" style="border-radius: 14px;" placeholder="Ej. Inicio de pagos: a partir del 20/01/2027 · Martes y Jueves de 17:00 a 19:00">{{ old('presencial_contact_schedule', $activeSetting->presencial_contact_schedule) }}</textarea>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold mb-1">Dirección del punto de pago</label>
                            <input type="text" name="presencial_contact_address" class="form-control vp-input-pill" value="{{ old('presencial_contact_address', $activeSetting->presencial_contact_address) }}">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold mb-1">Localidad</label>
                            <input type="text" name="presencial_contact_city" class="form-control vp-input-pill" value="{{ old('presencial_contact_city', $activeSetting->presencial_contact_city) }}">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold mb-1">Provincia</label>
                            <input type="text" name="presencial_contact_province" class="form-control vp-input-pill" value="{{ old('presencial_contact_province', $activeSetting->presencial_contact_province) }}">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold mb-1">Teléfono de contacto</label>
                            <input type="text" name="presencial_contact_phone" class="form-control vp-input-pill" value="{{ old('presencial_contact_phone', $activeSetting->presencial_contact_phone) }}">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold mb-1">Email de contacto</label>
                            <input type="email" name="presencial_contact_email" class="form-control vp-input-pill" value="{{ old('presencial_contact_email', $activeSetting->presencial_contact_email) }}">
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold mb-1">Texto informativo</label>
                            <textarea name="presencial_contact_text" class="form-control" rows="2" style="border-radius: 14px;" placeholder="Resumen o indicaciones para los ganadores...">{{ old('presencial_contact_text', $activeSetting->presencial_contact_text) }}</textarea>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold mb-1">Notas adicionales y enlace Google Maps</label>
                            <textarea name="presencial_contact_notes" class="form-control" rows="2" style="border-radius: 14px;" placeholder="Observaciones y URL de Google Maps...">{{ old('presencial_contact_notes', $activeSetting->presencial_contact_notes) }}</textarea>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold mb-1 text-dark">Palabra de confirmación (escribe exactamente <code>CONFIRMAR CAMBIO</code>)</label>
                            <input type="text" name="confirm_word" class="form-control vp-input-pill" required placeholder="CONFIRMAR CAMBIO" autocomplete="off">
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn vp-btn-orange px-4 py-2">Guardar cambios</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif
@endsection
