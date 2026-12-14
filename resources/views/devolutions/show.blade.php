@extends('layouts.layout')

@php
    $isAnnulment = $devolution->isAnnulment();
    $pageTitle = $isAnnulment ? 'Anulación' : 'Devolución';
    $details = $devolution->details;
    $anuladas = $details->where('action', 'anular');
    $devueltas = $details->whereIn('action', ['devolver', 'devolver_vendedor']);
    $ventasRegistradas = $details->where('action', 'vender');
@endphp

@section('title', 'Ver '.$pageTitle)

@section('content')

<style>
    .resumen-devolucion {
        background: #fff;
        border: 1px solid #e9ecef;
        border-radius: 12px;
        padding: 16px 20px;
        margin-bottom: 16px;
    }
    .resumen-devolucion .resumen-titulo { font-weight: bold; margin-bottom: 4px; }
    .resumen-devolucion .resumen-subtitulo { color: #6c757d; font-size: 0.95em; margin-bottom: 12px; }
    .resumen-linea {
        padding: 6px 0;
        border-bottom: 1px solid #e9ecef;
        line-height: 1.5;
    }
    .resumen-linea:last-child { border-bottom: none; }
    .resumen-linea .resumen-etiqueta { font-weight: 500; color: #495057; margin-right: 6px; }
    .resumen-linea .resumen-valor { font-weight: 600; }
    .special-prize-box {
        border: 1px solid #e9ecef;
        border-radius: 12px;
        padding: 16px;
        margin-bottom: 16px;
        background: #fff;
    }
    .payments-card-clean { margin-top: 0 !important; margin-bottom: 0 !important; }
    .payments-card-clean .card-header { padding: 10px 14px !important; }
    .payments-card-clean .card-body { padding: 12px 14px !important; }
    .devolution-detail-card { margin-bottom: 1rem !important; }
    .participaciones-table th { white-space: nowrap; }
</style>

<div class="container-fluid content-fit">
    <div class="row">
        <div class="col-12">
            <div class="page-title-box">
                <div class="page-title-right">
                    <ol class="breadcrumb m-0">
                        <li class="breadcrumb-item"><a href="{{ route('devolutions.index') }}">Devoluciones</a></li>
                        <li class="breadcrumb-item active">Ver {{ $pageTitle }}</li>
                    </ol>
                </div>
                <h4 class="page-title">{{ $isAnnulment ? 'Anulaciones' : 'Devoluciones' }}</h4>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-12">
            <div class="card devolution-detail-card">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h4 class="header-title mb-0">
                            Detalles de la {{ $pageTitle }}
                            @if($isAnnulment)
                                <span class="badge bg-warning text-dark ms-1">Anulación</span>
                            @else
                                <span class="badge bg-secondary ms-1">{{ $devolution->typeLabel() }}</span>
                            @endif
                        </h4>
                        <div class="d-flex gap-2 flex-wrap">
                            <a href="{{ route('devolutions.pdf', $devolution->id) }}" class="btn btn-outline-danger js-pdf-busy" style="border-radius: 30px;" title="PDF solo de este movimiento">
                                <i class="ri-file-pdf-line me-1"></i>PDF esta {{ $isAnnulment ? 'anulación' : 'devolución' }}
                            </a>
                            @if(!empty($reserveIdForPdf) && !empty($showCumulativeReservePdf))
                                <a href="{{ route('devolutions.reserve-pdf', $devolution->id) }}" class="btn btn-outline-primary js-pdf-busy" style="border-radius: 30px;" title="PDF acumulado de todas las devoluciones/anulaciones de la reserva">
                                    <i class="ri-file-list-3-line me-1"></i>PDF acumulado reserva
                                </a>
                            @endif
                            <a href="{{ route('devolutions.index') }}" class="btn btn-secondary" style="border-radius: 30px;">
                                <i class="ri-arrow-left-line me-2"></i>Volver
                            </a>
                        </div>
                    </div>

                    <div class="resumen-devolucion">
                        <div class="resumen-titulo">Información general</div>
                        <div class="resumen-subtitulo">{{ $devolution->typeLabel() }} · #{{ str_pad((string) $devolution->id, 4, '0', STR_PAD_LEFT) }}</div>
                        <div class="resumen-linea"><span class="resumen-etiqueta">Entidad:</span> <span class="resumen-valor">{{ $devolution->entity->name ?? 'N/A' }}</span></div>
                        <div class="resumen-linea"><span class="resumen-etiqueta">Sorteo:</span> <span class="resumen-valor">{{ $devolution->lottery->name ?? 'N/A' }}</span></div>
                        @unless($isAnnulment)
                            <div class="resumen-linea"><span class="resumen-etiqueta">Vendedor:</span> <span class="resumen-valor">{{ $devolution->seller ? ($devolution->seller->full_name ?: $devolution->seller->name) : 'Sin vendedor' }}</span></div>
                        @endunless
                        <div class="resumen-linea"><span class="resumen-etiqueta">Fecha:</span> <span class="resumen-valor">{{ \Carbon\Carbon::parse($devolution->devolution_date)->format('d/m/Y') }}</span></div>
                        <div class="resumen-linea"><span class="resumen-etiqueta">Set / Reserva:</span> <span class="resumen-valor">{{ $devolution->setOrReserveLabel() }}</span></div>
                        @if($isAnnulment && $devolution->annulmentReason())
                            <div class="resumen-linea"><span class="resumen-etiqueta">Motivo:</span> <span class="resumen-valor">{{ $devolution->annulmentReason() }}</span></div>
                        @elseif(! $isAnnulment && $devolution->return_reason)
                            <div class="resumen-linea"><span class="resumen-etiqueta">Motivo:</span> <span class="resumen-valor">{{ $devolution->return_reason }}</span></div>
                        @endif
                    </div>

                    @if($isAnnulment)
                        <div class="resumen-devolucion">
                            <div class="resumen-titulo">Resumen de anulación</div>
                            <div class="resumen-subtitulo">Las participaciones anuladas no se liquidan ni vuelven a la reserva.</div>
                            <div class="resumen-linea">
                                <span class="resumen-etiqueta">Participaciones anuladas:</span>
                                <span class="resumen-valor text-danger">{{ $anuladas->count() }}</span>
                            </div>
                        </div>

                        <div class="resumen-devolucion mb-0">
                            <div class="resumen-titulo mb-2">Desglose de participaciones anuladas</div>
                            <div class="table-responsive">
                                <table id="tabla-desglose-anuladas" class="table table-sm table-hover participaciones-table w-100 mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Nº</th>
                                            <th>Código</th>
                                            <th>Set</th>
                                            <th>Estado</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($anuladas as $detail)
                                            @php $p = $detail->participation; @endphp
                                            <tr>
                                                <td>{{ $p?->participation_number ?? '—' }}</td>
                                                <td>
                                                    @if($p)
                                                        <a href="{{ route('participations.show', $p->id) }}" target="_blank" rel="noopener noreferrer"><code>{{ $p->display_participation_code ?: ('#'.$p->id) }}</code></a>
                                                    @else
                                                        <code>—</code>
                                                    @endif
                                                </td>
                                                <td>{{ $p?->set?->set_name ?: ($p?->set_id ? ('Set #'.$p->set_id) : '—') }}</td>
                                                <td><span class="badge bg-danger">{{ $p?->status_text ?? 'Anulada' }}</span></td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @else
                        @php
                            $disponibles = max(0, (int) $devolution->total_participations - $devueltas->count() - $ventasRegistradas->count());
                            $detalleFilas = $details->filter(fn ($d) => in_array((string) $d->action, ['devolver', 'devolver_vendedor', 'vender'], true));
                            $channelLabel = function ($p) {
                                if (! $p) {
                                    return 'Física';
                                }
                                if ($p->isStoredAsDigitalCode()) {
                                    return 'Digital';
                                }
                                if ($p->isWalletDigital()) {
                                    return 'Física (digitalizada)';
                                }

                                return 'Física';
                            };
                            $isDigitalDetail = fn ($d) => $d->participation && $d->participation->isStoredAsDigitalCode();
                            $detalleDigitales = $detalleFilas->filter($isDigitalDetail)->values();
                            $detalleFisicas = $detalleFilas->reject($isDigitalDetail)->values();
                            $accionLabel = function ($action) {
                                return match ((string) $action) {
                                    'devolver', 'devolver_vendedor' => 'Devuelta',
                                    'vender' => 'Vendida / liquidada',
                                    default => (string) $action,
                                };
                            };

                            // Desglose económico real por participación liquidada (acción vender),
                            // sumando el precio de su set (no un precio único del primer set).
                            $moneyLottery = 0.0;
                            $moneyDonation = 0.0;
                            $moneyPvp = 0.0;
                            $moneyAdmin = 0.0;
                            $isSellerDevolution = (bool) $devolution->seller_id;
                            $donationRecipient = strtolower((string) config('lottery.donation_recipient', 'entity'));
                            $donationStaysWithEntity = ! $isSellerDevolution
                                && ! in_array($donationRecipient, ['administration', 'admin', 'administracion'], true);

                            foreach ($ventasRegistradas as $saleDetail) {
                                $set = $saleDetail->participation?->set;
                                if (! $set) {
                                    continue;
                                }
                                $played = round((float) ($set->played_amount ?? 0), 2);
                                $donation = round((float) ($set->donation_amount ?? 0), 2);
                                $pvp = round($set->pricePerParticipation(), 2);
                                $adminUnit = $isSellerDevolution
                                    ? $pvp
                                    : round($set->administrationLiquidationUnitPrice(), 2);

                                $moneyLottery += $played;
                                $moneyDonation += $donation;
                                $moneyPvp += $pvp;
                                $moneyAdmin += $adminUnit;
                            }

                            $moneyLottery = round($moneyLottery, 2);
                            $moneyDonation = round($moneyDonation, 2);
                            $moneyPvp = round($moneyPvp, 2);
                            $moneyAdmin = round($moneyAdmin, 2);
                            $moneyFmt = fn (float $n) => number_format($n, 2, ',', '.').' €';
                        @endphp

                        <div class="resumen-devolucion">
                            <div class="resumen-titulo">Resumen de liquidación</div>
                            <div class="resumen-subtitulo">{{ $devolution->seller_id ? 'Devolución de vendedor' : 'Devolución a administración' }}</div>
                            <div class="resumen-linea">
                                <span class="resumen-etiqueta">Total participaciones:</span>
                                <span class="resumen-valor">{{ (int) $devolution->total_participations }}</span>
                            </div>
                            <div class="resumen-linea">
                                <span class="resumen-etiqueta">Participaciones devueltas:</span>
                                <span class="resumen-valor text-danger">{{ $devueltas->count() }}</span>
                            </div>
                            <div class="resumen-linea">
                                <span class="resumen-etiqueta">— Físicas:</span>
                                <span class="resumen-valor">{{ $detalleFisicas->whereIn('action', ['devolver', 'devolver_vendedor'])->count() }}</span>
                            </div>
                            <div class="resumen-linea">
                                <span class="resumen-etiqueta">— Digitales:</span>
                                <span class="resumen-valor">{{ $detalleDigitales->whereIn('action', ['devolver', 'devolver_vendedor'])->count() }}</span>
                            </div>
                            <div class="resumen-linea">
                                <span class="resumen-etiqueta">Ventas registradas:</span>
                                <span class="resumen-valor text-success">{{ $ventasRegistradas->count() }}</span>
                            </div>
                            <div class="resumen-linea">
                                <span class="resumen-etiqueta">Disponibles:</span>
                                <span class="resumen-valor text-info">{{ $disponibles }}</span>
                            </div>
                        </div>

                        @if($ventasRegistradas->isNotEmpty())
                            <div class="resumen-devolucion">
                                <div class="resumen-titulo">Desglose económico (ventas liquidadas)</div>
                                <div class="resumen-subtitulo">
                                    Sobre {{ $ventasRegistradas->count() }} participación(es) marcadas como vendidas.
                                    Las devueltas no entran en este cobro.
                                </div>
                                <div class="row g-2 mb-2">
                                    <div class="col-md-4">
                                        <div class="border rounded p-2 h-100">
                                            <small class="text-muted d-block">Lotería (jugado)</small>
                                            <strong>{{ $moneyFmt($moneyLottery) }}</strong>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="border rounded p-2 h-100">
                                            <small class="text-muted d-block">Donativo</small>
                                            <strong>{{ $moneyFmt($moneyDonation) }}</strong>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="border rounded p-2 h-100">
                                            <small class="text-muted d-block">PVP (lotería + donativo)</small>
                                            <strong>{{ $moneyFmt($moneyPvp) }}</strong>
                                        </div>
                                    </div>
                                </div>
                                <div class="resumen-linea">
                                    <span class="resumen-etiqueta">{{ $isSellerDevolution ? 'Importe de liquidación vendedor:' : 'A pagar a administración:' }}</span>
                                    <span class="resumen-valor text-danger">{{ $moneyFmt($moneyAdmin) }}</span>
                                </div>
                                @if($donationStaysWithEntity && $moneyDonation > 0.009)
                                    <div class="resumen-linea">
                                        <span class="resumen-etiqueta">Donativo (se queda en la entidad):</span>
                                        <span class="resumen-valor text-success">{{ $moneyFmt($moneyDonation) }}</span>
                                    </div>
                                    <p class="text-muted small mb-0 mt-2">
                                        Administración cobra el PVP menos el donativo.
                                        Por eso el pago ({{ $moneyFmt($moneyAdmin) }}) no coincide con el PVP ({{ $moneyFmt($moneyPvp) }}).
                                    </p>
                                @elseif(! $isSellerDevolution && $moneyDonation > 0.009)
                                    <p class="text-muted small mb-0 mt-2">
                                        El donativo se incluye en el importe a administración.
                                    </p>
                                @endif
                            </div>
                        @endif

                        @if($detalleFilas->isEmpty() && (int) $devolution->total_participations > 0)
                            <div class="resumen-devolucion">
                                <div class="resumen-titulo mb-2">Desglose de participaciones</div>
                                <p class="text-muted small mb-2">
                                    Sin movimientos de participaciones en esta operación
                                    (confirmación / liquidación sin devoluciones nuevas).
                                    @if(!empty($devolution->notes))
                                        <br>{{ $devolution->notes }}
                                    @endif
                                </p>
                            </div>
                        @endif

                        @foreach([
                            ['id' => 'tabla-desglose-fisicas', 'title' => 'Participaciones físicas', 'rows' => $detalleFisicas],
                            ['id' => 'tabla-desglose-digitales', 'title' => 'Participaciones digitales', 'rows' => $detalleDigitales],
                        ] as $bloque)
                            @if($bloque['rows']->isNotEmpty())
                                <div class="resumen-devolucion">
                                    <div class="resumen-titulo mb-2">{{ $bloque['title'] }} ({{ $bloque['rows']->count() }})</div>
                                    <div class="table-responsive">
                                        <table id="{{ $bloque['id'] }}" class="table table-sm table-hover participaciones-table w-100 mb-0">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>Nº</th>
                                                    <th>Código</th>
                                                    <th>Tipo</th>
                                                    <th>Acción</th>
                                                    <th>Estado</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach($bloque['rows'] as $detail)
                                                    @php $p = $detail->participation; @endphp
                                                    <tr>
                                                        <td>{{ $p?->participation_number ?? '—' }}</td>
                                                        <td>
                                                            @if($p)
                                                                <a href="{{ route('participations.show', $p->id) }}" target="_blank" rel="noopener noreferrer"><code>{{ $p->display_participation_code ?: ('#'.$p->id) }}</code></a>
                                                            @else
                                                                <code>—</code>
                                                            @endif
                                                        </td>
                                                        <td>{{ $channelLabel($p) }}</td>
                                                        <td>{{ $accionLabel($detail->action) }}</td>
                                                        <td>{{ $p?->status_text ?? '—' }}</td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            @endif
                        @endforeach

                        @php
                            $sp = is_array($devolution->special_prize_settlement) ? $devolution->special_prize_settlement : [];
                            $spAssignments = $sp['assignments'] ?? [];
                            $spRequiredFractions = (int) ($sp['required_fractions'] ?? 0);
                            $spAssignedFractions = (int) ($sp['assigned_fractions'] ?? 0);
                            $spRemainingFractions = max(0, $spRequiredFractions - $spAssignedFractions);
                            $spTotalLiquidation = (float) ($sp['total_liquidation'] ?? 0);
                            $spPerFraction = $spRequiredFractions > 0 ? ($spTotalLiquidation / $spRequiredFractions) : 0;
                            $spRemainingAmount = $spRemainingFractions * $spPerFraction;
                            $showSpecialPrize = ! empty($spAssignments) || $spRequiredFractions > 0;
                            $spHoldsWinning = ! empty($sp['entity_holds_winning_fraction']);
                            $spWinNumero = $sp['premio_especial_numero'] ?? null;
                            $spWinSerie = $sp['premio_especial_serie'] ?? null;
                            $spWinFraccion = $sp['premio_especial_fraccion'] ?? null;
                            $spWinImporte = $sp['premio_especial_importe'] ?? null;
                        @endphp

                        @if($showSpecialPrize)
                            <div class="special-prize-box">
                                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                                    <h5 class="mb-0">Detalle Serie/Fracción (Premio Especial)</h5>
                                    <div class="d-flex gap-2 flex-wrap">
                                        @if($spHoldsWinning)
                                            <span class="badge bg-success">Esta entidad tiene el décimo del premio especial</span>
                                        @endif
                                        <span class="badge bg-warning text-dark">Series válidas: 1-{{ (int) ($sp['max_series'] ?? 0) }}</span>
                                    </div>
                                </div>
                                @if($spHoldsWinning)
                                    <div class="alert alert-success py-2 mb-3">
                                        <strong>Cobrar a Loterías y Apuestas:</strong>
                                        número {{ $spWinNumero ?? '—' }}
                                        · serie {{ $spWinSerie ?? '—' }}
                                        · fracción {{ $spWinFraccion ?? '—' }}
                                        @if($spWinImporte !== null)
                                            · {{ number_format((float) $spWinImporte, 2, ',', '.') }} €
                                        @endif
                                    </div>
                                @endif
                                <div class="table-responsive mb-3">
                                    <table class="table table-sm table-hover mb-0">
                                        <thead class="table-light">
                                            <tr>
                                                <th style="width: 120px;">SERIE</th>
                                                <th>FRACCIONES</th>
                                                <th class="text-end" style="width: 140px;">DÉCIMOS</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @forelse($spAssignments as $item)
                                                @php
                                                    $serie = $item['serie'] ?? '-';
                                                    $fracciones = collect($item['fracciones'] ?? [])->map(fn ($f) => (int) $f)->sort()->values()->all();
                                                @endphp
                                                <tr>
                                                    <td>{{ $serie }}</td>
                                                    <td>{{ implode('-', $fracciones) }}</td>
                                                    <td class="text-end">{{ count($fracciones) }}</td>
                                                </tr>
                                            @empty
                                                <tr>
                                                    <td colspan="3" class="text-center text-muted">Sin series/fracciones registradas.</td>
                                                </tr>
                                            @endforelse
                                        </tbody>
                                    </table>
                                </div>
                                <div class="row g-2">
                                    <div class="col-md-3">
                                        <div class="border rounded p-2 text-center bg-light">
                                            <small class="text-muted d-block">DÉCIMOS OBJETIVO</small>
                                            <strong>{{ $spRequiredFractions }}</strong>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="border rounded p-2 text-center bg-light">
                                            <small class="text-muted d-block">DÉCIMOS ASIGNADOS</small>
                                            <strong>{{ $spAssignedFractions }}</strong>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="border rounded p-2 text-center bg-light">
                                            <small class="text-muted d-block">RESTANTE DÉCIMOS</small>
                                            <strong class="{{ $spRemainingFractions > 0 ? 'text-warning' : 'text-success' }}">{{ $spRemainingFractions }}</strong>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="border rounded p-2 text-center bg-light">
                                            <small class="text-muted d-block">RESTANTE IMPORTE</small>
                                            <strong class="{{ $spRemainingAmount > 0 ? 'text-warning' : 'text-success' }}">{{ number_format($spRemainingAmount, 2, ',', '.') }}€</strong>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endif

                        <div class="card payments-card-clean">
                            <div class="card-header">
                                <h5 class="card-title mb-0">Resumen de pagos</h5>
                            </div>
                            <div class="card-body">
                                @php
                                    $totalLiquidacion = $devolution->total_liquidation !== null
                                        ? (float) $devolution->total_liquidation
                                        : $ventasRegistradas->sum(fn ($d) => (float) ($d->participation?->set?->played_amount ?? 0));
                                    $pagosDevolucion = (float) $devolution->payments->sum('amount');
                                    $pagosPreviosVendedor = 0.0;
                                    if ($devolution->seller_id && $devolution->lottery_id) {
                                        $pagosPreviosVendedor = (float) \App\Models\SellerSettlement::query()
                                            ->where('seller_id', $devolution->seller_id)
                                            ->where('lottery_id', $devolution->lottery_id)
                                            ->sum('paid_amount');
                                    }
                                    // En vendedor el pendiente real mira todos los apuntes del sorteo, no solo los de esta devolución.
                                    $totalPagado = $devolution->seller_id
                                        ? max($pagosDevolucion, $pagosPreviosVendedor)
                                        : $pagosDevolucion;
                                    $pendiente = max(0, $totalLiquidacion - $totalPagado);
                                @endphp
                                <div class="row g-2 mb-2">
                                    <div class="col-md-4">
                                        <div class="border rounded p-3 text-center bg-light">
                                            <small class="text-muted">Total liquidación</small>
                                            <h4 class="text-primary mb-0">{{ number_format($totalLiquidacion, 2, ',', '.') }}€</h4>
                                            @if($ventasRegistradas->isNotEmpty() && abs($totalLiquidacion - $moneyAdmin) < 0.02)
                                                <small class="text-muted">={{ $isSellerDevolution ? 'importe vendedor' : 'a administración' }}</small>
                                            @endif
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="border rounded p-3 text-center bg-success bg-opacity-10">
                                            <small class="text-muted">Total pagado</small>
                                            <h4 class="text-success mb-0">{{ number_format($totalPagado, 2, ',', '.') }}€</h4>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="border rounded p-3 text-center {{ $pendiente > 0 ? 'bg-warning bg-opacity-10' : 'bg-success bg-opacity-10' }}">
                                            <small class="text-muted">Pendiente</small>
                                            <h4 class="mb-0 {{ $pendiente > 0 ? 'text-warning' : 'text-success' }}">{{ number_format($pendiente, 2, ',', '.') }}€</h4>
                                        </div>
                                    </div>
                                </div>
                                @if($donationStaysWithEntity && $moneyDonation > 0.009)
                                    <div class="alert alert-light border py-2 small mb-2">
                                        Donativo de esta liquidación: <strong>{{ number_format($moneyDonation, 2, ',', '.') }} €</strong>
                                        (se queda en la entidad; no forma parte del total a administración).
                                        PVP ventas: <strong>{{ number_format($moneyPvp, 2, ',', '.') }} €</strong>.
                                    </div>
                                @endif

                                @if($devolution->payments->count() > 0)
                                    <div class="table-responsive">
                                        <table class="table table-sm table-hover mb-0">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>Fecha</th>
                                                    <th>Método</th>
                                                    <th class="text-end">Monto</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach($devolution->payments as $payment)
                                                    <tr>
                                                        <td>{{ \Carbon\Carbon::parse($payment->payment_date)->format('d/m/Y H:i') }}</td>
                                                        <td>{{ ucfirst($payment->payment_method) }}</td>
                                                        <td class="text-end"><strong>{{ number_format($payment->amount, 2) }}€</strong></td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                @elseif($devolution->seller_id && $pagosPreviosVendedor > 0.009)
                                    <p class="text-muted mb-0 small">
                                        Sin pagos nuevos en esta operación.
                                        El vendedor ya tiene registrados {{ number_format($pagosPreviosVendedor, 2, ',', '.') }} € en liquidaciones previas de este sorteo.
                                    </p>
                                @else
                                    <p class="text-muted mb-0 small">No hay pagos registrados en esta liquidación.</p>
                                @endif
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>

@endsection
@section('scripts')
<script>
$(function () {
    $(document).on('click', 'a.js-pdf-busy', function (e) {
        var $a = $(this);
        if ($a.data('busy')) {
            e.preventDefault();
            return;
        }
        $a.data('busy', 1).addClass('disabled').attr('aria-disabled', 'true');
        var original = $a.html();
        $a.html('<span class="spinner-border spinner-border-sm me-1" role="status"></span>Generando PDF…');
        setTimeout(function () {
            $a.data('busy', 0).removeClass('disabled').removeAttr('aria-disabled').html(original);
        }, 90000);
    });

    var opts = {
        ordering: true,
        order: [[0, 'asc']],
        pageLength: 20,
        lengthMenu: [[20, 50, 100, -1], [20, 50, 100, 'Todos']],
        language: { url: '//cdn.datatables.net/plug-ins/1.13.7/i18n/es-ES.json' }
    };
    if ($('#tabla-desglose-anuladas').length && $('#tabla-desglose-anuladas tbody tr').length) {
        $('#tabla-desglose-anuladas').DataTable(opts);
    }
    ['#tabla-desglose-fisicas', '#tabla-desglose-digitales', '#tabla-desglose-devoluciones'].forEach(function (sel) {
        if ($(sel).length && $(sel).find('tbody tr').length) {
            $(sel).DataTable(opts);
        }
    });
});
</script>
@endsection
