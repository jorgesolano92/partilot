@extends('layouts.layout')

@section('title','Sets de Participaciones')

@section('content')

<!-- Start Content-->
<div class="container-fluid pl-list-page">
    
    <div class="row">
        <div class="col-12">
            <div class="page-title-box">
            	<div class="page-title-right">
                    <ol class="breadcrumb m-0">
                        <li class="breadcrumb-item active">Sets de Participaciones</li>
                    </ol>
                </div>
                <h4 class="page-title">Sets de Participaciones</h4>
            </div>
        </div>
    </div>     

    <div class="row pl-list-row">
        <div class="col-12">
            <div class="card pl-list-card">
                <div class="card-body">

                    @include('partials.administration-list-filter-banner', [
                        'filterAdministration' => $filterAdministration ?? null,
                        'clearFilterUrl' => route('sets.index', array_filter([
                            'entity_id' => $entityFilterId ?? null,
                            'reserve_id' => $reserveFilterId ?? null,
                        ])),
                    ])

                    @php
                        $showEntityFilter = isset($entitiesForFilter)
                            && $entitiesForFilter->count() > 0
                            && (auth()->user()?->isAdministration() || auth()->user()?->isSuperAdmin())
                            && empty($reserveFilterId);
                        $filterEntity = null;
                        if (!empty($entityFilterId) && isset($entitiesForFilter)) {
                            $filterEntity = $entitiesForFilter->firstWhere('id', (int) $entityFilterId);
                        }
                        $clearEntityFilterUrl = route('sets.index', array_filter([
                            'administration_id' => $filterAdministration->id ?? null,
                            'reserve_id' => $reserveFilterId ?? null,
                        ]));
                        $clearReserveFilterUrl = route('sets.index', array_filter([
                            'administration_id' => $filterAdministration->id ?? null,
                            'entity_id' => $entityFilterId ?? null,
                        ]));
                    @endphp

                    @if(!empty($reserveFilter))
                        <div class="alert alert-info py-2 mb-3 d-flex align-items-center justify-content-between flex-wrap gap-2">
                            <span>
                                Filtrando por reserva:
                                <strong>#RS{{ str_pad($reserveFilter->id, 4, '0', STR_PAD_LEFT) }}</strong>
                                @if($reserveFilter->entity)
                                    ({{ $reserveFilter->entity->name }})
                                @endif
                            </span>
                            <a href="{{ $clearReserveFilterUrl }}" class="btn btn-sm btn-light">Quitar filtro</a>
                        </div>
                    @elseif($filterEntity)
                        <div class="alert alert-info py-2 mb-3 d-flex align-items-center justify-content-between flex-wrap gap-2">
                            <span>
                                Filtrando por entidad: <strong>{{ $filterEntity->name }}</strong>
                            </span>
                            <a href="{{ $clearEntityFilterUrl }}" class="btn btn-sm btn-light">Quitar filtro</a>
                        </div>
                    @endif

                    <div class="pl-list-body {{$sets->count() > 0 ? '' : 'd-none'}}">
                        <div class="pl-list-toolbar">
                            <div class="pl-list-filters">
                                @if($showEntityFilter)
                                    <select class="form-select pl-filter-select" style="max-width: 190px;"
                                        onchange="(function(sel) {
                                            var u = new window.URL(window.location.href);
                                            if (sel.value) {
                                                u.searchParams.set('entity_id', sel.value);
                                            } else {
                                                u.searchParams.delete('entity_id');
                                            }
                                            window.location.href = u.toString();
                                        })(this)">
                                        <option value="">Todas las entidades</option>
                                        @foreach($entitiesForFilter as $entity)
                                            <option value="{{ $entity->id }}" {{ (isset($entityFilterId) && (int) $entityFilterId === (int) $entity->id) ? 'selected' : '' }}>
                                                {{ $entity->name ?? '#'.$entity->id }}
                                            </option>
                                        @endforeach
                                    </select>
                                @endif
                                <select class="form-select pl-filter-select" data-pl-filter-col="12" data-placeholder="Provincia" aria-label="Filtrar por provincia">
                                    <option value="">Provincia</option>
                                </select>
                                <select class="form-select pl-filter-select" data-pl-filter-col="10" data-placeholder="Tipo" aria-label="Filtrar por tipo">
                                    <option value="">Tipo</option>
                                </select>
                                <div class="pl-list-search-wrap">
                                    <i class="ri-search-line"></i>
                                    <input type="search" class="form-control pl-list-search" data-pl-search placeholder="Búsqueda" aria-label="Buscar sets">
                                </div>
                            </div>

                            <div class="pl-list-actions">
                                <a href="{{ route('sets.create', array_filter([
                                    'entity_id' => $entityFilterId ?? null,
                                    'reserve_id' => $reserveFilterId ?? null,
                                ])) }}" class="btn pl-add-btn"><i class="ri-add-line"></i> Añadir</a>
                                <button type="button" class="pl-bulk-delete-btn d-none" title="Eliminar seleccionados" aria-label="Eliminar sets seleccionados"><i class="ri-delete-bin-6-line"></i></button>
                            </div>
                        </div>

                        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
                            <div class="form-check mb-0">
                                <input class="form-check-input" type="checkbox" id="toggle-total-with-donation">
                                <label class="form-check-label small" for="toggle-total-with-donation">
                                    Mostrar importe total con donativo
                                </label>
                            </div>
                            <small class="text-muted mb-0" id="importe-total-hint">Por defecto: total descontado de la reserva (sin donativo).</small>
                        </div>

                        <div class="pl-table-wrap">
                            <table id="example2" class="table pl-table nowrap w-100">
                                <thead>
                                    <tr>
                                        <th class="pl-col-check no-sort"><input type="checkbox" class="form-check-input pl-check-all" aria-label="Seleccionar todos"></th>
                                        <th>Order ID</th>
                                        <th>Nombre Set</th>
                                        <th>N.Sorteo</th>
                                        <th class="no-sort">Imagen</th>
                                        <th>Número/s</th>
                                        <th>Importe Jugado (por Número)</th>
                                        <th>Importe Donativo</th>
                                        <th>Importe Total</th>
                                        <th>Participaciones TOTAL</th>
                                        <th>Tipo</th>
                                        <th>Entidad</th>
                                        <th>Provincia</th>
                                        <th class="no-sort text-end"></th>
                                    </tr>
                                </thead>
                            
                                <tbody>
                                    @foreach($sets as $set)
                                    @php
                                        $setConfigLocked = $set->hasRealDesignWork();
                                        $setReserveTotal = (float) $set->total_amount;
                                        $setCommercialTotal = round((int) $set->total_participations * $set->pricePerParticipation(), 2);
                                    @endphp
                                    <tr class="row-clickable" data-href="{{url('sets/view', $set->id)}}" style="cursor: pointer;">
                                        <td class="pl-col-check no-click" onclick="event.stopPropagation();"><input type="checkbox" class="form-check-input pl-row-check" value="{{ $set->id }}" aria-label="Seleccionar set"></td>
                                        <td><a href="{{url('sets/view', $set->id)}}" class="pl-id-link">#SP{{str_pad($set->id, 4, '0', STR_PAD_LEFT)}}</a></td>
                                    <td>
                                        {{$set->set_name}}
                                        @if($setConfigLocked)
                                            <i class="ri-lock-line text-muted ms-1" title="Configuración bloqueada: el set ya tiene diseño. Solo se puede cambiar la fecha límite."></i>
                                        @endif
                                    </td>
                                    <td>{{$set->reserve->lottery ? $set->reserve->lottery->name : 'Sin sorteo'}}</td>
                                    <td>
                                        @include('partials.lottery_image', [
                                            'lotteryImageModel' => $set->reserve->lottery ?? null,
                                            'lotteryImageSize' => 40,
                                        ])
                                    </td>
                                    <td>
                                        @if($set->reserve->reservation_numbers)
                                            @foreach($set->reserve->reservation_numbers as $number)
                                                {{$number}}{{!$loop->last ? ' - ' : ''}}
                                            @endforeach
                                        @else
                                            <span class="text-muted">Sin números</span>
                                        @endif
                                    </td>
                                    <td>{{number_format($set->played_amount ?? 0, 2)}}€</td>
                                    <td>{{number_format($set->donation_amount ?? 0, 2)}}€</td>
                                    <td class="set-total-amount"
                                        data-reserve-total="{{ number_format($setReserveTotal, 2, '.', '') }}"
                                        data-commercial-total="{{ number_format($setCommercialTotal, 2, '.', '') }}">
                                        <b class="set-total-amount-value">{{ number_format($setReserveTotal, 2) }}€</b>
                                    </td>
                                    <td>{{$set->total_participations}}</td>
                                    <td>
                                        @if(($set->physical_participations ?? 0) == 0)
                                            <span class="badge bg-primary">Digital</span>
                                        @elseif(($set->digital_participations ?? 0) == 0)
                                            <span class="badge bg-secondary">Físico</span>
                                        @else
                                            <span class="badge bg-info">Mixto</span>
                                        @endif
                                    </td>
                                    <td>{{$set->entity->name ?? 'Sin entidad'}}</td>
                                    <td>{{$set->entity->province ?? 'Sin provincia'}}</td>
                                    <td class="no-click" style="cursor: default;">
                                        <a href="{{ route('design.openChooseType', $set->id) }}" class="btn btn-sm btn-light" title="Diseño e impresión"><img src="{{url('icons_/diseno.svg')}}" alt="" width="12"></a>
                                        @if(auth()->user()?->isSuperAdmin())
                                        <a href="{{ route('sets.download-xml', $set->id) }}" class="btn btn-sm btn-light" title="Descargar XML"><i class="ri-download-line"></i></a>
                                        @endif
                                        <a href="{{url('sets/edit', $set->id)}}" class="btn btn-sm btn-light" title="{{ $setConfigLocked ? 'Configuración bloqueada por diseño: solo fecha límite' : 'Editar set' }}">@if($setConfigLocked)<i class="ri-lock-line"></i>@else<img src="{{url('assets/form-groups/edit.svg')}}" alt="" width="12">@endif</a>
                                        <button class="btn btn-sm btn-danger delete-btn" data-id="{{$set->id}}" data-name="set #{{$set->id}}"><i class="ri-delete-bin-6-line"></i></button>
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

                    <div class="{{$sets->count() > 0 ? 'd-none' : ''}}">
                        <div class="d-flex align-items-center gap-1">
                            
                            <div class="empty-tables">

                                <div>
                                    <img src="{{url('icons_/sets.svg')}}" alt="" width="80px" style="margin-top: 10px;">
                                </div>

                                <h3 class="mb-0">No hay Sets de Participaciones</h3>

                                <small>Añade Sets</small>

                                <br>

                                <a href="{{ route('sets.create', array_filter([
                                    'entity_id' => $entityFilterId ?? null,
                                    'reserve_id' => $reserveFilterId ?? null,
                                ])) }}" style="border-radius: 30px; width: 150px;" class="btn btn-md btn-dark mt-2"><i style="position: relative; top: 2px;" class="ri-add-line"></i> Añadir</a>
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
    bulkDeleteType: 'set'
  });

  function formatSetTotal(amount) {
    var n = parseFloat(amount);
    if (isNaN(n)) {
      return '0.00€';
    }
    return n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + '€';
  }

  function refreshSetTotalAmounts() {
    var withDonation = $('#toggle-total-with-donation').is(':checked');
    $('.set-total-amount').each(function () {
      var $cell = $(this);
      var value = withDonation ? $cell.data('commercial-total') : $cell.data('reserve-total');
      $cell.find('.set-total-amount-value').text(formatSetTotal(value));
    });
    $('#importe-total-hint').text(
      withDonation
        ? 'Mostrando total comercial (jugado + donativo).'
        : 'Por defecto: total descontado de la reserva (sin donativo).'
    );
  }

  $('#toggle-total-with-donation').on('change', refreshSetTotalAmounts);

  setTimeout(()=>{
    $('.filters .inline-fields:first').trigger('keyup');
  },100);
  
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
  
  // Evitar que los botones de acción activen el clic de la fila
  $('.delete-btn').on('click', function(e) {
    e.stopPropagation();
    var id = $(this).data('id');
    var name = $(this).data('name');
    $('#delete-reason').val('');
    $('#force-delete-word').val('');
    $('#superadmin-force-delete-box').addClass('d-none');
    $('#confirm-delete').data('force-mode', false).text('Eliminar').prop('disabled', false);
    $('#delete-warning').addClass('d-none');
    $('#delete-modal').modal('show');
    $('#delete-item-name').text(name);
    $('#confirm-delete').data('id', id).data('type', 'set');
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
        @if(auth()->user()?->isSuperAdmin())
        <div id="superadmin-force-delete-box" class="alert alert-danger d-none mt-2" role="alert">
          <strong>Excepción de Super Administrador:</strong> Este set está bloqueado porque tiene diseño o participaciones en curso. Si deseas forzar su eliminación definitiva (acción irreversible), escribe exactamente <code>ELIMINAR</code>:
          <input type="text" id="force-delete-word" class="form-control mt-2" placeholder="Escribe ELIMINAR para confirmar" autocomplete="off">
        </div>
        @endif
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
  if ($(this).data('force-mode')) {
    if ($('#force-delete-word').val().trim() !== 'ELIMINAR') {
      alert('Debes escribir exactamente la palabra ELIMINAR para forzar el borrado.');
      return;
    }
    deleteItem(type, id, 'ELIMINAR');
    return;
  }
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
        if (response.allow_super_admin_force && $('#superadmin-force-delete-box').length) {
          $('#superadmin-force-delete-box').removeClass('d-none');
          $('#confirm-delete').data('force-mode', true).text('Forzar eliminación');
        }
      }
    },
    error: function() {
      alert('Error al verificar eliminación.');
    }
  });
}

