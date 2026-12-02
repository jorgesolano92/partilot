@extends('layouts.layout')

@section('title','Tipos de Sorteo')

@section('content')

<!-- Start Content-->
<div class="container-fluid pl-list-page">
    
    <div class="row">
        <div class="col-12">
            <div class="page-title-box">
                <div class="page-title-right">
                    <ol class="breadcrumb m-0">
                        <li class="breadcrumb-item active">Tipos de Sorteo</li>
                    </ol>
                </div>
                <h4 class="page-title">Tipos de Sorteo</h4>
            </div>
        </div>
    </div>     

    <div class="row pl-list-row">
        <div class="col-12">
            <div class="card pl-list-card">
                <div class="card-body">

                    @if($lotteryTypes->count() > 0)
                        <div class="pl-list-body">
                            <div class="pl-list-toolbar">
                                <div class="pl-list-filters">
                                    <div class="pl-list-search-wrap">
                                        <i class="ri-search-line"></i>
                                        <input type="search" class="form-control pl-list-search" data-pl-search placeholder="Búsqueda" aria-label="Buscar tipos de sorteo">
                                    </div>
                                </div>

                                <div class="pl-list-actions">
                                    <a href="{{url('lottery?table=1')}}" class="btn btn-light rounded-pill px-3" style="height:38px;display:inline-flex;align-items:center;gap:6px;border:1px solid #dde2ec;font-weight:600;font-size:0.84rem;">
                                        <img src="{{url('icons_/sorteos.svg')}}" alt="" width="16">
                                        Sorteos
                                    </a>
                                    <a href="{{url('lottery_types/add')}}" class="btn pl-add-btn"><i class="ri-add-line"></i> Añadir</a>
                                    <button type="button" class="pl-bulk-delete-btn d-none" title="Eliminar seleccionados" aria-label="Eliminar tipos seleccionados"><i class="ri-delete-bin-6-line"></i></button>
                                </div>
                            </div>

                            <div class="pl-table-wrap">
                                <table id="example2" class="table pl-table nowrap w-100">
                                    <thead>
                                        <tr>
                                            <th class="pl-col-check no-sort"><input type="checkbox" class="form-check-input pl-check-all" aria-label="Seleccionar todos"></th>
                                            <th>Order ID</th>
                                            <th>Nombre del Sorteo</th>
                                            <th>Identificador</th>
                                            <th>Precio Décimo</th>
                                            <th class="no-sort text-end"></th>
                                        </tr>
                                    </thead>
                                
                                    <tbody>
                                        @foreach($lotteryTypes as $type)
                                        <tr>
                                            <td class="pl-col-check no-click" onclick="event.stopPropagation();"><input type="checkbox" class="form-check-input pl-row-check" value="{{ $type->id }}" aria-label="Seleccionar tipo"></td>
                                            <td><a href="{{url('lottery_types/view', $type->id)}}" class="pl-id-link">#TS{{str_pad($type->id, 4, '0', STR_PAD_LEFT)}}</a></td>
                                            <td>{{$type->name}}</td>
                                            <td>{{$type->identificador ?? '-'}}</td>
                                            <td>{{number_format($type->ticket_price, 2)}}€</td>
                                            <td class="text-end no-click">
                                                <div class="pl-row-actions">
                                                    <a href="{{url('lottery_types/edit', $type->id)}}" class="pl-row-action-btn" title="Editar"><img src="{{url('assets/form-groups/edit.svg')}}" alt=""></a>
                                                    <button type="button" class="pl-row-delete-btn delete-btn" data-id="{{$type->id}}" data-name="{{$type->name}}" title="Eliminar"><i class="ri-delete-bin-6-line"></i></button>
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
                        <a href="{{url('lottery')}}" style="border-radius: 30px; width: 180px; top: -12px; left: -12px; position: relative;" class="btn btn-md btn-dark float-start">
                            <img src="{{url('icons_/sorteos_selected.svg')}}" alt="" width="18px" style="position: relative; top: -1px;">
                         Sorteos</a>
                         <div style="clear: both;"></div>
                        <div class="d-flex align-items-center gap-1">
                            
                            <div class="empty-tables">

                                <div>
                                    <img src="{{url('icons_/sorteos.svg')}}" alt="" width="80px">
                                </div>

                                <h3 class="mb-0">No hay Tipos de Sorteo</h3>

                                <small>Añade Tipos de Sorteo</small>

                                <br>

                                <a href="{{url('lottery_types/add')}}" style="border-radius: 30px; width: 150px;" class="btn btn-md btn-dark mt-2"><i style="position: relative; top: 2px;" class="ri-add-line"></i> Añadir</a>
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
    bulkDeleteType: 'lottery_type'
  });

  // Eliminar tipo de sorteo
  $('.delete-btn').on('click', function() {
    var id = $(this).data('id');
    var name = $(this).data('name');
    $('#delete-modal').modal('show');
    $('#delete-item-name').text(name);
    $('#confirm-delete').data('id', id).data('type', 'lottery_type');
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

@endsection