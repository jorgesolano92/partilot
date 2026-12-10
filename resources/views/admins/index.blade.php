@extends('layouts.layout')

@section('title','Administraciones')

@section('content')

<!-- Start Content-->
<div class="container-fluid pl-list-page">
    
    <div class="row">
        <div class="col-12">
            <div class="page-title-box">
            	<div class="page-title-right">
                    <ol class="breadcrumb m-0">
                        <li class="breadcrumb-item active">Administraciones</li>
                    </ol>
                </div>
                <h4 class="page-title">Administraciones</h4>
            </div>
        </div>
    </div>

    <div class="row pl-list-row">
        <div class="col-12">
            <div class="card pl-list-card">
                <div class="card-body">

                    @php
                        $administrations = App\Models\Administration::forUser(auth()->user())
                            ->with(['manager'])
                            ->orderBy('created_at', 'desc')
                            ->get();
                    @endphp

                	<div class="pl-list-body {{count($administrations) ? '' : 'd-none'}}">
	                    <div class="pl-list-toolbar">
	                    	<div class="pl-list-filters">
	                    		<select class="form-select pl-filter-select" data-pl-filter-col="4" data-placeholder="Provincia" aria-label="Filtrar por provincia">
	                    			<option value="">Provincia</option>
	                    		</select>
	                    		<select class="form-select pl-filter-select" data-pl-filter-col="5" data-placeholder="Localidad" aria-label="Filtrar por localidad">
	                    			<option value="">Localidad</option>
	                    		</select>
	                    		<select class="form-select pl-filter-select" data-pl-filter-col="9" data-placeholder="Estatus" aria-label="Filtrar por estatus">
	                    			<option value="">Estatus</option>
	                    		</select>
	                    		<div class="pl-list-search-wrap">
	                    			<i class="ri-search-line"></i>
	                    			<input type="search" class="form-control pl-list-search" data-pl-search placeholder="Búsqueda" aria-label="Buscar administraciones">
	                    		</div>
	                    	</div>

	                    	<div class="pl-list-actions">
	                    		<a href="{{url('administrations/add')}}" class="btn pl-add-btn"><i class="ri-add-line"></i> Añadir</a>
	                    		<button type="button" class="pl-bulk-delete-btn d-none" title="Eliminar seleccionados" aria-label="Eliminar administraciones seleccionadas"><i class="ri-delete-bin-6-line"></i></button>
	                    	</div>
	                    </div>

	                    <div class="pl-table-wrap">
		                    <table id="example2" class="table pl-table nowrap w-100 selectable-rows">
		                        <thead>
		                            <tr>
		                                <th class="pl-col-check no-sort"><input type="checkbox" class="form-check-input pl-check-all" aria-label="Seleccionar todas"></th>
		                                <th>Orden ID</th>
		                                <th>Administración</th>
		                                <th>Nº Receptor</th>
		                                <th>Provincia</th>
		                                <th>Localidad</th>
		                                <th>Gestor</th>
		                                <th>Teléfono</th>
		                                <th>Email</th>
		                                <th>Status</th>
		                                <th class="no-sort text-end"></th>
		                            </tr>
		                        </thead>
		                    
		                        <tbody>
	                                @foreach ($administrations as $admins)
		                            <tr class="row-clickable" data-href="{{url('administrations/view',$admins->id)}}" style="cursor: pointer;">
		                                <td class="pl-col-check no-click" onclick="event.stopPropagation();"><input type="checkbox" class="form-check-input pl-row-check" value="{{ $admins->id }}" aria-label="Seleccionar {{ $admins->name }}"></td>
		                                <td><a class="pl-id-link" href="{{url('administrations/view',$admins->id)}}">#AD{{ str_pad($admins->id, 5,0, STR_PAD_LEFT) }}</a></td>
		                                <td>{{$admins->name}}</td>
		                                <td>{{$admins->receiving}}</td>
		                                <td>{{$admins->province}}</td>
		                                <td>{{$admins->city}}</td>
	                                    <td>
	                                        @if($admins->manager?->hasContactData())
	                                            {{ $admins->manager->resolvedContactFullName() }}
	                                        @else
	                                            <span class="text-muted">Sin gestor principal</span>
	                                        @endif
	                                    </td>
		                                <td>{{$admins->phone}}</td>
		                                <td>{{$admins->email}}</td>
		                                <td>
	                                        @php
	                                            $statusValue = $admins->status;
	                                            if ($statusValue === null || $statusValue === -1) {
	                                                $statusText = 'Pendiente';
	                                                $statusClass = 'is-pending';
	                                            } elseif ((int) $statusValue === 1) {
	                                                $statusText = 'Activo';
	                                                $statusClass = 'is-active';
	                                            } elseif ((int) $statusValue === 3) {
	                                                $statusText = 'Bloqueado';
	                                                $statusClass = 'is-blocked';
	                                            } else {
	                                                $statusText = 'Inactivo';
	                                                $statusClass = 'is-inactive';
	                                            }
	                                        @endphp
	                                        <span class="pl-status-pill {{ $statusClass }}">{{ $statusText }}</span>
	                                    </td>
		                                <td class="no-click text-end" style="cursor: default;">
		                                	<div class="pl-row-actions">
			                                	<a href="{{ route('entities.index', ['administration_id' => $admins->id]) }}" class="pl-row-action-btn" title="Ver entidades de esta administración" onclick="event.stopPropagation();"><img src="{{url('icons_/entidades.svg')}}" alt=""></a>
			                                	<a href="{{ route('lotteries.index', ['administration_id' => $admins->id]) }}" class="pl-row-action-btn" title="Ver sorteos de esta administración" onclick="event.stopPropagation();"><img src="{{url('icons_/sorteos.svg')}}" alt=""></a>
			                                	<a href="{{ route('reserves.index', ['administration_id' => $admins->id]) }}" class="pl-row-action-btn" title="Ver reservas de esta administración" onclick="event.stopPropagation();"><img src="{{url('icons_/reservas.svg')}}" alt=""></a>
			                                	<a href="{{ route('sets.index', ['administration_id' => $admins->id]) }}" class="pl-row-action-btn" title="Ver sets de esta administración" onclick="event.stopPropagation();"><img src="{{url('icons_/participaciones.svg')}}" alt=""></a>
			                                	<button type="button" class="pl-row-delete-btn delete-btn" data-id="{{$admins->id}}" data-name="{{$admins->name}}" title="Eliminar administración"><i class="ri-delete-bin-6-line"></i></button>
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

                    <div class="{{count($administrations) ? 'd-none' : ''}}">
                        
                        <div class="d-flex align-items-center gap-1">
                        	
                        	<div class="empty-tables">

                        		<div>
                        			<img src="{{url('icons_/administraciones.svg')}}" alt="" width="80px">
                        		</div>

                        		<h3 class="mb-0">No hay Administraciones</h3>

                        		<small>Añade Administraciones</small>

                        		<br>

                        		<a href="{{url('administrations/add')}}" style="border-radius: 30px; width: 150px;" class="btn btn-md btn-dark mt-2"><i style="position: relative; top: 2px;" class="ri-add-line"></i> Añadir</a>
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
	// Limpiar datos de formulario de administración al entrar al index
	localStorage.removeItem('administration_form_data');
	
  initPartilotTable({
    table: '#example2',
    pageLength: 30,
    bulkDeleteType: 'administration',
    onBulkDelete: function (items) {
      openAdministrationDeleteFlow(items);
    }
  });
  
  // Hacer las filas clickeables (excepto la última columna de acciones)
  $(document).on('click', '#example2 tbody tr.row-clickable', function(e) {
    // No activar si se hace clic en la última columna o en sus elementos
    if ($(e.target).closest('td.no-click').length || $(e.target).closest('td.no-click').length) {
      return;
    }
    
    // No activar si se hace clic directamente en un enlace o botón
    if ($(e.target).is('a') || $(e.target).is('button') || $(e.target).closest('a').length || $(e.target).closest('button').length) {
      return;
    }
    
    // Redirigir a la URL de la fila
    var href = $(this).data('href');
    if (href) {
      window.location.href = href;
    }
  });
  
  // Agregar efecto hover visual
  $(document).on('mouseenter', '#example2 tbody tr.row-clickable', function() {
    $(this).css('background-color', '#f8f9fa');
  }).on('mouseleave', '#example2 tbody tr.row-clickable', function() {
    $(this).css('background-color', '');
  });

  function openAdministrationDeleteFlow(items) {
    if (!items || !items.length) return;

    var checks = items.map(function (item) {
      return $.ajax({ url: '/api/check-delete/administration/' + item.id, method: 'GET' });
    });

    $.when.apply($, checks).done(function () {
      var responses = items.length === 1
        ? [arguments[0]]
        : Array.prototype.slice.call(arguments).map(function (r) { return r[0]; });

      var blockedSections = [];
      responses.forEach(function (res, idx) {
        if (!res || !res.can_delete) {
          var adminName = items[idx].name || ('#' + items[idx].id);
          var blockers = (res && Array.isArray(res.blockers) && res.blockers.length)
            ? res.blockers
            : [{ title: 'Requisitos pendientes', detail: (res && res.message) ? res.message : 'No cumple las condiciones para eliminarse.' }];
          blockedSections.push({ name: adminName, blockers: blockers });
        }
      });

      var $modal = $('#delete-modal');
      var $title = $('#deleteModalLabel');
      var $confirmArea = $('#delete-confirm-area');
      var $blockedArea = $('#delete-blocked-area');
      var $blockedList = $('#delete-blocked-list');
      var $cancelBtn = $('#delete-cancel-btn');
      var $confirmBtn = $('#confirm-delete');

      $blockedList.empty();
      $('#delete-warning').addClass('d-none');

      if (blockedSections.length > 0) {
        $title.text('No se puede eliminar');
        $confirmArea.addClass('d-none');
        $blockedArea.removeClass('d-none');
        $confirmBtn.addClass('d-none').removeData('ids').removeData('id');
        $cancelBtn.text('Entendido').removeClass('btn-secondary').addClass('btn-dark');

        blockedSections.forEach(function (entry) {
          var $group = $('<div class="mb-2"></div>');
          if (items.length > 1) {
            $group.append($('<div class="fw-semibold text-dark mb-1"></div>').text(entry.name));
          } else {
            $('#delete-blocked-name').text(entry.name);
          }
          var $ul = $('<ul class="mb-0 ps-3 small text-muted"></ul>');
          entry.blockers.forEach(function (b) {
            var $li = $('<li class="mb-1"></li>');
            $li.append($('<strong class="text-dark"></strong>').text(b.title + ': '));
            $li.append($('<span></span>').text(b.detail));
            $ul.append($li);
          });
          $group.append($ul);
          $blockedList.append($group);
        });

        if (items.length > 1) {
          $('#delete-blocked-name').text(blockedSections.length + ' de ' + items.length + ' administraciones seleccionadas');
        }
      } else {
        $title.text('Confirmar eliminación definitiva');
        $blockedArea.addClass('d-none');
        $confirmArea.removeClass('d-none');
        $cancelBtn.text('Cancelar').removeClass('btn-dark').addClass('btn-secondary');
        $confirmBtn.removeClass('d-none').text('Aceptar y eliminar');

        if (items.length === 1) {
          $('#delete-confirm-text').html(
            'La administración <strong>' + $('<div>').text(items[0].name).html() + '</strong> cumple todos los requisitos para eliminarse. Esta acción es irreversible y eliminará también su cuenta de acceso al panel. ¿Deseas continuar?'
          );
          $confirmBtn.removeData('ids').data('id', items[0].id).data('type', 'administration');
        } else {
          $('#delete-confirm-text').html(
            'Las <strong>' + items.length + ' administraciones</strong> seleccionadas cumplen todos los requisitos para eliminarse. Esta acción es irreversible y eliminará también sus cuentas de acceso al panel. ¿Deseas continuar?'
          );
          $confirmBtn.removeData('id').data('ids', items.map(function (i) { return i.id; })).data('type', 'administration');
        }
      }

      $modal.modal('show');
    }).fail(function () {
      alert('No se pudieron verificar las condiciones de eliminación.');
    });
  }

  // Eliminar administración individual
  $('.delete-btn').on('click', function(e) {
    e.stopPropagation();
    openAdministrationDeleteFlow([{
      id: $(this).data('id'),
      name: $(this).data('name')
    }]);
  });

