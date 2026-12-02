@extends('layouts.layout')

@section('title','Vendedores/Asignación')

@section('content')

<style>
    #example2 th.col-seller-p-metric,
    #example2 td.col-seller-p-metric {
        min-width: 4.25rem;
        max-width: 5rem;
        white-space: nowrap;
        padding-left: 0.4rem;
        padding-right: 0.4rem;
    }
    #example2 th.col-seller-p-metric input.inline-fields {
        min-width: 3.75rem;
        max-width: 4.75rem;
        width: 100%;
        font-size: 0.8rem;
        padding-left: 0.25rem;
        padding-right: 0.25rem;
    }
</style>

<!-- Start Content-->
<div class="container-fluid pl-list-page">
    
    <div class="row">
        <div class="col-12">
            <div class="page-title-box">
                <div class="page-title-right">
                    <ol class="breadcrumb m-0">
                        <li class="breadcrumb-item active">Vendedores/Asignación</li>
                    </ol>
                </div>
                <h4 class="page-title">Vendedores/Asignación</h4>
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

                    @php
                        $sellerColOffset = empty($hideSellerListPersonalData) ? 2 : 0;
                        $sellerEntityOffset = empty($hideEntityColumn) ? 1 : 0;
                        $sellerTypeColIdx = 2 + $sellerColOffset;
                        $sellerProvinciaColIdx = 7 + $sellerColOffset + $sellerEntityOffset;
                        $sellerStatusColIdx = 8 + $sellerColOffset + $sellerEntityOffset;
                    @endphp

                    <div class="pl-list-body {{ count($sellers) > 0 ? '' : 'd-none' }}">
                        <div class="pl-list-toolbar">
                            <div class="pl-list-filters">
                                <select class="form-select pl-filter-select" data-pl-filter-col="{{ $sellerTypeColIdx }}" data-placeholder="Tipo" aria-label="Filtrar por tipo">
                                    <option value="">Tipo</option>
                                </select>
                                <select class="form-select pl-filter-select" data-pl-filter-col="{{ $sellerProvinciaColIdx }}" data-placeholder="Provincia" aria-label="Filtrar por provincia">
                                    <option value="">Provincia</option>
                                </select>
                                <select class="form-select pl-filter-select" data-pl-filter-col="{{ $sellerStatusColIdx }}" data-placeholder="Estatus" aria-label="Filtrar por estatus">
                                    <option value="">Estatus</option>
                                </select>
                                <div class="pl-list-search-wrap">
                                    <i class="ri-search-line"></i>
                                    <input type="search" class="form-control pl-list-search" data-pl-search placeholder="Búsqueda" aria-label="Buscar vendedores">
                                </div>
                            </div>

                            <div class="pl-list-actions">
                                <a href="{{url('groups?table=1')}}" class="btn btn-light rounded-pill px-3" style="height:38px;display:inline-flex;align-items:center;gap:6px;border:1px solid #dde2ec;font-weight:600;font-size:0.84rem;">
                                    <img src="{{url('icons_/grupos.svg')}}" alt="" width="16">
                                    Gestión Grupos
                                </a>
                                @if($canManageSellers ?? false)
                                <a href="{{ route('sellers.create') }}" class="btn pl-add-btn"><i class="ri-add-line"></i> Añadir</a>
                                @endif
                            </div>
                        </div>

                        <div class="pl-table-wrap">
                            <table id="example2" class="table pl-table nowrap w-100">
                                <thead>
                                    <tr>
                                        <th class="pl-col-check no-sort"><input type="checkbox" class="form-check-input pl-check-all" aria-label="Seleccionar todos"></th>
                                        <th>ID</th>
                                        @if(empty($hideSellerListPersonalData))
                                        <th>Nombre</th>
                                        <th>Email</th>
                                        @endif
                                        <th>T. Vendedor</th>
                                        <th class="col-seller-p-metric">P. Asig.</th>
                                        <th class="col-seller-p-metric">P. Ven.</th>
                                        <th class="col-seller-p-metric">P. Dev.</th>
                                        <th>Deuda</th>
                                        @if(empty($hideEntityColumn))
                                        <th>Entidad</th>
                                        @endif
                                        <th>Provincia</th>
                                        <th>Status</th>
                                        <th class="no-sort text-end"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($sellers as $seller)
                                    @php
                                        $entidades = $seller->entities;
                                        $entidadesNombres = $entidades->pluck('name')->join(', ');
                                        $entidadesProvincias = $entidades->pluck('province')->unique()->join(', ');
                                        $entidad = $seller->getPrimaryEntity();
                                        $deuda = (float) ($seller->deuda_pendiente ?? 0);
                                        $rawStatus = (int) ($seller->getRawOriginal('status') ?? 0);
                                        $sellerStatusPill = match ($rawStatus) {
                                            1 => 'is-active',
                                            3, 4 => 'is-blocked',
                                            -1 => 'is-pending',
                                            default => 'is-inactive',
                                        };
                                    @endphp
                                    <tr class="row-clickable" data-href="{{ route('sellers.show', $seller->id) }}" style="cursor: pointer;">
                                        <td class="pl-col-check no-click" onclick="event.stopPropagation();"><input type="checkbox" class="form-check-input pl-row-check" value="{{ $seller->id }}" aria-label="Seleccionar vendedor"></td>
                                        <td><a href="{{ route('sellers.show', $seller->id) }}" class="pl-id-link">#VE{{ str_pad($seller->id, 4, '0', STR_PAD_LEFT) }}</a></td>
                                        @if(empty($hideSellerListPersonalData))
                                        <td>{{ $seller->full_name }}</td>
                                        <td>{{ $seller->display_email ?: '—' }}</td>
                                        @endif
                                        <td>
                                            @if($seller->seller_type === 'partilot')
                                                <span class="pl-status-pill is-pending">Partilot</span>
                                            @else
                                                <span class="pl-status-pill is-inactive">Externo</span>
                                            @endif
                                        </td>
                                        <td class="col-seller-p-metric">{{ $seller->participaciones_asignadas ?? 0 }}</td>
                                        <td class="col-seller-p-metric">{{ $seller->participaciones_vendidas ?? 0 }}</td>
                                        <td class="col-seller-p-metric">{{ $seller->participaciones_devueltas ?? 0 }}</td>
                                        <td class="{{ $deuda > 0 ? 'text-danger fw-semibold' : '' }}">{{ number_format($deuda, 2, ',', '.') }}€</td>
                                        @if(empty($hideEntityColumn))
                                        <td title="{{ $entidadesNombres }}">{{ $entidadesNombres ?: '—' }}</td>
                                        @endif
                                        <td title="{{ $entidadesProvincias }}">{{ $entidadesProvincias ?: ($entidad?->province ?? '—') }}</td>
                                        <td>
                                            <span class="pl-status-pill {{ $sellerStatusPill }}" title="{{ $seller->status_help }}">{{ $seller->status_text }}</span>
                                        </td>
                                        <td class="no-click text-end" style="cursor: default;">
                                            <div class="pl-row-actions">
                                                <a href="{{ route('sellers.show', $seller->id) }}" class="pl-row-action-btn" title="Ver ficha" onclick="event.stopPropagation();"><i class="ri-external-link-line"></i></a>
                                                @if($canEditOrDeleteSellers ?? false)
                                                <a href="{{ route('sellers.edit', $seller->id) }}" class="pl-row-action-btn" title="Editar" onclick="event.stopPropagation();"><i class="ri-pencil-line"></i></a>
                                                <form action="{{ route('sellers.destroy', $seller->id) }}" method="POST" style="display: inline;" onclick="event.stopPropagation();">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="pl-row-delete-btn" title="Eliminar" onclick="return confirm('¿Estás seguro de que quieres eliminar este vendedor?')">
                                                        <i class="ri-delete-bin-6-line"></i>
                                                    </button>
                                                </form>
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

                    <div class="{{ count($sellers) > 0 ? 'd-none' : '' }}">
                        <a href="{{url('groups')}}" style="border-radius: 30px; width: 180px; top: -12px; left: -12px; position: relative;" class="btn btn-md btn-dark float-start">
                            <img src="{{url('icons_/grupos.svg')}}" alt="" width="18px" style="position: relative; top: -1px;">
                         Gestión Grupos</a>
                         <div style="clear: both;"></div>
                        <div class="d-flex align-items-center gap-1">

                            
                            <div class="empty-tables">

                                <div>
                                    <img src="{{url('icons_/vendedores.svg')}}" alt="" width="80px">
                                </div>

                                <h3 class="mb-0">No hay Vendedores</h3>

                                <small>Añade Vendedores</small>

                                <br>

                                @if($canManageSellers ?? false)
                                <a href="{{ route('sellers.create') }}" style="border-radius: 30px; width: 150px;" class="btn btn-md btn-dark mt-2"><i style="position: relative; top: 2px;" class="ri-add-line"></i> Añadir</a>
                                @endif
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
    pageLength: 30
  });

  // Filas clickeables (excepto columna de acciones)
  $(document).on('click', '#example2 tbody tr.row-clickable', function(e) {
    if ($(e.target).closest('td.no-click').length) return;
    if ($(e.target).is('a') || $(e.target).is('button') || $(e.target).closest('a').length || $(e.target).closest('button').length) return;
    var href = $(this).data('href');
    if (href) window.location.href = href;
  });
  $(document).on('mouseenter', '#example2 tbody tr.row-clickable', function() {
    $(this).css('background-color', '#f8f9fa');
  }).on('mouseleave', '#example2 tbody tr.row-clickable', function() {
    $(this).css('background-color', '');
  });

</script>

@endsection