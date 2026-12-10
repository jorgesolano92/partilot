@extends('layouts.layout')

@section('title', 'Revertir Participación Vendida')

@section('content')
<style>
    .er-shell {
        background: #ffffff;
        border: 1px solid #e5e7eb;
        border-radius: 20px;
        box-shadow: 0 6px 24px rgba(15, 23, 42, 0.05);
        padding: 22px 26px;
    }
    .er-box {
        background: #ededed;
        border-radius: 18px;
        padding: 20px;
    }
    .er-pill-input {
        border-radius: 30px !important;
        border: none !important;
        background: #ffffff !important;
        height: 46px;
        padding: 0 18px;
        font-weight: 600;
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
                        <li class="breadcrumb-item active">Revertir vendida</li>
                    </ol>
                </div>
                <h4 class="page-title">Revertir Participación Física Vendida · {{ $entity->name }}</h4>
            </div>
        </div>
    </div>

    <div class="d-flex justify-content-between align-items-center mb-3">
        <span class="text-muted small">Solo disponible durante el periodo de venta del sorteo</span>
        <a href="{{ route('participations.create') }}" class="btn btn-dark rounded-pill px-4">
            <i class="ri-arrow-left-line me-1"></i> Volver
        </a>
    </div>

    <div class="alert alert-info rounded-4 border-0 small mb-3">
        <i class="ri-shield-check-line me-1"></i>
        <strong>Condiciones de seguridad:</strong> Si un vendedor marcó por error una participación <strong>física</strong> como <strong>vendida</strong>, puedes devolverla únicamente a estado <strong>disponible</strong> durante el periodo de venta introduciendo los <strong>dígitos de control</strong> (20-21 dígitos) impresos en la papeleta física. No permite ningún otro cambio de estado.
    </div>

    @if($sets->isEmpty())
        <div class="alert alert-warning rounded-4">
            Esta entidad no tiene sets de participaciones registrados.
        </div>
    @else
        <div class="er-shell mb-4">
            <div class="row g-4 align-items-start">
                <div class="col-lg-7">
                    <div class="er-box">
                        <div class="mb-3">
                            <label class="form-label fw-bold text-dark small mb-1" for="erSetSelect">Set / Reserva</label>
                            <select id="erSetSelect" class="form-select er-pill-input">
                                @foreach($sets as $idx => $set)
                                    <option value="{{ $set->id }}"
                                            data-in-period="{{ $set->in_sale_period ? '1' : '0' }}"
                                            data-reason="{{ $set->sale_period_reason ?? '' }}"
                                            {{ $idx === 0 ? 'selected' : '' }}>
                                        #SP{{ str_pad($set->id, 4, '0', STR_PAD_LEFT) }} · {{ $set->set_name }} ({{ $set->reserve->lottery->name ?? '' }})
                                        {{ $set->in_sale_period ? '' : ' — [Fuera de periodo]' }}
                                    </option>
                                @endforeach
                            </select>
                            <div id="erPeriodAlert" class="alert alert-danger small mt-2 mb-0 d-none rounded-3"></div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold text-dark small mb-1" for="erControlCodeInput">
                                Dígitos de control de la participación física (20-21 dígitos)
                            </label>
                            <input type="text" id="erControlCodeInput" class="form-control er-pill-input"
                                   placeholder="Ej. 188622319355237799116" maxlength="30" autocomplete="off">
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold text-dark small mb-1" for="erMotivoInput">
                                Motivo del error (obligatorio)
                            </label>
                            <input type="text" id="erMotivoInput" class="form-control er-pill-input"
                                   placeholder="Ej. El vendedor marcó por error la papeleta como vendida en la app" maxlength="500">
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold text-dark small mb-1" for="erManagerPasswordInput">
                                Contraseña del gestor principal de la entidad (obligatoria)
                            </label>
                            <input type="password" id="erManagerPasswordInput" class="form-control er-pill-input"
                                   placeholder="Introduce la contraseña del gestor principal" autocomplete="current-password">
                        </div>

                        <button type="button" id="btnRevertSoldSubmit" class="btn w-100 fw-bold"
                                style="background-color: #e78307; color: #111827; border-radius: 30px; height: 46px;">
                            <i class="ri-arrow-go-back-line me-1"></i> Revertir de Vendida a Disponible
                        </button>
                        <div id="erFeedback" class="mt-3 d-none"></div>
                    </div>
                </div>

                <div class="col-lg-5">
                    <div class="p-3 border rounded-4 bg-light small">
                        <h6 class="fw-bold text-dark mb-2">Reglas aplicadas</h6>
                        <ul class="mb-0 ps-3 text-secondary">
                            <li class="mb-1">Solo se puede ejecutar durante el <strong>periodo de venta</strong> (sorteo no celebrado, no escrutado y sin cierre confirmado).</li>
                            <li class="mb-1">Solo aplica a participaciones <strong>físicas</strong> en estado <strong>vendida</strong> (las digitales no se pueden revertir).</li>
                            <li class="mb-1">El sistema verifica los <strong>dígitos de control</strong> impresos en la participación física.</li>
                            <li>El único cambio permitido es <strong>vendida → disponible</strong>.</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>

        <div class="er-shell">
            <h5 class="fw-bold mb-1 text-dark">Historial de reversiones de la entidad</h5>
            <small class="text-muted d-block mb-3">Participaciones físicas devueltas de vendida a disponible mediante código de control</small>

            @if($recentRevertLogs->isEmpty())
                <div class="text-muted small py-3 text-center">No hay reversiones registradas todavía.</div>
            @else
                <div class="table-responsive">
                    <table class="table table-sm table-striped align-middle mb-0">
                        <thead>
                            <tr class="small text-muted">
                                <th>Fecha</th>
                                <th>Usuario</th>
                                <th>Participación</th>
                                <th>Transición</th>
                                <th>Control (últ. 4)</th>
                                <th>Motivo</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($recentRevertLogs as $log)
                                @php $meta = is_array($log->metadata) ? $log->metadata : []; @endphp
                                <tr class="small">
                                    <td>{{ $log->created_at?->format('d/m/Y H:i') }}</td>
                                    <td>{{ $log->user?->name ?? ($meta['reverted_by_name'] ?? 'Gestor') }}</td>
                                    <td class="fw-semibold">{{ $log->participation?->participation_code ?? ('#' . $log->participation_id) }}</td>
                                    <td><span class="badge bg-secondary">{{ $log->old_status }}</span> → <span class="badge bg-success">{{ $log->new_status }}</span></td>
                                    <td>••••{{ $meta['control_code_last4'] ?? '----' }}</td>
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

<script>
document.addEventListener('DOMContentLoaded', function() {
    function syncPeriodState() {
        const sel = document.getElementById('erSetSelect');
        if (!sel) return;
        const opt = sel.selectedOptions[0];
        const inPeriod = opt && opt.getAttribute('data-in-period') === '1';
        const reason = (opt && opt.getAttribute('data-reason')) || 'Fuera del periodo de venta.';
        const alertEl = document.getElementById('erPeriodAlert');
        const btn = document.getElementById('btnRevertSoldSubmit');
        if (!inPeriod) {
            alertEl.textContent = reason;
            alertEl.classList.remove('d-none');
            btn.disabled = true;
        } else {
            alertEl.classList.add('d-none');
            btn.disabled = false;
        }
    }

    syncPeriodState();
    $('#erSetSelect').on('change', syncPeriodState);

    $('#btnRevertSoldSubmit').on('click', function() {
        const btn = $(this);
        const setId = $('#erSetSelect').val();
        const controlCode = ($('#erControlCodeInput').val() || '').trim();
        const motivo = ($('#erMotivoInput').val() || '').trim();
        const managerPassword = ($('#erManagerPasswordInput').val() || '');
        const feedback = $('#erFeedback');

        feedback.addClass('d-none').removeClass('alert alert-success alert-danger').text('');
        btn.prop('disabled', true).text('Verificando...');

        $.ajax({
            url: '{{ route("participations.entity-revert-sold.store") }}',
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
            data: {
                set_id: setId,
                control_code: controlCode,
                motivo: motivo,
                manager_password: managerPassword
            },
            success: function(res) {
                feedback.removeClass('d-none').addClass('alert alert-success small mb-0').text(res.message || 'Participación revertida.');
                $('#erControlCodeInput').val('');
                $('#erMotivoInput').val('');
                $('#erManagerPasswordInput').val('');
                setTimeout(() => window.location.reload(), 1200);
            },
            error: function(xhr) {
                const msg = (xhr.responseJSON && xhr.responseJSON.message) || 'No se pudo revertir la participación.';
                feedback.removeClass('d-none').addClass('alert alert-danger small mb-0').text(msg);
                btn.prop('disabled', false).html('<i class="ri-arrow-go-back-line me-1"></i> Revertir de Vendida a Disponible');
            }
        });
    });
});
</script>
@endsection