</script>

<!-- Modal personalizado de verificación y confirmación de eliminación -->
<div class="modal fade" id="delete-modal" tabindex="-1" aria-labelledby="deleteModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header border-bottom-0 pb-1">
        <h5 class="modal-title fw-bold" id="deleteModalLabel">Confirmar eliminación</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
      </div>
      <div class="modal-body pt-2">
        <div id="delete-blocked-area" class="d-none">
          <div class="alert alert-danger mb-3 py-2 px-3">
            <strong>Eliminación bloqueada:</strong> <span id="delete-blocked-name" class="fw-semibold"></span> no cumple los requisitos para eliminarse de forma segura.
          </div>
          <p class="small text-muted mb-2">Apartados que impiden la eliminación:</p>
          <div id="delete-blocked-list"></div>
        </div>

        <div id="delete-confirm-area" class="d-none">
          <p id="delete-confirm-text" class="mb-2"></p>
          <div id="delete-warning" class="alert alert-warning d-none mb-0" role="alert">
            <strong>Advertencia:</strong> <span id="delete-message"></span>
          </div>
        </div>
      </div>
      <div class="modal-footer border-top-0 pt-0">
        <button type="button" class="btn btn-secondary rounded-pill px-3" id="delete-cancel-btn" data-bs-dismiss="modal">Cancelar</button>
        <button type="button" class="btn btn-danger rounded-pill px-3" id="confirm-delete">Aceptar y eliminar</button>
      </div>
    </div>
  </div>
