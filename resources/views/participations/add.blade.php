@extends('layouts.layout')

@section('title','Participaciones')

@section('content')

<style>
    .part-information {
        transition: all 500ms;
    }
</style>

<!-- Start Content-->
<div class="container-fluid">
    
    <div class="row">
        <div class="col-12">
            <div class="page-title-box">
                <div class="page-title-right">
                    <ol class="breadcrumb m-0">
                        <li class="breadcrumb-item active">Participaciones</li>
                    </ol>
                </div>
                <h4 class="page-title">Participaciones</h4>
            </div>
        </div>
    </div>     

    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-body">

                    @if(!session('selected_entity'))
                        <div class="alert alert-warning" role="alert">
                            <i class="ri-error-warning-line"></i>
                            <strong>¡Atención!</strong> No se ha seleccionado ninguna entidad. 
                            <a href="{{ route('participations.index') }}" class="alert-link">Haz clic aquí para seleccionar una entidad</a>.
                        </div>
                    @endif

                    <div class="row">
                        <div class="col-3">
                                
                            <div class="form-card bs">
                                <div class="row">
                                    <div class="col-3">
                                        
                                        <div class="photo-preview-2">
                                            @php $ent = session('selected_entity'); @endphp
                                            @if($ent && $ent->image && file_exists(public_path('uploads/' . $ent->image)))
                                                <img src="{{ asset('uploads/' . $ent->image) }}" alt="{{ $ent->name }}" style="width:100%;height:100%;object-fit:cover;border-radius:inherit;">
                                            @else
                                                <i class="ri-account-circle-fill"></i>
                                            @endif
                                        </div>
                                        
                                        <div style="clear: both;"></div>
                                    </div>

                                    <div class="col-9 text-center">

                                        <h4 class="mb-0 mt-2">
                                            {{ session('selected_entity') ? session('selected_entity')->name : 'Selecciona una entidad' }}
                                        </h4>
                                        <i style="position: relative; top: 3px; font-size: 16px; color: #333" class="ri-computer-line"></i> {{ session('selected_entity') ? session('selected_entity')->province : 'Sin provincia' }}
                                        
                                    </div>
                                </div>
                                
                            </div>
                        </div>

                        <div class="col-9">
                            <div class="form-card bs">

                                <div class="row">
                                    
                                    <div class="col-6 d-flex">
                                        
                                        <div>
                                            <img src="{{url('icons_/participaciones.svg')}}" alt="" width="50px" style="margin-top: 8px; margin-right: 8px;">
                                        </div>

                                        <div class="mt-1">
                                            <h4 class="mb-0 mt-1">
                                                Busqueda Participaciones
                                            </h4>
                                            <small class="mt-1 mb-1 d-block"><i>Introduce el número de participación</i></small>
                                        </div>
                                    </div>

                                    <div class="col-6">
                                        
                                        <div class="row">
                                            
                                            <div class="col-7">
                                                <div class="form-group mt-2">

                                                    <div class="input-group input-group-merge group-form bs">

                                                        <div class="input-group-text" style="border-radius: 30px 0 0 30px;">
                                                            <img src="{{url('assets/form-groups/admin/16.svg')}}" alt="">
                                                        </div>

                                                        <input class="form-control" type="text" placeholder="Nº participación" style="border-radius: 0 30px 30px 0;">
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="col-5">
                                                <a href="{{url('participations/add')}}" style="border-radius: 30px; width: 150px;" class="btn btn-md btn-dark float-end mt-2">Buscar</a>
                                            </div>

                                        </div>

                                    </div>

                                </div>


                            </div>
                        </div>
                    </div>

                    <div class="{{isset($designFormats) && count($designFormats) > 0 ? '' : 'd-none'}}">

                        <div class="d-flex flex-wrap justify-content-between align-items-center mt-3 mb-2 gap-2">
                            <div class="d-flex align-items-center gap-2">
                                <input type="text" class="form-control" style="max-width: 170px;" placeholder="Provincia">
                                <input type="text" class="form-control" style="max-width: 170px;" placeholder="Localidad">
                                <input type="text" class="form-control" style="max-width: 150px;" placeholder="Status">
                            </div>
                            @php
                                $canCancelFromParticipations = auth()->check()
                                    && !(auth()->user()->isPanelAccount() && auth()->user()->panel_account_type === 'entity');
                            @endphp
                            @if($canCancelFromParticipations && isset($entity))
                                <div class="d-flex flex-wrap gap-2">
                                    <a href="{{ route('participations.cancel.page', $entity->id) }}"
                                       class="btn fw-bold text-dark px-4"
                                       style="background-color: #f59e0b; border-color: #f59e0b; border-radius: 30px;">
                                        <i class="ri-close-circle-line me-1"></i> Anulación
                                    </a>
                                    @if(auth()->user()->isSuperAdmin() || auth()->user()->isAdministration())
                                        <a href="{{ route('participations.apunte.page', $entity->id) }}"
                                           class="btn fw-bold text-dark px-4"
                                           style="background-color: #f59e0b; border-color: #f59e0b; border-radius: 30px;">
                                            <i class="ri-money-euro-circle-line me-1"></i> Apunte
                                        </a>
                                    @endif
                                    @if(auth()->user()->isSuperAdmin())
                                        <a href="{{ route('participations.status-change.page', $entity->id) }}"
                                           class="btn fw-bold text-white px-4"
                                           style="background-color: #111827; border-color: #111827; border-radius: 30px;">
                                            <i class="ri-exchange-line me-1"></i> Cambio de estado
                                        </a>
                                    @elseif(auth()->user()->isEntity())
                                        <a href="{{ route('participations.entity-revert-sold.page', $entity->id) }}"
                                           class="btn fw-bold text-white px-4"
                                           style="background-color: #111827; border-color: #111827; border-radius: 30px;">
                                            <i class="ri-arrow-go-back-line me-1"></i> Revertir vendida
                                        </a>
                                    @endif
                                </div>
                            @endif
                        </div>

                        <div style="min-height: 458px;">

                            @if(isset($designFormats))
                                @foreach($designFormats as $designFormat)
                            <div class="form-card mb-2 p-0">
                                <table id="" class="table table-striped table-condensed table nowrap w-100 mb-0">
                                    <thead>
                                        <tr style="font-size: 10px;">
                                            <th rowspan="2" class="no-filter" style="border-color: transparent;">
                                                <img class="mt-2" src="{{asset('storage/design_snapshots/design_set_'.$designFormat->set->id.'.png')}}" alt="" width="100%" style="max-width: 150px; border-radius: 12px;">
                                            </th>
                                            <th>Orden ID</th>
                                            <th>Nombre Set</th>
                                            <th>N. Sorteo</th>
                                            <th>Número/s</th>
                                            <th>Importe Jugado (Número)</th>
                                            <th>Importe Donativo</th>
                                            <th>Importe TOTAL</th>
                                            <th>Participaciones TOTAL</th>
                                            <th>Participaciones Físicas</th>
                                            <th>Participaciones Digitales</th>
                                            <th></th>
                                        </tr>
                                        <tr style="font-size: 12px; font-weight: bolder; border-color: transparent;">
                                            <td>#SP{{str_pad($designFormat->set->id, 4, '0', STR_PAD_LEFT)}}</td>
                                            <td>{{$designFormat->set ? $designFormat->set->set_name : 'Sin set'}}</td>
                                            <td>{{$designFormat->set && $designFormat->set->reserve && $designFormat->set->reserve->lottery ? $designFormat->set->reserve->lottery->name : 'Sin sorteo'}}</td>
                                            <td>{{$designFormat->set && $designFormat->set->reserve && $designFormat->set->reserve->lottery ? implode(' - ', $designFormat->set->reserve->reservation_numbers ?? []) : 'Sin números'}}</td>
                                            <td>{{$designFormat->set ? number_format($designFormat->set->played_amount, 2) : '0,00'}}€</td>
                                            <td>{{$designFormat->set ? number_format($designFormat->set->donation_amount, 2) : '0,00'}}€</td>
                                            <td>{{$designFormat->set ? number_format($designFormat->set->total_amount, 2) : '0,00'}}€</td>
                                            <td>{{$designFormat->set ? $designFormat->set->total_participations : 0}}</td>
                                            <td>{{$designFormat->set ? $designFormat->set->physical_participations : 0}}</td>
                                            <td>{{$designFormat->set ? $designFormat->set->digital_participations : 0}}</td>
                                            <td>
                                                <a class="btn btn-sm btn-light show-information"><img src="{{url('assets/form-groups/eye.svg')}}" alt="" width="12"></a>
                                            </td>
                                        </tr>
                                    </thead>
                                </table>

                                <!-- Sección expandible con información detallada -->
                                <div style="height: 0px; overflow: hidden;" class="part-information">
                                    <table id="" class="table table-striped table-condensed table nowrap w-100 mb-0">
                                        <thead>
                                            <tr style="font-size: 10px;">
                                                <th rowspan="2" style="width: 182px; border-color: transparent;"></th>
                                                <th>Participaciones Vendidas</th>
                                                <th>Participaciones Devueltas</th>
                                                <th>Participaciones Anuladas</th>
                                                <th>Participaciones Disponibles</th>
                                                <th>Importe Lotería TOTAL</th>
                                                <th>Importe Donativo TOTAL</th>
                                                <th>Lotería + Donativo TOTAL</th>
                                            </tr>
                                            <tr style="font-size: 12px; font-weight: bolder; border-color: transparent;">
                                                @php
                                                    $stats = $designFormat->set_stats ?? ['total' => 0, 'sold' => 0, 'returned' => 0, 'cancelled' => 0, 'available' => 0];
                                                    $totalForAmounts = (int) ($stats['total'] ?? 0);
                                                    $playedAmount = $designFormat->set ? (float) $designFormat->set->played_amount : 0;
                                                    $donation = $designFormat->set ? (float) $designFormat->set->donation_amount : 0;
                                                @endphp
                                                <td>{{ $stats['sold'] ?? 0 }}</td>
                                                <td>{{ $stats['returned'] ?? 0 }}</td>
                                                <td>{{ $stats['cancelled'] ?? 0 }}</td>
                                                <td>{{ $stats['available'] ?? 0 }}</td>
                                                <td>{{ number_format($totalForAmounts * $playedAmount, 2) }}€</td>
                                                <td>{{ number_format($totalForAmounts * $donation, 2) }}€</td>
                                                <td>{{ number_format(($totalForAmounts * $playedAmount) + ($totalForAmounts * $donation), 2) }}€</td>
                                            </tr>
                                        </thead>
                                    </table>

                                    <hr>

                                    <div class="p-3 pt-0 pb-0">
                                        
                                        <h4 class="header-title">

                                            <div class="float-start d-flex align-items-start">
                                                <input type="text" class="form-control" style="margin-right: 8px ;" placeholder="Provincia">
                                                <input type="text" class="form-control" style="margin-right: 8px ;" placeholder="Localidad">
                                                <input type="text" class="form-control" placeholder="Status">
                                            </div>
                                        </h4>

                                        <div style="clear: both;"></div>

                                        <br>

                                                                                 <div style="height: 250px; overflow: auto;" id="details-participations" class="d-none">

                                             <div class="row mb-2">
                                                 <div class="col-12">
                                                     <button class="btn btn-sm btn-outline-secondary back-to-books" style="padding: 4px 8px; font-size: 11px;">
                                                         <i class="ri-arrow-left-line"></i>
                                                     </button>
                                                 </div>
                                             </div>

                                             <div class="row">
                                                 <div class="col-10 offset-2">
                                                    <table id="" class="table table-striped table-condensed table nowrap w-100 mb-0">

                                                        <thead>
                                                            <tr style="font-size: 10px;">
                                                                <th rowspan="2" style="border-color: transparent; width: 100px">
                                                                    <div style="background-color: #333; padding: 20px 10px; border-radius: 12px; text-align: center;">
                                                                        <img src="{{url('assets/ticket.svg')}}" alt="" width="50px">
                                                                    </div>
                                                                </th>
                                                                <th>Nº Participación</th>
                                                                <th>Estado</th>
                                                                <th>Vendedor</th>
                                                                <th>Fecha Venta</th>
                                                                <th>Hora Venta</th>
                                                                <th></th>
                                                            </tr>
                                                            <tr style="font-size: 12px; font-weight: bolder; border-color: transparent;">
                                                                <td>1/0001</td>
                                                                <td><label class="badge bg-success">Vendida</label></td>
                                                                <td>Jorge Ruiz Ortega</td>
                                                                <td>20/10/2025</td>
                                                                <td>21:00h</td>
                                                                <td>
                                                                    <a href="{{url('participations/view',1)}}" class="btn btn-sm btn-light" target="_blank"><img src="{{url('assets/form-groups/eye.svg')}}" alt="" width="12"></a>
                                                                </td>
                                                            </tr>
                                                        </thead>
                                                        
                                                    </table>
                                                    <table id="" class="table table-striped table-condensed table nowrap w-100 mb-0">

                                                        <thead>
                                                            <tr style="font-size: 10px;">
                                                                <th rowspan="2" style="border-color: transparent; width: 100px">
                                                                    <div style="background-color: #333; padding: 20px 10px; border-radius: 12px; text-align: center;">
                                                                        <img src="{{url('assets/ticket.svg')}}" alt="" width="50px">
                                                                    </div>
                                                                </th>
                                                                <th>Nº Participación</th>
                                                                <th>Estado</th>
                                                                <th>Vendedor</th>
                                                                <th>Fecha Venta</th>
                                                                <th>Hora Venta</th>
                                                                <th></th>
                                                            </tr>
                                                            <tr style="font-size: 12px; font-weight: bolder; border-color: transparent;">
                                                                <td>1/0001</td>
                                                                <td><label class="badge bg-success">Vendida</label></td>
                                                                <td>Jorge Ruiz Ortega</td>
                                                                <td>20/10/2025</td>
                                                                <td>21:00h</td>
                                                                <td>
                                                                    <a href="{{url('participations/view',1)}}" class="btn btn-sm btn-light" target="_blank"><img src="{{url('assets/form-groups/eye.svg')}}" alt="" width="12"></a>
                                                                </td>
                                                            </tr>
                                                        </thead>
                                                        
                                                    </table>
                                                    <table id="" class="table table-striped table-condensed table nowrap w-100 mb-0">

                                                        <thead>
                                                            <tr style="font-size: 10px;">
                                                                <th rowspan="2" style="border-color: transparent; width: 100px">
                                                                    <div style="background-color: #333; padding: 20px 10px; border-radius: 12px; text-align: center;">
                                                                        <img src="{{url('assets/ticket.svg')}}" alt="" width="50px">
                                                                    </div>
                                                                </th>
                                                                <th>Nº Participación</th>
                                                                <th>Estado</th>
                                                                <th>Vendedor</th>
                                                                <th>Fecha Venta</th>
                                                                <th>Hora Venta</th>
                                                                <th></th>
                                                            </tr>
                                                            <tr style="font-size: 12px; font-weight: bolder; border-color: transparent;">
                                                                <td>1/0001</td>
                                                                <td><label class="badge bg-success">Vendida</label></td>
                                                                <td>Jorge Ruiz Ortega</td>
                                                                <td>20/10/2025</td>
                                                                <td>21:00h</td>
                                                                <td>
                                                                    <a href="{{url('participations/view',1)}}" class="btn btn-sm btn-light" target="_blank"><img src="{{url('assets/form-groups/eye.svg')}}" alt="" width="12"></a>
                                                                </td>
                                                            </tr>
                                                        </thead>
                                                        
                                                    </table>
                                                </div>
                                            </div>

                                        </div>

                                                                                 <div style="height: 250px; overflow: auto;" id="list-participations" class="">
                                             
                                             @php
                                                 $isDigitalSet = $designFormat->set && $designFormat->set->digital_participations > 0 && (int)($designFormat->set->physical_participations ?? 0) === 0;
                                             @endphp
                                             @if($isDigitalSet)
                                                 {{-- Set digital: solo lista de participaciones (taco implícito) --}}
                                                 @if(!empty($designFormat->digital_participations_list))
                                                     <div class="row"><div class="col-10 offset-2">
                                                     @foreach($designFormat->digital_participations_list as $participation)
                                                         <table class="table table-striped table-condensed table nowrap w-100 mb-0">
                                                             <thead>
                                                                 <tr style="font-size: 10px;">
                                                                     <th rowspan="2" style="border-color: transparent; width: 100px">
                                                                         <div style="background-color: #333; padding: 20px 10px; border-radius: 12px; text-align: center;">
                                                                             <img src="{{ url('assets/ticket.svg') }}" alt="" width="50px">
                                                                         </div>
                                                                     </th>
                                                                     <th>Nº Participación</th>
                                                                     <th>Estado</th>
                                                                     <th>Vendedor</th>
                                                                     <th>Fecha Venta</th>
                                                                     <th>Hora Venta</th>
                                                                     <th></th>
                                                                 </tr>
                                                                 <tr style="font-size: 12px; font-weight: bolder; border-color: transparent;">
                                                                     <td>{{ $participation['participation_number'] }}</td>
                                                                     <td><label class="badge {{ $participation['status_badge'] ?? 'bg-secondary' }}">{{ $participation['status'] }}</label></td>
                                                                     <td>{{ $participation['seller'] }}</td>
                                                                     <td>{{ $participation['sale_date'] }}</td>
                                                                     <td>{{ $participation['sale_time'] }}</td>
                                                                     <td>
                                                                         <a target="_blank" href="{{ url('participations/view/' . $participation['id']) }}" class="btn btn-sm btn-light" title="Ver detalle"><img src="{{ url('assets/form-groups/eye.svg') }}" alt="" width="12"></a>
                                                                     </td>
                                                                 </tr>
                                                             </thead>
                                                         </table>
                                                     @endforeach
                                                     </div></div>
                                                 @else
                                                     <div class="text-center p-4">
                                                         <p class="text-muted mb-0"><i>Set digital. Aún no hay participaciones generadas.</i></p>
                                                     </div>
                                                 @endif
                                             @elseif(isset($designFormat->books) && count($designFormat->books) > 0)
                                                 @foreach($designFormat->books as $book)
                                                     <table id="" class="table table-striped table-condensed table nowrap w-100 mb-0">
                                                         <thead>
                                                             <tr style="font-size: 10px;">
                                                                 <th rowspan="2" style="border-color: transparent;">
                                                                     <div style="background-color: #333; padding: 20px 10px; border-radius: 12px; text-align: center;">
                                                                         <img src="{{url('assets/rectangulo.svg')}}" alt="" width="50px">
                                                                     </div>
                                                                 </th>
                                                                 <th>Nº Taco</th>
                                                                 <th>Participaciones</th>
                                                                 <th>Nº Participaciones</th>
                                                                 <th>Ventas Registradas</th>
                                                                 <th>Participaciones Devueltas</th>
                                                                 <th>Participaciones Disponibles</th>
                                                                 <th>Estado</th>
                                                                 <th>Vendedor</th>
                                                                 <th></th>
                                                             </tr>
                                                             <tr style="font-size: 12px; font-weight: bolder; border-color: transparent;">
                                                                 <td>{{$book['set_number']}}/{{str_pad($book['book_number'], 4, '0', STR_PAD_LEFT)}}</td>
                                                                 <td>{{$book['total_participations']}}</td>
                                                                 <td>{{$book['participations_range']}}</td>
                                                                 <td>{{$book['sales_registered']}}</td>
                                                                 <td>{{$book['returned_participations']}}</td>
                                                                 <td>{{$book['available_participations']}}</td>
                                                                 <td><label class="badge bg-success">{{$book['status']}}</label></td>
                                                                 <td>{{$book['seller']}}</td>
                                                                 <td>
                                                                     <a class="btn btn-sm btn-light show-details" data-book="{{$book['book_number']}}" data-set="{{$designFormat->set->id}}"><img src="{{url('assets/form-groups/eye.svg')}}" alt="" width="12"></a>
                                                                 </td>
                                                             </tr>
                                                         </thead>
                                                     </table>
                                                 @endforeach
                                             @else
                                                 <div class="text-center p-4">
                                                     <p>No hay tacos disponibles para este diseño</p>
                                                 </div>
                                             @endif

                                         </div>

                                    </div>
                                    
                                </div>
                            </div>
                                @endforeach
                            @endif

                        </div>

                        <div class="row">
                            <div class="col-6 text-start">
                                <a href="{{url('participations')}}" style="border-radius: 30px; width: 200px; background-color: #333; color: #fff; padding: 8px; font-weight: bolder; position: relative;" class="btn btn-md btn-light mt-2">
                                    <i style="top: 6px; left: 32%; font-size: 18px; position: absolute;" class="ri-arrow-left-circle-line"></i> <span style="display: block; margin-left: 16px;">Atrás</span></a>
                            </div>
                            
                            <div class="col-6 text-end">
                                <a href="{{url('participations/add?table=1')}}" style="border-radius: 30px; width: 200px; background-color: #e78307; color: #333; padding: 8px; font-weight: bolder; position: relative;" class="btn btn-md btn-light mt-2">Siguiente
                                    <i style="top: 6px; margin-left: 6px; font-size: 18px; position: absolute;" class="ri-arrow-right-circle-line"></i></a>
                            </div>
                        </div>

                    </div>

                    <div class="{{!isset($designFormats) || count($designFormats) == 0 ? '' : 'd-none'}}">
                        
                        <div class="d-flex align-items-center gap-1">
                            
                            <div class="empty-tables">

                                <div>
                                    <img src="{{url('icons_/participaciones.svg')}}" alt="" width="80px" style="margin-top: 10px;">
                                </div>

                                <h3 class="mb-0">No hay Participaciones</h3>

                                <small>Las participaciones se añadirán <br> automaticamente una vez <br> completado el diseño en la seccion <br> <b>Diseño e Impresión</b></small>

                            </div>

                        </div>
                        <div class="row">
                            <div class="col-6 text-start">
                                <a href="{{url('participations')}}" style="border-radius: 30px; width: 200px; background-color: #333; color: #fff; padding: 8px; font-weight: bolder; position: relative;" class="btn btn-md btn-light mt-2">
                                    <i style="top: 6px; left: 32%; font-size: 18px; position: absolute;" class="ri-arrow-left-circle-line"></i> <span style="display: block; margin-left: 16px;">Atrás</span></a>
                            </div>
                            
                            <div class="col-6 text-end">
                                <a href="{{url('participations/add?table=1')}}" style="border-radius: 30px; width: 200px; background-color: #e78307; color: #333; padding: 8px; font-weight: bolder; position: relative;" class="btn btn-md btn-light mt-2">Siguiente
                                    <i style="top: 6px; margin-left: 6px; font-size: 18px; position: absolute;" class="ri-arrow-right-circle-line"></i></a>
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
    
  function initDatatable() 
  {
    $("#example2").DataTable({

      "ordering": false,
      "sorting": false,

      "scrollX": true, "scrollCollapse": true,
        orderCellsTop: true,
        fixedHeader: true,
        initComplete: function () {
            var api = this.api();
 
            // For each column
            api
                .columns()
                .eq(0)
                .each(function (colIdx) {
                    // Set the header cell to contain the input element
                    var cell = $('.filters th').eq(
                        $(api.column(colIdx).header()).index()
                    );
                    var title = $(cell).text();
                    if ($(cell).hasClass('no-filter')) {
                      $(cell).addClass('sorting_disabled').html(title);
                    }else{
                      $(cell).addClass('sorting_disabled').html('<input type="text" class="inline-fields" placeholder="' + title + '" />');
                    }
 
                    // On every keypress in this input
                    $(
                        'input',
                        $('.filters th').eq($(api.column(colIdx).header()).index())
                    )
                        .off('keyup change')
                        .on('keyup change', function (e) {
                            e.stopPropagation();
 
                            // Get the search value
                            $(this).attr('title', $(this).val());
                            var regexr = '({search})'; //$(this).parents('th').find('select').val();
 
                            var cursorPosition = this.selectionStart;
                            // Search the column for that value

                            // console.log(val.replace(/<select[\s\S]*?<\/select>/,''));
                            let wSelect = false;
                            $.each(api.column(colIdx).data(), function(index, val) {
                               if (val.indexOf('<select') == -1) {
                                wSelect = false;
                               }else{
                                wSelect = true;
                               }
                            });

                            // $.each(api
                            //     .column(colIdx).data(), function(index, val) {
                            //     console.log(val)
                            // });

                            api
                                .column(colIdx)
                                .search(

                                  (wSelect ?
                                      (this.value != ''
                                        ? regexr.replace('{search}', '(((selected' + this.value + ')))')
                                        : '')
                                    :
                                      (this.value != ''
                                        ? regexr.replace('{search}', '(((' + this.value + ')))')
                                        : '')),

                                    this.value != '',
                                    this.value == ''
                                ).draw()
 
                            $(this)
                                .focus()[0]
                                .setSelectionRange(cursorPosition, cursorPosition);
                        });
                });
        }
    });
  }

  initDatatable();

  setTimeout(()=>{
    $('.filters .inline-fields:first').trigger('keyup');
  },100);

  $('.show-information').click(function (e) {
      e.preventDefault();

      if ($(this).parents('.form-card').find('.part-information').css('height') == '0px') {
        $(this).parents('.form-card').find('.part-information').css('height', '462px');
      }else{
        $(this).parents('.form-card').find('.part-information').css('height', '0px');
        setTimeout(()=>{
            $(this).parents('.form-card').find('#details-participations').addClass('d-none');
            $(this).parents('.form-card').find('#list-participations').removeClass('d-none');
        },500);
      }

  });

     $('.show-details').click(function(event) {
       event.preventDefault();
       
       var bookNumber = $(this).data('book');
       var setId = $(this).data('set');
       var $formCard = $(this).parents('.form-card');
       
       // Mostrar loading
       $formCard.find('#details-participations').html('<div class="text-center p-4"><p>Cargando participaciones...</p></div>');
       $formCard.find('#details-participations').removeClass('d-none');
       $formCard.find('#list-participations').addClass('d-none');
       
       // Hacer la petición AJAX para obtener las participaciones
       $.ajax({
           url: '{{url('/')}}/participations/book/' + setId + '/' + bookNumber + '/participations',
           method: 'GET',
           success: function(response) {
               var participationsHtml = '';
               
                               // Agregar botón de volver
                participationsHtml += '<div class="row mb-2">' +
                    '<div class="col-12">' +
                        '<button class="btn btn-sm btn-outline-secondary back-to-books" style="padding: 4px 8px; font-size: 11px;">' +
                            '<i class="ri-arrow-left-line"></i>' +
                        '</button>' +
                    '</div>' +
                '</div>';
               
               if (response.participations && response.participations.length > 0) {
                   participationsHtml += '<div class="row"><div class="col-10 offset-2">';
                   response.participations.forEach(function(participation) {
                       participationsHtml += '<table id="" class="table table-striped table-condensed table nowrap w-100 mb-0">' +
                           '<thead>' +
                               '<tr style="font-size: 10px;">' +
                                   '<th rowspan="2" style="border-color: transparent; width: 100px">' +
                                       '<div style="background-color: #333; padding: 20px 10px; border-radius: 12px; text-align: center;">' +
                                           '<img src="{{url('/')}}/assets/ticket.svg" alt="" width="50px">' +
                                       '</div>' +
                                   '</th>' +
                                   '<th>Nº Participación</th>' +
                                   '<th>Estado</th>' +
                                   '<th>Vendedor</th>' +
                                   '<th>Fecha Venta</th>' +
                                   '<th>Hora Venta</th>' +
                                   '<th></th>' +
                               '</tr>' +
                               '<tr style="font-size: 12px; font-weight: bolder; border-color: transparent;">' +
                                   '<td>' + participation.participation_number + '</td>' +
                                   '<td><label class="badge ' + (participation.status_badge || 'bg-secondary') + '">' + participation.status + '</label></td>' +
                                   '<td>' + participation.seller + '</td>' +
                                   '<td>' + participation.sale_date + '</td>' +
                                   '<td>' + participation.sale_time + '</td>' +
                                   '<td>' +
                                       '<a href="{{url('/')}}/participations/view/' + participation.id + '" class="btn btn-sm btn-light" target="_blank"><img src="{{url('/')}}/assets/form-groups/eye.svg" alt="" width="12"></a>' +
                                   '</td>' +
                               '</tr>' +
                           '</thead>' +
                       '</table>';
                   });
                   participationsHtml += '</div></div>';
               } else {
                   participationsHtml += '<div class="text-center p-4"><p>No hay participaciones en este taco</p></div>';
               }
               
               $formCard.find('#details-participations').html(participationsHtml);
           },
           error: function(xhr) {
               $formCard.find('#details-participations').html('<div class="text-center p-4"><p>Error al cargar las participaciones</p></div>');
           }
       });
   });

   // Botón para volver a la lista de tacos
   $(document).on('click', '.back-to-books', function() {
       var $formCard = $(this).closest('.form-card');
       $formCard.find('#details-participations').addClass('d-none');
       $formCard.find('#list-participations').removeClass('d-none');
   });

