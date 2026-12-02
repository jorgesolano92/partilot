@extends('layouts.layout')

@section('title','Gestión Grupos')

@section('content')

<!-- Start Content-->
<div class="container-fluid pl-list-page">
    
    <div class="row">
        <div class="col-12">
            <div class="page-title-box">
                <div class="page-title-right">
                    <ol class="breadcrumb m-0">
                        <li class="breadcrumb-item active">Gestión Grupos</li>
                    </ol>
                </div>
                <h4 class="page-title">Gestión Grupos</h4>
            </div>
        </div>
    </div>     

    <div class="row pl-list-row">
        <div class="col-12">
            <div class="card pl-list-card">
                <div class="card-body">

                    @if($groups->count() > 0)
                        <div class="pl-list-body">
                            <div class="pl-list-toolbar">
                                <div class="pl-list-filters">
                                    <select class="form-select pl-filter-select" data-pl-filter-col="4" data-placeholder="Entidad" aria-label="Filtrar por entidad">
                                        <option value="">Entidad</option>
                                    </select>
                                    <select class="form-select pl-filter-select" data-pl-filter-col="5" data-placeholder="Provincia" aria-label="Filtrar por provincia">
                                        <option value="">Provincia</option>
                                    </select>
                                    <div class="pl-list-search-wrap">
                                        <i class="ri-search-line"></i>
                                        <input type="search" class="form-control pl-list-search" data-pl-search placeholder="Búsqueda" aria-label="Buscar grupos">
                                    </div>
                                </div>

                                <div class="pl-list-actions">
                                    <a href="{{url('sellers?table=1')}}" class="btn btn-light rounded-pill px-3" style="height:38px;display:inline-flex;align-items:center;gap:6px;border:1px solid #dde2ec;font-weight:600;font-size:0.84rem;">
                                        <img src="{{url('icons_/vendedores.svg')}}" alt="" width="16">
                                        Vendedores
                                    </a>
                                    <a href="{{route('groups.create')}}" class="btn pl-add-btn"><i class="ri-add-line"></i> Añadir</a>
                                </div>
                            </div>

                            <div class="pl-table-wrap">
                                <table id="example2" class="table pl-table nowrap w-100">
                                    <thead>
                                        <tr>
                                            <th class="pl-col-check no-sort"><input type="checkbox" class="form-check-input pl-check-all" aria-label="Seleccionar todos"></th>
                                            <th>ID</th>
                                            <th>Nombre del Grupo</th>
                                            <th>Vendedores</th>
                                            <th>Entidad</th>
                                            <th>Provincia</th>
                                            <th class="no-sort text-end"></th>
                                        </tr>
                                    </thead>
                                
                                    <tbody>
                                        @foreach($groups as $group)
                                        <tr>
                                            <td class="pl-col-check no-click" onclick="event.stopPropagation();"><input type="checkbox" class="form-check-input pl-row-check" value="{{ $group->id }}" aria-label="Seleccionar grupo"></td>
                                            <td><span class="pl-id-link">#GR{{ str_pad($group->id, 4, '0', STR_PAD_LEFT) }}</span></td>
                                            <td>{{ $group->name }}</td>
                                            <td>{{ $group->sellers_count }}</td>
                                            <td>{{ $group->entity->name ?? 'N/A' }}</td>
                                            <td>{{ $group->province ?? 'N/A' }}</td>
                                            <td class="text-end no-click">
                                                <div class="pl-row-actions">
                                                    <a href="{{ route('groups.edit', $group->id) }}" class="pl-row-action-btn" title="Editar"><img src="{{url('assets/form-groups/edit.svg')}}" alt=""></a>
                                                    <form action="{{ route('groups.destroy', $group->id) }}" method="POST" style="display: inline;"
                                                        data-partilot-confirm="¿Estás seguro de que quieres eliminar este grupo?"
                                                        data-partilot-confirm-title="Eliminar grupo"
                                                        data-partilot-confirm-ok="Eliminar">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="pl-row-delete-btn" title="Eliminar">
                                                            <i class="ri-delete-bin-6-line"></i>
                                                        </button>
                                                    </form>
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
                        <a href="{{url('sellers')}}" style="border-radius: 30px; width: 180px; top: -12px; left: -12px; position: relative;" class="btn btn-md btn-dark float-start">
                            <img src="{{url('icons_/vendedores_selected.svg')}}" alt="" width="18px" style="position: relative; top: -1px;">
                         Vendedores</a>
                         <div style="clear: both;"></div>
                        <div class="d-flex align-items-center gap-1">
                            
                            <div class="empty-tables">

                                <div>
                                    <img src="{{url('icons_/grupos.svg')}}" alt="" width="80px">
                                </div>

                                <h3 class="mb-0">No hay Grupos</h3>

                                <small>Añade Grupos</small>

                                <br>

                                <a href="{{route('groups.create')}}" style="border-radius: 30px; width: 150px;" class="btn btn-md btn-dark mt-2"><i style="position: relative; top: 2px;" class="ri-add-line"></i> Añadir</a>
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
    pageLength: 30
  });

</script>

@endsection

