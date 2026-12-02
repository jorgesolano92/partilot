@extends('layouts.layout')

@section('title','Devoluciones')

@section('content')

<style>
    .empty-tables {
        text-align: center;
        padding: 40px 20px;
    }

    .empty-tables img {
        opacity: 0.3;
        filter: grayscale(100%);
    }

    .empty-tables h3 {
        color: #333;
        font-weight: 600;
        margin: 20px 0 10px 0;
    }

    .empty-tables small {
        color: #666;
        font-size: 0.9em;
    }
</style>

<!-- Start Content-->
<div class="container-fluid pl-list-page">
    
    <div class="row">
        <div class="col-12">
            <div class="page-title-box">
                <div class="page-title-right">
                    <ol class="breadcrumb m-0">
                        <li class="breadcrumb-item"><a href="{{ route('devolutions.index') }}">Devoluciones</a></li>
                        <li class="breadcrumb-item active">Lista de Devoluciones</li>
                    </ol>
                </div>
                <h4 class="page-title">Devoluciones</h4>
            </div>
        </div>
    </div>     

    <div class="row pl-list-row">
        <div class="col-12">
            <div class="card pl-list-card">
                <div class="card-body">

                    <!-- Tabla de devoluciones -->
                    <div class="pl-list-body {{ count($devolutions ?? []) > 0 ? '' : 'd-none' }}">
                        <div class="pl-list-toolbar">
                            <div class="pl-list-filters">
                                <select class="form-select pl-filter-select" data-pl-filter-col="2" data-placeholder="Entidad" aria-label="Filtrar por entidad">
                                    <option value="">Entidad</option>
                                </select>
                                <select class="form-select pl-filter-select" data-pl-filter-col="3" data-placeholder="Sorteo" aria-label="Filtrar por sorteo">
                                    <option value="">Sorteo</option>
                                </select>
                                <select class="form-select pl-filter-select" data-pl-filter-col="4" data-placeholder="Tipo" aria-label="Filtrar por tipo">
                                    <option value="">Tipo</option>
                                </select>
                                <div class="pl-list-search-wrap">
                                    <i class="ri-search-line"></i>
                                    <input type="search" class="form-control pl-list-search" data-pl-search placeholder="Búsqueda" aria-label="Buscar devoluciones">
                                </div>
                            </div>
                            @unless(Auth::user()->isEntityPanelReadOnly())
                            <div class="pl-list-actions">
                                @if(Auth::user()->isSuperAdmin() || Auth::user()->isAdministration())
                                <a href="{{ route('devolutions.liquidate') }}" class="btn btn-outline-dark rounded-pill px-3" style="height:38px;display:inline-flex;align-items:center;gap:6px;font-weight:600;font-size:0.84rem;">
                                    <i class="ri-money-dollar-circle-line"></i> Liquidar
                                </a>
                                @endif
                                <a href="{{ route('devolutions.create') }}" class="btn pl-add-btn">
                                    <i class="ri-add-line"></i> Añadir
                                </a>
                            </div>
                            @endunless
                        </div>

                        <div class="pl-table-wrap">
                            <table id="tabla-devoluciones" class="table pl-table nowrap w-100">
                                <thead>
                                    <tr>
                                        <th class="pl-col-check no-sort"><input type="checkbox" class="form-check-input pl-check-all" aria-label="Seleccionar todas"></th>
                                        <th>ID</th>
                                        <th>Entidad</th>
                                        <th>Sorteo</th>
                                        <th>Tipo</th>
                                        <th>Set / Reserva</th>
                                        <th>Total Part.</th>
                                        <th>Part. Devueltas</th>
                                        <th>Part. Anuladas</th>
                                        <th>Fecha Devolución</th>
                                        <th>Total Liquidación</th>
                                        <th>Total Pagos</th>
                                        <th class="no-sort text-end"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @if(isset($devolutions))
                                        @foreach($devolutions as $devolution)
                                            @php
                                                $totalLiquidacion = $devolution->total_liquidation !== null
                                                    ? (float) $devolution->total_liquidation
                                                    : $devolution->details()
                                                        ->where('action', 'vender')
                                                        ->with('participation.set')
                                                        ->get()
                                                        ->sum(function($detail) {
                                                            return $detail->participation->set->played_amount ?? 0;
                                                        });
                                                $totalPagos = $devolution->payments->sum('amount');
                                                $participacionesAnuladas = $devolution->details()->where('action', 'anular')->count();
                                                $partDevueltas = $devolution->details()->whereIn('action', ['devolver', 'devolver_vendedor'])->count();
                                                $esAnulacion = $participacionesAnuladas > 0;
                                                $tipoDevolucion = $esAnulacion
                                                    ? 'Anulación'
                                                    : ($devolution->seller_id ? 'Vendedor → Entidad' : 'Entidad → Administración');
                                                
                                                $reserveIdForPdf = $devolution->resolvedReserveId();
                                                $showCumulativeReservePdf = $reserveIdForPdf
                                                    && (int) (($latestCumulativePdfByReserve[$reserveIdForPdf] ?? 0)) === (int) $devolution->id;
                                                $setInfo = $devolution->setOrReserveLabel();
                                            @endphp
                                            <tr>
                                                <td class="pl-col-check no-click" onclick="event.stopPropagation();"><input type="checkbox" class="form-check-input pl-row-check" value="{{ $devolution->id }}" aria-label="Seleccionar devolución"></td>
                                                <td><a href="{{ route('devolutions.show', $devolution->id) }}" class="pl-id-link">#DEV{{ str_pad($devolution->id, 4, '0', STR_PAD_LEFT) }}</a></td>
                                                <td>{{ $devolution->entity->name ?? 'N/A' }}</td>
                                                <td>{{ $devolution->lottery->name ?? 'N/A' }}</td>
                                                <td>
                                                    @if($esAnulacion)
                                                        <span class="pl-status-pill is-pending">Anulación</span>
                                                    @else
                                                        <span class="pl-status-pill is-inactive">{{ $tipoDevolucion }}</span>
                                                    @endif
                                                </td>
                                                <td title="{{ $setInfo }}">{{ $setInfo }}</td>
                                                <td>{{ $devolution->total_participations }}</td>
                                                <td>{{ $partDevueltas }}</td>
                                                <td>{{ $participacionesAnuladas }}</td>
                                                <td>{{ \Carbon\Carbon::parse($devolution->devolution_date)->format('d/m/Y') }}</td>
                                                <td>
                                                    @if($participacionesAnuladas > 0)
                                                        <span style="color: orange; font-weight: bold;">N/A</span>
                                                    @else
                                                        <span style="color: green; font-weight: bold;">{{ number_format($totalLiquidacion, 2) }}€</span>
                                                    @endif
                                                </td>
                                                <td>
                                                    @if($participacionesAnuladas > 0)
                                                        <span style="color: orange; font-weight: bold;">N/A</span>
                                                    @else
                                                        <span style="color: blue; font-weight: bold;">{{ number_format($totalPagos, 2) }}€</span>
                                                    @endif
                                                </td>
                                                <td class="no-click text-end">
                                                    <div class="pl-row-actions">
                                                        <a href="{{ route('devolutions.show', $devolution->id) }}" class="pl-row-action-btn" title="Ver detalle">
                                                            <img src="{{url('assets/form-groups/eye.svg')}}" alt="">
                                                        </a>
                                                        <a href="{{ route('devolutions.pdf', $devolution->id) }}" class="pl-row-action-btn" title="PDF solo de esta devolución">
                                                            <i class="ri-file-pdf-line text-danger"></i>
                                                        </a>
                                                        @if($showCumulativeReservePdf)
                                                            <a href="{{ route('devolutions.reserve-pdf', $devolution->id) }}" class="pl-row-action-btn" title="PDF acumulado de toda la reserva">
                                                                <i class="ri-file-list-3-line text-primary"></i>
                                                            </a>
                                                        @endif
                                                        @unless($esAnulacion)
                                                            <button type="button" class="pl-row-delete-btn btn-eliminar-devolucion" 
                                                                    data-id="{{ $devolution->id }}" data-name="Devolución #{{ $devolution->id }}" title="Eliminar">
                                                                <i class="ri-delete-bin-6-line"></i>
                                                            </button>
                                                        @endunless
                                                    </div>
                                                </td>
                                            </tr>
                                        @endforeach
                                    @endif
                                </tbody>
                            </table>
                        </div>

                        <div class="pl-table-footer">
                            <span>Page</span>
                            <div class="pl-page-nav"></div>
                            <select class="pl-page-size" aria-label="Registros por página">
                                <option value="10">10</option>
                                <option value="20">20</option>
                                <option value="30" selected>30</option>
                                <option value="50">50</option>
                                <option value="100">100</option>
                            </select>
                        </div>
                    </div>

                    <div class="{{ count($devolutions ?? []) == 0 ? '' : 'd-none' }}">
                        <div class="d-flex align-items-center gap-1">

                            
                            <div class="empty-tables">

                                <div style="padding: 44px 12px">
                                    <img src="{{url('icons_/participaciones.svg')}}" alt="" width="110px">
                                </div>

                                <h3 class="mb-0">No hay Devoluciones</h3>
                                @unless(Auth::user()->isEntityPanelReadOnly())
                                <small>Añade Devoluciones o liquida una entidad/sorteo</small>

                                <br>

                                <div class="d-flex justify-content-center gap-2 mt-2 flex-wrap">
                                    @if(Auth::user()->isSuperAdmin() || Auth::user()->isAdministration())
                                    <a href="{{ route('devolutions.liquidate') }}" style="border-radius: 30px; min-width: 150px;" class="btn btn-md btn-outline-dark"><i style="position: relative; top: 2px;" class="ri-money-dollar-circle-line"></i> Liquidar</a>
                                    @endif
                                    <a href="{{ route('devolutions.create') }}" style="border-radius: 30px; width: 150px;" class="btn btn-md btn-dark"><i style="position: relative; top: 2px;" class="ri-add-line"></i> Añadir</a>
                                </div>
                                @else
                                <small class="text-muted">Puede consultar aquí las devoluciones registradas por el gestor.</small>
                                @endunless
                            </div>

                        </div>
                    </div>

                </div>
            </div>
        </div>
    </div>