</script>

@if(isset($designFormats) && count($designFormats) > 0 && auth()->check() && !(auth()->user()->isPanelAccount() && auth()->user()->panel_account_type === 'entity'))
<!-- Modal de Anulación de Participaciones -->
<div class="modal fade" id="modalAnulacionParticipaciones" tabindex="-1" aria-labelledby="modalAnulacionParticipacionesLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0" style="border-radius: 24px; box-shadow: 0 24px 60px rgba(15, 23, 42, 0.22);">
            <div class="modal-header border-0 px-4 pt-4 pb-2">
                <div>
                    <h4 class="modal-title fw-bold text-dark mb-0" id="modalAnulacionParticipacionesLabel">Anulación de Participaciones</h4>
                    <p class="text-muted small mb-0">
                        @if(auth()->user()->isSuperAdmin())
                            Como Super Administrador puedes anular participaciones disponibles, asignadas o vendidas indicando un motivo.
                        @else
                            Puedes anular participaciones disponibles o entregadas a vendedor indicando un motivo (las vendidas solo puede anularlas el Super Administrador).
                        @endif
                    </p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body px-4 py-3">
                <div class="row g-2 align-items-end mb-3">
                    <div class="col-md-5">
                        <label class="form-label fw-semibold small">Set / Reserva</label>
                        <select class="form-select" id="cancelSetId" style="border-radius: 30px;">
                            @foreach($designFormats as $df)
                                @if($df->set)
                                    <option value="{{ $df->set->id }}">
                                        #SP{{ str_pad($df->set->id, 4, '0', STR_PAD_LEFT) }} · {{ $df->set->set_name }} ({{ $df->set->reserve?->lottery?->name ?? 'Sin sorteo' }})
                                    </option>
                                @endif
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label fw-semibold small">Desde Nº</label>
                        <input type="number" min="1" class="form-control" id="cancelDesde" placeholder="Ej. 1" style="border-radius: 30px;">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label fw-semibold small">Hasta Nº</label>
                        <input type="number" min="1" class="form-control" id="cancelHasta" placeholder="Ej. 50" style="border-radius: 30px;">
                    </div>
                    <div class="col-md-3">
                        <button type="button" class="btn btn-dark w-100" id="btnSearchCancelCandidates" style="border-radius: 30px;">
                            <i class="ri-search-line me-1"></i> Buscar
                        </button>
                    </div>
                </div>

                <div id="cancelCandidatesFeedback" class="d-none mb-2"></div>

                <div class="border rounded mb-3" style="max-height: 240px; overflow-y: auto; border-radius: 14px !important;">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light sticky-top">
                            <tr>
                                <th style="width: 36px;" class="text-center">
                                    <input type="checkbox" id="cancelSelectAll" title="Seleccionar todas las anulables">
                                </th>
                                <th>Participación</th>
                                <th>Vendedor</th>
                                <th>Estado</th>
                                <th>Observación</th>
                            </tr>
                        </thead>
                        <tbody id="cancelCandidatesBody">
                            <tr>
                                <td colspan="5" class="text-center text-muted py-4 small">
                                    Selecciona el set y rango (o pulsa Buscar para listar las participaciones).
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="mb-2">
                    <label for="cancelMotivo" class="form-label fw-semibold small">Motivo de la anulación <span class="text-danger">*</span></label>
                    <textarea id="cancelMotivo" class="form-control" rows="2" maxlength="500" placeholder="Ej. Rotura de taco / error de impresión / incidencia..." style="border-radius: 14px;"></textarea>
                </div>
            </div>
            <div class="modal-footer border-0 px-4 pb-4 pt-2 gap-2">
                <button type="button" class="btn btn-dark rounded-pill px-4" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn fw-bold text-dark rounded-pill px-4" id="btnConfirmCancelParticipations"
                        style="background-color: #f59e0b; border-color: #f59e0b;">
                    Anular seleccionadas (<span id="cancelSelectedCount">0</span>)
                </button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    function updateCancelSelectedCount() {
        const count = document.querySelectorAll('.cancel-candidate-checkbox:checked').length;
        const el = document.getElementById('cancelSelectedCount');
        if (el) el.textContent = String(count);
    }

    function loadCancelCandidates() {
        const setId = $('#cancelSetId').val();
        if (!setId) return;

        $('#cancelCandidatesFeedback').addClass('d-none').text('');
        $('#cancelSelectAll').prop('checked', false);
        $('#cancelCandidatesBody').html('<tr><td colspan="5" class="text-center py-3 text-muted small">Cargando participaciones...</td></tr>');

        $.ajax({
            url: '{{ route("participations.cancel.candidates") }}',
            method: 'GET',
            data: {
                set_id: setId,
                desde: $('#cancelDesde').val() || '',
                hasta: $('#cancelHasta').val() || ''
            },
            success: function(res) {
                const items = (res && res.items) ? res.items : [];
                if (items.length === 0) {
                    $('#cancelCandidatesBody').html('<tr><td colspan="5" class="text-center py-4 text-muted small">No se encontraron participaciones con esos filtros.</td></tr>');
                    updateCancelSelectedCount();
                    return;
                }

                let rows = '';
                items.forEach(function(item) {
                    const badgeClass = item.status === 'disponible' ? 'bg-success'
                        : (item.status === 'asignada' ? 'bg-info'
                        : (item.status === 'vendida' ? 'bg-primary'
                        : (item.status === 'anulada' ? 'bg-danger' : 'bg-secondary')));
                    rows += `<tr>
                        <td class="text-center">
                            <input type="checkbox" class="cancel-candidate-checkbox" value="${item.id}" data-status="${item.status}" ${item.can_cancel ? '' : 'disabled'}>
                        </td>
                        <td class="fw-semibold">${item.code}</td>
                        <td>${item.seller}</td>
                        <td><span class="badge ${badgeClass}">${item.status}</span></td>
                        <td class="small text-muted">${item.blocked_reason ? item.blocked_reason : 'Anulable'}</td>
                    </tr>`;
                });
                $('#cancelCandidatesBody').html(rows);
                updateCancelSelectedCount();
            },
            error: function(xhr) {
                const msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Error cargando participaciones.';
                $('#cancelCandidatesBody').html(`<tr><td colspan="5" class="text-center py-3 text-danger small">${msg}</td></tr>`);
            }
        });
    }

    $('#btnSearchCancelCandidates').on('click', loadCancelCandidates);
    $('#cancelSelectAll').on('change', function() {
        const checked = $(this).is(':checked');
        $('.cancel-candidate-checkbox:not(:disabled)').prop('checked', checked);
        updateCancelSelectedCount();
    });
    $(document).on('change', '.cancel-candidate-checkbox', updateCancelSelectedCount);

    $('#btnConfirmCancelParticipations').on('click', function() {
        const ids = [];
        let includesSold = false;
        $('.cancel-candidate-checkbox:checked').each(function() {
            ids.push(parseInt($(this).val(), 10));
            if ($(this).data('status') === 'vendida') includesSold = true;
        });

        const motivo = ($('#cancelMotivo').val() || '').trim();
        const feedback = $('#cancelCandidatesFeedback');
        feedback.addClass('d-none').text('');

        if (ids.length === 0) {
            feedback.removeClass('d-none alert-success').addClass('alert alert-warning small').text('Selecciona al menos una participación anulable.');
            return;
        }
        if (motivo.length < 3) {
            feedback.removeClass('d-none alert-success').addClass('alert alert-warning small').text('Debes indicar el motivo de la anulación.');
            return;
        }

        const confirmText = includesSold
            ? `ATENCIÓN: Vas a anular ${ids.length} participación(es), incluyendo participaciones VENDIDAS. Esta acción es irreversible. ¿Continuar?`
            : `¿Confirmas la anulación de ${ids.length} participación(es)? Esta acción no se puede deshacer.`;
        if (!confirm(confirmText)) return;

        const btn = $(this);
        btn.prop('disabled', true);

        $.ajax({
            url: '{{ route("participations.cancel.store") }}',
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            },
            data: {
                set_id: $('#cancelSetId').val(),
                participation_ids: ids,
                motivo: motivo
            },
            success: function(res) {
                if (res && res.success) {
                    feedback.removeClass('d-none alert-warning alert-danger').addClass('alert alert-success small').text(res.message);
                    setTimeout(() => window.location.reload(), 800);
                } else {
                    btn.prop('disabled', false);
                    feedback.removeClass('d-none alert-success').addClass('alert alert-danger small').text((res && res.message) ? res.message : 'No se pudo completar la anulación.');
                }
            },
            error: function(xhr) {
                btn.prop('disabled', false);
                const msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Error al anular participaciones.';
                feedback.removeClass('d-none alert-success').addClass('alert alert-danger small').text(msg);
            }
        });
    });
});
</script>
@endif

