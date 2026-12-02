@extends('layouts.layout')

@section('title','Notificaciones')

@section('content')

<!-- Start Content-->
<div class="container-fluid pl-list-page">
    
    <div class="row">
        <div class="col-12">
            <div class="page-title-box">
                <div class="page-title-right">
                    <ol class="breadcrumb m-0">
                        <li class="breadcrumb-item active">Notificaciones</li>
                    </ol>
                </div>
                <h4 class="page-title">Notificaciones</h4>
            </div>
        </div>
    </div>

    <div class="row pl-list-row">
        <div class="col-12">
            <div class="card pl-list-card">
                <div class="card-body">

                    <div class="pl-list-body {{ count($notifications) ? '' : 'd-none' }}">
                        <div class="pl-list-toolbar">
                            <div class="pl-list-filters">
                                <select class="form-select pl-filter-select" data-pl-filter-col="6" data-placeholder="Provincia" aria-label="Filtrar por provincia">
                                    <option value="">Provincia</option>
                                </select>
                                <select class="form-select pl-filter-select" data-pl-filter-col="7" data-placeholder="Localidad" aria-label="Filtrar por localidad">
                                    <option value="">Localidad</option>
                                </select>
                                <div class="pl-list-search-wrap">
                                    <i class="ri-search-line"></i>
                                    <input type="search" class="form-control pl-list-search" data-pl-search placeholder="Búsqueda" aria-label="Buscar notificaciones">
                                </div>
                            </div>

                            <a href="{{ route('notifications.create') }}" class="btn pl-add-btn"><i class="ri-add-line"></i> Nueva</a>
                        </div>

                        <div class="pl-table-wrap">
                            <table id="example2" class="table pl-table nowrap w-100">
                                <thead>
                                    <tr>
                                        <th class="pl-col-check no-sort"><input type="checkbox" class="form-check-input pl-check-all" aria-label="Seleccionar todas"></th>
                                        <th>Orden ID</th>
                                        <th>Título Notificación</th>
                                        <th>Notificación</th>
                                        <th>Usuario Email</th>
                                        <th>Emisor</th>
                                        <th>Provincia</th>
                                        <th>Localidad</th>
                                        <th>Fecha</th>
                                        <th>Hora</th>
                                        <th class="no-sort text-end"></th>
                                    </tr>
                                </thead>

                                <tbody>
                                    @foreach($notifications as $notification)
                                    <tr id="notification-{{ $notification->id }}">
                                        <td class="pl-col-check no-click" onclick="event.stopPropagation();"><input type="checkbox" class="form-check-input pl-row-check" value="{{ $notification->id }}" aria-label="Seleccionar notificación"></td>
                                        <td><span class="pl-id-link">#NO{{ str_pad($notification->id, 5, '0', STR_PAD_LEFT) }}</span></td>
                                        <td>{{ $notification->title }}</td>
                                        <td>{{ Str::limit($notification->message, 50) }}</td>
                                        <td>{{ $notification->entity?->manager?->user?->email ?? ($notification->entity ? 'Sin email' : 'N/A') }}</td>
                                        <td>{{ $notification->sender->name ?? 'N/A' }}</td>
                                        <td>{{ $notification->entity?->province ?? 'N/A' }}</td>
                                        <td>{{ $notification->entity?->city ?? 'N/A' }}</td>
                                        <td>{{ $notification->sent_at ? $notification->sent_at->format('d/m/Y') : $notification->created_at->format('d/m/Y') }}</td>
                                        <td>{{ $notification->sent_at ? $notification->sent_at->format('H:i') : $notification->created_at->format('H:i') }}</td>
                                        <td class="no-click text-end" style="cursor: default;">
                                            <div class="pl-row-actions">
                                                <button type="button" class="pl-row-delete-btn" onclick="deleteNotification({{ $notification->id }})" title="Eliminar"><i class="ri-delete-bin-6-line"></i></button>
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

                    <div class="{{ count($notifications) ? 'd-none' : '' }}">

                        <div class="d-flex align-items-center gap-1">

                            <div class="empty-tables">

                                <div>
                                    <img src="{{ url('icons_/notificaciones.svg') }}" alt="" width="80px">
                                </div>

                                <h3 class="mb-0">No hay Notificaciones</h3>

                                <small>Añade Notificaciones</small>

                                <br>

                                <a href="{{ route('notifications.create') }}" style="border-radius: 30px; width: 150px;" class="btn btn-md btn-dark mt-2"><i style="position: relative; top: 2px;" class="ri-add-line"></i> Nueva</a>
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

  function deleteNotification(id) {
    var run = function () {
        $.ajax({
          url: '{{ url('/') }}/notifications/delete/' + id,
          type: 'DELETE',
        headers: {
          'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
        },
        success: function(response) {
          location.reload();
        },
        error: function(xhr) {
            location.reload();
        }
      });
    };
    if (typeof window.partilotConfirm === 'function') {
      window.partilotConfirm({
        title: 'Eliminar notificación',
        message: '¿Estás seguro de que quieres eliminar esta notificación?',
        confirmText: 'Eliminar'
      }).then(function (ok) { if (ok) run(); });
      return;
    }
    run();
  }

</script>

@endsection
