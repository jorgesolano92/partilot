@extends('layouts.layout')

@section('title','Resultados del Escrutinio')

@section('content')

<!-- Start Content-->
<div class="container-fluid">
    
    <div class="row">
        <div class="col-12">
            <div class="page-title-box">
                <div class="page-title-right">
                    <ol class="breadcrumb m-0">
                        <li class="breadcrumb-item"><a href="javascript: void(0);">Sorteos</a></li>
                        <li class="breadcrumb-item"><a href="{{ route('lottery.results') }}">Resultados</a></li>
                        <li class="breadcrumb-item active">Escrutinio Realizado</li>
                    </ol>
                </div>
                <h4 class="page-title">Resultados del Escrutinio</h4>
            </div>
        </div>
    </div>

    {{-- @if(session('success'))
        <div class="row">
            <div class="col-12">
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="ri-check-line me-2"></i>
                    {{ session('success') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            </div>
        </div>
    @endif

    @if(session('error'))
        <div class="row">
            <div class="col-12">
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="ri-error-warning-line me-2"></i>
                    {{ session('error') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            </div>
        </div>
    @endif

    @if(session('info'))
        <div class="row">
            <div class="col-12">
                <div class="alert alert-info alert-dismissible fade show" role="alert">
                    <i class="ri-information-line me-2"></i>
                    {{ session('info') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            </div>
        </div>
    @endif --}}

    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-body">

                    <h4 class="header-title">
                        Realizar Escrutinio
                        @if($scrutiny->is_saved)
                            <span class="badge bg-success float-end">GUARDADO</span>
                        @else
                            <span class="badge bg-warning float-end">ESCRUTADO · PASO 2 DE 2</span>
                            <a href="{{ route('lottery.scrutiny', $lottery->id) }}" class="btn btn-sm btn-outline-secondary float-end me-2">
                                <i class="ri-arrow-left-line me-1"></i> Revisar resultados del sorteo
                            </a>
                        @endif
                    </h4>

                    @if(!empty($pendingResultChanges) && !$scrutiny->is_saved)
                        <div class="show-alerts">
                            <div class="alert alert-warning mt-3 mb-0">
                                <i class="ri-edit-2-line me-1"></i>
                                <strong>Has modificado {{ count($pendingResultChanges) }} campo(s) de resultados en el Paso 1:</strong>
                                @foreach($pendingResultChanges as $chg)
                                    <span class="badge bg-light text-dark border ms-1">{{ $chg['label'] }}: {{ $chg['old'] }} → {{ $chg['new'] }}</span>
                                @endforeach
                                <div class="small mt-1">Al pulsar <strong>Aceptar</strong> se te pedirá únicamente el motivo para registrar la modificación y avisar al SuperAdministrador.</div>
                            </div>
                        </div>
                    @endif

                    <br>

                    <div class="row">
                        
                        <div class="col-md-12">
                            <div class="form-card bs" style="min-height: 658px;">
                                <h4 class="mb-0 mt-1">
                                    Datos del Sorteo y Administración
                                </h4>
                                <small><i>Verificar que los datos sean correctos antes de procesar</i></small>

                                <div class="form-group mt-2 mb-4">
                                    @php
                                        $pc = $participationCounts ?? [];
                                        $summary = is_array($scrutiny->scrutiny_summary) ? $scrutiny->scrutiny_summary : [];
                                        $soldCount = $pc['sold']
                                            ?? $summary['total_sold_participations']
                                            ?? (($summary['total_winning_participations'] ?? 0) + ($summary['total_non_winning_participations'] ?? 0));
                                        $winningCount = $pc['winning'] ?? ($summary['total_winning_participations'] ?? 0);
                                        $nonWinningCount = $pc['non_winning'] ?? ($summary['total_non_winning_participations'] ?? 0);
                                        $grossTotal = (float) $scrutiny->detailedResults->sum('premio_total');
                                        $taxWithheld = (float) ($totalsTax['tax_withheld'] ?? 0);
                                        $netTotal = $taxWithheld > 0 ? (float) ($totalsTax['net'] ?? $grossTotal) : $grossTotal;
                                    @endphp

                                    <div class="row align-items-center mb-3">
                                        <div class="col-md-6 d-flex align-items-center gap-3">
                                            <div style="width: 110px; height: 68px; border-radius: 10px; background-color: #f1f5f9; border: 1px solid #e2e8f0; display: flex; align-items: center; justify-content: center; overflow: hidden; flex-shrink: 0;">
                                                @if($lottery->image)
                                                    <img src="{{ url('uploads/' . $lottery->image) }}" alt="Sorteo" style="width: 100%; height: 100%; object-fit: cover;">
                                                @else
                                                    <i class="ri-ticket-2-line text-muted" style="font-size: 28px;"></i>
                                                @endif
                                            </div>
                                            <div>
                                                <div class="text-muted small">Sorteo: <strong>{{ $lottery->name }}</strong> · Administración: <strong>{{ $administration->name }}</strong></div>
                                                <h4 class="mt-1 mb-0">{{ $lottery->description ?? $lottery->lotteryType->name }}</h4>
                                            </div>
                                        </div>
                                        <div class="col-md-6 text-md-end mt-2 mt-md-0">
                                            <span class="badge bg-light text-dark border px-3 py-2 fs-6">
                                                <i class="ri-calendar-event-line me-1"></i> Fecha Sorteo: <strong>{{ $lottery->draw_date ? $lottery->draw_date->format('d/m/Y') : 'N/A' }}</strong>
                                            </span>
                                        </div>
                                    </div>

                                    <div class="row g-3">
                                        <div class="col-md-3">
                                            <div class="p-3 rounded-3 border bg-light">
                                                <div class="text-muted small text-uppercase fw-semibold">Participaciones Vendidas</div>
                                                <div class="fs-4 fw-bold text-dark mt-1">{{ $soldCount }}</div>
                                                <div class="small text-muted">
                                                    Premiadas: <strong class="text-success">{{ $winningCount }}</strong> · No premiadas: <strong>{{ $nonWinningCount }}</strong>
                                                    @if(($totalsTax['paid_participations'] ?? 0) > 0)
                                                        <br><span class="text-success">Pagadas: {{ (int) $totalsTax['paid_participations'] }}</span> · <span class="text-warning">Pend.: {{ max(0, (int) $winningCount - (int) $totalsTax['paid_participations']) }}</span>
                                                    @endif
                                                </div>
                                            </div>
                                        </div>
                                        <div class="col-md-3">
                                            <div class="p-3 rounded-3 border bg-light">
                                                <div class="text-muted small text-uppercase fw-semibold">Importe Premios Bruto</div>
                                                <div class="fs-4 fw-bold text-dark mt-1">{{ number_format($grossTotal, 2, ',', '.') }} €</div>
                                                <div class="small text-muted">Total bruto del escrutinio</div>
                                            </div>
                                        </div>
                                        <div class="col-md-3">
                                            <div class="p-3 rounded-3 border bg-light">
                                                <div class="text-muted small text-uppercase fw-semibold">Retención Hacienda (20%)</div>
                                                <div class="fs-4 fw-bold {{ $taxWithheld > 0 ? 'text-danger' : 'text-muted' }} mt-1">
                                                    {{ $taxWithheld > 0 ? '-' . number_format($taxWithheld, 2, ',', '.') . ' €' : '0,00 €' }}
                                                </div>
                                                <div class="small text-muted">Premios &gt; 40.000 €/décimo</div>
                                            </div>
                                        </div>
                                        <div class="col-md-3">
                                            <div class="p-3 rounded-3 border bg-success-subtle">
                                                <div class="text-success small text-uppercase fw-semibold">Importe Neto a Cobrar</div>
                                                <div class="fs-4 fw-bold text-success mt-1">{{ number_format($netTotal, 2, ',', '.') }} €</div>
                                                <div class="small text-success">Importe líquido total</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <h4 class="mb-2 mt-2">
                                    Lista de entidades y sus participaciones asignadas
                                </h4>

                                @php
                                    $specialPrizeHintsByEntity = $specialPrizeHintsByEntity ?? [];
                                    $lotteryHasSpecialPrize = $lotteryHasSpecialPrize ?? false;
                                @endphp
                                <div class="show-alerts special-prize-scrutiny-hints">
                                    @if(!empty($specialPrizeHintsByEntity))
                                        <div class="alert alert-success py-2 mt-2 mb-2">
                                            <strong>Premio especial a cobrar en Loterías y Apuestas.</strong>
                                            @foreach($specialPrizeHintsByEntity as $hint)
                                                <div class="small mt-1">
                                                    {{ $hint['entity_name'] ?? ('Entidad #'.$hint['entity_id']) }}:
                                                    nº {{ $hint['numero'] ?? '—' }}
                                                    · serie {{ $hint['serie'] ?? '—' }}
                                                    · fracción {{ $hint['fraccion'] ?? '—' }}
                                                    @if(!empty($hint['importe']))
                                                        · {{ number_format((float) $hint['importe'], 2, ',', '.') }} €
                                                    @endif
                                                </div>
                                            @endforeach
                                        </div>
                                    @elseif($lotteryHasSpecialPrize)
                                        <div class="alert alert-warning py-2 mt-2 mb-2">
                                            Este sorteo tiene <strong>premio especial</strong> (serie/fracción).
                                            Aún no hay liquidación entidad→admin que declare el décimo ganador.
                                        </div>
                                    @endif
                                </div>

                                <div class="scrutiny-entities-list mt-3">
                                    @forelse($scrutiny->detailedResults->groupBy('entity_id') as $entityId => $entityResults)
                                        @php
                                            $entity = $entityResults->first()->entity;
                                            $totalEntityPrize = (float) $entityResults->sum('premio_total');
                                            $totalWinningNumbers = $entityResults->count();

                                            $totalEmitidas = \App\Models\Participation::whereHas('set.reserve', function($query) use ($lottery) {
                                                $query->where('lottery_id', $lottery->id);
                                            })->whereHas('entity', function($query) use ($entity) {
                                                $query->where('id', $entity->id);
                                            })->count();

                                            $totalVendidas = \App\Models\Participation::whereHas('set.reserve', function($query) use ($lottery) {
                                                $query->where('lottery_id', $lottery->id);
                                            })->whereHas('entity', function($query) use ($entity) {
                                                $query->where('id', $entity->id);
                                            })->soldForScrutiny()->count();

                                            $totalDevueltas = \App\Models\Participation::whereHas('set.reserve', function($query) use ($lottery) {
                                                $query->where('lottery_id', $lottery->id);
                                            })->whereHas('entity', function($query) use ($entity) {
                                                $query->where('id', $entity->id);
                                            })->where('status', 'devuelta')->count();

                                            $totalPagadasEntidad = \App\Models\Participation::whereHas('set.reserve', function($query) use ($lottery) {
                                                $query->where('lottery_id', $lottery->id);
                                            })->whereHas('entity', function($query) use ($entity) {
                                                $query->where('id', $entity->id);
                                            })->where('status', 'pagada')->count();
                                        @endphp

                                        <div class="card border mb-3 shadow-none" style="border-radius: 14px; overflow: hidden;">
                                            <div class="card-header bg-light d-flex flex-wrap justify-content-between align-items-center py-3 px-3">
                                                <div>
                                                    <h5 class="mb-1 fw-bold text-dark">
                                                        {{ $entity->name }}
                                                        @if(!empty($specialPrizeHintsByEntity[$entity->id]))
                                                            <span class="badge bg-success ms-2">Premio especial · cobrar a LAE</span>
                                                        @endif
                                                    </h5>
                                                    <div class="d-flex flex-wrap gap-2 small">
                                                        <span class="badge bg-white text-dark border">Emitidas: <strong>{{ $totalEmitidas }}</strong></span>
                                                        <span class="badge bg-white text-dark border">Vendidas: <strong>{{ $totalVendidas }}</strong></span>
                                                        <span class="badge bg-white text-success border">Pagadas: <strong>{{ $totalPagadasEntidad }}</strong></span>
                                                        <span class="badge bg-white text-muted border">Devueltas: <strong>{{ $totalDevueltas }}</strong></span>
                                                        <span class="badge bg-{{ $totalWinningNumbers > 0 ? 'success' : 'secondary' }}">Premiadas: {{ $totalWinningNumbers }} números</span>
                                                    </div>
                                                </div>
                                                <div class="text-end mt-2 mt-sm-0">
                                                    <div class="small text-muted text-uppercase fw-semibold">Premio Total Entidad</div>
                                                    <div class="fs-4 fw-bold text-dark">{{ number_format($totalEntityPrize, 2, ',', '.') }} €</div>
                                                </div>
                                            </div>

                                            @if($totalWinningNumbers > 0)
                                                <div class="table-responsive">
                                                    <table class="table table-hover align-middle mb-0">
                                                        <thead class="table-light">
                                                            <tr>
                                                                <th class="ps-3">Número</th>
                                                                <th>Set / Tipo</th>
                                                                <th>Detalle Premio</th>
                                                                <th class="text-end">Premio Total</th>
                                                                <th class="text-end">Por Participación</th>
                                                                <th class="text-end pe-3">Acciones</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            @foreach($entityResults as $result)
                                                                @php
                                                                    $decimosDeEsteSet = (float) $result->total_decimos;
                                                                    $decimosLabel = \App\Services\EntityLotteryPrizeService::formatDecimosLabel($decimosDeEsteSet);
                                                                    $premioTotalSet = (float) $result->premio_total;
                                                                    $resultSet = $result->relationLoaded('set') ? $result->set : ($result->set_id ? \App\Models\Set::find($result->set_id) : null);
                                                                    $setName = $resultSet->set_name ?? null;
                                                                    $isPhysical = $resultSet && ((int) ($resultSet->physical_participations ?? 0) > 0) && ((int) ($resultSet->digital_participations ?? 0) <= 0);
                                                                    $isDigital = $resultSet && ((int) ($resultSet->digital_participations ?? 0) > 0) && ((int) ($resultSet->physical_participations ?? 0) <= 0);
                                                                    $setTypeLabel = $isDigital ? 'Digital' : ($isPhysical ? 'Físico' : null);
                                                                    $setBadgeClass = $isDigital ? 'bg-info' : ($isPhysical ? 'bg-secondary' : 'bg-dark');
                                                                    $paidInSet = min((int) $result->total_participations, (int) (($paidCountBySetId ?? [])[$result->set_id] ?? 0));
                                                                    $pendingInSet = max(0, (int) $result->total_participations - $paidInSet);
                                                                    $lineTax = ($taxByResultId ?? [])[$result->id] ?? null;
                                                                @endphp
                                                                @if ($decimosDeEsteSet > 0)
                                                                    <tr>
                                                                        <td class="ps-3">
                                                                            <span class="badge bg-dark fs-6 font-monospace px-2 py-1">{{ $result->winning_number }}</span>
                                                                        </td>
                                                                        <td>
                                                                            @if($setTypeLabel)
                                                                                <span class="badge {{ $setBadgeClass }} me-1">{{ $setTypeLabel }}</span>
                                                                            @endif
                                                                            <span class="fw-medium">{{ $setName ?? ('Set #' . ($result->set_id ?? '—')) }}</span>
                                                                        </td>
                                                                        <td>
                                                                            <div>
                                                                                <strong>{{ number_format($result->premio_por_decimo, 2, ',', '.') }} €</strong> / décimo × <strong>{{ $decimosLabel }}</strong> décimos
                                                                            </div>
                                                                            <div class="small text-muted">
                                                                                {{ $result->total_participations }} participaciones ·
                                                                                <span class="text-success fw-semibold">{{ $paidInSet }} pagadas</span> ·
                                                                                <span class="text-warning fw-semibold">{{ $pendingInSet }} pendientes</span>
                                                                            </div>
                                                                            @if($lineTax && !empty($lineTax['has_tax']))
                                                                                <div class="small mt-1">
                                                                                    <span class="text-danger">Hacienda (20%): -{{ number_format((float) $lineTax['total_tax'], 2, ',', '.') }} €</span>
                                                                                    · <span class="text-success fw-semibold">Neto: {{ number_format((float) $lineTax['total_net'], 2, ',', '.') }} €</span>
                                                                                </div>
                                                                            @endif
                                                                        </td>
                                                                        <td class="text-end fw-bold">
                                                                            {{ number_format($premioTotalSet, 2, ',', '.') }} €
                                                                        </td>
                                                                        <td class="text-end">
                                                                            <strong>{{ number_format($result->premio_por_participacion, 2, ',', '.') }} €</strong>
                                                                            @if($lineTax && !empty($lineTax['has_tax']))
                                                                                <div class="small text-success">Neto: {{ number_format((float) $lineTax['part_net'], 2, ',', '.') }} €</div>
                                                                            @endif
                                                                        </td>
                                                                        <td class="text-end pe-3 text-nowrap">
                                                                            <button type="button" class="btn btn-sm btn-outline-info" title="Ver desglose de premios" onclick="showPrizeDetails('{{ $result->winning_number }}', {{ json_encode($result->winning_categories) }}, {{ $decimosDeEsteSet }}, {{ $result->premio_por_decimo }}, {{ $result->premio_por_participacion }})">
                                                                                <i class="ri-eye-line"></i>
                                                                            </button>
                                                                            @if(!$scrutiny->is_saved)
                                                                                <button type="button"
                                                                                    class="btn btn-sm btn-outline-warning ms-1"
                                                                                    title="Corregir número o importe (bajo responsabilidad)"
                                                                                    onclick="openAdjustResultModal({{ $result->id }}, '{{ $result->winning_number }}', {{ (float) $result->premio_por_decimo }}, {{ (int) $result->total_participations }}, {{ (float) ($resultSet->played_amount ?? 0) }}, {{ (float) ($lottery->ticket_price ?? 0) }})">
                                                                                    <i class="ri-edit-line"></i> Corregir
                                                                                </button>
                                                                            @endif
                                                                        </td>
                                                                    </tr>
                                                                @endif
                                                            @endforeach
                                                        </tbody>
                                                    </table>
                                                </div>
                                            @endif
                                        </div>
                                    @empty
                                        <div class="alert alert-info">
                                            <i class="ri-information-line me-2"></i>
                                            No hay entidades con reservas para este sorteo
                                        </div>
                                    @endforelse
                                </div>

                                @if($scrutiny->comments)
                                <div class="mt-3">
                                    <h5>Comentarios del escrutinio:</h5>
                                    <div class="alert alert-light">
                                        {{ $scrutiny->comments }}
                                    </div>
                                </div>
                                @endif

                                <div class="row">

                                    <div class="col-4 text-start">
                                        @if(!$scrutiny->is_saved)
                                            <form action="{{ route('lottery.cancel-scrutiny', $lottery->id) }}" method="POST" style="display: inline;">
                                                @csrf
                                                <button type="submit" style="border-radius: 30px; width: 200px; background-color: #333; color: #fff; padding: 8px; font-weight: bolder; position: relative;" class="btn btn-md btn-dark mt-2">
                                                    <i class="ri-close-line me-1"></i> Cancelar
                                                </button>
                                            </form>
                                        @else
                                            <a href="{{route('lottery.results')}}" style="border-radius: 30px; width: 200px; background-color: #333; color: #fff; padding: 8px; font-weight: bolder; position: relative;" class="btn btn-md btn-light mt-2">
                                                <i style="top: 5px; left: 10%; font-size: 18px; position: absolute;" class="ri-arrow-left-circle-line"></i> <span style="display: block; margin-left: 16px;">Volver a Resultados</span></a>
                                        @endif
                                    </div>
                                    
                                    <div class="col-4 text-center">
                                        @if(!$scrutiny->is_saved)
                                            @if(!empty($pendingResultChanges))
                                                <button type="button" data-bs-toggle="modal" data-bs-target="#acceptWithChangesModal" style="border-radius: 30px; width: 200px; background-color: #28a745; color: #fff; padding: 8px; font-weight: bolder; position: relative;" class="btn btn-md btn-success mt-2">
                                                    <i class="ri-check-line me-1"></i> Aceptar
                                                </button>
                                            @else
                                                <button type="button" data-bs-toggle="modal" data-bs-target="#confirmAcceptScrutinyModal" style="border-radius: 30px; width: 200px; background-color: #28a745; color: #fff; padding: 8px; font-weight: bolder; position: relative;" class="btn btn-md btn-success mt-2">
                                                    <i class="ri-check-line me-1"></i> Aceptar
                                                </button>
                                            @endif
                                        @else
                                            <div class="alert alert-success mt-2" style="border-radius: 30px; width: 200px; margin: 0 auto;">
                                                <i class="ri-check-line me-2"></i>Escrutinio Guardado
                                                <br><small>Guardado el {{ $scrutiny->saved_at->format('d/m/Y H:i') }}</small>
                                            </div>
                                        @endif
                                    </div>
                                    
                                    <div class="col-4 text-end">
                                        <a href="{{ route('lottery.scrutiny-pdf', [$lottery->id, $administration->id]) }}" style="border-radius: 30px; width: 200px; background-color: #17a2b8; color: #fff; padding: 8px; font-weight: bolder; position: relative; display: inline-block; text-align: center;" class="btn btn-md btn-info mt-2">
                                            Descargar PDF
                                            <i style="top: 6px; margin-left: 6px; font-size: 18px; position: absolute;" class="ri-file-pdf-line"></i>
                                        </a>
                                    </div>

                                </div>

                            </div>
                        </div>

                    </div>

                    
                </div> <!-- end card body-->
            </div> <!-- end card -->
        </div><!-- end col-->
    </div>
    <!-- end row-->


</div> <!-- container -->

@if(!$scrutiny->is_saved && empty($pendingResultChanges))
<div class="modal fade" id="confirmAcceptScrutinyModal" tabindex="-1" aria-labelledby="confirmAcceptScrutinyModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow" style="border-radius: 20px; overflow: hidden;">
            <div class="modal-header border-0 pb-0" style="background: #f8f9fa; padding: 20px 24px 12px;">
                <div class="d-flex align-items-center gap-2">
                    <span class="d-inline-flex align-items-center justify-content-center rounded-circle" style="width: 38px; height: 38px; background: #e8f8ee; color: #28a745;">
                        <i class="ri-shield-check-line fs-5"></i>
                    </span>
                    <div>
                        <h5 class="modal-title fw-bold mb-0 text-dark" id="confirmAcceptScrutinyModalLabel">Confirmar y guardar escrutinio</h5>
                        <small class="text-muted">Acción definitiva</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <form action="{{ route('lottery.save-scrutiny', $lottery->id) }}" method="POST">
                @csrf
                <div class="modal-body" style="padding: 18px 24px;">
                    <p class="mb-2 text-dark" style="font-size: 14px; line-height: 1.5;">
                        ¿Está seguro de que desea aceptar y guardar el escrutinio?
                    </p>
                    <div class="alert alert-warning border-0 rounded-4 mb-0 py-2 px-3 small">
                        <i class="ri-alert-line me-1"></i> Esta acción no se puede deshacer y comunicará los resultados oficiales a las entidades y ganadores.
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0" style="padding: 0 24px 20px;">
                    <button type="button" class="btn btn-light rounded-pill px-4 fw-semibold" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-success rounded-pill px-4 fw-bold" style="background-color: #28a745; border-color: #28a745;">
                        <i class="ri-check-line me-1"></i> Aceptar y guardar
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif

<!-- Modal para mostrar detalles de premios -->
<div class="modal fade" id="prizeDetailsModal" tabindex="-1" aria-labelledby="prizeDetailsModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="prizeDetailsModalLabel">Detalles de Premios</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="prizeDetailsContent">
                <!-- Contenido se llenará dinámicamente -->
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

@if(!$scrutiny->is_saved && !empty($pendingResultChanges))
<!-- Modal al pulsar Aceptar cuando hubo cambios en los resultados -->
<div class="modal fade" id="acceptWithChangesModal" tabindex="-1" aria-labelledby="acceptWithChangesModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form action="{{ route('lottery.save-scrutiny', $lottery->id) }}" method="POST">
                @csrf
                <div class="modal-header bg-warning-subtle">
                    <h5 class="modal-title" id="acceptWithChangesModalLabel">
                        <i class="ri-shield-check-line text-warning me-1"></i>
                        Confirmar escrutinio con modificaciones
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-warning small">
                        <strong>Resumen automático de cambios:</strong> Has modificado los resultados oficiales cargados en el sistema para este escrutinio. Revisa la comparativa e indica el motivo para avisar al SuperAdministrador.
                    </div>

                    <div class="table-responsive mb-3">
                        <table class="table table-sm table-bordered mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Campo modificado</th>
                                    <th>Valor en sistema</th>
                                    <th>Valor modificado</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($pendingResultChanges as $chg)
                                    <tr>
                                        <td><strong>{{ $chg['label'] ?? $chg['field'] }}</strong></td>
                                        <td>{{ $chg['old'] ?? '—' }}</td>
                                        <td class="text-primary fw-bold">{{ $chg['new'] ?? '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="mb-2">
                        <label for="acceptChangeReason" class="form-label fw-semibold">
                            Motivo de la modificación (obligatorio)
                        </label>
                        <textarea class="form-control" id="acceptChangeReason" name="reason" rows="3" minlength="3" maxlength="1000" placeholder="Ej. He comprobado el décimo en terminal y son 20 € al décimo, no 100 € como marca el escrutinio." required></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-success fw-semibold">
                        <i class="ri-check-line me-1"></i> Aceptar y confirmar escrutinio
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif

@endsection

@section('scripts')

<script>
// Función para mostrar detalles de premios
function showPrizeDetails(number, categories, totalDecimos, premioPorDecimo, premioPorParticipacion) {
    let content = `<h6>Número: <strong class="text-primary">${number}</strong></h6>`;
    content += `<p><strong>Décimos:</strong> ${totalDecimos} | <strong>Premio por Décimo:</strong> ${formatCurrency(premioPorDecimo)}</p>`;
    content += `<p><strong>Premio por Participación:</strong> ${formatCurrency(premioPorParticipacion)}</p><hr>`;
    
    let totalPrize = 0;
    if (categories && Array.isArray(categories)) {
        categories.forEach(category => {
            const prize = parseFloat(category.premio_decimo || 0);
            totalPrize += prize;
            content += `
                <div class="row mb-2">
                    <div class="col-8">
                        <strong>${category.categoria || 'Premio'}</strong>
                    </div>
                    <div class="col-4 text-end">
                        <strong class="text-success">${formatCurrency(prize)}</strong>
                    </div>
                </div>
            `;
        });
    }
    
    const premioTotal = premioPorDecimo * totalDecimos;
    content += `<hr><div class="row">
        <div class="col-8"><strong>Total por Décimo:</strong></div>
        <div class="col-4 text-end"><strong class="text-success">${formatCurrency(totalPrize)}</strong></div>
    </div>`;
    content += `<div class="row">
        <div class="col-8"><strong>Total con ${totalDecimos} Décimos:</strong></div>
        <div class="col-4 text-end"><strong class="text-success">${formatCurrency(premioTotal)}</strong></div>
    </div>`;
    
    document.getElementById('prizeDetailsContent').innerHTML = content;
    document.getElementById('prizeDetailsModalLabel').textContent = `Detalles de Premios - Número ${number}`;
    
    const modal = new bootstrap.Modal(document.getElementById('prizeDetailsModal'));
    modal.show();
}

// Función para formatear moneda
function formatCurrency(amount) {
    return new Intl.NumberFormat('es-ES', {
        style: 'currency',
        currency: 'EUR'
    }).format(amount);
}

let adjustModalContext = {
    participations: 0,
    playedAmount: 0,
    ticketPrice: 0
};

function openAdjustResultModal(detailedResultId, winningNumber, premioPorDecimo, participations, playedAmount, ticketPrice) {
    const form = document.getElementById('adjustDetailedResultForm');
    if (!form) return;

    const actionTemplate = form.getAttribute('data-action-template');
    form.action = actionTemplate.replace('__DETAIL_ID__', String(detailedResultId));

    document.getElementById('adjustWinningNumber').value = winningNumber || '';
    document.getElementById('adjustPremioPorDecimo').value = Number(premioPorDecimo || 0).toFixed(2);
    document.getElementById('adjustReason').value = '';
    document.getElementById('adjustConfirmationWord').value = '';
    document.getElementById('adjustSubmitBtn').disabled = true;

    adjustModalContext = {
        participations: Number(participations || 0),
        playedAmount: Number(playedAmount || 0),
        ticketPrice: Number(ticketPrice || 0)
    };
    updateAdjustPreview();

    new bootstrap.Modal(document.getElementById('adjustDetailedResultModal')).show();
}

function updateAdjustPreview() {
    const premioDecimo = parseFloat(document.getElementById('adjustPremioPorDecimo').value || '0');
    let premioPart = premioDecimo;
    if (adjustModalContext.ticketPrice > 0 && adjustModalContext.playedAmount > 0) {
        premioPart = premioDecimo * (adjustModalContext.playedAmount / adjustModalContext.ticketPrice);
    }
    premioPart = Math.round(premioPart * 100) / 100;
    const total = Math.round(premioPart * adjustModalContext.participations * 100) / 100;
    document.getElementById('adjustPreviewText').textContent =
        `Premio/participación estimado: ${formatCurrency(premioPart)} · Total línea (${adjustModalContext.participations} part.): ${formatCurrency(total)}`;
}

document.addEventListener('DOMContentLoaded', function() {
    const wordInput = document.getElementById('adjustConfirmationWord');
    const reasonInput = document.getElementById('adjustReason');
    const submitBtn = document.getElementById('adjustSubmitBtn');
    const premioInput = document.getElementById('adjustPremioPorDecimo');
    const syncAdjustSubmitState = () => {
        if (!wordInput || !submitBtn) return;
        const wordOk = wordInput.value.trim().toLowerCase() === 'cambiar resultado';
        const reasonOk = !reasonInput || reasonInput.value.trim().length >= 3;
        submitBtn.disabled = !(wordOk && reasonOk);
    };
    if (wordInput && submitBtn) {
        wordInput.addEventListener('input', syncAdjustSubmitState);
        if (reasonInput) {
            reasonInput.addEventListener('input', syncAdjustSubmitState);
        }
    }
    if (premioInput) {
        premioInput.addEventListener('input', updateAdjustPreview);
    }
});
</script>

@if(!$scrutiny->is_saved)
<!-- Modal para corregir número o importe en borrador de escrutinio -->
<div class="modal fade" id="adjustDetailedResultModal" tabindex="-1" aria-labelledby="adjustDetailedResultModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form id="adjustDetailedResultForm"
                  method="POST"
                  data-action-template="{{ route('lottery.adjust-detailed-result', [$lottery->id, '__DETAIL_ID__']) }}">
                @csrf
                <div class="modal-header bg-warning-subtle">
                    <h5 class="modal-title" id="adjustDetailedResultModalLabel">
                        <i class="ri-alert-line text-warning me-1"></i>
                        Corregir resultado (bajo responsabilidad)
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-warning small">
                        <strong>Atención:</strong> Estás modificando resultados oficiales antes de confirmar el escrutinio. Esta acción quedará registrada en auditoría (usuario, IP, fecha y valores anterior/nuevo) y enviará un aviso automático al SuperAdmin.
                    </div>

                    <div class="mb-3">
                        <label for="adjustWinningNumber" class="form-label fw-semibold">Número premiado (5 dígitos)</label>
                        <input type="text" class="form-control" id="adjustWinningNumber" name="winning_number" maxlength="5" pattern="\d{1,5}" required>
                    </div>

                    <div class="mb-3">
                        <label for="adjustPremioPorDecimo" class="form-label fw-semibold">Premio por décimo (€)</label>
                        <input type="number" step="0.01" min="0" class="form-control" id="adjustPremioPorDecimo" name="premio_por_decimo" required>
                        <div class="form-text" id="adjustPreviewText"></div>
                    </div>

                    <div class="mb-3">
                        <label for="adjustReason" class="form-label fw-semibold">Motivo de la corrección (obligatorio)</label>
                        <textarea class="form-control" id="adjustReason" name="reason" rows="2" minlength="3" maxlength="1000" placeholder="Ej. Error en dígito o importe detectado en lista oficial" required></textarea>
                    </div>

                    <div class="mb-2">
                        <label for="adjustConfirmationWord" class="form-label fw-semibold text-danger">
                            Escribe <code>cambiar resultado</code> para aplicar este cambio:
                        </label>
                        <input type="text" class="form-control" id="adjustConfirmationWord" name="confirmation_word" autocomplete="off" placeholder="cambiar resultado" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" id="adjustSubmitBtn" class="btn btn-warning fw-semibold" disabled>
                        Guardar corrección
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif

<style>
@media print {
    .page-title-box,
    .btn,
    form,
    .modal,
    .leftside-menu,
    .navbar-custom,
    .footer {
        display: none !important;
    }
    .scrutiny-entities-scroll {
        height: auto !important;
        min-height: 0 !important;
        overflow: visible !important;
    }
    .special-prize-scrutiny-hints .alert {
        display: block !important;
        border: 1px solid #198754 !important;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }
    .badge.bg-success {
        border: 1px solid #198754 !important;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }
}
</style>

@endsection
