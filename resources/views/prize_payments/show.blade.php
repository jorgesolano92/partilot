@extends('layouts.layout')

@section('title', 'Fondos y Activación — ' . ($setting->entity->name ?? 'Entidad'))

@section('content')
@php
    $defaultPendingMsg = \App\Models\EntityLotteryPrizeSetting::DEFAULT_BLOCKED_MESSAGE;
    $defaultUnlockedMsg = \App\Models\EntityLotteryPrizeSetting::DEFAULT_UNLOCKED_MESSAGE;
    $defaultUnilateralBlockMsg = \App\Models\EntityLotteryPrizeSetting::DEFAULT_UNILATERAL_BLOCK_MESSAGE;
    $breakdown = $breakdown ?? ['scrutiny_saved_at' => null, 'days_pending_since_scrutiny' => null, 'total_scrutiny_prize' => 0, 'total_partilot_required' => 0, 'lines' => []];
    $stateBadgeClass = $setting->is_unilaterally_blocked
        ? 'bg-danger'
        : (($setting->online_payments_enabled || $setting->presencial_payments_enabled) ? 'bg-success' : 'bg-warning text-dark');
@endphp

<style>
    .pp-card {
        background: #f8f9fb;
        border: 1px solid #e9ecef;
        border-radius: 16px;
        padding: 20px 22px;
    }
    .pp-card-danger {
        background: #fff7f7;
        border: 1px solid #f1aeb5;
        border-radius: 16px;
        padding: 20px 22px;
    }
    .pp-section-title {
        font-size: 15px;
        font-weight: 700;
        color: #212529;
        margin-bottom: 2px;
    }
    .pp-section-sub {
        font-size: 12px;
        color: #6c757d;
        display: block;
    }
    .pp-table-wrap {
        background: #ffffff;
        border: 1px solid #e9ecef;
        border-radius: 12px;
        overflow: hidden;
    }
    .pp-table-wrap table {
        margin-bottom: 0;
    }
    .pp-table-wrap thead th {
        background: #f3f5f8;
        font-size: 12px;
        font-weight: 600;
        color: #495057;
        border-bottom: 1px solid #e9ecef;
        padding: 10px 14px;
    }
    .pp-table-wrap tbody td {
        font-size: 13px;
        padding: 11px 14px;
        border-bottom: 1px solid #f1f3f5;
        vertical-align: middle;
    }
    .pp-table-wrap tfoot td, .pp-table-wrap tfoot th {
        background: #f8f9fb;
        padding: 10px 14px;
        font-size: 13px;
        border-top: 1px solid #e9ecef;
    }
    .pp-stat-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 9px 0;
        border-bottom: 1px solid #e9ecef;
        font-size: 13px;
    }
    .pp-stat-row:last-of-type {
        border-bottom: none;
    }
    .pp-input {
        background: #ffffff !important;
        border: 1px solid #dee2e6 !important;
        border-radius: 24px !important;
        padding: 7px 14px !important;
        font-size: 13px !important;
    }
    .pp-textarea {
        background: #ffffff !important;
        border: 1px solid #dee2e6 !important;
        border-radius: 14px !important;
        padding: 9px 14px !important;
        font-size: 13px !important;
        resize: vertical;
    }
    .pp-total-pill {
        background: #ffffff;
        border: 1px solid #e9ecef;
        border-radius: 14px;
        padding: 8px 16px;
        text-align: right;
    }
</style>

