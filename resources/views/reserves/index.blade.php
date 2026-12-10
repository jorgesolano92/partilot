@extends('layouts.layout')

@section('title','Reservas')

@section('content')

<!-- Start Content-->
<div class="container-fluid pl-list-page">
    
    <div class="row">
        <div class="col-12">
            <div class="page-title-box">
                <div class="page-title-right">
                    <ol class="breadcrumb m-0">
                        <li class="breadcrumb-item active">Reservas</li>
                    </ol>
                </div>
                <h4 class="page-title">Reservas</h4>
            </div>
        </div>
    </div>     

    <div class="row pl-list-row">
        <div class="col-12">
            <div class="card pl-list-card">
                <div class="card-body">

                    @include('partials.administration-list-filter-banner', [
                        'filterAdministration' => $filterAdministration ?? null,
                        'clearFilterUrl' => route('reserves.index', array_filter([
                            'entity_id' => $entityFilterId ?? null,
                        ])),
                    ])

                    @if(!empty($filterEntity))
                        <div class="alert alert-info py-2 mb-3 d-flex align-items-center justify-content-between flex-wrap gap-2">
                            <span>
                                Filtrando por entidad: <strong>{{ $filterEntity->name }}</strong>
                            </span>
                            <a href="{{ route('reserves.index', array_filter([
                                'administration_id' => $filterAdministration->id ?? null,
                            ])) }}" class="btn btn-sm btn-light">Quitar filtro</a>
                        </div>
                    @endif

                    <div class="pl-list-body {{$reserves->count() > 0 ? '' : 'd-none'}}">
                        <div class="pl-list-toolbar">
                            <div class="pl-list-filters">
                                <select class="form-select pl-filter-select" data-pl-filter-col="2" data-placeholder="Entidad" aria-label="Filtrar por entidad">
                                    <option value="">Entidad</option>
                                </select>
                                <select class="form-select pl-filter-select" data-pl-filter-col="3" data-placeholder="Provincia" aria-label="Filtrar por provincia">
                                    <option value="">Provincia</option>
                                </select>
                                <select class="form-select pl-filter-select" data-pl-filter-col="4" data-placeholder="Sorteo" aria-label="Filtrar por sorteo">
                                    <option value="">Sorteo</option>
                                </select>
                                <div class="pl-list-search-wrap">
                                    <i class="ri-search-line"></i>
                                    <input type="search" class="form-control pl-list-search" data-pl-search placeholder="Búsqueda" aria-label="Buscar reservas">
                                </div>
                            </div>

                            @php $canManageReserves = auth()->user()?->isSuperAdmin() || auth()->user()?->isAdministration(); @endphp
                            @if($canManageReserves)
                            <div class="pl-list-actions">
                                <a href="{{ route('reserves.create', array_filter(['entity_id' => $entityFilterId ?? null])) }}" class="btn pl-add-btn"><i class="ri-add-line"></i> Añadir</a>
                                <button type="button" class="pl-bulk-delete-btn d-none" title="Eliminar seleccionadas" aria-label="Eliminar reservas seleccionadas"><i class="ri-delete-bin-6-line"></i></button>
                            </div>
                            @endif
                        </div>

                        <div class="pl-table-wrap">
                            <table id="example2" class="table pl-table nowrap w-100">
                                <thead>
                                    <tr>
                                        <th class="pl-col-check no-sort"><input type="checkbox" class="form-check-input pl-check-all" aria-label="Seleccionar todas"></th>
                                        <th>Order ID</th>
                                        <th>Entidad</th>
                                        <th>Provincia</th>
                                        <th>N.Sorteo</th>
                                        <th>Fecha Sorteo</th>
                                        <th>Nombre Sorteo</th>
                                        <th>Números</th>
                                        <th>Importe por número</th>
                                        <th>Décimos (Números)</th>
                                        <th>Importe Total</th>
                                        <th class="no-sort text-end"></th>
                                    </tr>
                                </thead>
                            
                                <tbody>
                                    @foreach($reserves as $reserve)
                                    <tr class="row-clickable" data-href="{{url('reserves/view', $reserve->id)}}" style="cursor: pointer;">
                                        <td class="pl-col-check no-click" onclick="event.stopPropagation();"><input type="checkbox" class="form-check-input pl-row-check" value="{{ $reserve->id }}" aria-label="Seleccionar reserva"></td>
                                        <td><a href="{{url('reserves/view', $reserve->id)}}" class="pl-id-link">#RS{{str_pad($reserve->id, 4, '0', STR_PAD_LEFT)}}</a></td>
                                        <td>{{$reserve->entity->name ?? 'Sin entidad'}}</td>
                                        <td>{{$reserve->entity->province ?? 'Sin provincia'}}</td>
                                        <td>{{$reserve->lottery->name ?? 'Sin sorteo'}}</td>
                                        <td>{{$reserve->lottery->draw_date ? \Carbon\Carbon::parse($reserve->lottery->draw_date)->format('d/m/Y') : 'No definida'}}</td>
                                        <td>{{$reserve->lottery->description ?? 'Sin descripción'}}</td>
                                        <td>
                                            @if($reserve->reservation_numbers)
                                                @foreach($reserve->reservation_numbers as $number)
                                                    {{$number}}{{!$loop->last ? ' - ' : ''}}
                                                @endforeach
                                            @else
                                                <span class="text-muted">Sin números</span>
                                            @endif
                                        </td>
                                        @php
                                            $totalReserva = (float) ($reserve->total_amount ?? 0);
                                            $numNum = is_array($reserve->reservation_numbers) ? count($reserve->reservation_numbers) : 0;
                                            if ($numNum > 0 && $reserve->reservation_amount) {
                                                $totalReserva = max($totalReserva, round($numNum * (float) $reserve->reservation_amount, 2));
                                            }
                                        @endphp
                                        <td><b>{{ number_format($reserve->reservation_amount ?? 0, 2) }} €</b></td>
                                        <td>{{ $reserve->reservation_tickets ?? 0 }}</td>
                                        <td><b>{{ number_format($totalReserva, 2) }} €</b></td>
                                        <td class="no-click text-end" style="cursor: default;">
                                            <div class="pl-row-actions">
                                                <a class="pl-row-action-btn" title="Sets de participaciones" href="{{ route('sets.index', ['reserve_id' => $reserve->id]) }}" onclick="event.stopPropagation();"><img src="{{url('icons_/participations.svg')}}" alt=""></a>
                                                @if($canManageReserves)
                                                <a href="{{url('reserves/edit', $reserve->id)}}" class="pl-row-action-btn" title="Editar" onclick="event.stopPropagation();"><img src="{{url('assets/form-groups/edit.svg')}}" alt=""></a>
                                                <button type="button" class="pl-row-delete-btn delete-btn" data-id="{{$reserve->id}}" data-name="reserva #{{$reserve->id}}" title="Eliminar"><i class="ri-delete-bin-6-line"></i></button>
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

                    <div class="{{$reserves->count() > 0 ? 'd-none' : ''}}">
                        <div class="d-flex align-items-center gap-1">
                            
                            <div class="empty-tables">

                                <div>
                                    <img src="{{url('icons_/reservas.svg')}}" alt="" width="80px">
                                </div>

                                <h3 class="mb-0">No hay Reservas</h3>

                                <small>Añade Reservas</small>

                                <br>

                                @if($canManageReserves)
                                <a href="{{ route('reserves.create', array_filter(['entity_id' => $entityFilterId ?? null])) }}" style="border-radius: 30px; width: 150px;" class="btn btn-md btn-dark mt-2"><i style="position: relative; top: 2px;" class="ri-add-line"></i> Añadir</a>
                                @endif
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
    pageLength: 30,
    bulkDeleteType: 'reserve'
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

  // Eliminar reserva
  $('.delete-btn').on('click', function(e) {
    e.stopPropagation(); // Evitar que se active el clic de la fila
    var id = $(this).data('id');
    var name = $(this).data('name');
    $('#delete-reason').val('');
    $('#delete-warning').addClass('d-none');
    $('#delete-modal').modal('show');
    $('#delete-item-name').text(name);
    $('#confirm-delete').data('id', id).data('type', 'reserve');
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
        <div class="mb-3">
          <label for="delete-reason" class="form-label">Motivo</label>
          <textarea id="delete-reason" class="form-control" rows="3" maxlength="2000" placeholder="Ej.: Cambio de número por orden de la entidad"></textarea>
          <small class="text-muted">Este motivo se incluirá en el email al gestor de la entidad. No se guarda en el sistema.</small>
        </div>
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
    data: {
      deletion_reason: $('#delete-reason').val()
    },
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

@if(session('reserve_created_modal'))
@php
  $rcm = session('reserve_created_modal');
@endphp
<div class="modal fade" id="reserveCreatedModal" tabindex="-1" aria-labelledby="reserveCreatedModalLabel" aria-hidden="true" data-bs-backdrop="static">
  <div class="modal-dialog modal-dialog-centered" style="max-width: 520px;">
    <div class="modal-content border-0 text-center" style="border-radius: 26px; box-shadow: 0 24px 60px rgba(15, 23, 42, 0.22); padding: 12px 16px;">
      <div class="modal-body px-4 py-4">
        <h3 class="fw-bold text-dark mb-3" id="reserveCreatedModalLabel" style="font-size: 24px;">Reserva realizada con éxito</h3>

        <p class="text-dark mb-3" style="font-size: 15px; line-height: 1.55;">
          Has realizado una reserva para la entidad <strong>{{ $rcm['entity_name'] }}</strong>
          para el <strong>{{ $rcm['lottery_name'] }}</strong>
          del día <strong>{{ $rcm['draw_date'] }}</strong>
        </p>

        <div class="fw-bold text-dark text-decoration-underline mb-2" style="font-size: 15px;">
          Detalles de la reserva:
        </div>

        <div class="mb-4" style="font-size: 15px; line-height: 1.7; color: #1e293b;">
          <div>Número/s: <strong>{{ $rcm['numbers'] }}</strong></div>
          <div>Importe: <strong>{{ $rcm['amount'] }}€</strong> (por número)</div>
          <div>Cantidad: <strong>{{ $rcm['tickets'] }} {{ (int) $rcm['tickets'] === 1 ? 'Décimo' : 'Décimos' }}</strong> (por número)</div>
        </div>

        <div class="mx-auto mb-4 d-flex align-items-center justify-content-center gap-3 px-4 py-2"
             style="border: 1px solid #475569; border-radius: 16px; max-width: 420px; background: #ffffff;">
          <div class="form-check form-switch m-0 d-flex align-items-center gap-2">
            <input class="form-check-input" type="checkbox" role="switch" id="sendReserveReceiptSwitch"
                   style="width: 44px; height: 24px; cursor: pointer;" {{ empty($rcm['has_email']) ? 'disabled' : '' }}>
            <label class="form-check-label text-dark mb-0" for="sendReserveReceiptSwitch" style="font-size: 14px; cursor: pointer;">
              Enviar justificante por correo a la Entidad
            </label>
          </div>
        </div>

        <div id="reserveReceiptFeedback" class="small mb-2 d-none"></div>

        <button type="button" id="acceptReserveModalBtn"
                class="btn fw-bold text-dark px-5 py-2"
                style="background-color: #f59e0b; border-color: #f59e0b; border-radius: 30px; min-width: 210px; font-size: 15px;">
          Aceptar
        </button>
      </div>
    </div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
  const modalEl = document.getElementById('reserveCreatedModal');
  if (!modalEl) return;
  const bsModal = new bootstrap.Modal(modalEl);
  bsModal.show();

  const acceptBtn = document.getElementById('acceptReserveModalBtn');
  const receiptSwitch = document.getElementById('sendReserveReceiptSwitch');
  const feedback = document.getElementById('reserveReceiptFeedback');

  acceptBtn.addEventListener('click', function() {
    if (!receiptSwitch || !receiptSwitch.checked) {
      bsModal.hide();
      return;
    }

    acceptBtn.disabled = true;
    acceptBtn.textContent = 'Enviando justificante...';
    feedback.classList.add('d-none');

    $.ajax({
      url: '{{ route("reserves.send-receipt", $rcm["reserve_id"]) }}',
      method: 'POST',
      headers: {
        'X-CSRF-TOKEN': '{{ csrf_token() }}'
      },
      success: function(res) {
        bsModal.hide();
        if (res && res.message) {
          const alertHtml = `<div class="alert alert-success alert-dismissible fade show mt-2" role="alert">${res.message}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>`;
          $('.container-fluid').first().prepend(alertHtml);
        }
      },
      error: function(xhr) {
        acceptBtn.disabled = false;
        acceptBtn.textContent = 'Aceptar';
        const msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'No se pudo enviar el justificante por correo.';
        feedback.textContent = msg;
        feedback.className = 'small mb-2 text-danger';
      }
    });
  });
});
</script>
@endif

@endsection