@if(isset($entity) && isset($designFormats) && count($designFormats) > 0 && auth()->check() && (auth()->user()->isSuperAdmin() || auth()->user()->isAdministration()))
@php
    $apunteReserves = collect($designFormats)
        ->map(fn ($df) => $df->set?->reserve)
        ->filter(fn ($r) => $r && $r->lottery)
        ->unique('id')
        ->values();
@endphp
@if($apunteReserves->isNotEmpty())
<div class="modal fade" id="modalApunteEconomicoParticipaciones" tabindex="-1" aria-labelledby="modalApunteEconomicoParticipacionesLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 520px;">
        <div class="modal-content border-0" style="border-radius: 24px; box-shadow: 0 24px 60px rgba(15, 23, 42, 0.22);">
            <div class="modal-header border-0 px-4 pt-4 pb-2">
                <div>
                    <h4 class="modal-title fw-bold text-dark mb-0" id="modalApunteEconomicoParticipacionesLabel">Registrar Apunte Económico</h4>
                    <p class="text-muted small mb-0">
                        Entrega parcial o ingreso anticipado de <strong>{{ $entity->name }}</strong> sin cerrar liquidación.
                    </p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <form id="formApunteEconomicoParticipaciones">
                <div class="modal-body px-4 py-3">
                    <div class="mb-3">
                        <label for="apunteReserveSelect" class="form-label fw-semibold small">Sorteo / Reserva</label>
                        <select id="apunteReserveSelect" class="form-select" style="border-radius: 30px;" required>
                            @foreach($apunteReserves as $res)
                                <option value="{{ $res->id }}" data-lottery-id="{{ $res->lottery_id }}">
                                    {{ $res->lottery->name }} — Números: {{ implode(' - ', $res->reservation_numbers ?? []) }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label for="apunteEntryType" class="form-label fw-semibold small">Tipo de apunte</label>
                            <select id="apunteEntryType" class="form-select" style="border-radius: 30px;" required>
                                <option value="payment" selected>Ingreso (Entidad → Admin)</option>
                                <option value="surplus_refund">Devolución superávit (Admin → Entidad)</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="apuntePaymentMethod" class="form-label fw-semibold small">Forma de pago</label>
                            <select id="apuntePaymentMethod" class="form-select" style="border-radius: 30px;" required>
                                <option value="efectivo">Efectivo</option>
                                <option value="transferencia">Transferencia</option>
                                <option value="bizum">Bizum</option>
                                <option value="otro">Otro</option>
                            </select>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="apunteAmount" class="form-label fw-semibold small">Importe (€) <span class="text-danger">*</span></label>
                        <input type="number" step="0.01" min="0.01" id="apunteAmount" class="form-control" placeholder="Ej. 2000.00" style="border-radius: 30px;" required>
                    </div>

                    <div class="mb-2">
                        <label for="apunteNotes" class="form-label fw-semibold small">Concepto / Observaciones</label>
                        <textarea id="apunteNotes" class="form-control" rows="2" maxlength="1000" placeholder="Ej. Ingreso parcial anticipado de recaudación" style="border-radius: 14px;"></textarea>
                    </div>

                    <div id="apunteFeedback" class="mt-2 d-none"></div>
                </div>
                <div class="modal-footer border-0 px-4 pb-4 pt-2 gap-2">
                    <button type="button" class="btn btn-dark rounded-pill px-4" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" id="btnSubmitApunte" class="btn fw-bold text-dark rounded-pill px-4"
                            style="background-color: #f59e0b; border-color: #f59e0b;">
                        Guardar Apunte
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const form = document.getElementById('formApunteEconomicoParticipaciones');
    if (!form) return;

    form.addEventListener('submit', function(e) {
        e.preventDefault();
        const reserveSel = document.getElementById('apunteReserveSelect');
        const reserveId = reserveSel ? reserveSel.value : '';
        const lotteryId = reserveSel && reserveSel.selectedOptions[0]
            ? reserveSel.selectedOptions[0].getAttribute('data-lottery-id')
            : '';
        const amount = parseFloat(document.getElementById('apunteAmount').value || '0');
        const feedback = document.getElementById('apunteFeedback');
        const btn = document.getElementById('btnSubmitApunte');

        feedback.className = 'mt-2 d-none';
        if (!reserveId || !lotteryId || !(amount > 0)) {
            feedback.className = 'mt-2 alert alert-warning small mb-0';
            feedback.textContent = 'Indica un importe válido mayor que 0.';
            return;
        }

        if (btn.dataset.saving === '1') return;
        btn.dataset.saving = '1';
        btn.disabled = true;
        btn.textContent = 'Guardando...';

        $.ajax({
            url: '{{ route("devolutions.economic-entries.store") }}',
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
            data: {
                entity_id: {{ (int) $entity->id }},
                lottery_id: lotteryId,
                reserve_id: reserveId,
                entry_type: document.getElementById('apunteEntryType').value,
                payment_method: document.getElementById('apuntePaymentMethod').value,
                amount: amount,
                notes: (document.getElementById('apunteNotes').value || '').trim()
            },
            success: function(res) {
                if (res && res.success) {
                    const pdfLink = (res.payment && res.payment.id)
                        ? ` <a href="{{ url('devolutions/economic-entries') }}/${res.payment.id}/pdf" target="_blank" rel="noopener" class="fw-bold text-decoration-underline ms-1">Descargar justificante PDF</a>`
                        : '';
                    feedback.className = 'mt-2 alert alert-success small mb-0';
                    feedback.innerHTML = (res.message || 'Apunte registrado correctamente.') + pdfLink;
                    document.getElementById('apunteAmount').value = '';
                    document.getElementById('apunteNotes').value = '';
                    btn.textContent = 'Guardado';
                } else {
                    feedback.className = 'mt-2 alert alert-danger small mb-0';
                    feedback.textContent = (res && res.message) ? res.message : 'No se pudo registrar el apunte.';
                    btn.dataset.saving = '0';
                    btn.disabled = false;
                    btn.textContent = 'Guardar Apunte';
                }
            },
            error: function(xhr) {
                const msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Error al registrar el apunte.';
                feedback.className = 'mt-2 alert alert-danger small mb-0';
                feedback.textContent = msg;
                btn.dataset.saving = '0';
                btn.disabled = false;
                btn.textContent = 'Guardar Apunte';
            }
        });
    });
});
</script>
@endif
@endif

@endsection