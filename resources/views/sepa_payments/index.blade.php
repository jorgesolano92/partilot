@extends('layouts.layout')

@section('title','Órdenes de Pago SEPA')

@section('content')

<!-- Start Content-->
<div class="container-fluid pl-list-page">
    
    <div class="row">
        <div class="col-12">
            <div class="page-title-box">
            	<div class="page-title-right">
                    <ol class="breadcrumb m-0">
                        <li class="breadcrumb-item active">Órdenes de Pago SEPA</li>
                    </ol>
                </div>
                <h4 class="page-title">Órdenes de Pago SEPA</h4>
            </div>
        </div>
    </div>     

    <div class="row pl-list-row">
        <div class="col-12">
            <div class="card pl-list-card">
                <div class="card-body">

                    @if(session('success'))
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            {{ session('success') }}
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    @endif

                    @if($errors->any())
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <ul class="mb-0">
                                @foreach($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    @endif

                	<div class="pl-list-body {{count($orders) ? '' : 'd-none'}}">
                        <div class="pl-list-toolbar">
                            <div class="pl-list-filters">
                                <select class="form-select pl-filter-select" data-pl-filter-col="3" data-placeholder="Administración" aria-label="Filtrar por administración">
                                    <option value="">Administración</option>
                                </select>
                                <select class="form-select pl-filter-select" data-pl-filter-col="8" data-placeholder="Estado" aria-label="Filtrar por estado">
                                    <option value="">Estado</option>
                                </select>
                                <div class="pl-list-search-wrap">
                                    <i class="ri-search-line"></i>
                                    <input type="search" class="form-control pl-list-search" data-pl-search placeholder="Búsqueda" aria-label="Buscar órdenes SEPA">
                                </div>
                            </div>
                            <div class="pl-list-actions flex-wrap">
                                <a href="{{ route('transfer-requests.index') }}" class="btn btn-warning text-dark fw-semibold rounded-pill px-3" style="height:38px;display:inline-flex;align-items:center;gap:6px;font-size:0.84rem;">
                                    <i class="ri-inbox-archive-line"></i> Solicitudes pendientes
                                </a>
                                <a href="{{ url('/configuration?section=ordenes-pago-entidades') }}" class="btn btn-outline-secondary rounded-pill px-3" style="height:38px;display:inline-flex;align-items:center;font-size:0.84rem;font-weight:600;">
                                    Crear remesa por entidad
                                </a>
                                <a href="{{route('sepa-payments.create')}}" class="btn pl-add-btn">
                                    <i class="ri-add-line"></i> Nueva Orden SEPA
                                </a>
                            </div>
                        </div>

                        <div class="pl-table-wrap">
		                    <table id="example2" class="table pl-table nowrap w-100 selectable-rows">
		                        <thead>
		                            <tr>
		                                <th class="pl-col-check no-sort"><input type="checkbox" class="form-check-input pl-check-all" aria-label="Seleccionar todas"></th>
		                                <th>ID</th>
		                                <th>Message ID</th>
		                                <th>Administración</th>
		                                <th>Deudor</th>
		                                <th>Fecha Ejecución</th>
		                                <th>Nº Transacciones</th>
		                                <th>Importe Total</th>
		                                <th>Estado</th>
		                                <th class="no-sort">Archivo XML</th>
		                                <th class="no-sort text-end"></th>
		                            </tr>
		                        </thead>
		                    
		                        <tbody>
	                                @foreach ($orders as $order)
		                            <tr>
		                                <td class="pl-col-check no-click" onclick="event.stopPropagation();"><input type="checkbox" class="form-check-input pl-row-check" value="{{ $order->id }}" aria-label="Seleccionar orden"></td>
		                                <td><a href="{{route('sepa-payments.show', $order->id)}}" class="pl-id-link">#{{ $order->id }}</a></td>
		                                <td>{{ $order->message_id }}</td>
		                                <td>{{ $order->administration->name ?? 'N/A' }}</td>
		                                <td>{{ $order->debtor_name }}</td>
		                                <td>{{ $order->execution_date->format('d/m/Y') }}</td>
		                                <td>{{ $order->number_of_transactions }}</td>
		                                <td>{{ number_format($order->control_sum, 2, ',', '.') }} €</td>
		                                <td>
	                                        @if($order->status == 'draft')
	                                            <span class="pl-status-pill is-pending">Borrador</span>
	                                        @elseif(in_array($order->status, ['descargado', 'generated']))
	                                            <span class="pl-status-pill is-inactive">Descargado</span>
	                                        @elseif($order->status == 'listo')
	                                            <span class="pl-status-pill is-active">Listo</span>
	                                        @elseif($order->status == 'uploaded')
	                                            <span class="pl-status-pill is-inactive">Subido</span>
	                                        @else
	                                            <span class="pl-status-pill is-inactive">{{ $order->status }}</span>
	                                        @endif
	                                    </td>
		                                <td>
	                                        @if($order->xml_filename)
	                                            <button type="button" class="btn btn-sm btn-primary rounded-pill px-2" title="Descargar XML" data-sepa-confirm-download="{{ $order->id }}">
	                                                <i class="ri-download-line"></i> XML
	                                            </button>
	                                        @else
	                                            <button type="button" class="btn btn-sm btn-success rounded-pill px-2" title="Generar XML" data-sepa-confirm-download="{{ $order->id }}">
	                                                <i class="ri-file-add-line"></i> Generar
	                                            </button>
	                                        @endif
	                                    </td>
		                                <td class="no-click text-end">
		                                	<div class="pl-row-actions">
			                                	<a href="{{route('sepa-payments.show', $order->id)}}" class="pl-row-action-btn" title="Ver detalles">
	                                                <i class="ri-eye-line"></i>
	                                            </a>
	                                            @if(in_array($order->status, ['descargado', 'generated']))
	                                                <form action="{{route('sepa-payments.mark-ready', $order->id)}}" method="POST" class="d-inline" onsubmit="return confirm('¿Marcar como Listo (pago realizado)?');">
	                                                    @csrf
	                                                    <button type="submit" class="pl-row-action-btn" title="Marcar como Listo (pago realizado)">
	                                                        <i class="ri-check-line text-success"></i>
	                                                    </button>
	                                                </form>
	                                            @endif
			                                	<form action="{{route('sepa-payments.destroy', $order->id)}}" method="POST" class="d-inline" onsubmit="return confirm('¿Está seguro de eliminar esta orden de pago?');">
	                                                @csrf
	                                                @method('DELETE')
	                                                <button type="submit" class="pl-row-delete-btn" title="Eliminar">
	                                                    <i class="ri-delete-bin-6-line"></i>
	                                                </button>
	                                            </form>
		                                	</div>
		                                </td>
		                            </tr>
	                                @endforeach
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

                    <div class="{{count($orders) ? 'd-none' : ''}}">
                        
                        <div class="d-flex align-items-center gap-1">
                        	
                        	<div class="empty-tables">

                        		<div>
                        			<i class="ri-file-transfer-line" style="font-size: 80px; color: #ccc;"></i>
                        		</div>

                        		<h3 class="mb-0">No hay Órdenes de Pago SEPA</h3>

                        		<small>Crea tu primera orden de pago</small>

                        		<br>

                        		<a href="{{route('sepa-payments.create')}}" style="border-radius: 30px; width: 200px;" class="btn btn-md btn-dark mt-2">
                                    <i style="position: relative; top: 2px;" class="ri-add-line"></i> Nueva Orden de Pago
                                </a>
                        	</div>

                        </div>
                    </div>
                    
                </div> <!-- end card body-->
            </div> <!-- end card -->
        </div><!-- end col-->
    </div>
    <!-- end row-->

</div> <!-- container -->

@endsection

@section('scripts')

<script>
  initPartilotTable({
    table: '#example2',
    pageLength: 30
  });

</script>

@include('partials.sepa-confirm-debtor-modal')
@endsection











