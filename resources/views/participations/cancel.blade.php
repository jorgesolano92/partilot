@extends('layouts.layout')

@section('title', 'Anulación de Participaciones')

@section('content')
<style>
    .cancel-shell {
        background: #ffffff;
        border: 1px solid #e5e7eb;
        border-radius: 20px;
        box-shadow: 0 6px 24px rgba(15, 23, 42, 0.05);
        padding: 20px 24px;
    }
    .cancel-set-card {
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        background: #ffffff;
        padding: 14px 18px;
    }
    .cancel-assign-box {
        background: #ededed;
        border-radius: 18px;
        padding: 20px;
    }
    .cancel-pill-input {
        border-radius: 30px !important;
        border: none !important;
        background: #ffffff !important;
        height: 44px;
        padding: 0 18px;
        font-weight: 600;
    }
    .cancel-prefix-group {
        display: flex;
        align-items: center;
        gap: 6px;
    }
    .cancel-prefix-input {
        width: 56px;
        border-radius: 30px !important;
        border: none !important;
        background: #ffffff !important;
        height: 44px;
        text-align: center;
        font-weight: 700;
        color: #0f172a;
    }
    .cancel-summary-box {
        background: #ffffff;
        border: 1px solid #e5e7eb;
        border-radius: 18px;
        min-height: 210px;
        max-height: 290px;
        overflow-y: auto;
        padding: 14px;
    }
    .cancel-summary-item {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding: 8px 12px;
        border: 1px solid #eef2f6;
        border-radius: 12px;
        background: #f8fafc;
        margin-bottom: 8px;
    }
    .cancel-totals-box {
        background: #ededed;
        border-radius: 16px;
        padding: 10px 16px;
    }
    .cancel-total-pill {
        background: #ffffff;
        border-radius: 30px;
        padding: 6px 18px;
        font-weight: 700;
        font-size: 15px;
        color: #0f172a;
        min-width: 84px;
        text-align: center;
    }
    .btn-partilot-amber {
        background-color: #f39c12;
        border-color: #f39c12;
        color: #111827;
        border-radius: 30px;
        font-weight: 700;
        height: 44px;
    }
    .btn-partilot-amber:hover:not(:disabled) {
        background-color: #e08e0b;
        border-color: #e08e0b;
        color: #111827;
    }
    .btn-partilot-amber:disabled {
        opacity: 0.55;
        cursor: not-allowed;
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
                        <li class="breadcrumb-item active">Anulación</li>
                    </ol>
                </div>
                <h4 class="page-title">Anulación de Participaciones</h4>
            </div>
        </div>
    </div>

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <div class="d-flex align-items-center gap-2">
            <label for="activeSetSelect" class="fw-semibold text-dark small mb-0">Set / Reserva:</label>
            <select id="activeSetSelect" class="form-select" style="border-radius: 30px; min-width: 300px;">
                @foreach($designFormats as $idx => $df)
                    @if($df->set)
                        <option value="{{ $df->set->id }}" data-index="{{ $idx }}">
                            #SP{{ str_pad($df->set->id, 4, '0', STR_PAD_LEFT) }} · {{ $df->set->set_name }} ({{ $df->set->reserve?->lottery?->name ?? 'Sin sorteo' }})
                        </option>
                    @endif
                @endforeach
            </select>
        </div>

        <a href="{{ route('participations.create') }}" class="btn btn-dark rounded-pill px-4">
            <i class="ri-arrow-left-line me-1"></i> Volver a Participaciones
        </a>
    </div>

    @if($designFormats->isEmpty())
        <div class="alert alert-info rounded-4">
            Esta entidad no tiene sets de participaciones disponibles.
        </div>
    @else
        <div class="cancel-shell">
            <!-- Cabecera del Set seleccionado -->
            @foreach($designFormats as $idx => $df)
                @if($df->set)
                    @php
                        $set = $df->set;
                        $reserve = $set->reserve;
                        $lottery = $reserve?->lottery;
                        $stats = $df->set_stats ?? ['total' => 0, 'sold' => 0, 'returned' => 0, 'cancelled' => 0, 'available' => 0];
                        $played = (float) ($set->played_amount ?? 0);
                        $donation = (float) ($set->donation_amount ?? 0);
                        $unitTotal = $played + $donation;
                        $soldCount = (int) ($stats['sold'] ?? 0);
                    @endphp
                    <div class="cancel-set-card mb-4 set-header-panel {{ $idx === 0 ? '' : 'd-none' }}"
                         data-set-id="{{ $set->id }}"
                         data-unit-amount="{{ $unitTotal }}">
                        <div class="row align-items-center g-3">
                            <div class="col-md-2 text-center">
                                <img src="{{ asset('storage/design_snapshots/design_set_' . $set->id . '.png') }}"
                                     alt="{{ $set->set_name }}"
                                     style="max-width: 150px; width: 100%; border-radius: 12px; border: 1px solid #e2e8f0;"
                                     onerror="this.style.display='none'">
                            </div>
                            <div class="col-md-10">
                                <div class="table-responsive">
                                    <table class="table table-sm mb-2 align-middle">
                                        <thead>
                                            <tr class="text-muted" style="font-size: 11px;">
                                                <th>Orden ID</th>
                                                <th>Nombre Set</th>
                                                <th>N. Sorteo</th>
                                                <th>Número/s</th>
                                                <th>Importe Jugado</th>
                                                <th>Importe Donativo</th>
                                                <th>Importe TOTAL</th>
                                                <th>Participaciones</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr class="fw-bold text-dark" style="font-size: 13px;">
                                                <td>#SP{{ str_pad($set->id, 4, '0', STR_PAD_LEFT) }}</td>
                                                <td>{{ $set->set_name }}</td>
                                                <td>{{ $lottery?->name ?? '—' }}</td>
                                                <td>{{ $reserve ? implode(' - ', $reserve->reservation_numbers ?? []) : '—' }}</td>
                                                <td>{{ number_format($played, 2, ',', '.') }}€</td>
                                                <td>{{ number_format($donation, 2, ',', '.') }}€</td>
                                                <td>{{ number_format($unitTotal, 2, ',', '.') }}€</td>
                                                <td>{{ $set->total_participations }}</td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                                <div class="table-responsive">
                                    <table class="table table-sm mb-0 align-middle" style="background: #f8fafc; border-radius: 10px;">
                                        <thead>
                                            <tr class="text-muted" style="font-size: 11px;">
                                                <th>Vendidas</th>
                                                <th>Devueltas</th>
                                                <th>Anuladas</th>
                                                <th>Disponibles</th>
                                                <th>Importe Vendidas</th>
                                                <th>Donativo Recaudado</th>
                                                <th>Total Recaudado</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr class="fw-bold text-dark" style="font-size: 13px;">
                                                <td>{{ $soldCount }}</td>
                                                <td>{{ $stats['returned'] ?? 0 }}</td>
                                                <td>{{ $stats['cancelled'] ?? 0 }}</td>
                                                <td>{{ $stats['available'] ?? 0 }}</td>
                                                <td>{{ number_format($soldCount * $played, 2, ',', '.') }}€</td>
                                                <td>{{ number_format($soldCount * $donation, 2, ',', '.') }}€</td>
                                                <td>{{ number_format($soldCount * $unitTotal, 2, ',', '.') }}€</td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                @endif
            @endforeach

            <!-- Panel de Asignación (Izquierda) y Resumen Anulación (Derecha) -->
            <div class="row g-4">
                <div class="col-lg-6">
                    <h5 class="fw-bold text-dark mb-0">Asigna las participaciones</h5>
                    <p class="text-muted fst-italic small mb-3">Individual o por rango</p>

                    <div class="cancel-assign-box">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <div>
                                <div class="fw-bold text-dark"><i class="ri-stack-line me-1"></i> Participaciones</div>
                                <small class="text-muted">Por Rango</small>
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <span class="small fw-semibold text-muted">Set</span>
                                <span class="cancel-total-pill" id="badgeSelectedSetNumber" style="min-width: 52px; padding: 4px 12px;">1</span>
                            </div>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label small fw-semibold mb-1">Desde</label>
                                <div class="cancel-prefix-group">
                                    <input type="text" class="cancel-prefix-input" id="cancelPrefixFrom" value="1" maxlength="3">
                                    <span class="fw-bold text-dark">/</span>
                                    <input type="number" min="1" class="form-control cancel-pill-input" id="cancelRangeFrom" placeholder="0001">
                                </div>
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-semibold mb-1">Hasta</label>
                                <div class="cancel-prefix-group">
                                    <input type="text" class="cancel-prefix-input" id="cancelPrefixTo" value="1" maxlength="3">
                                    <span class="fw-bold text-dark">/</span>
                                    <input type="number" min="1" class="form-control cancel-pill-input" id="cancelRangeTo" placeholder="0050">
                                </div>
                            </div>
                        </div>

                        <div class="mb-2">
                            <div class="fw-bold text-dark"><i class="ri-ticket-2-line me-1"></i> Participación</div>
                            <small class="text-muted">Participación Unidad</small>
                        </div>

                        <div class="row g-2 align-items-end">
                            <div class="col-7">
                                <label class="form-label small fw-semibold mb-1">Participación</label>
                                <div class="cancel-prefix-group">
                                    <input type="text" class="cancel-prefix-input" id="cancelPrefixUnit" value="1" maxlength="3">
                                    <span class="fw-bold text-dark">/</span>
                                    <input type="number" min="1" class="form-control cancel-pill-input" id="cancelSingleNumber" placeholder="0001">
                                </div>
                            </div>
                            <div class="col-5">
                                <button type="button" class="btn btn-partilot-amber w-100" id="btnAssignCancel">
                                    Asignar
                                </button>
                            </div>
                        </div>

                        <div id="assignFeedback" class="mt-3 d-none"></div>
                    </div>

                    <p class="text-muted small mt-2 mb-0">
                        @if(auth()->user()->isSuperAdmin())
                            <i class="ri-shield-check-line text-warning me-1"></i> Super Administrador: puedes anular disponibles, asignadas y vendidas.
                        @else
                            <i class="ri-information-line me-1"></i> Puedes anular participaciones disponibles o entregadas a vendedor (nunca vendidas).
                        @endif
                    </p>
                </div>

                <div class="col-lg-6">
                    <h5 class="fw-bold text-dark mb-0">Resumen Anulación</h5>
                    <p class="text-muted fst-italic small mb-3">Individual o por rango</p>

                    <div class="cancel-summary-box mb-3" id="cancelSummaryList">
                        <div class="text-center text-muted py-5 small" id="cancelEmptyPlaceholder">
                            Asigna participaciones por rango o unidad para anularlas.
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="cancelReasonInput" class="form-label fw-semibold small mb-1">
                            Motivo de la anulación <span class="text-danger">*</span>
                        </label>
                        <textarea id="cancelReasonInput" class="form-control" rows="2" maxlength="500"
                                  placeholder="Indica el motivo (rotura, error de impresión, incidencia...)"
                                  style="border-radius: 14px;"></textarea>
                    </div>

                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div class="cancel-totals-box d-flex align-items-center gap-3 flex-grow-1">
                            <div>
                                <div class="small text-muted fw-semibold">Total Asignadas</div>
                                <div class="cancel-total-pill" id="cancelTotalCount">0</div>
                            </div>
                            <div>
                                <div class="small text-muted fw-semibold">Importe Total</div>
                                <div class="cancel-total-pill" id="cancelTotalAmount">0,00€</div>
                            </div>
                        </div>

                        <button type="button" class="btn btn-partilot-amber px-5" id="btnSubmitAnulacion" style="min-width: 170px;" disabled>
                            Anular
                        </button>
                    </div>

                    <div id="submitCancelFeedback" class="mt-2 d-none"></div>
                </div>
            </div>
        </div>
    @endif
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const selectedItems = new Map(); // id -> { id, code, status, seller, unitAmount }

    function currentSetId() {
        return $('#activeSetSelect').val();
    }

    function currentUnitAmount() {
        const panel = $(`.set-header-panel[data-set-id="${currentSetId()}"]`);
        return parseFloat(panel.data('unit-amount') || '0');
    }

    function formatEur(val) {
        return val.toLocaleString('es-ES', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + '€';
    }

    function renderSummary() {
        const list = $('#cancelSummaryList');
        const items = Array.from(selectedItems.values());

        if (items.length === 0) {
            list.html('<div class="text-center text-muted py-5 small" id="cancelEmptyPlaceholder">Asigna participaciones por rango o unidad para anularlas.</div>');
            $('#cancelTotalCount').text('0');
            $('#cancelTotalAmount').text('0,00€');
            $('#btnSubmitAnulacion').prop('disabled', true);
            return;
        }

        let html = '';
        let totalAmt = 0;
        items.forEach(function(item) {
            totalAmt += item.unitAmount;
            const badgeClass = item.status === 'vendida' ? 'bg-primary' : (item.status === 'asignada' ? 'bg-info' : 'bg-success');
            html += `<div class="cancel-summary-item">
                <div>
                    <div class="fw-bold text-dark" style="font-size: 13.5px;">Participación: ${item.code}</div>
                    <div class="small text-muted">Estado: <span class="badge ${badgeClass}">${item.status}</span> · Vendedor: ${item.seller}</div>
                </div>
                <button type="button" class="btn btn-sm btn-danger rounded-3 remove-cancel-item" data-id="${item.id}" title="Quitar">
                    <i class="ri-delete-bin-line"></i>
                </button>
            </div>`;
        });

        list.html(html);
        $('#cancelTotalCount').text(String(items.length));
        $('#cancelTotalAmount').text(formatEur(totalAmt));
        $('#btnSubmitAnulacion').prop('disabled', false);
    }

    $('#activeSetSelect').on('change', function() {
        const setId = $(this).val();
        const idx = $(this).find('option:selected').data('index');
        $('#badgeSelectedSetNumber').text(String((idx ?? 0) + 1));
        $('.set-header-panel').addClass('d-none');
        $(`.set-header-panel[data-set-id="${setId}"]`).removeClass('d-none');
        selectedItems.clear();
        renderSummary();
    });

    $(document).on('click', '.remove-cancel-item', function() {
        const id = parseInt($(this).data('id'), 10);
        selectedItems.delete(id);
        renderSummary();
    });

    $('#btnAssignCancel').on('click', function() {
        const setId = currentSetId();
        const desde = ($('#cancelRangeFrom').val() || '').trim();
        const hasta = ($('#cancelRangeTo').val() || '').trim();
        const single = ($('#cancelSingleNumber').val() || '').trim();
        const feedback = $('#assignFeedback');
        feedback.addClass('d-none').text('');

        if (!desde && !hasta && !single) {
            feedback.removeClass('d-none alert-success').addClass('alert alert-warning small mb-0').text('Introduce un rango (Desde/Hasta) o una participación individual.');
            return;
        }

        const btn = $(this);
        btn.prop('disabled', true).text('Buscando...');

        const params = { set_id: setId };
        if (single) {
            params.participation_number = single;
        } else {
            if (desde) params.desde = desde;
            if (hasta) params.hasta = hasta;
        }

        $.ajax({
            url: '{{ route("participations.cancel.candidates") }}',
            method: 'GET',
            data: params,
            success: function(res) {
                const items = (res && res.items) ? res.items : [];
                const unitAmt = currentUnitAmount();
                let added = 0;
                let skipped = 0;
                let firstBlocked = null;

                items.forEach(function(item) {
                    if (item.can_cancel) {
                        if (!selectedItems.has(item.id)) {
                            selectedItems.set(item.id, {
                                id: item.id,
                                code: item.code,
                                status: item.status,
                                seller: item.seller,
                                unitAmount: unitAmt
                            });
                            added++;
                        }
                    } else {
                        skipped++;
                        if (!firstBlocked && item.blocked_reason) {
                            firstBlocked = item.blocked_reason;
                        }
                    }
                });

                renderSummary();
                if (items.length === 0) {
                    feedback.removeClass('d-none alert-success').addClass('alert alert-warning small mb-0').text('No se encontraron participaciones con ese número/rango.');
                } else if (added === 0 && skipped > 0) {
                    feedback.removeClass('d-none alert-success').addClass('alert alert-danger small mb-0').text(`No se pudo añadir ninguna (${firstBlocked || 'estado no anulable'}).`);
                } else if (skipped > 0) {
                    feedback.removeClass('d-none alert-danger').addClass('alert alert-warning small mb-0').text(`Añadidas ${added}. Omitidas ${skipped} por no ser anulables (${firstBlocked || ''}).`);
                } else {
                    feedback.removeClass('d-none alert-warning alert-danger').addClass('alert alert-success small mb-0').text(`Añadidas ${added} participación(es) para anular.`);
                    $('#cancelRangeFrom, #cancelRangeTo, #cancelSingleNumber').val('');
                }
            },
            error: function(xhr) {
                const msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Error al consultar participaciones.';
                feedback.removeClass('d-none alert-success').addClass('alert alert-danger small mb-0').text(msg);
            },
            complete: function() {
                btn.prop('disabled', false).text('Asignar');
            }
        });
    });

    $('#btnSubmitAnulacion').on('click', function() {
        const items = Array.from(selectedItems.values());
        const motivo = ($('#cancelReasonInput').val() || '').trim();
        const feedback = $('#submitCancelFeedback');
        feedback.addClass('d-none').text('');

        if (items.length === 0) return;
        if (motivo.length < 3) {
            feedback.removeClass('d-none alert-success').addClass('alert alert-warning small mb-0').text('Debes indicar el motivo de la anulación.');
            return;
        }

        const hasSold = items.some(i => i.status === 'vendida');
        const msg = hasSold
            ? `ATENCIÓN: Vas a anular ${items.length} participación(es), incluyendo participaciones VENDIDAS. Esta acción no se puede deshacer. ¿Confirmar?`
            : `¿Confirmas la anulación de ${items.length} participación(es)? Esta acción no se puede deshacer.`;
        if (!confirm(msg)) return;

        const btn = $(this);
        btn.prop('disabled', true).text('Anulando...');

        $.ajax({
            url: '{{ route("participations.cancel.store") }}',
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
            data: {
                set_id: currentSetId(),
                participation_ids: items.map(i => i.id),
                motivo: motivo
            },
            success: function(res) {
                if (res && res.success) {
                    feedback.removeClass('d-none alert-warning alert-danger').addClass('alert alert-success small mb-0').text(res.message);
                    setTimeout(() => window.location.reload(), 900);
                } else {
                    btn.prop('disabled', false).text('Anular');
                    feedback.removeClass('d-none alert-success').addClass('alert alert-danger small mb-0').text((res && res.message) ? res.message : 'No se pudo anular.');
                }
            },
            error: function(xhr) {
                btn.prop('disabled', false).text('Anular');
                const err = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Error al procesar la anulación.';
                feedback.removeClass('d-none alert-success').addClass('alert alert-danger small mb-0').text(err);
            }
        });
    });
});
</script>
@endsection