<div class="container-fluid prize-payments-show">
    <div class="row">
        <div class="col-12">
            <div class="page-title-box">
                <div class="page-title-right">
                    <ol class="breadcrumb m-0">
                        <li class="breadcrumb-item"><a href="{{ route('prize-payments.index') }}">Fondos y activación</a></li>
                        <li class="breadcrumb-item active">Gestionar</li>
                    </ol>
                </div>
                <h4 class="page-title">Fondos y Activación de Premios</h4>
            </div>
        </div>
    </div>

    <div class="card" style="border-radius: 18px;">
        <div class="card-body p-4">
            {{-- Cabecera limpia --}}
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pb-3 mb-4 border-bottom">
                <div>
                    <h4 class="mb-1 fw-bold d-flex align-items-center flex-wrap gap-2">
                        <span>{{ $setting->entity->name ?? 'Entidad' }} — {{ $setting->lottery->name ?? 'Sorteo' }}</span>
                        <span class="badge {{ $stateBadgeClass }} rounded-pill px-3 py-1" style="font-size: 11px;">{{ $setting->activationSummary() }}</span>
                    </h4>
                    <div class="small text-muted">
                        {{ $setting->entity->administration->name ?? 'Administración' }} · Modalidad: <strong class="text-dark">{{ $setting->modeLabel() }}</strong>
                        @if($breakdown['days_pending_since_scrutiny'] !== null)
                            · <span class="text-danger fw-semibold">Pendiente de ingreso desde hace {{ $breakdown['days_pending_since_scrutiny'] }} día(s)</span>
                        @endif
                    </div>
                </div>
                <a href="{{ route('prize-payments.index') }}" class="btn btn-sm btn-dark rounded-pill px-3">
                    <i class="ri-arrow-left-line me-1"></i> Volver al listado
                </a>
            </div>

            @if(session('success'))
                <div class="alert alert-success py-2 rounded-3">{{ session('success') }}</div>
            @endif
            @if(session('error'))
                <div class="alert alert-danger py-2 rounded-3">{{ session('error') }}</div>
            @endif

            {{-- BLOQUE 1: Cálculo exacto del importe a comprobar en el banco --}}
            <div class="pp-card mb-4">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
                    <div>
                        <div class="pp-section-title">1. Desglose del importe a comprobar en el banco</div>
                        <span class="pp-section-sub">
                            Origen exacto del importe requerido desde el escrutinio guardado
                            @if($breakdown['scrutiny_saved_at']) ({{ $breakdown['scrutiny_saved_at'] }}) @endif
                            ·
                            @if($setting->isModePresencial())
                                En modo <strong>Presencial</strong> solo computan para Partilot las participaciones <strong>Digitales nativas</strong>.
                            @else
                                En modo <strong>Online (PARTILOT)</strong> computa el <strong>100%</strong> del importe premiado.
                            @endif
                        </span>
                    </div>
                    <div class="pp-total-pill">
                        <span class="d-block text-muted" style="font-size: 11px;">Total a ingresar en Partilot</span>
                        <span class="fs-4 fw-bold text-dark">{{ number_format((float) $setting->funds_required_amount, 2, ',', '.') }} €</span>
                    </div>
                </div>

                <div class="pp-table-wrap">
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead>
                                <tr>
                                    <th>Set</th>
                                    <th>Tipo</th>
                                    <th>Número premiado</th>
                                    <th class="text-end">Participaciones vendidas</th>
                                    <th class="text-end">Premio / part.</th>
                                    <th class="text-end">Subtotal</th>
                                    <th class="text-center">Ingreso en Partilot</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($breakdown['lines'] as $line)
                                    <tr class="{{ $line['included_in_partilot'] ? '' : 'text-muted' }}">
                                        <td class="fw-medium">{{ $line['set_name'] }}</td>
                                        <td>
                                            <span class="badge rounded-pill {{ $line['type_label'] === 'Digital' ? 'bg-info-subtle text-info' : 'bg-secondary-subtle text-secondary' }} px-2">
                                                {{ $line['type_label'] }}
                                            </span>
                                        </td>
                                        <td><code class="text-dark fw-semibold">{{ $line['winning_number'] }}</code></td>
                                        <td class="text-end">{{ number_format($line['participations'], 0, ',', '.') }}</td>
                                        <td class="text-end">{{ number_format($line['premio_por_participacion'], 2, ',', '.') }} €</td>
                                        <td class="text-end fw-semibold">{{ number_format($line['subtotal'], 2, ',', '.') }} €</td>
                                        <td class="text-center">
                                            @if($line['included_in_partilot'])
                                                <span class="badge rounded-pill bg-success-subtle text-success px-3">Sí</span>
                                            @else
                                                <span class="badge rounded-pill bg-light text-muted border px-2">No (pago presencial)</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="text-center text-muted py-3">Sin líneas premiadas en el escrutinio guardado para esta entidad.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                            @if(!empty($breakdown['lines']))
                                <tfoot>
                                    <tr>
                                        <td colspan="5" class="text-end text-muted">
                                            Total escrutinio entidad: <strong class="text-dark">{{ number_format($breakdown['total_scrutiny_prize'], 2, ',', '.') }} €</strong> ·
                                            <strong class="text-dark">Total a ingresar en Partilot:</strong>
                                        </td>
                                        <td class="text-end fw-bold text-success">{{ number_format((float) $setting->funds_required_amount, 2, ',', '.') }} €</td>
                                        <td></td>
                                    </tr>
                                </tfoot>
                            @endif
                        </table>
                    </div>
                </div>
            </div>

            <div class="row g-4 align-items-start">
                {{-- COLUMNA IZQUIERDA: Estado, Fondos, Contrato, Modalidad y Bloqueo --}}
                <div class="col-lg-5 d-flex flex-column gap-3">
                    <div class="pp-card">
                        <div class="pp-section-title">2. Estado y confirmación bancaria</div>
                        <span class="pp-section-sub mb-2">Control de ingreso, contrato y activación del cobro</span>

                        <div class="bg-white rounded-3 px-3 py-1 border mb-3">
                            <div class="pp-stat-row">
                                <span class="text-muted">Estado actual</span>
                                <span class="badge {{ $stateBadgeClass }} rounded-pill">{{ $setting->activationSummary() }}</span>
                            </div>
                            <div class="pp-stat-row">
                                <span class="text-muted">Importe requerido en Partilot</span>
                                <strong>{{ number_format($setting->funds_required_amount, 2, ',', '.') }} €</strong>
                            </div>
                            <div class="pp-stat-row">
                                <span class="text-muted">Saldo confirmado actual</span>
                                <strong>{{ number_format($setting->funds_deposited_amount, 2, ',', '.') }} €</strong>
                            </div>
                            <div class="pp-stat-row">
                                <span class="text-muted">Estado fondos</span>
                                <strong>{{ $setting->fundsStatusLabel() }}</strong>
                            </div>
                            <div class="pp-stat-row">
                                <span class="text-muted">Contrato</span>
                                <strong>
                                    @if($setting->contract_status === 'pending') Pendiente
                                    @elseif($setting->contract_status === 'signed') Firmado
                                    @else No requerido @endif
                                </strong>
                            </div>
                            <div class="pp-stat-row">
                                <span class="text-muted">Digitales nativas vendidas</span>
                                <strong>{{ $setting->has_sold_digital_participations ? 'Sí' : 'No' }}</strong>
                            </div>
                        </div>

                        @if($setting->funds_status === 'pending')
                            <form method="POST" action="{{ route('prize-payments.confirm-funds', $setting->id) }}" class="mb-3" onsubmit="return confirm('¿Confirmar que la entidad ha ingresado este importe en el banco de Partilot?');">
                                @csrf
                                <label class="form-label small fw-semibold mb-1">Confirmar ingreso recibido en banco (€)</label>
                                <div class="d-flex gap-2">
                                    <input type="number" step="0.01" min="0" name="funds_deposited_amount" class="form-control pp-input" value="{{ $setting->funds_required_amount }}">
                                    <button type="submit" class="btn btn-success rounded-pill px-3 text-nowrap">Confirmar pago</button>
                                </div>
                            </form>
                        @endif

                        @if($setting->contract_pdf_path)
                            <div class="mb-3">
                                <a href="{{ route('prize-contract.pdf', $setting->id) }}" class="btn btn-outline-dark btn-sm w-100 rounded-pill">
                                    Descargar contrato firmado (PDF){{ $setting->contract_reference ? ' · ' . $setting->contract_reference : '' }}
                                </a>
                            </div>
                        @endif

                        @if($setting->contract_status === 'pending')
                            <div class="mb-3">
                                <label class="form-label small fw-semibold mb-1">Contrato de gestión de premios</label>
                                <div class="d-flex gap-2">
                                    <form method="POST" action="{{ route('prize-payments.send-contract', $setting->id) }}" class="w-50" onsubmit="return confirm('¿Enviar/reenviar contrato por email a la entidad?');">
                                        @csrf
                                        <button type="submit" class="btn btn-outline-secondary btn-sm w-100 rounded-pill">
                                            {{ $setting->contract_sent_at ? 'Reenviar contrato' : 'Enviar contrato' }}
                                        </button>
                                    </form>
                                    <form method="POST" action="{{ route('prize-payments.mark-contract-signed', $setting->id) }}" class="w-50" onsubmit="return confirm('¿Marcar contrato como firmado manualmente?');">
                                        @csrf
                                        <button type="submit" class="btn btn-outline-dark btn-sm w-100 rounded-pill">Marcar firmado</button>
                                    </form>
                                </div>
                            </div>
                        @endif

                        <div class="mb-3">
                            <label class="form-label small fw-semibold mb-1">Comunicación post-escrutinio e ingreso</label>
                            <form method="POST" action="{{ route('prize-payments.resend-scrutiny-email', $setting->id) }}" onsubmit="return confirm('¿Reenviar a la entidad el correo con el resumen del escrutinio e instrucciones de ingreso?');">
                                @csrf
                                <button type="submit" class="btn btn-outline-primary btn-sm w-100 rounded-pill">
                                    Reenviar email de escrutinio e ingreso
                                </button>
                            </form>
                        </div>

                        @if(! $setting->is_unilaterally_blocked && $setting->isModeOnline() && ! $setting->online_payments_enabled)
                            <form method="POST" action="{{ route('prize-payments.activate-online', $setting->id) }}" onsubmit="return confirm('¿Activar el cobro online? Se notificará a los usuarios premiados.');">
                                @csrf
                                <button type="submit" class="btn btn-sm w-100 rounded-pill fw-bold" style="background-color: #e78307; color: #fff; padding: 8px;" @disabled($setting->funds_status === 'pending' || ! $setting->contractIsSatisfied())>
                                    Activar cobro online en App
                                </button>
                                @if($setting->funds_status === 'pending')
                                    <small class="text-danger d-block mt-1">Confirma primero el ingreso bancario.</small>
                                @elseif(! $setting->contractIsSatisfied())
                                    <small class="text-danger d-block mt-1">Registra primero la firma del contrato.</small>
                                @endif
                            </form>
                        @endif

                        @if(! $setting->is_unilaterally_blocked && $setting->isModePresencial() && ! $setting->presencial_payments_enabled)
                            @php
                                $presencialBlockedByFunds = $setting->has_sold_digital_participations && $setting->funds_status === 'pending';
                                $presencialBlockedByContract = $setting->has_sold_digital_participations && ! $setting->contractIsSatisfied();
                            @endphp
                            <form method="POST" action="{{ route('prize-payments.activate-presencial', $setting->id) }}" onsubmit="return confirm('¿Activar el pago presencial para esta entidad?');">
                                @csrf
                                <button type="submit" class="btn btn-sm w-100 rounded-pill fw-bold" style="background-color: #e78307; color: #fff; padding: 8px;" @disabled($presencialBlockedByFunds || $presencialBlockedByContract)>
                                    Activar pago presencial
                                </button>
                                @if($presencialBlockedByFunds)
                                    <small class="text-danger d-block mt-1">Confirma primero el ingreso de las participaciones digitales.</small>
                                @elseif($presencialBlockedByContract)
                                    <small class="text-danger d-block mt-1">Registra primero la firma del contrato.</small>
                                @endif
                            </form>
                        @endif
                    </div>

                    {{-- Cambio de modalidad --}}
                    <div class="pp-card">
                        <div class="pp-section-title">Cambio de modalidad</div>
                        <span class="pp-section-sub mb-2">Corrige la modalidad elegida por la entidad en la liquidación</span>
                        <form method="POST" action="{{ route('prize-payments.change-mode', $setting->id) }}">
                            @csrf
                            @method('PUT')
                            <div class="d-flex gap-2 align-items-center">
                                <select name="prize_payment_mode" class="form-select pp-input">
                                    <option value="online" @selected($setting->prize_payment_mode === 'online')>Pago online (PARTILOT)</option>
                                    <option value="presencial" @selected($setting->prize_payment_mode === 'presencial')>Pago presencial</option>
                                </select>
                                <input type="hidden" name="online_payer" value="partilot">
                                <button type="submit" class="btn btn-dark btn-sm rounded-pill px-4 text-nowrap" style="padding-top: 8px; padding-bottom: 8px;" onclick="return confirm('¿Cambiar modalidad? Se recalculará el importe requerido y deberás reactivar el cobro.');">
                                    Cambiar
                                </button>
                            </div>
                        </form>
                    </div>

                    {{-- Bloqueo unilateral por impago --}}
                    <div class="pp-card-danger">
                        <div class="pp-section-title text-danger">Bloqueo unilateral (impago / sin respuesta)</div>
                        @if($setting->is_unilaterally_blocked)
                            <p class="small text-danger mt-1 mb-3">
                                Entidad <strong>bloqueada</strong> el {{ $setting->unilaterally_blocked_at?->format('d/m/Y H:i') ?? '—' }}. Los usuarios ven el aviso de bloqueo para contactar con la entidad.
                            </p>
                            <form method="POST" action="{{ route('prize-payments.unblock-payments', $setting->id) }}" onsubmit="return confirm('¿Levantar el bloqueo unilateral de esta entidad?');">
                                @csrf
                                <button type="submit" class="btn btn-success btn-sm w-100 rounded-pill fw-semibold py-2">
                                    Desbloquear entidad
                                </button>
                            </form>
                        @else
                            <p class="small text-muted mt-1 mb-3">
                                Úsalo solo si la entidad <strong>no ingresa el premio</strong> ni responde tras el plazo. Desactiva cobros y envía aviso push a los usuarios premiados con el texto de bloqueo de la derecha.
                            </p>
                            <form method="POST" action="{{ route('prize-payments.block-payments', $setting->id) }}" onsubmit="return confirm('ATENCIÓN: ¿Bloquear unilateralmente esta entidad por impago y enviar aviso a todos los usuarios premiados?');">
                                @csrf
                                <button type="submit" class="btn btn-danger btn-sm w-100 rounded-pill fw-semibold py-2">
                                    Bloquear entidad y avisar a usuarios
                                </button>
                            </form>
                        @endif
                    </div>
                </div>

                {{-- COLUMNA DERECHA: Mensajes y datos de pago presencial --}}
                <div class="col-lg-7">
                    <div class="pp-card">
                        <div class="pp-section-title">3. Mensajes y textos visibles en la App</div>
                        <span class="pp-section-sub mb-3">Usa <code>{amount}</code> para insertar el importe del premio. Los cambios aplican únicamente a esta entidad.</span>

                        <form method="POST" action="{{ route('prize-payments.update-messages', $setting->id) }}">
                            @csrf
                            @method('PUT')

                            <div class="mb-3">
                                <label class="form-label small fw-semibold mb-1">Mensaje «En trámite» (pendiente de ingreso de la entidad)</label>
                                <textarea name="blocked_user_message" class="form-control pp-textarea" rows="2">{{ old('blocked_user_message', $setting->blocked_user_message ?: $defaultPendingMsg) }}</textarea>
                            </div>

                            <div class="mb-3">
                                <label class="form-label small fw-semibold mb-1">Mensaje «Cobro habilitado» (fondos confirmados)</label>
                                <textarea name="unlocked_user_message" class="form-control pp-textarea" rows="2">{{ old('unlocked_user_message', $setting->unlocked_user_message ?: $defaultUnlockedMsg) }}</textarea>
                            </div>

                            <div class="mb-3">
                                <label class="form-label small fw-semibold text-danger mb-1">Mensaje de «Bloqueo unilateral por impago» (personalizable)</label>
                                <textarea name="unilateral_block_user_message" class="form-control pp-textarea" style="border-color: #f1aeb5 !important;" rows="2">{{ old('unilateral_block_user_message', $setting->unilateral_block_user_message ?: $defaultUnilateralBlockMsg) }}</textarea>
                            </div>

                            <div class="border-top pt-3 mt-3">
                                <div class="pp-section-title mb-1" style="font-size: 14px;">Datos de Pago Presencial (rellenados al liquidar)</div>
                                <span class="pp-section-sub mb-3">Información visible en la App cuando el cobro es presencial</span>

                                <div class="row g-2 mb-2">
                                    <div class="col-md-6">
                                        <label class="form-label small fw-medium mb-1">Dirección del punto de pago</label>
                                        <input type="text" name="presencial_contact_address" class="form-control pp-input" value="{{ old('presencial_contact_address', $setting->presencial_contact_address) }}">
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label small fw-medium mb-1">Localidad</label>
                                        <input type="text" name="presencial_contact_city" class="form-control pp-input" value="{{ old('presencial_contact_city', $setting->presencial_contact_city) }}">
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label small fw-medium mb-1">Provincia</label>
                                        <input type="text" name="presencial_contact_province" class="form-control pp-input" value="{{ old('presencial_contact_province', $setting->presencial_contact_province) }}">
                                    </div>
                                </div>

                                <div class="row g-2 mb-2">
                                    <div class="col-md-6">
                                        <label class="form-label small fw-medium mb-1">Teléfono</label>
                                        <input type="text" name="presencial_contact_phone" class="form-control pp-input" value="{{ old('presencial_contact_phone', $setting->presencial_contact_phone) }}">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label small fw-medium mb-1">Email</label>
                                        <input type="email" name="presencial_contact_email" class="form-control pp-input" value="{{ old('presencial_contact_email', $setting->presencial_contact_email) }}">
                                    </div>
                                </div>

                                <div class="mb-2">
                                    <label class="form-label small fw-medium mb-1">Fecha de inicio y horarios de pago</label>
                                    <textarea name="presencial_contact_schedule" class="form-control pp-textarea" rows="2" placeholder="Ej. Inicio 26/12/2026 · Martes y Jueves de 17:00 a 19:00">{{ old('presencial_contact_schedule', $setting->presencial_contact_schedule) }}</textarea>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label small fw-medium mb-1">Observaciones y enlace Google Maps</label>
                                    <textarea name="presencial_contact_notes" class="form-control pp-textarea" rows="2">{{ old('presencial_contact_notes', $setting->presencial_contact_notes) }}</textarea>
                                </div>
                            </div>

                            <div class="text-end pt-1">
                                <button type="submit" class="btn rounded-pill px-4 fw-bold" style="background-color: #e78307; color: #fff; padding-top: 8px; padding-bottom: 8px;">
                                    Guardar mensajes y datos
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
