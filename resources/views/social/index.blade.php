@extends('layouts.layout')

@section('title','Web/Social')

@section('content')

<style>

    .empty-tables {
        text-align: center;
        padding: 40px 20px;
    }

    .empty-tables img {
        opacity: 0.3;
        filter: grayscale(100%);
    }

    .empty-tables h3 {
        color: #333;
        font-weight: 600;
        margin: 20px 0 10px 0;
    }

    .empty-tables small {
        color: #666;
        font-size: 0.9em;
    }
    
</style>
<!-- Start Content-->
<div class="container-fluid pl-list-page">
    
    <div class="row">
        <div class="col-12">
            <div class="page-title-box">
                <div class="page-title-right">
                    <ol class="breadcrumb m-0">
                        <li class="breadcrumb-item active">Web Social</li>
                    </ol>
                </div>
                <h4 class="page-title">Web Social</h4>
            </div>
        </div>
    </div>     

    <div class="row pl-list-row">
        <div class="col-12">
            <div class="card pl-list-card">
                <div class="card-body">

                    <div class="pl-list-body {{count($socialWebs) ? '' : 'd-none'}}">
                        <div class="pl-list-toolbar">
                            <div class="pl-list-filters">
                                <select class="form-select pl-filter-select" data-pl-filter-col="2" data-placeholder="Entidad" aria-label="Filtrar por entidad">
                                    <option value="">Entidad</option>
                                </select>
                                <select class="form-select pl-filter-select" data-pl-filter-col="5" data-placeholder="Status" aria-label="Filtrar por status">
                                    <option value="">Status</option>
                                </select>
                                <div class="pl-list-search-wrap">
                                    <i class="ri-search-line"></i>
                                    <input type="search" class="form-control pl-list-search" data-pl-search placeholder="Búsqueda" aria-label="Buscar webs sociales">
                                </div>
                            </div>

                            <a href="{{url('social/add')}}" class="btn pl-add-btn"><i class="ri-add-line"></i> Añadir</a>
                        </div>

                        <div class="pl-table-wrap">
                            <table id="example2" class="table pl-table nowrap w-100">
                                <thead>
                                    <tr>
                                        <th class="pl-col-check no-sort"><input type="checkbox" class="form-check-input pl-check-all" aria-label="Seleccionar todas"></th>
                                        <th>Orden ID</th>
                                        <th>Entidad</th>
                                        <th>Título</th>
                                        <th>Descripción</th>
                                        <th>Status</th>
                                        <th class="no-sort text-end"></th>
                                    </tr>
                                </thead>
                            
                                <tbody>
                                @foreach($socialWebs as $socialWeb)
                                <tr>
                                    <td class="pl-col-check no-click" onclick="event.stopPropagation();"><input type="checkbox" class="form-check-input pl-row-check" value="{{ $socialWeb->id }}" aria-label="Seleccionar web social"></td>
                                    <td><span class="pl-id-link">#SW{{ str_pad($socialWeb->id, 4, '0', STR_PAD_LEFT) }}</span></td>
                                    <td>{{ $socialWeb->entity ? $socialWeb->entity->name : '-' }}</td>
                                    <td>{{ $socialWeb->title }}</td>
                                    <td>{{ Str::limit(strip_tags($socialWeb->description), 50) }}</td>
                                    <td>
                                        @if($socialWeb->status === 'published')
                                            <span class="pl-status-pill is-active">Publicado</span>
                                        @else
                                            <span class="pl-status-pill is-pending">Pendiente</span>
                                        @endif
                                    </td>
                                    <td class="no-click text-end">
                                        <div class="pl-row-actions">
                                            <a href="{{ url('social/edit', $socialWeb->id) }}" class="pl-row-action-btn" title="Editar"><img src="{{url('assets/form-groups/edit.svg')}}" alt=""></a>
                                            <button type="button" class="pl-row-delete-btn" onclick="deleteSocialWeb({{ $socialWeb->id }})" title="Eliminar"><i class="ri-delete-bin-6-line"></i></button>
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

                    <div class="{{count($socialWebs) ? 'd-none' : ''}}">
                        <div class="d-flex align-items-center gap-1">

                            
                            <div class="empty-tables">

                                <div>
                                    @php
                                        $entityImg = null;
                                        if (Auth::check()) {
                                            $user = Auth::user();
                                            if ($user?->panel_account_type === 'entity' && $user?->panel_account_id) {
                                                $entityImg = \App\Models\Entity::where('id', (int) $user->panel_account_id)->value('image');
                                            } else {
                                                $primaryEntityId = $user->managers()
                                                    ->where('is_primary', true)
                                                    ->whereNotNull('entity_id')
                                                    ->value('entity_id');
                                                if ($primaryEntityId) {
                                                    $entityImg = \App\Models\Entity::where('id', (int) $primaryEntityId)->value('image');
                                                }
                                            }
                                        }
                                    @endphp
                                    @if(!empty($entityImg))
                                        <div class="logo-round" style="width:80px;height:80px;border-radius:50%;background-image:url('{{ asset('uploads/' . $entityImg) }}');background-size:cover;background-position:center;"></div>
                                    @else
                                        <img src="{{url('icons_/websocial.svg')}}" alt="" width="80px">
                                    @endif
                                </div>

                                <h3 class="mb-0">No hay Web/s Social/es</h3>

                                <small>Añade Web Social</small>

                                <br>

                                <a href="{{url('social/add')}}" style="border-radius: 30px; width: 150px;" class="btn btn-md btn-dark mt-2"><i style="position: relative; top: 2px;" class="ri-add-line"></i> Nueva</a>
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

  function deleteSocialWeb(id) {
    var run = function () {
      $.ajax({
        url: '/social/' + id,
        type: 'DELETE',
        headers: {
          'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
        },
        success: function(response) {
          if (response.success) {
            location.reload();
          } else if (typeof window.partilotNotify === 'function') {
            window.partilotNotify('error', 'Error al eliminar la Web Social');
          }
        },
        error: function() {
          if (typeof window.partilotNotify === 'function') {
            window.partilotNotify('error', 'Error al eliminar la Web Social');
          }
        }
      });
    };

    if (typeof window.partilotConfirm === 'function') {
      window.partilotConfirm({
        title: 'Eliminar Web Social',
        message: '¿Estás seguro de que deseas eliminar esta Web Social?',
        confirmText: 'Eliminar'
      }).then(function (ok) { if (ok) run(); });
      return;
    }
    run();
  }

</script>

@endsection