</div>

<script>
$('#confirm-delete').on('click', function() {
  var ids = $(this).data('ids');
  var id = $(this).data('id');
  var type = $(this).data('type');
  if (Array.isArray(ids) && ids.length) {
    return;
  }
  if (!id || !type) return;
  deleteItem(type, id);
});

function deleteItem(type, id) {
  $.ajax({
    url: '/api/delete/' + type + '/' + id,
    method: 'DELETE',
    headers: {
      'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
    },
    success: function() {
      $('#delete-modal').modal('hide');
      location.reload();
    },
    error: function(xhr) {
      var msg = (xhr.responseJSON && xhr.responseJSON.message)
        ? xhr.responseJSON.message
        : 'Error al eliminar la administración.';
      $('#delete-message').text(msg);
      $('#delete-warning').removeClass('d-none');
    }
  });
}
</script>

@if(session('administration_created_modal'))
@php
  $acm = session('administration_created_modal');
@endphp
<div class="modal fade" id="administrationCreatedModal" tabindex="-1" aria-labelledby="administrationCreatedModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered" style="max-width: 460px;">
    <div class="modal-content border-0 text-center" style="border-radius: 26px; box-shadow: 0 24px 60px rgba(15, 23, 42, 0.22); padding: 12px 16px;">
      <div class="modal-body px-4 py-4">
        <h3 class="fw-bold text-dark mb-3" id="administrationCreatedModalLabel" style="font-size: 26px; line-height: 1.2;">Administración<br>creada con éxito</h3>
        <p class="text-dark mb-3" style="font-size: 15.5px; line-height: 1.55;">
          La nueva Administración de Lotería<br>
          <strong>{{ $acm['administration_name'] }}</strong><br>
          se ha dado de alta en el sistema correctamente.
        </p>
        <p class="text-dark mb-4" style="font-size: 15.5px; line-height: 1.55;">
          Se le han enviado las credenciales de acceso a <strong>{{ $acm['email'] }}</strong>
        </p>
        <button type="button" data-bs-dismiss="modal"
                class="btn fw-bold text-dark px-5 py-2"
                style="background-color: #f59e0b; border-color: #f59e0b; border-radius: 30px; min-width: 220px; font-size: 15px;">
          Aceptar
        </button>
      </div>
    </div>
  </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function() {
  const el = document.getElementById('administrationCreatedModal');
  if (el) new bootstrap.Modal(el).show();
});
</script>
@endif

@endsection