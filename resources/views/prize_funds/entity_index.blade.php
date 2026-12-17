@extends('layouts.layout')

@section('title', 'Resumen de Liquidación de Premios')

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
    .pl-tabular {
        font-variant-numeric: tabular-nums;
    }
    .pl-tab-bar {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 8px;
        border-bottom: 1px solid #eef0f4;
        padding-bottom: 14px;
        margin-bottom: 16px;
    }
    .pl-tab-btn {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 8px 18px;
        border-radius: 999px;
        border: 1px solid #e2e6ec;
        background: #f8f9fb;
        color: #475569;
        font-size: 13px;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.15s ease;
    }
    .pl-tab-btn:hover {
        background: #eef1f5;
        color: #0f172a;
    }
    .pl-tab-btn.active {
        background: #1e2329;
        border-color: #1e2329;
        color: #ffffff;
    }
    .pl-tab-count {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 22px;
        height: 22px;
        padding: 0 7px;
        border-radius: 999px;
        font-size: 11px;
        font-weight: 700;
        background: rgba(15, 23, 42, 0.1);
        color: inherit;
    }
    .pl-tab-btn.active .pl-tab-count {
        background: #e78307;
        color: #ffffff;
    }
</style>

<div class="container-fluid">
    <div class="row mb-3">
        <div class="col-12">
            <div class="page-title-box d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <h4 class="page-title mb-0">Liquidación de Premios y Fondos</h4>
                    <p class="text-muted small mb-0">Resumen económico agregado por sorteo: importe ingresado en Partilot, pagado a premiados, donado a tu entidad y saldo a recuperar tras el plazo oficial de cobro (3 meses).</p>
                </div>
                @if($activeEntity)
                    <div class="d-flex align-items-center gap-2">
                        <button type="button"
                                class="btn {{ $hasBankAccount ? 'btn-dark rounded-pill' : 'pl-btn-orange' }} px-4 py-2 d-inline-flex align-items-center gap-2"
                                data-bs-toggle="modal"
                                data-bs-target="#entityBankAccountModal">
                            <i class="ri-bank-line"></i>
                            <span>Cuenta bancaria de ingreso</span>
                            @if($hasBankAccount)
                                <span class="badge bg-success rounded-pill pl-tabular">{{ $maskedIban }}</span>
                            @else
                                <span class="badge bg-white text-dark rounded-pill">Pendiente</span>
                            @endif
                        </button>
                    </div>
                @endif
            </div>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show rounded-3 border-0 shadow-sm" role="alert">
            <i class="ri-checkbox-circle-line me-1"></i> {{ session('success') }}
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

    @if($activeEntity && !$hasBankAccount && $items->isNotEmpty())
        <div class="alert alert-warning border-0 rounded-4 shadow-sm d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div class="small text-dark">
                <i class="ri-bank-card-line me-1 fw-bold"></i>
                <strong>Cuenta bancaria pendiente de configurar:</strong> añade los datos bancarios de tu entidad para que Partilot pueda transferirte las <strong>donaciones recibidas</strong> y el <strong>dinero sobrante no cobrado</strong> al finalizar el plazo de 3 meses.
            </div>
            <button type="button" class="btn btn-sm pl-btn-orange px-3" data-bs-toggle="modal" data-bs-target="#entityBankAccountModal">
                Configurar cuenta ahora
            </button>
        </div>
    @endif

    @php
        $kpiDeposited = round((float) $items->sum('initial_deposited_amount'), 2);
        $kpiPaid = round((float) $items->sum('total_paid_out'), 2);
        $kpiDonations = round((float) $items->sum('donations_amount'), 2);
        $kpiAvailable = round((float) $items->sum('remaining_unclaimed'), 2);
    @endphp

    <div class="row g-3 mb-3">
        <div class="col-md-3 col-6">
            <div class="pl-page-card p-3 h-100">
                <div class="text-muted small fw-semibold mb-1">Ingresado en PARTILOT</div>
                <div class="fs-4 fw-bold text-dark pl-tabular">{{ number_format($kpiDeposited, 2, ',', '.') }} €</div>
                <small class="text-muted">Total depositado para pagos</small>
            </div>
        </div>
        <div class="col-md-3 col-6">
            <div class="pl-page-card p-3 h-100">
                <div class="text-muted small fw-semibold mb-1">Pagado a premiados</div>
                <div class="fs-4 fw-bold text-danger pl-tabular">{{ number_format($kpiPaid, 2, ',', '.') }} €</div>
                <small class="text-muted">Importe total abonado</small>
            </div>
        </div>
        <div class="col-md-3 col-6">
            <div class="pl-page-card p-3 h-100">
                <div class="text-muted small fw-semibold mb-1">Donado a la entidad</div>
                <div class="fs-4 fw-bold text-primary pl-tabular">{{ number_format($kpiDonations, 2, ',', '.') }} €</div>
                <small class="text-muted">Importe total donado</small>
            </div>
        </div>
        <div class="col-md-3 col-6">
            <div class="pl-page-card p-3 h-100">
                <div class="text-muted small fw-semibold mb-1">Saldo pendiente</div>
                <div class="fs-4 fw-bold text-success pl-tabular">{{ number_format($kpiAvailable, 2, ',', '.') }} €</div>
                <small class="text-muted">Pendiente en tiempo real</small>
            </div>
        </div>
    </div>

    @php
        $activeItems = $items->filter(fn ($r) => empty($r['is_archived']))->values();
        $archivedItems = $items->filter(fn ($r) => !empty($r['is_archived']))->values();
    @endphp

    <div class="pl-page-card p-3 p-md-4">
        <div class="pl-tab-bar" id="entityPrizeTabs" role="tablist">
            <button class="pl-tab-btn active" id="tab-active-btn" data-bs-toggle="pill" data-bs-target="#tab-active-pane" type="button" role="tab" aria-selected="true">
                <span>En curso</span>
                <span class="pl-tab-count">{{ $activeItems->count() }}</span>
            </button>
            <button class="pl-tab-btn" id="tab-history-btn" data-bs-toggle="pill" data-bs-target="#tab-history-pane" type="button" role="tab" aria-selected="false">
                <span>Histórico / Cerrados</span>
                <span class="pl-tab-count">{{ $archivedItems->count() }}</span>
            </button>
        </div>

        <div class="tab-content">
            @foreach([['id' => 'tab-active-pane', 'active' => true, 'rows' => $activeItems, 'empty' => 'No tienes sorteos activos en curso.'], ['id' => 'tab-history-pane', 'active' => false, 'rows' => $archivedItems, 'empty' => 'Aún no hay sorteos finalizados o liquidados en el histórico.']] as $pane)
                <div class="tab-pane fade {{ $pane['active'] ? 'show active' : '' }}" id="{{ $pane['id'] }}" role="tabpanel">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Sorteo</th>
                                    <th>Estado y caducidad (3m)</th>
                                    <th class="text-end">Ingresado</th>
                                    <th class="text-end">Pagado (tiempo real)</th>
                                    <th class="text-end">Donado</th>
                                    <th class="text-end">Saldo pendiente</th>
                                    <th class="text-end">Total a recuperar</th>
                                    <th class="text-end">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($pane['rows'] as $row)
                                    <tr>
                                        <td>
                                            <strong>{{ $row['lottery_name'] }}</strong><br>
                                            <small class="text-muted">{{ $row['entity_name'] }} · {{ $row['mode_label'] }}</small>
                                            @if(!empty($row['is_presencial_mode']) && ($row['counter_paid_count'] ?? 0) > 0)
                                                <br><small class="text-success fw-semibold">Ventanilla: {{ $row['counter_paid_count'] }} part. ({{ number_format($row['counter_paid_amount'], 2, ',', '.') }} €)</small>
                                            @endif
                                        </td>
                                        <td class="pl-tabular">
                                            <span class="badge {{ $row['lifecycle_badge'] }}">{{ $row['lifecycle_label'] }}</span><br>
                                            <small class="text-muted">Caducidad: {{ $row['expiry_date_label'] }}</small>
                                            @if(!empty($row['settlement_paid_at_label']))
                                                <br><small class="text-success fw-semibold">Abonado: {{ $row['settlement_paid_at_label'] }}</small>
                                            @endif
                                        </td>
                                        <td class="text-end fw-semibold pl-tabular">
                                            {{ number_format($row['initial_deposited_amount'], 2, ',', '.') }} €
                                            @if($row['lifecycle_code'] === 'pending_deposit' && $row['funds_required_amount'] > 0)
                                                <br><small class="text-warning fw-semibold">Pendiente: {{ number_format($row['funds_required_amount'], 2, ',', '.') }} €</small>
                                            @endif
                                        </td>
                                        <td class="text-end fw-semibold pl-tabular">
                                            {{ number_format($row['total_paid_out'], 2, ',', '.') }} €
                                        </td>
                                        <td class="text-end text-primary fw-semibold pl-tabular">
                                            {{ number_format($row['donations_amount'], 2, ',', '.') }} €
                                        </td>
                                        <td class="text-end pl-tabular">{{ number_format($row['remaining_unclaimed'], 2, ',', '.') }} €</td>
                                        <td class="text-end fw-bold text-success pl-tabular">{{ number_format($row['total_to_return_to_entity'], 2, ',', '.') }} €</td>
                                        <td class="text-end">
                                            <div class="d-inline-flex gap-1">
                                                @if(!empty($row['is_presencial_mode']))
                                                    <a href="{{ route('counter-payments.index', ['setting_id' => $row['setting_id'], 'show_closed' => 1]) }}" class="btn btn-sm btn-outline-warning text-dark rounded-pill px-3">
                                                        <i class="ri-hand-coin-line me-1"></i> Ventanilla
                                                    </a>
                                                @endif
                                                @if(!empty($row['settlement_paid_at_label']) && auth()->check() && (auth()->user()->isSuperAdmin() || auth()->user()->isEntity()))
                                                    <a href="{{ route('entity-prize-funds.donations-certificates', $row['setting_id']) }}" class="btn btn-sm btn-outline-success rounded-pill px-3" title="Descargar donaciones con certificado fiscal">
                                                        <i class="ri-award-line me-1"></i> Certificados donaciones
                                                    </a>
                                                @endif
                                                <a href="{{ route('entity-prize-funds.pdf', $row['setting_id']) }}" class="btn btn-sm btn-outline-dark rounded-pill px-3">
                                                    <i class="ri-file-pdf-line me-1"></i> PDF
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="8" class="text-center text-muted py-4">{{ $pane['empty'] }}</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</div>

