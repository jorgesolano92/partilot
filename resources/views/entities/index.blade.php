@extends('layouts.layout')

@section('title','Entidades')

@section('content')

<!-- Start Content-->
<div class="container-fluid pl-list-page">
    
    <div class="row">
        <div class="col-12">
            <div class="page-title-box">
                <div class="page-title-right">
                    <ol class="breadcrumb m-0">
                        <li class="breadcrumb-item active">Entidades</li>
                    </ol>
                </div>
                <h4 class="page-title">Entidades</h4>
            </div>
        </div>
    </div>     

    <div class="row pl-list-row">
        <div class="col-12">
            <div class="card pl-list-card">
                <div class="card-body">

                    @include('partials.administration-list-filter-banner', [
                        'filterAdministration' => $filterAdministration ?? null,
                        'clearFilterUrl' => route('entities.index'),
                    ])

                    @if($entities->count() > 0)
                        @php $entityStatusColIdx = empty($hideAdministrationColumn) ? 9 : 8; @endphp
                        <div class="pl-list-body">
                            <div class="pl-list-toolbar">
                                <div class="pl-list-filters">
                                    <select class="form-select pl-filter-select" data-pl-filter-col="3" data-placeholder="Provincia" aria-label="Filtrar por provincia">
                                        <option value="">Provincia</option>
                                    </select>
                                    <select class="form-select pl-filter-select" data-pl-filter-col="4" data-placeholder="Localidad" aria-label="Filtrar por localidad">
                                        <option value="">Localidad</option>
                                    </select>
                                    <select class="form-select pl-filter-select" data-pl-filter-col="{{ $entityStatusColIdx }}" data-placeholder="Estatus" aria-label="Filtrar por estatus">
                                        <option value="">Estatus</option>
                                    </select>
                                    <div class="pl-list-search-wrap">
                                        <i class="ri-search-line"></i>
                                        <input type="search" class="form-control pl-list-search" data-pl-search placeholder="Búsqueda" aria-label="Buscar entidades">
                                    </div>
                                </div>

                                @if($canAddEntity ?? true)
                                <div class="pl-list-actions">
                                    <a href="{{ url('entities/add?reset=1') }}" class="btn pl-add-btn"><i class="ri-add-line"></i> Añadir</a>
                                    <button type="button" class="pl-bulk-delete-btn d-none" title="Eliminar seleccionados" aria-label="Eliminar entidades seleccionadas"><i class="ri-delete-bin-6-line"></i></button>
                                </div>
                                @endif
                            </div>

                            <div class="pl-table-wrap">
                                <table id="example2" class="table pl-table nowrap w-100">
                                    <thead>
                                        <tr>
                                            <th class="pl-col-check no-sort"><input type="checkbox" class="form-check-input pl-check-all" aria-label="Seleccionar todas"></th>
                                            <th>Código</th>
                                            <th>Entidad</th>
                                            <th>Provincia</th>
                                            <th>Localidad</th>
                                            <th>Gestor</th>
                                            <th>Teléfono</th>
                                            <th>Email</th>
                                            @if(empty($hideAdministrationColumn))
                                            <th>Administración</th>
                                            @endif
                                            <th>Estado</th>
                                            <th class="no-sort text-end"></th>
                                        </tr>
                                    </thead>
                                
                                    <tbody>
                                        @foreach($entities as $entity)
                                        <tr class="row-clickable" data-href="{{url('entities/view', $entity->id)}}" style="cursor: pointer;">
                                            <td class="pl-col-check no-click" onclick="event.stopPropagation();"><input type="checkbox" class="form-check-input pl-row-check" value="{{ $entity->id }}" aria-label="Seleccionar {{ $entity->name }}"></td>
                                            <td><a class="pl-id-link" href="{{url('entities/view', $entity->id)}}">#EN{{str_pad($entity->id, 4, '0', STR_PAD_LEFT)}}</a></td>
                                            <td>{{$entity->name ?? 'Sin nombre'}}</td>
                                            <td>{{$entity->province ?? 'Sin provincia'}}</td>
                                            <td>{{$entity->city ?? 'Sin localidad'}}</td>
                                            <td>
                                                @if($entity->manager?->user)
                                                    {{ trim($entity->manager->user->name.' '.$entity->manager->user->last_name) }}
                                                @else
                                                    <span class="text-muted">Sin gestor principal</span>
                                                @endif
                                            </td>
                                            <td>{{$entity->phone ?? 'Sin teléfono'}}</td>
                                            <td>{{$entity->email ?? 'Sin email'}}</td>
                                            @if(empty($hideAdministrationColumn))
                                            <td>{{$entity->administration ? $entity->administration->name : 'Sin administración'}}</td>
                                            @endif
                                            <td>
                                                @php
                                                    $statusValue = $entity->status;
                                                    if ($statusValue === null || $statusValue === -1) {
                                                        $statusText = 'Pendiente';
                                                        $statusClass = 'is-pending';
                                                    } elseif ($statusValue == 1) {
                                                        $statusText = 'Activo';
                                                        $statusClass = 'is-active';
                                                    } else {
                                                        $statusText = 'Inactivo';
                                                        $statusClass = 'is-inactive';
                                                    }
                                                @endphp
                                                <span class="pl-status-pill {{ $statusClass }}">{{ $statusText }}</span>
                                            </td>
                                            <td class="no-click text-end" style="cursor: default;">
                                                <div class="pl-row-actions">
                                                    <a class="pl-row-action-btn" title="Ver entidad" href="{{url('entities/view', $entity->id)}}" onclick="event.stopPropagation();"><img src="{{url('icons_/persons.svg')}}" alt=""></a>
                                                    <a class="pl-row-action-btn" title="Diseños" href="{{ route('design.index', ['entity_id' => $entity->id]) }}" onclick="event.stopPropagation();"><img src="{{url('icons_/design.svg')}}" alt=""></a>
                                                    <a class="pl-row-action-btn" title="Reservas" href="{{ route('reserves.index', ['entity_id' => $entity->id]) }}" onclick="event.stopPropagation();"><img src="{{url('icons_/reservas.svg')}}" alt=""></a>
                                                    <a class="pl-row-action-btn" title="Participaciones" href="{{ route('sets.index', ['entity_id' => $entity->id]) }}" onclick="event.stopPropagation();"><img src="{{url('icons_/participations.svg')}}" alt=""></a>
                                                    <a class="pl-row-action-btn" title="Devoluciones" href="{{ route('devolutions.index', ['entity_id' => $entity->id]) }}" onclick="event.stopPropagation();"><img src="{{url('icons_/returns.svg')}}" alt=""></a>
                                                    @if($canAddEntity ?? true)
                                                    <button type="button" class="pl-row-delete-btn delete-btn" title="Eliminar entidad" data-id="{{$entity->id}}" data-name="{{$entity->name}}"><i class="ri-delete-bin-6-line"></i></button>
                                                    @endif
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
                    @else
                        <div class="d-flex align-items-center gap-1">
                            
                            <div class="empty-tables">

                                <div>
                                    <img src="{{url('icons_/entidades.svg')}}" alt="" width="80px">
                                </div>

                                <h3 class="mb-0">No hay Entidades</h3>

                                <small>Añade Entidades</small>

                                <br>

                                @if($canAddEntity ?? true)
                                <a href="{{ url('entities/add?reset=1') }}" style="border-radius: 30px; width: 150px;" class="btn btn-md btn-dark mt-2"><i style="position: relative; top: 2px;" class="ri-add-line"></i> Añadir</a>
                                @endif
                            </div>

                        </div>
                    @endif
                    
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
    pageLength: 30,
    bulkDeleteType: 'entity'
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

  // Eliminar entidad
  $('.delete-btn').on('click', function(e) {
    e.stopPropagation(); // Evitar que se active el clic de la fila
    var id = $(this).data('id');
    var name = $(this).data('name');
    $('#delete-warning').addClass('d-none');
    $('#delete-message').text('');
    $('#delete-modal').modal('show');
    $('#delete-item-name').text(name);
    $('#confirm-delete').removeData('ids').data('id', id).data('type', 'entity');
  });

