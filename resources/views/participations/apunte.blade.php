@extends('layouts.layout')

@section('title', 'Apunte Económico')

@section('content')
<style>
    .apunte-page-card {
        border-radius: 20px;
        border: 1px solid #eceef2;
        box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04);
    }
    .apunte-sidebar-box {
        background: #f5f6f8;
        border-radius: 18px;
        padding: 18px;
    }
    .apunte-table-card {
        background: #ffffff;
        border: 1px solid #e5e7eb;
        border-radius: 16px;
        padding: 12px 18px;
        box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
    }
    .apunte-pay-box {
        background: #ffffff;
        border: 1px solid #eceef2;
        border-radius: 20px;
        padding: 20px;
        box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04);
    }
    .apunte-pay-row {
        background: #f5f6f8;
        border-radius: 14px;
        padding: 14px 20px;
    }
    .apunte-total-box {
        background: #f5f6f8;
        border-radius: 16px;
        padding: 24px 16px;
    }
    .btn-apunte-amber {
        border-radius: 999px;
        background-color: #e78307;
        color: #111827;
        font-weight: 700;
        padding: 12px 20px;
        border: none;
    }
    .btn-apunte-amber:hover:not(:disabled) {
        background-color: #d67605;
        color: #111827;
    }
</style>

<div class="container-fluid">
    <div class="row">
        <div class="col-12">
            <div class="page-title-box">
                <div class="page-title-right">
                    <ol class="breadcrumb m-0">
                        <li class="breadcrumb-item"><a href="{{ route('participations.index') }}">Participaciones</a></li>
                        <li class="breadcrumb-item"><a href="{{ route('participations.create') }}">{{ $entity->name }}</a></li>
                        <li class="breadcrumb-item active">Apunte Económico</li>
                    </ol>
                </div>
                <h4 class="page-title">Apunte Económico</h4>
            </div>
        </div>
    </div>

    @php
        $selectedIdx = 0;
        foreach ($designFormats as $i => $dfItem) {
            if ($dfItem->set && $dfItem->set->reserve) {
                if (($preselectReserveId ?? 0) > 0 && (int) $dfItem->set->reserve_id === (int) $preselectReserveId) {
                    $selectedIdx = $i;
                    break;
                }
                if (($preselectLotteryId ?? 0) > 0 && (int) $dfItem->set->reserve->lottery_id === (int) $preselectLotteryId) {
                    $selectedIdx = $i;
                    break;
                }
            }
        }
    @endphp

    @if($designFormats->isEmpty())
        <div class="alert alert-info rounded-4">
            Esta entidad no tiene sets de participaciones disponibles.
        </div>
    @else
        <div class="card apunte-page-card">
            <div class="card-body p-4">
                <h4 class="fw-bold mb-4 text-dark">Apunte Económico · {{ $entity->name }}</h4>

                <div class="row g-4 align-items-start">
                    <!-- Columna izquierda (misma estética que el submenú de Liquidación) -->
                    <div class="col-md-3">
                        <div class="apunte-sidebar-box mb-3">
                            <label for="apunteSetSelect" class="form-label fw-bold text-dark small mb-2">Set / Reserva</label>
                            <select id="apunteSetSelect" class="form-select rounded-pill border-0 bg-white mb-3" style="height: 42px;">
                                @foreach($designFormats as $idx => $df)
                                    @if($df->set && $df->set->reserve && $df->set->reserve->lottery)
                                        <option value="{{ $df->set->id }}"
                                                data-reserve-id="{{ $df->set->reserve_id }}"
                                                data-lottery-id="{{ $df->set->reserve->lottery_id }}"
                                                {{ $idx === $selectedIdx ? 'selected' : '' }}>
                                            #SP{{ str_pad($df->set->id, 4, '0', STR_PAD_LEFT) }} · {{ $df->set->set_name }} ({{ $df->set->reserve->lottery->name }})
                                        </option>
                                    @endif
                                @endforeach
                            </select>

                            <div class="d-flex align-items-center gap-2 px-3 py-2 rounded-pill bg-dark text-white fw-semibold small">
                                <i class="ri-money-euro-circle-line fs-5"></i>
                                <span>Apunte Económico</span>
                            </div>
                        </div>

                        <!-- Tarjeta Entidad -->
                        <div class="apunte-sidebar-box mb-3 d-flex align-items-center gap-3">
                            <div class="bg-white rounded-4 d-flex align-items-center justify-content-center flex-shrink-0" style="width: 60px; height: 60px;">
                                <i class="ri-building-2-line text-secondary" style="font-size: 28px;"></i>
                            </div>
                            <div class="min-w-0">
                                <div class="fw-bold text-dark lh-sm">{{ $entity->name }}</div>
                                <small class="text-muted">
                                    <i class="ri-map-pin-line"></i>
                                    {{ trim(implode(', ', array_filter([$entity->city ?? null, $entity->province ?? null]))) ?: 'Sin ubicación' }}
                                </small>
                            </div>
                        </div>

                        <!-- Tarjeta Sorteo / Participación por set -->
                        @foreach($designFormats as $idx => $df)
                            @if($df->set && $df->set->reserve && $df->set->reserve->lottery)
                                @php
                                    $set = $df->set;
                                    $reserve = $set->reserve;
                                    $lottery = $reserve->lottery;
                                    $numsArr = is_array($reserve->reservation_numbers)
                                        ? array_values(array_filter($reserve->reservation_numbers, fn ($n) => trim((string) $n) !== ''))
                                        : [];
                                    $numeroLabel = ! empty($numsArr) ? implode(' · ', $numsArr) : '—';
                                    $drawDate = $lottery->draw_date ? \Carbon\Carbon::parse($lottery->draw_date)->format('d/m/Y') : '—';
                                @endphp
                                <div class="apunte-sidebar-box mb-3 apunte-set-panel {{ $idx === $selectedIdx ? '' : 'd-none' }}" data-set-id="{{ $set->id }}">
                                    <div class="d-flex align-items-center gap-3">
                                        <div class="bg-white rounded-3 d-flex align-items-center justify-content-center flex-shrink-0 overflow-hidden" style="width: 72px; height: 54px;">
                                            <img src="{{ asset('storage/design_snapshots/design_set_' . $set->id . '.png') }}"
                                                 alt="{{ $set->set_name }}"
                                                 style="width: 100%; height: 100%; object-fit: cover;"
                                                 onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                                            <span style="display:none;" class="align-items-center justify-content-center w-100 h-100 text-dark">
                                                <i class="ri-ticket-2-line fs-3"></i>
                                            </span>
                                        </div>
                                        <div class="min-w-0 small">
                                            <div class="fw-bold text-dark">Nº {{ $numeroLabel }}</div>
                                            <div class="text-secondary">{{ $lottery->name }}</div>
                                            <div class="text-muted"><i class="ri-calendar-line"></i> {{ $drawDate }}</div>
                                            <div class="text-muted mt-1">
                                                Juega: <strong>{{ number_format((float) ($set->played_amount ?? 0), 2, ',', '.') }}€</strong>
                                                &nbsp;Donativo: <strong>{{ number_format((float) ($set->donation_amount ?? 0), 2, ',', '.') }}€</strong>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            @endif
                        @endforeach

                        <a href="{{ $backUrl ?? route('participations.create') }}" class="btn btn-dark w-100 rounded-pill py-2 fw-semibold">
                            <i class="ri-arrow-left-circle-line me-1"></i> Atrás
                        </a>
                    </div>

                    <!-- Columna derecha (misma estética que Liquidación en Devoluciones) -->
                    <div class="col-md-9">
                        <div class="d-flex justify-content-between align-items-start mb-3">
                            <div>
                                <h5 class="fw-bold text-dark mb-0">Resumen previo a liquidación</h5>
                                <small class="text-muted fst-italic">Ingreso parcial a cuenta sobre las participaciones del set/reserva</small>
                            </div>
                        </div>

                        @foreach($designFormats as $idx => $df)
                            @if($df->set && $df->set->reserve && $df->set->reserve->lottery)
                                @php
                                    $set = $df->set;
                                    $reserve = $set->reserve;
                                    $lottery = $reserve->lottery;
                                    $stats = $df->set_stats ?? ['total' => 0, 'sold' => 0, 'fisicas_sold' => 0, 'digitales_sold' => 0, 'returned' => 0, 'cancelled' => 0, 'available' => 0, 'paid_amount' => 0];
                                    $numsArr = is_array($reserve->reservation_numbers)
                                        ? array_values(array_filter($reserve->reservation_numbers, fn ($n) => trim((string) $n) !== ''))
                                        : [];
                                    $numeroLabel = ! empty($numsArr) ? implode(' · ', $numsArr) : '—';
                                    $playedUnit = (float) ($set->played_amount ?? 0);
                                    $donationUnit = (float) ($set->donation_amount ?? 0);
                                    $totalCount = (int) $stats['total'];
                                    $soldCount = (int) $stats['sold'];
                                    $fisicasSold = (int) ($stats['fisicas_sold'] ?? 0);
                                    $digitalesSold = (int) ($stats['digitales_sold'] ?? 0);
                                    $returnedCount = (int) $stats['returned'];
                                    $cancelledCount = (int) $stats['cancelled'];
                                    $availableCount = (int) $stats['available'];

                                    $playedExact = round($soldCount * $playedUnit, 2);
                                    $donationSold = round($soldCount * $donationUnit, 2);
                                    $totalLiquidation = $playedExact;
                                    $paidAmount = round((float) ($stats['paid_amount'] ?? 0), 2);
                                    $saldo = round($totalLiquidation - $paidAmount, 2);
                                    $hasSurplus = $saldo < -0.009;
                                @endphp
                                <div class="apunte-summary-panel {{ $idx === $selectedIdx ? '' : 'd-none' }}" data-set-id="{{ $set->id }}" data-pending-amount="{{ number_format(max(0, $saldo), 2, '.', '') }}">
                                    <!-- Tabla 1: Resumen de participaciones (estética Imagen 1) -->
                                    <div class="apunte-table-card mb-3">
                                        <div class="table-responsive">
                                            <table class="table pl-table mb-0 w-100">
                                                <thead>
                                                    <tr>
                                                        <th>Entidad</th>
                                                        <th>Sorteo</th>
                                                        <th>Número</th>
                                                        <th>Generadas</th>
                                                        <th>Vendidas</th>
                                                        <th>Disponibles</th>
                                                        <th>Devueltas</th>
                                                        <th>Anuladas</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <tr>
                                                        <td class="fw-semibold">{{ $entity->name }}</td>
                                                        <td>{{ $lottery->name }}</td>
                                                        <td>{{ $numeroLabel }}</td>
                                                        <td>{{ $totalCount }}</td>
                                                        <td>{{ $soldCount }}</td>
                                                        <td class="fw-bold text-primary">{{ $availableCount }}</td>
                                                        <td class="fw-bold text-success">{{ $returnedCount }}</td>
                                                        <td class="fw-bold text-danger">{{ $cancelledCount }}</td>
                                                    </tr>
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>

                                    <!-- Tabla 2: Desglose económico (sin redondeo a décimos; solo aplica en liquidación) -->
                                    <div class="apunte-table-card mb-4">
                                        <div class="table-responsive">
                                            <table class="table pl-table mb-0 w-100">
                                                <thead>
                                                    <tr>
                                                        <th>Físicas Vend.</th>
                                                        <th>Digitales Vend.</th>
                                                        <th>Jugado Exacto</th>
                                                        <th>Donativo</th>
                                                        <th>Total Liquidación</th>
                                                        <th>Pagos Registrados</th>
                                                        <th>{{ $hasSurplus ? 'Superávit a devolver:' : 'Saldo Pendiente:' }}</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <tr>
                                                        <td class="fw-semibold">{{ $fisicasSold }}</td>
                                                        <td class="fw-semibold">{{ $digitalesSold }}</td>
                                                        <td class="fw-semibold">{{ number_format($playedExact, 2, ',', '.') }}€</td>
                                                        <td class="fw-semibold text-muted">{{ number_format($donationSold, 2, ',', '.') }}€</td>
                                                        <td class="fw-bold text-dark">{{ number_format($totalLiquidation, 2, ',', '.') }}€</td>
                                                        <td class="fw-semibold text-success">{{ number_format($paidAmount, 2, ',', '.') }}€</td>
                                                        <td class="fw-bold {{ $hasSurplus ? 'text-success' : 'text-danger' }}">
                                                            {{ number_format(abs($saldo), 2, ',', '.') }}€
                                                        </td>
                                                    </tr>
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                </div>
                            @endif
                        @endforeach

                        <!-- Forma de Pago (estética Imagen 3) -->
                        <div class="mb-2">
                            <h5 class="fw-bold mb-0 text-dark">Forma de Pago</h5>
                            <small class="text-muted fst-italic">Registra una forma de pago</small>
                        </div>

                        <div class="apunte-pay-box">
                            <div class="row g-3 align-items-stretch">
                                <div class="col-md-8 d-flex flex-column gap-3">
                                    <div class="d-flex align-items-center justify-content-between gap-3 apunte-pay-row">
                                        <div class="d-flex align-items-center gap-3">
                                            <i class="ri-money-euro-box-line text-dark" style="font-size: 26px;"></i>
                                            <div class="fw-bold" style="line-height: 1.2;">Pago<br>en Efectivo</div>
                                        </div>
                                        <div style="width: 55%;">
                                            <label class="form-label small text-muted mb-1" for="apunteCashInput">Importe</label>
                                            <input type="number" step="0.01" min="0" class="form-control apunte-amount-field border-0 bg-white"
                                                   data-method="efectivo" id="apunteCashInput" placeholder="0.00€"
                                                   style="border-radius: 999px; height: 42px; padding: 0 16px;">
                                        </div>
                                    </div>

                                    <div class="d-flex align-items-center justify-content-between gap-3 apunte-pay-row">
                                        <div class="d-flex align-items-center gap-3">
                                            <i class="ri-percent-line text-dark" style="font-size: 26px;"></i>
                                            <div class="fw-bold" style="line-height: 1.2;">Pago<br>por Bizum</div>
                                        </div>
                                        <div style="width: 55%;">
                                            <label class="form-label small text-muted mb-1" for="apunteBizumInput">Importe</label>
                                            <input type="number" step="0.01" min="0" class="form-control apunte-amount-field border-0 bg-white"
                                                   data-method="bizum" id="apunteBizumInput" placeholder="0.00€"
                                                   style="border-radius: 999px; height: 42px; padding: 0 16px;">
                                        </div>
                                    </div>

                                    <div class="d-flex align-items-center justify-content-between gap-3 apunte-pay-row">
                                        <div class="d-flex align-items-center gap-3">
                                            <i class="ri-bank-line text-dark" style="font-size: 26px;"></i>
                                            <div class="fw-bold" style="line-height: 1.2;">Pago<br>por Transferencia</div>
                                        </div>
                                        <div style="width: 55%;">
                                            <label class="form-label small text-muted mb-1" for="apunteTransferInput">Importe</label>
                                            <input type="number" step="0.01" min="0" class="form-control apunte-amount-field border-0 bg-white"
                                                   data-method="transferencia" id="apunteTransferInput" placeholder="0.00€"
                                                   style="border-radius: 999px; height: 42px; padding: 0 16px;">
                                        </div>
                                    </div>

                                    <div>
                                        <input type="text" id="apunteConceptInput" class="form-control border bg-white" maxlength="500"
                                               placeholder="Concepto opcional (ej. Ingreso parcial anticipado)"
                                               style="border-radius: 999px; height: 42px; padding: 0 16px;">
                                    </div>
                                </div>

                                <div class="col-md-4 d-flex flex-column justify-content-between gap-3">
                                    <div class="d-flex flex-column justify-content-center align-items-center text-center flex-grow-1 apunte-total-box">
                                        <div class="fw-bold text-dark mb-2" style="font-size: 1rem;">Importe total</div>
                                        <div class="fw-bold text-success" id="apunteGrandTotal" style="font-size: 1.9rem; line-height: 1.1;">0,00€</div>
                                        <div class="mt-3 small text-muted">
                                            Pagado ahora: <span class="fw-bold text-dark" id="apuntePaidNow">0,00€</span>
                                        </div>
                                    </div>

                                    <button type="button" class="btn btn-apunte-amber w-100" id="btnSubmitApuntePage" disabled>
                                        Aceptar
                                    </button>
                                </div>
                            </div>
                            <div id="apuntePageFeedback" class="mt-3 d-none"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    function formatEur(v) {
        return v.toLocaleString('es-ES', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + '€';
    }

    function recalcTotal() {
        let total = 0;
        document.querySelectorAll('.apunte-amount-field').forEach(function(inp) {
            const val = parseFloat(inp.value || '0');
            if (!isNaN(val) && val > 0) total += val;
        });
        document.getElementById('apunteGrandTotal').textContent = formatEur(total);
        document.getElementById('apuntePaidNow').textContent = formatEur(total);
        document.getElementById('btnSubmitApuntePage').disabled = !(total > 0);
    }

    document.querySelectorAll('.apunte-amount-field').forEach(function(inp) {
        inp.addEventListener('input', recalcTotal);
    });

    $('#apunteSetSelect').on('change', function() {
        const setId = $(this).val();
        $('.apunte-summary-panel, .apunte-set-panel').addClass('d-none');
        $(`.apunte-summary-panel[data-set-id="${setId}"], .apunte-set-panel[data-set-id="${setId}"]`).removeClass('d-none');
    });

    $('#btnSubmitApuntePage').on('click', async function() {
        const select = document.getElementById('apunteSetSelect');
        const opt = select && select.selectedOptions[0];
        const reserveId = opt ? opt.getAttribute('data-reserve-id') : '';
        const lotteryId = opt ? opt.getAttribute('data-lottery-id') : '';
        const notes = (document.getElementById('apunteConceptInput').value || '').trim();
        const feedback = document.getElementById('apuntePageFeedback');
        const btn = this;

        const entries = [];
        document.querySelectorAll('.apunte-amount-field').forEach(function(inp) {
            const amt = parseFloat(inp.value || '0');
            if (!isNaN(amt) && amt > 0) {
                entries.push({ method: inp.getAttribute('data-method'), amount: Math.round(amt * 100) / 100 });
            }
        });

        if (!reserveId || !lotteryId || entries.length === 0) return;
        if (btn.dataset.saving === '1') return;

        btn.dataset.saving = '1';
        btn.disabled = true;
        btn.textContent = 'Guardando...';
        feedback.className = 'mt-3 d-none';

        try {
            const pdfLinks = [];
            for (const entry of entries) {
                const res = await $.ajax({
                    url: '{{ route("devolutions.economic-entries.store") }}',
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                    data: {
                        entity_id: {{ (int) $entity->id }},
                        lottery_id: lotteryId,
                        reserve_id: reserveId,
                        entry_type: 'payment',
                        payment_method: entry.method,
                        amount: entry.amount,
                        notes: notes || ('Ingreso parcial anticipado (' + entry.method + ')')
                    }
                });
                if (res && res.payment && res.payment.id) {
                    pdfLinks.push(`<a href="{{ url('devolutions/economic-entries') }}/${res.payment.id}/pdf" target="_blank" rel="noopener" class="fw-bold text-decoration-underline ms-1">PDF ${entry.method}</a>`);
                }
            }

            feedback.className = 'mt-3 alert alert-success small mb-0';
            feedback.innerHTML = 'Apunte económico registrado correctamente.' + (pdfLinks.length ? '<br>' + pdfLinks.join(' · ') : '');
            document.querySelectorAll('.apunte-amount-field').forEach(inp => inp.value = '');
            document.getElementById('apunteConceptInput').value = '';
            recalcTotal();
            btn.textContent = 'Guardado';
            setTimeout(() => window.location.reload(), 1800);
        } catch (xhr) {
            const msg = (xhr && xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Error al registrar el apunte.';
            feedback.className = 'mt-3 alert alert-danger small mb-0';
            feedback.textContent = msg;
            btn.dataset.saving = '0';
            btn.disabled = false;
            btn.textContent = 'Aceptar';
        }
    });
});
</script>
@endsection