{{-- Modal: Cuenta bancaria de ingreso de la entidad --}}
@if($activeEntity)
<div class="modal fade" id="entityBankAccountModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow" style="border-radius: 16px;">
            <div class="modal-header border-bottom pb-3">
                <div>
                    <h5 class="modal-title fw-bold mb-0">
                        <i class="ri-bank-line text-warning me-1"></i>
                        Cuenta bancaria de ingreso · {{ $activeEntity->name }}
                    </h5>
                    <small class="text-muted">Datos bancarios necesarios para recibir las transferencias de liquidación de Partilot.</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <form method="POST" action="{{ route('entity-prize-funds.save-bank-account') }}">
                @csrf
                <input type="hidden" name="entity_id" value="{{ $activeEntity->id }}">

                <div class="modal-body">
                    <div class="pl-soft-box p-3 mb-3 small text-dark" style="line-height: 1.55;">
                        <strong class="d-block mb-1"><i class="ri-information-line text-warning me-1"></i> ¿Para qué necesitamos esta cuenta bancaria?</strong>
                        Esta cuenta bancaria se utilizará para que Partilot pueda realizar las transferencias a favor de tu entidad correspondientes a:
                        <ul class="mb-1 mt-1 ps-3">
                            <li>Las <strong>donaciones recibidas</strong> de los usuarios premiados.</li>
                            <li>El <strong>retorno del dinero sobrante no cobrado</strong> una vez transcurrido el plazo oficial de <strong>3 meses</strong> tras el sorteo.</li>
                        </ul>
                        Por seguridad, cualquier modificación enviará un aviso automático por correo a la entidad, al gestor principal y a los observadores.
                    </div>

                    @if($activeEntity->billing_iban_confirmed_at)
                        <div class="alert alert-success border-0 rounded-3 py-2 px-3 small mb-3">
                            <i class="ri-shield-check-line me-1"></i>
                            Última confirmación de datos bancarios: <strong>{{ \Carbon\Carbon::parse($activeEntity->billing_iban_confirmed_at)->format('d/m/Y H:i') }}</strong>
                        </div>
                    @endif

                    @if(!$canEditBankAccount)
                        <div class="alert alert-info border-0 rounded-3 py-2 px-3 small mb-3">
                            <i class="ri-lock-line me-1"></i>
                            Solo el <strong>Gestor Principal</strong> de la entidad puede configurar o modificar la cuenta bancaria de ingreso.
                        </div>
                    @endif

                    <div class="row g-3">
                        <div class="col-md-7">
                            <label class="form-label small fw-semibold">Beneficiario / Titular de la cuenta *</label>
                            <input type="text"
                                   name="billing_account_holder"
                                   class="form-control form-control-sm"
                                   value="{{ old('billing_account_holder', $activeEntity->billing_account_holder ?: $activeEntity->name) }}"
                                   @disabled(!$canEditBankAccount)
                                   required>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label small fw-semibold">NIF / CIF del beneficiario *</label>
                            <input type="text"
                                   name="billing_account_nif"
                                   class="form-control form-control-sm pl-tabular"
                                   value="{{ old('billing_account_nif', $activeEntity->billing_account_nif ?: $activeEntity->nif_cif) }}"
                                   @disabled(!$canEditBankAccount)
                                   required>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Número de cuenta (IBAN español) *</label>
                            <input type="text"
                                   name="billing_iban"
                                   class="form-control form-control-sm pl-tabular"
                                   placeholder="ES00 0000 0000 0000 0000 0000"
                                   value="{{ old('billing_iban', $canEditBankAccount ? $formattedIban : ($maskedIban ?: 'Sin configurar')) }}"
                                   @disabled(!$canEditBankAccount)
                                   required>
                            <small class="text-muted">Introduce los 24 caracteres de la cuenta española (empezando por ES).</small>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Email de contacto de la entidad</label>
                            <input type="text" class="form-control form-control-sm bg-light" value="{{ $activeEntity->email ?: '—' }}" readonly>
                        </div>

                        @if($canEditBankAccount)
                            <div class="col-12">
                                <div class="pl-soft-box p-3">
                                    <div class="form-check m-0">
                                        <input class="form-check-input" type="checkbox" name="confirm_bank_data" id="confirm-bank-data" value="1" required>
                                        <label class="form-check-label small fw-semibold text-dark" for="confirm-bank-data">
                                            Confirmo que el beneficiario, NIF/CIF y número de cuenta IBAN indicados son correctos y corresponden a una cuenta titularidad de la entidad para recibir las transferencias de donaciones y liquidación de premios.
                                        </label>
                                    </div>
                                </div>
                            </div>
                        @endif
                    </div>
                </div>

                <div class="modal-footer border-top-0">
                    <button type="button" class="btn btn-outline-secondary rounded-pill px-4" data-bs-dismiss="modal">Cerrar</button>
                    @if($canEditBankAccount)
                        <button type="submit" class="btn pl-btn-orange px-4">
                            <i class="ri-check-line me-1"></i> Guardar y confirmar cuenta
                        </button>
                    @endif
                </div>
            </form>
        </div>
    </div>
</div>
@endif

@if($errors->has('billing_iban') || $errors->has('billing_account_holder') || $errors->has('billing_account_nif') || $errors->has('confirm_bank_data'))
<script>
document.addEventListener('DOMContentLoaded', function () {
    const el = document.getElementById('entityBankAccountModal');
    if (el) bootstrap.Modal.getOrCreateInstance(el).show();
});
</script>
@endif
@endsection