</script>

<!-- Modal de confirmación de eliminación -->
<div class="modal fade" id="delete-modal" tabindex="-1" aria-labelledby="deleteModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="deleteModalLabel">Confirmar eliminación</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <p>¿Estás seguro de que quieres eliminar <strong id="delete-item-name"></strong>?</p>
        <div id="delete-warning" class="alert alert-warning d-none" role="alert">
          <strong>Advertencia:</strong> <span id="delete-message"></span>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
        <button type="button" class="btn btn-danger" id="confirm-delete">Eliminar</button>
      </div>
    </div>
  </div>
</div>

<script>
$('#confirm-delete').on('click', function() {
  var id = $(this).data('id');
  var type = $(this).data('type');
  // Llamar a la función de verificación y eliminación
  checkAndDelete(type, id);
});

function checkAndDelete(type, id) {
  $.ajax({
    url: '/api/check-delete/' + type + '/' + id,
    method: 'GET',
    success: function(response) {
      if (response.can_delete) {
        // Proceder a eliminar
        deleteItem(type, id);
      } else {
        // Mostrar mensaje de advertencia
        $('#delete-message').text(response.message);
        $('#delete-warning').removeClass('d-none');
      }
    },
    error: function() {
      alert('Error al verificar eliminación.');
    }
  });
}

function deleteItem(type, id) {
  $.ajax({
    url: '/api/delete/' + type + '/' + id,
    method: 'DELETE',
    headers: {
      'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
    },
    success: function(response) {
      $('#delete-modal').modal('hide');
      location.reload(); // Recargar la página
    },
    error: function() {
      alert('Error al eliminar el elemento.');
    }
  });
}
</script>

@if(session('entity_created_modal'))
@php
  $ecm = session('entity_created_modal');
@endphp
<div class="modal fade" id="entityCreatedModal" tabindex="-1" aria-labelledby="entityCreatedModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered" style="max-width: 460px;">
    <div class="modal-content border-0 text-center" style="border-radius: 26px; box-shadow: 0 24px 60px rgba(15, 23, 42, 0.22); padding: 12px 16px;">
      <div class="modal-body px-4 py-4">
        <h3 class="fw-bold text-dark mb-3" id="entityCreatedModalLabel" style="font-size: 26px; line-height: 1.2;">Entidad<br>creada con éxito</h3>
        <p class="text-dark mb-3" style="font-size: 15.5px; line-height: 1.55;">
          La Entidad <strong>{{ $ecm['entity_name'] }}</strong><br>
          ha sido dada de alta con éxito.<br>
          Se ha enviado una invitación al usuario <strong>{{ $ecm['manager_email'] }}</strong><br>
          para que acepte el rol de gestor.
        </p>
        <p class="text-dark mb-4" style="font-size: 15px; line-height: 1.5;">
          Recibirá la confirmación en cuanto el usuario complete la aceptación.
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
  const el = document.getElementById('entityCreatedModal');
  if (el) new bootstrap.Modal(el).show();
});
</script>
@endif

@endsection