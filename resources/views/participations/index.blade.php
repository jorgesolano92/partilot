@extends('layouts.layout')

@section('title','Participaciones')

@section('content')

<!-- Start Content-->
<div class="container-fluid">
    
    <div class="row">
        <div class="col-12">
            <div class="page-title-box">
            	<div class="page-title-right">
                    <ol class="breadcrumb m-0">
                        <li class="breadcrumb-item"><a href="javascript: void(0);">Participaciones</a></li>
                        <li class="breadcrumb-item active">Añadir</li>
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

            		<h4 class="header-title">

                    	Selección Entidad

                    </h4>

                    <br>

                    <div class="row pl-detail-row">
                    	
                    	<div class="col-md-3 pl-detail-sidebar">
                    		<div class="form-card bs mb-3">

                    			<div class="form-wizard-element active">
                    				
                    				<span>
                    					1
                    				</span>

                    				<img src="{{url('assets/entidad.svg')}}" alt="">

                    				<label>
                    					Selec. Entidad
                    				</label>

                    			</div>
                    			
                    		</div>

                    		{{-- <a href="{{url('participations')}}" style="border-radius: 30px; width: 200px; background-color: #333; color: #fff; padding: 8px; font-weight: bolder; position: absolute; bottom: 16px;" class="btn btn-md btn-light mt-2">
                    						<i style="top: 6px; left: 32%; font-size: 18px; position: absolute;" class="ri-arrow-left-circle-line"></i> <span style="display: block; margin-left: 16px;">Atrás</span></a> --}}
                    	</div>
                    	<div class="col-md-9">
                    		<div class="form-card bs pl-list-card pl-select-entity-card">
                    			<div class="mb-2">
                    				<h4 class="mb-0 mt-1">
                    					Entidad donde realizar la búsqueda
                    				</h4>
                    				<small><i>Selecciona la entidad</i></small>
                    			</div>

                    			<form id="entity-form" action="{{ route('participations.view-entity') }}" method="POST" class="pl-select-entity-form">
                    				@csrf
                    				<div class="pl-list-toolbar mb-2">
                    					<div class="pl-list-filters">
                    						<select class="form-select pl-filter-select" data-pl-filter-col="3" data-placeholder="Provincia" aria-label="Filtrar por provincia">
                    							<option value="">Provincia</option>
                    						</select>
                    						<select class="form-select pl-filter-select" data-pl-filter-col="4" data-placeholder="Localidad" aria-label="Filtrar por localidad">
                    							<option value="">Localidad</option>
                    						</select>
                    						<select class="form-select pl-filter-select" data-pl-filter-col="6" data-placeholder="Estatus" aria-label="Filtrar por estatus">
                    							<option value="">Estatus</option>
                    						</select>
                    						<div class="pl-list-search-wrap">
                    							<i class="ri-search-line"></i>
                    							<input type="search" class="form-control pl-list-search" data-pl-search placeholder="Búsqueda" aria-label="Buscar entidad">
                    						</div>
                    					</div>
                    				</div>

                    				<div class="pl-table-wrap">
                    					<table id="example2" class="table pl-table w-100">
                    						<thead>
                    							<tr>
                    								<th class="pl-col-check no-sort"></th>
                    								<th>ID</th>
                    								<th>Nombre Entidad</th>
                    								<th>Provincia</th>
                    								<th>Localidad</th>
                    								<th>Administración</th>
                    								<th>Estado</th>
                    							</tr>
                    						</thead>
                    						<tbody>
                    							@foreach($entities as $entity)
                    							@php
                    								$isActive = $entity->status == 1;
                    								$pillClass = $entity->status == 1 ? 'is-active' : ($entity->status == 0 ? 'is-blocked' : 'is-pending');
                    							@endphp
                    							<tr class="selectable-row {{ $isActive ? '' : 'entity-inactive' }}" style="cursor: {{ $isActive ? 'pointer' : 'not-allowed' }};" data-entity-status="{{ $entity->status }}">
                    								<td class="pl-col-check" onclick="event.stopPropagation();">
                    									<input class="form-check-input" type="radio" name="entity_id" value="{{$entity->id}}" id="entity_{{$entity->id}}" {{ $isActive ? '' : 'disabled' }} {{ $isActive ? 'required' : '' }} aria-label="Seleccionar {{$entity->name}}">
                    								</td>
                    								<td><span class="pl-id-link">#EN{{str_pad($entity->id, 4, '0', STR_PAD_LEFT)}}</span></td>
                    								<td>{{$entity->name}}</td>
                    								<td>{{$entity->province ?? 'Sin provincia'}}</td>
                    								<td>{{$entity->city ?? 'Sin localidad'}}</td>
                    								<td>{{$entity->administration ? $entity->administration->name : 'Sin administración'}}</td>
                    								<td>
                    									<span class="pl-status-pill {{ $pillClass }}">
                    										{{ $entity->status_text }}
                    									</span>
                    								</td>
                    							</tr>
                    							@endforeach
                    						</tbody>
                    					</table>
                    				</div>

                    				<div class="pl-table-footer mt-2"></div>
                    			</form>

                    			<div class="row mt-2 pt-2 border-top">
                    				<div class="col-12 text-end">
                    					<button type="submit" form="entity-form" class="pl-btn-pill-brand" style="min-width: 170px; height: 40px;">
                    						Siguiente <i class="ri-arrow-right-circle-line"></i>
                    					</button>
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

@endsection

@section('scripts')

<script>

function initDatatable() 
  {
    $("#example2").DataTable({

      "select":{style:"single"},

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

  initPartilotTable({
    table: '#example2',
    pageLength: 25
  });

  // Hacer las filas clickeables para seleccionar el radio button (solo entidades activas)
  $(document).on('click', '#example2 tbody tr.selectable-row', function(e) {
    if ($(this).hasClass('entity-inactive')) return;
    if ($(e.target).is('input[type="radio"]') || $(e.target).is('label') || $(e.target).closest('label').length) {
      return;
    }
    $(this).find('input[type="radio"]').prop('checked', true).trigger('change');
  });

  // Mantener el color cuando está seleccionado
  $(document).on('change', '#example2 tbody tr.selectable-row input[type="radio"]', function() {
    $('#example2 tbody tr.selectable-row').removeClass('is-selected-row');
    if ($(this).is(':checked')) {
      $(this).closest('tr').addClass('is-selected-row');
    }
  });

</script>

@endsection