@extends('layouts.layout')

@section('title', 'Desglose de Fondos — ' . ($data['entity_name'] ?? 'Entidad'))

@section('content')
<div class="container-fluid">
    <div class="row">
        <div class="col-12">
            <div class="page-title-box d-flex justify-content-between align-items-center">
                <div>
                    <h4 class="page-title mb-0">{{ $data['entity_name'] }} — {{ $data['lottery_name'] }}</h4>
                    <small class="text-muted">
                        {{ $data['administration_name'] }} · {{ $data['mode_label'] }} · Sorteo: {{ $data['draw_date_label'] }} · Caducidad (3 meses): <strong>{{ $data['expiry_date_label'] }}</strong>
                    </small>
                </div>
                <div class="d-flex gap-2">
                    <a href="{{ route('prize-funds.index') }}" class="btn btn-outline-secondary btn-sm rounded-pill px-3">Volver</a>
                    @if($data['setting']->settlement_paid_at !== null && auth()->user()?->isSuperAdmin())
                        <a href="{{ route('entity-prize-funds.donations-certificates', $data['setting']->id) }}" class="btn btn-success btn-sm rounded-pill px-3">
                            <i class="ri-award-line me-1"></i> Certificados donaciones
                        </a>
                    @endif
                    <a href="{{ route('prize-funds.pdf', $data['setting']->id) }}" class="btn btn-info text-white btn-sm rounded-pill px-3">
                        <i class="ri-file-pdf-line me-1"></i> Imprimir / Descargar Informe Completo PDF
                    </a>
                </div>
            </div>
        </div>
    </div>

    {{-- Tarjetas KPI clicables para abrir cada desglose --}}
    <div class="row g-3 mb-3">
        <div class="col-md-2">
            <div class="card border h-100 mb-0">
                <div class="card-body py-3">
                    <div class="text-muted small">Ingresado en Partilot</div>
                    <h4 class="mb-0 mt-1">{{ number_format($data['initial_deposited_amount'], 2, ',', '.') }} €</h4>
                    <small class="text-muted">Requerido: {{ number_format($data['funds_required_amount'], 2, ',', '.') }} €</small>
                </div>
            </div>
        </div>
        <div class="col-md-2">
            <div class="card border border-dark h-100 mb-0 prize-fund-card" data-target="#pane-transfers" style="cursor:pointer;">
                <div class="card-body py-3">
                    <div class="text-muted small">Solicitudes cobro <i class="ri-cursor-line"></i></div>
                    <h4 class="mb-0 mt-1">{{ number_format($data['transfers_committed_amount'], 2, ',', '.') }} €</h4>
                    <small class="text-muted">{{ $data['transfers_total_count'] }} solic. ({{ $data['transfers_paid_count'] }} pagadas)</small>
                </div>
            </div>
        </div>
        <div class="col-md-2">
            <div class="card border border-info h-100 mb-0 prize-fund-card" data-target="#pane-codes" style="cursor:pointer;">
                <div class="card-body py-3">
                    <div class="text-muted small">Códigos recarga <i class="ri-cursor-line"></i></div>
                    <h4 class="mb-0 mt-1 text-info">{{ number_format($data['codes_amount'], 2, ',', '.') }} €</h4>
                    <small class="text-muted">{{ $data['codes_count'] }} generados</small>
                </div>
            </div>
        </div>
        <div class="col-md-2">
            <div class="card border border-primary h-100 mb-0 prize-fund-card" data-target="#pane-donations" style="cursor:pointer;">
                <div class="card-body py-3">
                    <div class="text-muted small">Donaciones entidad <i class="ri-cursor-line"></i></div>
                    <h4 class="mb-0 mt-1 text-primary">{{ number_format($data['donations_amount'], 2, ',', '.') }} €</h4>
                    <small class="text-muted">{{ $data['donations_count'] }} donaciones</small>
                </div>
            </div>
        </div>
        <div class="col-md-2">
            <div class="card border h-100 mb-0">
                <div class="card-body py-3">
                    <div class="text-muted small">Sobrante no cobrado</div>
                    <h4 class="mb-0 mt-1">{{ number_format($data['remaining_unclaimed'], 2, ',', '.') }} €</h4>
                    <small class="text-muted">Pagado fuera: {{ number_format($data['total_paid_out'], 2, ',', '.') }} €</small>
                </div>
            </div>
        </div>
        <div class="col-md-2">
            <div class="card border border-success bg-success-subtle h-100 mb-0">
                <div class="card-body py-3">
                    <div class="text-success small fw-bold">Total a devolver entidad</div>
                    <h4 class="mb-0 mt-1 text-success">{{ number_format($data['total_to_return_to_entity'], 2, ',', '.') }} €</h4>
                    <small class="text-muted">Sobrante + Donaciones</small>
                </div>
            </div>
        </div>
    </div>

    {{-- Pestañas con desglose completo por movimiento --}}
    <div class="card">
        <div class="card-header bg-white pb-0">
            <ul class="nav nav-tabs card-header-tabs" id="prizeFundsTabs" role="tablist">
                <li class="nav-item">
                    <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#pane-transfers" type="button">
                        Solicitudes de cobro ({{ $data['transfers_total_count'] }})
                    </button>
                </li>
                <li class="nav-item">
                    <button class="nav-link" data-bs-toggle="tab" data-bs-target="#pane-codes" type="button">
                        Códigos generados ({{ $data['codes_count'] }})
                    </button>
                </li>
                <li class="nav-item">
                    <button class="nav-link" data-bs-toggle="tab" data-bs-target="#pane-donations" type="button">
                        Donaciones a entidad ({{ $data['donations_count'] }})
                    </button>
                </li>
            </ul>
        </div>
        <div class="card-body tab-content">
            {{-- Transferencias --}}
            <div class="tab-pane fade show active" id="pane-transfers">
                <div class="table-responsive">
                    <table class="table table-sm table-striped align-middle">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Usuario / NIF</th>
                                <th>IBAN</th>
                                <th class="text-end">Importe</th>
                                <th>Estado</th>
                                <th>Solicitado / Confirmado</th>
                                <th>IP / Origen</th>
                                <th>Participaciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($data['transfer_rows'] as $row)
                                <tr>
                                    <td>#{{ $row['id'] }}</td>
                                    <td>
                                        <strong>{{ $row['user_name'] }}</strong><br>
                                        <small class="text-muted">{{ $row['user_email'] }} · {{ $row['nif'] }}</small>
                                    </td>
                                    <td><code>{{ $row['iban_masked'] }}</code></td>
                                    <td class="text-end fw-semibold">{{ number_format($row['amount'], 2, ',', '.') }} €</td>
                                    <td><span class="badge bg-secondary">{{ $row['status_label'] }}</span></td>
                                    <td>
                                        <small>{{ $row['requested_at'] }}</small><br>
                                        <small class="text-muted">Conf: {{ $row['verified_at'] }}</small>
                                    </td>
                                    <td>
                                        <small><code>{{ $row['ip_address'] }}</code></small><br>
                                        <small class="text-muted">{{ $row['user_agent'] }}</small>
                                    </td>
                                    <td><small>{{ implode(', ', array_slice($row['participations'], 0, 5)) }}@if(count($row['participations']) > 5) (+{{ count($row['participations']) - 5 }})@endif</small></td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="text-center text-muted py-3">Sin solicitudes de cobro por transferencia.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- Códigos de recarga --}}
            <div class="tab-pane fade" id="pane-codes">
                <div class="table-responsive">
                    <table class="table table-sm table-striped align-middle">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Usuario / NIF</th>
                                <th>Código recarga</th>
                                <th class="text-end">Importe</th>
                                <th>Fecha y hora</th>
                                <th>IP / Origen</th>
                                <th>Participaciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($data['code_rows'] as $row)
                                <tr>
                                    <td>#{{ $row['id'] }}</td>
                                    <td>
                                        <strong>{{ $row['user_name'] }}</strong><br>
                                        <small class="text-muted">{{ $row['user_email'] }} · {{ $row['nif'] }}</small>
                                    </td>
                                    <td><code>{{ $row['codigo_recarga'] }}</code></td>
                                    <td class="text-end fw-semibold">{{ number_format($row['amount'], 2, ',', '.') }} €</td>
                                    <td><small>{{ $row['when'] }}</small></td>
                                    <td>
                                        <small><code>{{ $row['ip_address'] }}</code></small><br>
                                        <small class="text-muted">{{ $row['user_agent'] }}</small>
                                    </td>
                                    <td><small>{{ implode(', ', array_slice($row['participations'], 0, 5)) }}@if(count($row['participations']) > 5) (+{{ count($row['participations']) - 5 }})@endif</small></td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="text-center text-muted py-3">Sin códigos de recarga generados.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- Donaciones --}}
            <div class="tab-pane fade" id="pane-donations">
                <div class="table-responsive">
                    <table class="table table-sm table-striped align-middle">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Usuario / NIF</th>
                                <th class="text-end">Importe donado</th>
                                <th>Certificado fiscal</th>
                                <th>Fecha y hora</th>
                                <th>IP / Origen</th>
                                <th>Participaciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($data['donation_rows'] as $row)
                                <tr>
                                    <td>#{{ $row['id'] }}</td>
                                    <td>
                                        <strong>{{ $row['user_name'] }}</strong><br>
                                        <small class="text-muted">{{ $row['user_email'] }} · {{ $row['nif'] }}</small>
                                    </td>
                                    <td class="text-end fw-semibold text-primary">{{ number_format($row['amount'], 2, ',', '.') }} €</td>
                                    <td>{{ $row['certificado_fiscal'] ? 'Sí' : 'No' }}</td>
                                    <td><small>{{ $row['when'] }}</small></td>
                                    <td>
                                        <small><code>{{ $row['ip_address'] }}</code></small><br>
                                        <small class="text-muted">{{ $row['user_agent'] }}</small>
                                    </td>
                                    <td><small>{{ implode(', ', array_slice($row['participations'], 0, 5)) }}@if(count($row['participations']) > 5) (+{{ count($row['participations']) - 5 }})@endif</small></td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="text-center text-muted py-3">Sin donaciones registradas.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
document.querySelectorAll('.prize-fund-card').forEach(function (card) {
    card.addEventListener('click', function () {
        var target = card.getAttribute('data-target');
        var btn = document.querySelector('#prizeFundsTabs button[data-bs-target="' + target + '"]');
        if (btn && window.bootstrap) {
            bootstrap.Tab.getOrCreateInstance(btn).show();
            document.getElementById('prizeFundsTabs').scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    });
});
</script>
@endsection