function deleteItem(type, id, forceWord) {
  var payload = {
    deletion_reason: $('#delete-reason').val()
  };
  if (forceWord) {
    payload.force_delete_confirm = forceWord;
  }
  $.ajax({
    url: '/api/delete/' + type + '/' + id,
    method: 'DELETE',
    data: payload,
    headers: {
      'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
    },
    success: function(response) {
      $('#delete-modal').modal('hide');
      location.reload(); // Recargar la página
    },
    error: function(xhr) {
      var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Error al eliminar el elemento.';
      alert(msg);
    }
  });
}
</script>

@if(session('set_created_modal'))
@php
  $scm = session('set_created_modal');
@endphp
<div class="modal fade" id="setCreatedModal" tabindex="-1" aria-labelledby="setCreatedModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered" style="max-width: 460px;">
    <div class="modal-content border-0 text-center" style="border-radius: 26px; box-shadow: 0 24px 60px rgba(15, 23, 42, 0.22); padding: 12px 16px;">
      <div class="modal-body px-4 py-4">
        <h3 class="fw-bold text-dark mb-3" id="setCreatedModalLabel" style="font-size: 25px; line-height: 1.2;">Set de participaciones<br>generado con éxito</h3>
        <p class="text-dark mb-3" style="font-size: 15px; line-height: 1.5;">
          Has creado correctamente un nuevo set de participaciones
        </p>
        <div class="mb-4" style="font-size: 15px; line-height: 1.7; color: #1e293b;">
          <div>Entidad: <strong>{{ $scm['entity_name'] }}</strong></div>
          <div>Nombre del set: <strong>{{ $scm['set_name'] }}</strong></div>
          <div>Importe jugado: <strong>{{ $scm['played_amount'] }}€</strong> (por número)</div>
          <div>Importe donativo: <strong>{{ $scm['donation_amount'] }}€</strong></div>
          <div>Cantidad de Participaciones: <strong>{{ $scm['total_participations'] }}</strong></div>
          <div>Tipo: <strong>{{ $scm['type_label'] }}</strong></div>
        </div>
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
  const el = document.getElementById('setCreatedModal');
  if (el) new bootstrap.Modal(el).show();
});
</script>
@endif

@endsection