</div>

@endsection

@section('scripts')

<script>
$(document).ready(function() {
    console.log('Inicializando DataTable de devoluciones');
    
    // Inicializar DataTable con datos ya cargados en el HTML
    let tablaDevoluciones = initPartilotTable({
        table: '#tabla-devoluciones',
        pageLength: 30
    });

    // Event listener para eliminar devolución
    $(document).on('click', '.btn-eliminar-devolucion', function() {
        const devolutionId = $(this).data('id');
        const devolutionName = $(this).data('name');
        
        if (confirm(`¿Estás seguro de que deseas eliminar ${devolutionName}?`)) {
            $.ajax({
                url: `{{url('/')}}/devolutions/${devolutionId}`,
                method: 'DELETE',
                data: {
                    _token: '{{ csrf_token() }}'
                },
                success: function(response) {
                    if (response.queued && response.success) {
                        if (response.task_uuid && typeof window.partilotWatchBackgroundTask === 'function') {
                            window.partilotWatchBackgroundTask(response.task_uuid);
                        }
                        try {
                            sessionStorage.setItem('partilot_bg_job_started', JSON.stringify({
                                title: 'Eliminación en segundo plano',
                                text: 'La eliminación está en cola. Recargamos la página; al terminar verás un aviso con el resultado.',
                                type: 'notice'
                            }));
                        } catch (e) {}
                        window.location.reload();
                        return;
                    }
                    if (response.success) {
                        mostrarMensaje('Devolución eliminada correctamente', 'success');
                        setTimeout(() => {
                            window.location.reload();
                        }, 1500);
                    } else {
                        mostrarMensaje(response.message || 'Error al eliminar la devolución', 'error');
                    }
                },
                error: function(xhr, status, error) {
                    console.error('Error al eliminar:', error);
                    mostrarMensaje('Error al eliminar la devolución', 'error');
                }
            });
        }
    });
    
    // Función para mostrar mensajes
    function mostrarMensaje(mensaje, tipo) {
        const alertClass = tipo === 'success' ? 'alert-success' : 
                          tipo === 'warning' ? 'alert-warning' : 
                          tipo === 'error' ? 'alert-danger' : 'alert-info';
       
        const alertHtml = `
            <div class="alert ${alertClass} alert-dismissible fade show" role="alert">
                ${mensaje}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        `;
        
        $('.page-title-box').after(alertHtml);
        
        setTimeout(() => {
            $('.alert').fadeOut();
        }, 5000);
    }
});
</script>

@endsection
