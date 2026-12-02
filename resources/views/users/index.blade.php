@extends('layouts.layout')

@section('title','Usuarios')

@section('content')

<!-- Start Content-->
<div class="container-fluid pl-list-page">
    
    <div class="row">
        <div class="col-12">
            <div class="page-title-box">
                <div class="page-title-right">
                    <ol class="breadcrumb m-0">
                        <li class="breadcrumb-item active">Usuarios</li>
                    </ol>
                </div>
                <h4 class="page-title">Usuarios</h4>
            </div>
        </div>
    </div>     

    <div class="row pl-list-row">
        <div class="col-12">
            <div class="card pl-list-card">
                <div class="card-body">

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

                    <div class="pl-list-body {{ count($users ?? []) > 0 ? '' : 'd-none' }}">
                        <div class="pl-list-toolbar">
                            <div class="pl-list-filters">
                                <select class="form-select pl-filter-select" data-pl-filter-col="6" data-placeholder="Estado" aria-label="Filtrar por estado">
                                    <option value="">Estado</option>
                                </select>
                                <div class="pl-list-search-wrap">
                                    <i class="ri-search-line"></i>
                                    <input type="search" class="form-control pl-list-search" data-pl-search placeholder="Búsqueda" aria-label="Buscar usuarios">
                                </div>
                            </div>

                            <div class="pl-list-actions">
                                <a href="{{ route('users.create') }}" class="btn pl-add-btn"><i class="ri-add-line"></i> Añadir</a>
                                <button type="button" class="pl-bulk-delete-btn d-none" title="Eliminar seleccionados" aria-label="Eliminar usuarios seleccionados"><i class="ri-delete-bin-6-line"></i></button>
                            </div>
                        </div>

                        <div class="pl-table-wrap">
                            <table id="example2" class="table pl-table nowrap w-100">
                                <thead>
                                    <tr>
                                        <th class="pl-col-check no-sort"><input type="checkbox" class="form-check-input pl-check-all" aria-label="Seleccionar todos"></th>
                                        <th>Order ID</th>
                                        <th>Usuario</th>
                                        <th>Email</th>
                                        <th>Teléfono</th>
                                        <th>Importe Pend.</th>
                                        <th>Estado</th>
                                        <th class="no-sort text-end"></th>
                                    </tr>
                                </thead>
                            
                                <tbody>
                                    @if(isset($users))
                                        @foreach($users as $user)
                                        <tr class="row-clickable" data-href="{{ route('users.show', $user->id) }}" style="cursor: pointer;">
                                            <td class="pl-col-check no-click" onclick="event.stopPropagation();"><input type="checkbox" class="form-check-input pl-row-check" value="{{ $user->id }}" aria-label="Seleccionar usuario"></td>
                                            <td><a href="{{ route('users.show', $user->id) }}" class="pl-id-link">#US{{ str_pad($user->id, 4, '0', STR_PAD_LEFT) }}</a></td>
                                            <td>{{ $user->name ?? 'N/A' }} {{ $user->last_name ?? '' }} {{ $user->last_name2 ?? '' }}</td>
                                            <td>{{ $user->email ?? 'N/A' }}</td>
                                            <td>{{ $user->phone ?? 'N/A' }}</td>
                                            <td>0,00€</td>
                                            <td>
                                                <span class="pl-status-pill {{ $user->status ? 'is-active' : 'is-inactive' }}">
                                                    {{ $user->status ? 'Activo' : 'Inactivo' }}
                                                </span>
                                            </td>
                                            <td class="no-click text-end" style="cursor: default;">
                                                <div class="pl-row-actions">
                                                    <a href="{{ route('users.show', $user->id) }}" class="pl-row-action-btn" title="Ver" onclick="event.stopPropagation();"><img src="{{url('assets/form-groups/eye.svg')}}" alt=""></a>
                                                    <a href="{{ route('users.edit', $user->id) }}" class="pl-row-action-btn" title="Editar" onclick="event.stopPropagation();"><img src="{{url('assets/form-groups/edit.svg')}}" alt=""></a>
                                                    <button type="button" class="pl-row-delete-btn delete-btn" data-id="{{$user->id}}" data-name="{{$user->name}}" title="Eliminar"><i class="ri-delete-bin-6-line"></i></button>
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

                    <div class="{{ count($users ?? []) > 0 ? 'd-none' : '' }}">
                        <div class="d-flex align-items-center gap-1">

                            
                            <div class="empty-tables">

                                <div>
                                    <img src="{{url('icons_/usuarios.svg')}}" alt="" width="80px">
                                </div>

                                <h3 class="mb-0">No hay Usuarios</h3>

                                <small>Añade Usuarios</small>

                                <br>

                                <a href="{{ route('users.create') }}" style="border-radius: 30px; width: 150px;" class="btn btn-md btn-dark mt-2"><i style="position: relative; top: 2px;" class="ri-add-line"></i> Añadir</a>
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
    
  initPartilotTable({
    table: '#example2',
    pageLength: 30,
    bulkDeleteType: 'user'
  });

  // Hacer las filas clickeables (excepto la columna de acciones)
  $(document).on('click', '#example2 tbody tr.row-clickable', function(e) {
    if ($(e.target).closest('td.no-click').length) return;
    if ($(e.target).is('a') || $(e.target).is('button') || $(e.target).closest('a').length || $(e.target).closest('button').length) return;
    var href = $(this).data('href');
    if (href) window.location.href = href;
  });

  // Eliminar usuario
  $('.delete-btn').on('click', function(e) {
    e.stopPropagation();
    var id = $(this).data('id');
    var name = $(this).data('name');
    $('#delete-warning').addClass('d-none');
    $('#delete-message').text('');
    $('#delete-modal').modal('show');
    $('#delete-item-name').text(name);
    $('#confirm-delete').removeData('ids').data('id', id).data('type', 'user');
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

// Filas clickables: ir a ficha al hacer clic en la fila (no en botones/links de acciones)
$(document).on('click', '#example2 tbody tr.row-clickable', function(e) {
  if ($(e.target).closest('button, .btn, a[href*="edit"]').length) return;
  var href = $(this).data('href');
  if (href) window.location.href = href;
});
</script>

@endsection