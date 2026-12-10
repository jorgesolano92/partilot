@extends('layouts.layout')

@section('title', 'Cambio de Estado de Participaciones')

@section('content')
<style>
    .sc-shell {
        background: #ffffff;
        border: 1px solid #e5e7eb;
        border-radius: 20px;
        box-shadow: 0 6px 24px rgba(15, 23, 42, 0.05);
        padding: 20px 24px;
    }
    .sc-set-card {
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        background: #ffffff;
        padding: 14px 18px;
    }
    .sc-assign-box {
        background: #ededed;
        border-radius: 18px;
        padding: 20px;
    }
    .sc-pill-input {
        border-radius: 30px !important;
        border: none !important;
        background: #ffffff !important;
        height: 44px;
        padding: 0 18px;
        font-weight: 600;
    }
    .sc-prefix-group {
        display: flex;
        align-items: center;
        gap: 6px;
    }
    .sc-prefix-input {
        width: 56px;
        border-radius: 30px !important;
        border: none !important;
        background: #ffffff !important;
        height: 44px;
        text-align: center;
        font-weight: 700;
        color: #0f172a;
    }
    .sc-summary-box {
        background: #ffffff;
        border: 1px solid #e5e7eb;
        border-radius: 18px;
        min-height: 190px;
        max-height: 260px;
        overflow-y: auto;
        padding: 14px;
    }
    .sc-summary-item {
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
    .sc-totals-box {
        background: #ededed;
        border-radius: 16px;
        padding: 10px 16px;
    }
    .sc-total-pill {
        background: #ffffff;
        border-radius: 30px;
        padding: 6px 18px;
        font-weight: 700;
        font-size: 15px;
        color: #0f172a;
        min-width: 84px;
        text-align: center;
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
                        <li class="breadcrumb-item active">Cambio de estado</li>
                    </ol>
                </div>
                <h4 class="page-title">Cambio de Estado (Super Administrador) · {{ $entity->name }}</h4>
            </div>
        </div>
    </div>

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <div class="d-flex align-items-center gap-2">
            <label for="scSetSelect" class="fw-semibold text-dark small mb-0">Set / Reserva:</label>
            <select id="scSetSelect" class="form-select" style="border-radius: 30px; min-width: 280px;">
                @foreach($designFormats as $idx => $df)
                    @if($df->set && $df->set->reserve && $df->set->reserve->lottery)
                        <option value="{{ $df->set->id }}" {{ $idx === 0 ? 'selected' : '' }}>
                            #SP{{ str_pad($df->set->id, 4, '0', STR_PAD_LEFT) }} · {{ $df->set->set_name }} ({{ $df->set->reserve->lottery->name }})
                        </option>
                    @endif
                @endforeach
            </select>
        </div>

        <a href="{{ route('participations.create') }}" class="btn btn-dark rounded-pill px-4">
            <i class="ri-arrow-left-line me-1"></i> Volver
        </a>
    </div>

    <div class="alert alert-warning rounded-4 border-0 mb-3 small">
        <i class="ri-shield-keyhole-line me-1"></i>
        <strong>Herramienta exclusiva de Super Administrador:</strong> permite rescatar o cambiar el estado de participaciones (por ejemplo de <code>anulada</code> o <code>devuelta</code> a <code>disponible</code>).
        Las participaciones en estado <strong>vendida</strong> o <strong>pagada</strong> están protegidas y <strong>no pueden modificarse desde aquí</strong> (solo en base de datos).
    </div>

    @if($designFormats->isEmpty())
        <div class="alert alert-info rounded-4">
            Esta entidad no tiene sets de participaciones disponibles.
        </div>
    @else
        <!-- Cabecera resumen del Set seleccionado -->
        @foreach($designFormats as $idx => $df)
            @if($df->set && $df->set->reserve && $df->set->reserve->lottery)
                @php
                    $set = $df->set;
                    $stats = $df->set_stats ?? ['total' => 0, 'sold' => 0, 'returned' => 0, 'cancelled' => 0, 'available' => 0];
                @endphp
                <div class="sc-set-card mb-3 sc-set-summary-panel {{ $idx === 0 ? '' : 'd-none' }}" data-set-id="{{ $set->id }}">
                    <div class="row align-items-center g-3">
                        <div class="col-md-2 text-center">
                            <img src="{{ asset('storage/design_snapshots/design_set_' . $set->id . '.png') }}"
                                 alt="{{ $set->set_name }}"
                                 style="max-width: 150px; width: 100%; border-radius: 12px;"
                                 onerror="this.style.display='none'">
                        </div>
                        <div class="col-md-10">
                            <div class="table-responsive">
                                <table class="table table-sm mb-0 align-middle">
                                    <thead>
                                        <tr class="text-muted" style="font-size: 11px;">
                                            <th>Orden ID</th>
                                            <th>Nombre Set</th>
                                            <th>N. Sorteo</th>
                                            <th>Número/s</th>
                                            <th>Total</th>
                                            <th>Vendidas</th>
                                            <th>Devueltas</th>
                                            <th>Anuladas</th>
                                            <th>Disponibles</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr class="fw-semibold">
                                            <td>#SP{{ str_pad($set->id, 4, '0', STR_PAD_LEFT) }}</td>
                                            <td>{{ $set->set_name }}</td>
                                            <td>{{ $set->reserve->lottery->name }}</td>
                                            <td>{{ is_array($set->reserve->reservation_numbers) ? implode(' - ', $set->reserve->reservation_numbers) : $set->reserve->reservation_numbers }}</td>
                                            <td>{{ $stats['total'] }}</td>
                                            <td>{{ $stats['sold'] }}</td>
                                            <td>{{ $stats['returned'] }}</td>
                                            <td class="text-danger">{{ $stats['cancelled'] }}</td>
                                            <td class="text-success">{{ $stats['available'] }}</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            @endif
        @endforeach

        <!-- Bloque principal -->
        <div class="sc-shell mb-4">
            <div class="row g-4">
                <div class="col-lg-6">
                    <div class="mb-3">
                        <h5 class="fw-bold mb-0 text-dark">Selecciona las participaciones</h5>
                        <small class="text-muted fst-italic">Individual o por rango (máx. 250 por búsqueda)</small>
                    </div>

                    <div class="sc-assign-box">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <div class="d-flex align-items-center gap-2">
                                <i class="ri-ticket-2-line fs-4 text-dark"></i>
                                <div>
                                    <div class="fw-bold text-dark lh-1">Participaciones</div>
                                    <small class="text-muted">Por Rango</small>
                                </div>
                            </div>
                        </div>

                        <div class="row g-2 align-items-center mb-4">
                            <div class="col-sm-6">
                                <label class="form-label small fw-semibold mb-1">Desde</label>
                                <div class="sc-prefix-group">
                                    <input type="text" class="form-control sc-prefix-input" value="1/" readonly tabindex="-1">
                                    <input type="number" min="1" id="scDesdeInput" class="form-control sc-pill-input" placeholder="Ej. 11">
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label small fw-semibold mb-1">Hasta</label>
                                <div class="sc-prefix-group">
                                    <input type="text" class="form-control sc-prefix-input" value="1/" readonly tabindex="-1">
                                    <input type="number" min="1" id="scHastaInput" class="form-control sc-pill-input" placeholder="Ej. 100">
                                </div>
                            </div>
                        </div>

                        <div class="d-flex align-items-center gap-2 mb-2">
                            <i class="ri-ticket-line fs-4 text-dark"></i>
                            <div>
                                <div class="fw-bold text-dark lh-1">Participación</div>
                                <small class="text-muted">Participación Unidad</small>
                            </div>
                        </div>

                        <div class="row g-2 align-items-end">
                            <div class="col-sm-7">
                                <label class="form-label small fw-semibold mb-1">Participación</label>
                                <div class="sc-prefix-group">
                                    <input type="text" class="form-control sc-prefix-input" value="1/" readonly tabindex="-1">
                                    <input type="text" id="scUnitInput" class="form-control sc-pill-input" placeholder="Número o código">
                                </div>
                            </div>
                            <div class="col-sm-5">
                                <button type="button" id="btnAsignarCambioEstado" class="btn w-100 fw-bold" style="background-color: #f39c12; color: #111827; border-radius: 30px; height: 44px;">
                                    Añadir
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-lg-6 d-flex flex-column">
                    <div class="mb-3">
                        <h5 class="fw-bold mb-0 text-dark">Resumen Cambio de Estado</h5>
                        <small class="text-muted fst-italic">Las participaciones vendidas o pagadas se excluyen automáticamente</small>
                    </div>

                    <div class="sc-summary-box flex-grow-1 mb-3" id="scSummaryBox">
                        <div class="text-muted text-center py-5 small" id="scSummaryEmpty">
                            Aún no has añadido participaciones para cambiar de estado.
                        </div>
                        <div id="scSummaryList"></div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-md-5">
                            <label class="form-label small fw-semibold mb-1">Nuevo estado destino</label>
                            <select id="scNewStatusSelect" class="form-select" style="border-radius: 30px; height: 42px;">
                                <option value="disponible" selected>Disponible (rescatar)</option>
                                <option value="asignada">Asignada</option>
                                <option value="devuelta">Devuelta</option>
                                <option value="anulada">Anulada</option>
                            </select>
                        </div>
                        <div class="col-md-7">
                            <label class="form-label small fw-semibold mb-1">Motivo obligatorio</label>
                            <input type="text" id="scMotivoInput" class="form-control" maxlength="500"
                                   placeholder="Ej. Rescate por error de anulación 1-100 en lugar de 1-10"
                                   style="border-radius: 30px; height: 42px;">
                        </div>
                    </div>

                    <div class="row g-2 align-items-center">
                        <div class="col-sm-7">
                            <div class="sc-totals-box d-flex align-items-center justify-content-around gap-3">
                                <div class="text-center">
                                    <div class="small fw-semibold text-dark mb-1">Total Seleccionadas</div>
                                    <div class="sc-total-pill" id="scTotalCount">0</div>
                                </div>
                                <div class="text-center">
                                    <div class="small fw-semibold text-dark mb-1">Destino</div>
                                    <div class="sc-total-pill" id="scDestLabel">disponible</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-sm-5">
                            <button type="button" id="btnOpenConfirmStatusChange" class="btn btn-dark w-100 fw-bold" style="border-radius: 30px; height: 52px;" disabled>
                                Cambiar estado
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Log de auditoría reciente -->
        <div class="sc-shell">
            <h5 class="fw-bold mb-1 text-dark">Historial reciente de cambios de estado (Super Administrador)</h5>
            <small class="text-muted d-block mb-3">Registro de qué cambio se hizo, cuántas participaciones afectó y cómo</small>

            @if($recentStatusLogs->isEmpty())
                <div class="text-muted small py-3 text-center">No hay cambios de estado registrados todavía para esta entidad.</div>
            @else
                <div class="table-responsive">
                    <table class="table table-sm table-striped align-middle mb-0">
                        <thead>
                            <tr class="small text-muted">
                                <th>Fecha</th>
                                <th>SuperAdmin</th>
                                <th>Participación</th>
                                <th>Transición</th>
                                <th>Lote / Cómo</th>
                                <th>Motivo</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($recentStatusLogs as $log)
                                @php $meta = is_array($log->metadata) ? $log->metadata : []; @endphp
                                <tr class="small">
                                    <td>{{ $log->created_at?->format('d/m/Y H:i') }}</td>
                                    <td>{{ $log->user?->name ?? ($meta['changed_by_name'] ?? 'SuperAdmin') }}</td>
                                    <td class="fw-semibold">{{ $log->participation?->participation_code ?? ('#' . $log->participation_id) }}</td>
                                    <td><span class="badge bg-secondary">{{ $log->old_status }}</span> → <span class="badge bg-dark">{{ $log->new_status }}</span></td>
                                    <td>{{ $meta['batch_count'] ?? 1 }} uds. ({{ $meta['how'] ?? '' }})</td>
                                    <td>{{ $meta['motivo'] ?? $log->description }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    @endif
</div>

<!-- Modal confirmación con palabra clave -->
<div class="modal fade" id="modalConfirmStatusChange" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow" style="border-radius: 18px;">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold">Confirmar cambio de estado</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-warning rounded-3 small mb-3" id="scConfirmSummaryText"></div>
                <label class="form-label fw-semibold small" for="scConfirmWordInput">
                    Para confirmar y guardar en el log, escribe exactamente la palabra <code>CAMBIAR</code>:
                </label>
                <input type="text" id="scConfirmWordInput" class="form-control rounded-pill mb-3" placeholder="CAMBIAR" autocomplete="off">
                <label class="form-label fw-semibold small" for="scManagerPasswordInput">
                    Contraseña del gestor principal de la entidad (obligatoria):
                </label>
                <input type="password" id="scManagerPasswordInput" class="form-control rounded-pill" placeholder="Contraseña del gestor principal" autocomplete="current-password">
                <div class="text-danger small mt-2 d-none" id="scConfirmError"></div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" id="btnConfirmStatusChange" class="btn btn-dark rounded-pill px-4" disabled>Confirmar cambio</button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const selectedMap = new Map();

    function notify(type, msg) {
        if (typeof window.partilotNotify === 'function') {
            window.partilotNotify(type, msg);
        } else {
            alert(msg);
        }
    }

    function renderSelected() {
        const listEl = document.getElementById('scSummaryList');
        const emptyEl = document.getElementById('scSummaryEmpty');
        const totalEl = document.getElementById('scTotalCount');
        const btnOpen = document.getElementById('btnOpenConfirmStatusChange');

        listEl.innerHTML = '';
        if (selectedMap.size === 0) {
            emptyEl.classList.remove('d-none');
            totalEl.textContent = '0';
            btnOpen.disabled = true;
            return;
        }
        emptyEl.classList.add('d-none');
        totalEl.textContent = String(selectedMap.size);
        btnOpen.disabled = false;

        selectedMap.forEach((item, id) => {
            const div = document.createElement('div');
            div.className = 'sc-summary-item';
            div.innerHTML = `
                <div>
                    <span class="fw-bold text-dark">${item.code}</span>
                    <span class="badge bg-secondary ms-2">${item.status}</span>
                </div>
                <button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-2 py-0" data-remove-id="${id}">&times;</button>
            `;
            listEl.appendChild(div);
        });
    }

    document.getElementById('scSummaryList')?.addEventListener('click', function(e) {
        const btn = e.target.closest('[data-remove-id]');
        if (!btn) return;
        selectedMap.delete(Number(btn.getAttribute('data-remove-id')));
        renderSelected();
    });

    $('#scNewStatusSelect').on('change', function() {
        $('#scDestLabel').text($(this).val());
    });

    $('#scSetSelect').on('change', function() {
        const setId = $(this).val();
        $('.sc-set-summary-panel').addClass('d-none');
        $(`.sc-set-summary-panel[data-set-id="${setId}"]`).removeClass('d-none');
        selectedMap.clear();
        renderSelected();
    });

    $('#btnAsignarCambioEstado').on('click', function() {
        const setId = $('#scSetSelect').val();
        const desde = $('#scDesdeInput').val().trim();
        const hasta = $('#scHastaInput').val().trim();
        const unit = $('#scUnitInput').val().trim();

        if (!setId) return;
        if (!desde && !unit) {
            notify('warning', 'Indica un rango (Desde / Hasta) o una participación concreta.');
            return;
        }

        $.ajax({
            url: '{{ route("participations.status-change.candidates") }}',
            method: 'GET',
            data: { set_id: setId, desde: desde || null, hasta: hasta || null, participation_number: unit || null },
            success: function(res) {
                if (!res || !res.success) {
                    notify('error', (res && res.message) || 'No se pudieron consultar las participaciones.');
                    return;
                }
                const items = res.items || [];
                if (items.length === 0) {
                    notify('warning', 'No se encontraron participaciones con ese criterio.');
                    return;
                }
                let added = 0;
                let blockedSold = 0;
                items.forEach(it => {
                    if (it.can_change) {
                        if (!selectedMap.has(it.id)) {
                            selectedMap.set(it.id, it);
                            added++;
                        }
                    } else {
                        blockedSold++;
                    }
                });
                renderSelected();
                if (blockedSold > 0) {
                    notify('warning', `Añadidas ${added}. Se omitieron ${blockedSold} por estar vendidas/pagadas (solo modificables en base de datos).`);
                } else {
                    notify('success', `Añadidas ${added} participación(es).`);
                }
            },
            error: function(xhr) {
                notify('error', (xhr.responseJSON && xhr.responseJSON.message) || 'Error al buscar participaciones.');
            }
        });
    });

    $('#btnOpenConfirmStatusChange').on('click', function() {
        const motivo = ($('#scMotivoInput').val() || '').trim();
        if (motivo.length < 3) {
            notify('warning', 'Debes escribir un motivo (mínimo 3 caracteres) antes de continuar.');
            $('#scMotivoInput').focus();
            return;
        }
        const dest = $('#scNewStatusSelect').val();
        const countsByOld = {};
        selectedMap.forEach(it => { countsByOld[it.status] = (countsByOld[it.status] || 0) + 1; });
        const resumenOld = Object.entries(countsByOld).map(([st, c]) => `${c} de <strong>${st}</strong>`).join(', ');

        $('#scConfirmSummaryText').html(
            `Vas a cambiar <strong>${selectedMap.size}</strong> participación(es) (${resumenOld}) al estado <strong>${dest}</strong>.<br>` +
            `<span class="text-muted">Motivo: ${$('<div>').text(motivo).html()}</span>`
        );
        $('#scConfirmWordInput').val('');
        $('#scManagerPasswordInput').val('');
        $('#scConfirmError').addClass('d-none').text('');
        $('#btnConfirmStatusChange').prop('disabled', true);

        const modalEl = document.getElementById('modalConfirmStatusChange');
        if (modalEl && window.bootstrap) {
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }
    });

    function syncConfirmButtonState() {
        const wordOk = ($('#scConfirmWordInput').val() || '').trim().toUpperCase() === 'CAMBIAR';
        const passOk = ($('#scManagerPasswordInput').val() || '').trim().length > 0;
        $('#btnConfirmStatusChange').prop('disabled', !(wordOk && passOk));
    }

    $('#scConfirmWordInput, #scManagerPasswordInput').on('input', syncConfirmButtonState);

    $('#btnConfirmStatusChange').on('click', function() {
        const btn = $(this);
        const setId = $('#scSetSelect').val();
        const newStatus = $('#scNewStatusSelect').val();
        const motivo = ($('#scMotivoInput').val() || '').trim();
        const confirmWord = ($('#scConfirmWordInput').val() || '').trim();
        const managerPassword = ($('#scManagerPasswordInput').val() || '');
        const ids = Array.from(selectedMap.keys());

        btn.prop('disabled', true).text('Procesando...');
        $('#scConfirmError').addClass('d-none').text('');

        $.ajax({
            url: '{{ route("participations.status-change.store") }}',
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
            data: {
                set_id: setId,
                participation_ids: ids,
                new_status: newStatus,
                motivo: motivo,
                confirm_word: confirmWord,
                manager_password: managerPassword
            },
            success: function(res) {
                const modalEl = document.getElementById('modalConfirmStatusChange');
                if (modalEl && window.bootstrap) {
                    bootstrap.Modal.getOrCreateInstance(modalEl).hide();
                }
                notify('success', res.message || 'Estado actualizado correctamente.');
                setTimeout(() => window.location.reload(), 900);
            },
            error: function(xhr) {
                const msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Error al cambiar el estado.';
                $('#scConfirmError').removeClass('d-none').text(msg);
                btn.prop('disabled', false).text('Confirmar cambio');
            }
        });
    });
});
</script>
@endsection
