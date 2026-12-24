@extends('layouts.layout')

@section('title','Nueva Devolución')

@section('content')

<style>
    .form-wizard-element, .form-wizard-element label {
        cursor: pointer;
    }
    
    /* Asegurar que las clases active sean visibles */
    .form-wizard-element.active {
        background-color: #cccccc !important;
        color: #111 !important;
        filter: invert(1) !important;
    }
    .form-check-input:checked {
        border-color: #333;
    }

    .devolucion-paso {
        transition: all 0.3s ease;
    }

    .devolucion-paso table {
        margin-top: 20px;
    }

    .devolucion-paso .btn-seleccionar {
        border-radius: 20px;
        font-size: 12px;
        padding: 5px 15px;
    }

    .devolucion-paso .btn-volver {
        border-radius: 20px;
        font-size: 12px;
        padding: 5px 15px;
    }

    /* Animación para transiciones entre pasos */
    .devolucion-paso.fade-in {
        animation: fadeIn 0.3s ease-in;
    }

    @keyframes fadeIn {
        from { opacity: 0; transform: translateY(10px); }
        to { opacity: 1; transform: translateY(0); }
    }

    /* Estilos para las participaciones a devolver */
    .participacion-item {
        background: white;
        border: 1px solid #e0e0e0;
        border-radius: 12px;
        padding: 12px;
        margin-bottom: 10px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        transition: all 0.3s ease;
    }

    .participacion-item:hover {
        box-shadow: 0 2px 8px rgba(0,0,0,0.1);
    }

    .participacion-icon {
        width: 40px;
        height: 40px;
        background: #333;
        border-radius: 8px;
        display: flex;
        align-items: center;
        justify-content: center;
        margin-right: 12px;
    }

    .participacion-info {
        flex-grow: 1;
    }

    .participacion-numero {
        font-weight: bold;
        color: #333;
        margin-bottom: 4px;
    }

    .participacion-fecha {
        color: #666;
        font-size: 0.9em;
        display: flex;
        align-items: center;
        gap: 4px;
    }

    .participacion-estado {
        background: #28a745;
        color: white;
        padding: 2px 8px;
        border-radius: 12px;
        font-size: 0.8em;
        font-weight: bold;
        margin-top: 4px;
        display: inline-block;
    }

    @media (min-width: 992px) {
        .devolucion-wizard-content > .tab-pane > .form-card {
            height: calc(100vh - 245px) !important;
            min-height: 500px !important;
            max-height: calc(100vh - 245px) !important;
            overflow-y: auto;
            overflow-x: hidden;
        }
    }

    .form-wizard-element i {
        width: 24px;
        text-align: center;
        font-size: 18px;
        margin-right: 10px;
    }

    .btn-eliminar-participacion {
        background: #dc3545;
        color: white;
        border: none;
        border-radius: 8px;
        width: 32px;
        height: 32px;
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        transition: all 0.3s ease;
    }

    .btn-eliminar-participacion:hover {
        background: #c82333;
        transform: scale(1.1);
    }

    .grid-participaciones {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
        gap: 15px;
    }

    /* Estilos para el resumen de devolución */
    .resumen-devolucion {
        background: #f8f9fa;
        border-radius: 12px;
        padding: 20px;
        margin-bottom: 20px;
    }

    .resumen-item {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 8px 0;
        border-bottom: 1px solid #e9ecef;
    }

    .resumen-item:last-child {
        border-bottom: none;
        font-weight: bold;
        font-size: 1.1em;
    }

    /* Estilos para liquidación */
    .liquidacion-card {
        background: white;
        border: 1px solid #e0e0e0;
        border-radius: 12px;
        padding: 20px;
        margin-bottom: 15px;
        transition: all 0.3s ease;
    }

    .liquidacion-card:hover {
        box-shadow: 0 2px 8px rgba(0,0,0,0.1);
    }

    .liquidacion-header {
        display: flex;
        align-items: center;
        margin-bottom: 15px;
        padding-bottom: 10px;
        border-bottom: 1px solid #e9ecef;
    }

    .liquidacion-icon {
        width: 50px;
        height: 50px;
        background: #f8f9fa;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        margin-right: 15px;
    }

    .liquidacion-info h5 {
        margin: 0;
        color: #333;
    }

    .liquidacion-info small {
        color: #666;
    }

    .liquidacion-stats {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
        gap: 15px;
        margin-bottom: 15px;
    }

    .stat-item {
        text-align: center;
        padding: 10px;
        background: #f8f9fa;
        border-radius: 8px;
    }

    .stat-number {
        font-size: 1.5em;
        font-weight: bold;
        color: #333;
    }

    .stat-label {
        font-size: 0.8em;
        color: #666;
        margin-top: 5px;
    }

    .special-prize-card {
        border: 1px solid #f1c27d;
        border-radius: 14px;
        background: #fffdf8;
    }

    .special-prize-card .card-title {
        font-weight: 700;
    }

    .special-prize-restante {
        font-size: 1.1rem;
        font-weight: 700;
    }

    .special-prize-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 12px;
    }

    .special-prize-table-wrap {
        max-height: 260px;
        overflow: auto;
    }

    .special-prize-side-panel {
        height: 100%;
        display: flex;
        flex-direction: column;
        gap: 12px;
    }

    .special-prize-side-panel .asignaciones-box {
        flex: 1 1 auto;
        min-height: 0;
    }

    .tabla-scroll-fill .dataTables_wrapper {
        min-height: 658px;
    }

    .tabla-scroll-fill .dataTables_scrollBody {
        height: auto !important;
        max-height: none !important;
        min-height: 0 !important;
        overflow-y: visible !important;
    }

    #pasos_devolucion .form-card.bs {
        overflow: visible !important;
    }
</style>

<!-- Start Content-->
<div class="container-fluid">
    
    <div class="row">
        <div class="col-12">
            <div class="page-title-box">
                <div class="page-title-right">
                    <ol class="breadcrumb m-0">
                        <li class="breadcrumb-item"><a href="{{ route('devolutions.index') }}">Devoluciones</a></li>
                        <li class="breadcrumb-item active">Nueva Devolución</li>
                    </ol>
                </div>
                <h4 class="page-title">Devoluciones</h4>
            </div>
        </div>
    </div>     

    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-body">

                    <h4 class="header-title">
                        Nueva Devolución de Entidad
                    </h4>

                    <br>

                    <div class="row">
                        <div class="col-md-3" style="position: relative;">
                            <!-- Pasos del proceso (dinámicos según tipo de devolución) -->
                            <ul class="form-card bs mb-3 nav" id="wizard-steps">
                                <li class="nav-item">
                                    <div class="form-wizard-element active" id="step-1">
                                        <span>&nbsp;&nbsp;</span>
                                        <img src="{{url('assets/entidad.svg')}}" alt="">
                                        <label>Seleccionar Entidad</label>
                                    </div>
                                </li>
                                <li class="nav-item">
                                    <div class="form-wizard-element" id="step-2">
                                        <span>&nbsp;&nbsp;</span>
                                        <img src="{{url('icons_/usuarios.svg')}}" alt="">
                                        <label>Selec. Opción</label>
                                    </div>
                                </li>
                                <!-- Los pasos siguientes se cargarán dinámicamente -->
                            </ul>

                            <!-- Información de la entidad seleccionada -->
                            <div class="form-card bs mb-3" id="entity-info" style="display: none;">
                                <div class="row">
                                    <div class="col-4">
                                        <div class="photo-preview-3 logo-round" id="entity-info-image">
                                            <i class="ri-building-line"></i>
                                        </div>
                                    </div>
                                    <div class="col-8 text-center mt-2">
                                        <h3 class="mt-2 mb-0" id="entity-name">Entidad</h3>
                                        <i class="ri-map-pin-line"></i> <span id="entity-location">Ubicación</span>
                                    </div>
                                </div>
                            </div>

                            <!-- Información básica de la participación -->
                            <div class="form-card bs mb-3" id="participation-info" style="display: none;">
                                <div class="row align-items-center g-2">
                                    <div class="col-5">
                                        <div class="overflow-hidden d-flex align-items-center justify-content-center" style="width: 100%; aspect-ratio: 2 / 1; border-radius: 8px; background: #f5f6f8; border: 1px solid #eceef2;">
                                            <img id="participation-info-image" src="{{ url('icons_/participaciones.svg') }}" alt="" style="width: 100%; height: 100%; object-fit: contain;">
                                        </div>
                                    </div>
                                    <div class="col-7">
                                        <div class="fw-bold text-dark" style="font-size: 0.9rem;">Nº <span id="part-info-numero">—</span></div>
                                        <div class="small text-muted text-truncate" id="part-info-sorteo">—</div>
                                        <div class="small text-muted"><i class="ri-calendar-line me-1"></i><span id="part-info-fecha">—</span></div>
                                        <div class="d-flex flex-wrap gap-2 mt-1" style="font-size: 0.78rem;">
                                            <span>Juega: <strong id="part-info-juega">0,00€</strong></span>
                                            <span>Donativo: <strong id="part-info-donativo">0,00€</strong></span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <a href="{{ route('devolutions.index', !empty($liquidateBootstrap['tipo']) ? ['tipo' => $liquidateBootstrap['tipo']] : []) }}" style="border-radius: 30px; background-color: #333; color: #fff; padding: 10px 16px; font-weight: bolder;" class="btn btn-md btn-dark w-100 mt-2 d-flex align-items-center justify-content-center gap-2">
                                <i class="ri-arrow-left-circle-line" style="font-size: 18px;"></i>
                                <span>Atrás</span>
                            </a>
                        </div>

                        <div class="col-md-9 position-relative">
                            @if(!empty($liquidateBootstrap['from_liquidate']))
                            <div id="devolucion-bootstrap-loader" class="d-flex flex-column align-items-center justify-content-center py-5" style="min-height: 420px;">
                                <div class="spinner-border text-dark mb-3" role="status"></div>
                                <div class="text-muted fw-semibold">Cargando devolución...</div>
                            </div>
                            @endif
                            <div class="tabbable">
                                <div class="tab-content p-0 devolucion-wizard-content" style="{{ !empty($liquidateBootstrap['from_liquidate']) ? 'display: none;' : '' }}">
                                    
                                    <!-- Paso 1: Selección de Entidad -->
                                    <div class="tab-pane fade active show" id="paso-entidad">
                                        <div class="form-card bs" style="min-height: 658px;">
                                            <div class="d-flex justify-content-between align-items-center">
                                                <div>
                                                    <h4 class="mb-0 mt-1">Seleccionar Entidad</h4>
                                                    <small><i>Elige la entidad para la devolución</i></small>
                                                </div>
                                            </div>

                                            <br>

                                            <div class="table-responsive tabla-scroll-fill">
                                                <table id="tabla-entidades" class="table table-striped nowrap w-100">
                                                    <thead>
                                                        <tr>
                                                            <th>Imagen</th>
                                                            <th>ID</th>
                                                            <th>Entidad</th>
                                                            <th>Provincia</th>
                                                            <th>Localidad</th>
                                                            <th>Administración</th>
                                                            <th>Estado</th>
                                                            <th class="d-none">Seleccionar</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        <!-- Los datos se cargarán dinámicamente -->
                                                    </tbody>
                                                </table>
                                            </div>

                                            <div class="row">
                                                <div class="col-12 text-end">
                                                    <button type="button" style="border-radius: 30px; width: 200px; background-color: #e78307; color: #333; padding: 8px; font-weight: bolder; position: relative;" class="btn btn-md btn-light mt-2" id="btn-siguiente-entidad" disabled>
                                                        Siguiente
                                                        <i style="top: 6px; margin-left: 6px; font-size: 18px; position: absolute;" class="ri-arrow-right-circle-line"></i>
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Paso 2: Selección de Opción -->
                                    <div class="tab-pane fade" id="paso-opcion">
                                        <div class="form-card bs" style="min-height: 658px;">
                                            <div class="d-flex justify-content-between align-items-center">
                                                <div>
                                                    <h4 class="mb-0 mt-1">Seleccionar Tipo de Devolución</h4>
                                                    <small><i>Elige el tipo de devolución a realizar</i></small>
                                                </div>
                                                <div id="back-to-option-buttons">
                                                    <button type="button" class="btn btn-secondary btn-sm" id="back-option-button" style="border-radius: 30px;">
                                                        <i class="ri-arrow-left-line"></i> Volver a entidades
                                                    </button>
                                                </div>
                                            </div>

                                            <br>

                                            <!-- Mostrar información de la entidad -->
                                            <div class="form-group mt-2 mb-3 admin-box">
                                                <div class="row">
                                                    <div class="col-1">
                                                        <div class="photo-preview-3">
                                                            <i class="ri-building-line"></i>
                                                        </div>
                                                        <div style="clear: both;"></div>
                                                    </div>
                                                    <div class="col-4 text-center mt-3">
                                                        <h4 class="mt-0 mb-0" id="opcion-entity-name">Entidad</h4>
                                                        <small id="opcion-entity-province">Provincia</small> <br>
                                                        <small id="opcion-entity-admin">Administración</small>
                                                    </div>
                                                    <div class="col-3">
                                                        <div class="mt-3">
                                                            <span>Provincia: <span id="opcion-entity-province-2">N/A</span></span> <br>
                                                            <span>Dirección: <span id="opcion-entity-address">N/A</span></span>
                                                        </div>
                                                    </div>
                                                    <div class="col-3">
                                                        <div class="mt-3">
                                                            <span>Ciudad: <span id="opcion-entity-city">N/A</span></span> <br>
                                                            <span>Tel: <span id="opcion-entity-phone">N/A</span></span>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>

                                            <br>

                                            <!-- Opciones de tipo de devolución -->
                                            <div id="all-options-devolution">
                                                <div class="mt-4 text-center">
                                                    <div id="devolution-type-buttons">
                                                        <button class="btn btn-light btn-xl text-center m-2 bs" id="btn-devolucion-vendedor" style="border: 1px solid #f0f0f0; padding: 16px; width: 160px; border-radius: 16px;">
                                                            <img class="mt-2 mb-1" src="{{url('assets/vendedor.svg')}}" alt="" width="60%">
                                                            <h4 class="mb-0">Devolución <br> Vendedor</h4>
                                                        </button>

                                                        @if(!empty($canLiquidateToAdministration) || !empty($canFinalizeEntityToAdministration))
                                                        <button class="btn btn-light btn-xl text-center m-2 bs" id="btn-devolucion-administracion" style="border: 1px solid #f0f0f0; padding: 16px; width: 180px; border-radius: 16px; position: relative;">
                                                            {{-- <img class="mt-2 mb-1" src="{{url('assets/admin.svg')}}" alt="" width="60%"> --}}
                                                            <img class="mt-2 mb-1" src="{{url('assets/vendedor.svg')}}" alt="" width="60%">
                                                            <h4 class="mb-0">Devolución <br> Administración</h4>
                                                        </button>
                                                        @endif
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Paso 3 (Vendedor): Selección de Vendedor -->
                                    <div class="tab-pane fade" id="paso-vendedor">
                                        <div class="form-card bs" style="min-height: 658px;">
                                            <div class="d-flex justify-content-between align-items-center">
                                                <div>
                                                    <h4 class="mb-0 mt-1">Seleccionar Vendedor</h4>
                                                    <small><i>Elige el vendedor para la devolución</i></small>
                                                </div>
                                                <button id="btn-volver-opcion" class="btn btn-secondary btn-sm">
                                                    <i class="ri-arrow-left-line"></i> Volver a Opciones
                                                </button>
                                            </div>

                                            <br>

                                            <div class="table-responsive tabla-scroll-fill">
                                                <table id="tabla-vendedores" class="table table-striped nowrap w-100">
                                                    <thead>
                                                        <tr>
                                                            <th>ID</th>
                                                            <th>Nombre</th>
                                                            <th>Email</th>
                                                            <th>Teléfono</th>
                                                            <th>Estado</th>
                                                            <th class="d-none">Seleccionar</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        <!-- Los datos se cargarán dinámicamente -->
                                                    </tbody>
                                                </table>
                                            </div>

                                            <div class="row">
                                                <div class="col-12 text-end">
                                                    <button type="button" style="border-radius: 30px; width: 200px; background-color: #e78307; color: #333; padding: 8px; font-weight: bolder; position: relative;" class="btn btn-md btn-light mt-2" id="btn-siguiente-vendedor" disabled>
                                                        Siguiente
                                                        <i style="top: 6px; margin-left: 6px; font-size: 18px; position: absolute;" class="ri-arrow-right-circle-line"></i>
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Paso: Selección de Sorteo -->
                                    <div class="tab-pane fade" id="paso-sorteo">
                                        <div class="form-card bs" style="min-height: 658px;">
                                            <div class="d-flex justify-content-between align-items-center">
                                                <div>
                                                    <h4 class="mb-0 mt-1">Seleccionar Sorteo</h4>
                                                    <small><i>Elige el sorteo para la devolución</i></small>
                                                </div>
                                                <button id="btn-volver-desde-sorteo" class="btn btn-secondary btn-sm">
                                                    <i class="ri-arrow-left-line"></i> <span id="btn-volver-desde-sorteo-text">Volver a Opciones</span>
                                                </button>
                                            </div>

                                            <br>

                                            <div class="table-responsive tabla-scroll-fill">
                                                <table id="tabla-sorteos" class="table table-striped nowrap w-100">
                                                    <thead>
                                                        <tr>
                                                            <th>ID</th>
                                                            <th>Nombre Sorteo</th>
                                                            <th>Fecha Sorteo</th>
                                                            <th>Descripción</th>
                                                            <th class="d-none">Seleccionar</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        <!-- Los datos se cargarán dinámicamente -->
                                                    </tbody>
                                                </table>
                                            </div>

                                            <div class="row">
                                                <div class="col-12 text-end">
                                                    <button type="button" style="border-radius: 30px; width: 200px; background-color: #e78307; color: #333; padding: 8px; font-weight: bolder; position: relative;" class="btn btn-md btn-light mt-2" id="btn-siguiente-sorteo" disabled>
                                                        Siguiente
                                                        <i style="top: 6px; margin-left: 6px; font-size: 18px; position: absolute;" class="ri-arrow-right-circle-line"></i>
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Paso 3: Asignación de Participaciones -->
                                    <div class="tab-pane fade" id="paso-participaciones">
                                        <div class="form-card bs" style="min-height: 658px;">
                                            <div class="d-flex justify-content-between align-items-center">
                                                <div>
                                                    <h4 class="mb-0 mt-1">Indica las participaciones</h4>
                                                    <small><i>Individual o por rango</i></small>
                                                </div>
                                                <button id="btn-volver-sorteo-desde-participaciones" class="btn btn-secondary btn-sm">
                                                    <i class="ri-arrow-left-line"></i> Volver a Sorteos
                                                </button>
                                            </div>

                                            <br>

                                            <div class="row">
                                                <!-- Contenedor Resumen del Vendedor (caja blanca redondeada estilo tabla resumen) -->
                                                <div class="col-md-12 mb-3" id="bloque-resumen-vendedor" style="display: none;">
                                                    <div style="background: #ffffff; border: 1px solid #e5e7eb; border-radius: 16px; padding: 12px 18px; box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);">
                                                        <div class="table-responsive">
                                                            <table class="table pl-table mb-0 w-100">
                                                                <thead>
                                                                    <tr>
                                                                        <th id="resumen-sujeto-col">Vendedor</th>
                                                                        <th>Sorteo</th>
                                                                        <th>Número</th>
                                                                        <th id="resumen-entregadas-col">Entregadas</th>
                                                                        <th>Vendidas</th>
                                                                        <th>Disponibles</th>
                                                                        <th>Devueltas</th>
                                                                        <th>Anuladas</th>
                                                                    </tr>
                                                                </thead>
                                                                <tbody>
                                                                    <tr>
                                                                        <td class="fw-semibold" id="resumen-vendedor-nombre">—</td>
                                                                        <td id="seller-sum-sorteo">—</td>
                                                                        <td id="seller-sum-numero">—</td>
                                                                        <td id="seller-sum-entregadas">0</td>
                                                                        <td id="seller-sum-vendidas">0</td>
                                                                        <td class="fw-bold text-primary" id="seller-sum-disponibles">0</td>
                                                                        <td class="fw-bold text-success" id="seller-sum-devueltas">0</td>
                                                                        <td class="fw-bold text-danger" id="seller-sum-anuladas">0</td>
                                                                    </tr>
                                                                </tbody>
                                                            </table>
                                                        </div>
                                                        <div class="mt-2 d-flex justify-content-end" id="btn-digitales-info-wrap" style="display: none !important;">
                                                            <button type="button" class="btn btn-sm btn-outline-info rounded-pill px-3 fw-semibold" id="btn-info-digitales-entidad">
                                                                <i class="ri-information-line me-1"></i> Participaciones digitales
                                                            </button>
                                                        </div>
                                                    </div>
                                                </div>

                                                <!-- Sección: Selección de Reserva (si hay más de una se muestra el selector) -->
                                                <div class="col-md-12 mb-3" id="wrapper-seleccion-reserva">
                                                    <div class="form-card bs">
                                                        <div class="d-flex align-items-start p-3">
                                                            <div class="me-3">
                                                                <img src="{{url('icons_/sets.svg')}}" alt="" width="40px">
                                                            </div>
                                                            <div class="flex-grow-1">
                                                                <h4 class="m-0 fw-bold">Inventario de la reserva</h4>
                                                                <small class="text-muted">Por números jugados. Si hay varias opciones distintas, elige una.</small>
                                                                <div id="reserva-inventario-resumen" class="mt-2" style="display: none;">
                                                                    <div class="d-flex flex-wrap align-items-baseline gap-2">
                                                                        <span class="text-muted small">Números:</span>
                                                                        <span id="reserva-numeros-visibles" class="fw-bold fs-4 text-dark">—</span>
                                                                    </div>
                                                                    <div id="reserva-pool-aviso" class="mt-1" style="display: none;">
                                                                        <span class="badge bg-soft-info text-info">
                                                                            <i class="ri-stack-line"></i>
                                                                            <span id="reserva-pool-aviso-texto">Inventario unificado</span>
                                                                        </span>
                                                                    </div>
                                                                </div>
                                                                <small class="text-info d-block mt-1" id="reserva-ayuda-selector">
                                                                    <i class="ri-information-line"></i> Reservas con los mismos números se tratan como un solo inventario.
                                                                </small>
                                                            </div>
                                                            <div style="width: 40%;" id="contenedor-selector-reserva" class="d-none">
                                                                <label class="form-label small mb-1">Reserva</label>
                                                                <div class="input-group input-group-merge group-form">
                                                                    <select class="form-select" id="selector-reserva" style="border-radius: 30px;">
                                                                        <option value="">Seleccionar reserva...</option>
                                                                    </select>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>

                                                <!-- Participaciones disponibles para devolver (entidad o vendedor) -->
                                                <div class="col-md-12 mb-3" id="bloque-disponibles-devolver" style="display: none;">
                                                    <div class="form-card bs border-primary">
                                                        <div class="d-flex align-items-center p-3">
                                                            <div class="me-3">
                                                                <i class="ri-information-line text-primary" style="font-size: 1.5rem;"></i>
                                                            </div>
                                                            <div class="flex-grow-1">
                                                                <h5 class="m-0 fw-bold text-dark">Participaciones disponibles para devolver</h5>
                                                                <small class="text-muted" id="texto-tipo-disponibles">Como entidad en esta reserva</small>
                                                                <div class="mt-2">
                                                                    <span id="disponibles-devolver-total" class="fw-bold fs-5 text-primary">0</span>
                                                                    <span class="text-muted" id="disponibles-devolver-etiqueta-total"> total</span>
                                                                    <span class="ms-2 text-muted" id="disponibles-devolver-desglose">(<span id="disponibles-devolver-fisicas">0</span> físicas, <span id="disponibles-devolver-digitales">0</span> digitales)</span>
                                                                </div>
                                                                <small class="text-muted d-block mt-1" id="nota-disponibles-devolver">No se pueden devolver las ya vendidas.</small>
                                                                <div class="alert alert-info py-2 mt-2 mb-0 small" id="mensaje-digitales-entidad" style="display: none;">
                                                                    Las participaciones <strong>digitales</strong> no se asignan a vendedores (pool de la entidad).
                                                                    Al confirmar la devolución a administración, las digitales <strong>no vendidas</strong> de esta reserva se marcarán automáticamente como devueltas.
                                                                    Las digitales <strong>ya vendidas</strong> se incluirán en la liquidación.
                                                                    En este paso solo seleccionas manualmente las <strong>físicas</strong> a devolver.
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>

                                                <!-- Sección: Participaciones Por Rango -->
                                                <div class="col-md-12 mb-2">
                                                    <div class="alert alert-secondary py-2 px-3 mb-2 small d-none" id="aviso-sin-disponibles-devolver" style="border-radius: 12px;">
                                                        <i class="ri-information-line me-1"></i>
                                                        No quedan participaciones disponibles para devolver (todas han sido vendidas, devueltas o anuladas).
                                                    </div>
                                                    <div class="form-card bs" id="card-asignar-participaciones-devolver">
                                                        <div class="d-flex align-items-center py-2 px-3">
                                                            <div class="me-3">
                                                                <img src="{{url('icons_/participaciones.svg')}}" alt="" width="40px">
                                                            </div>
                                                            <div class="flex-grow-1">
                                                                <h4 class="m-0 fw-bold">Participaciones</h4>
                                                                <small class="text-muted">Por Rango</small>
                                                            </div>
                                                            <div class="d-flex gap-2" style="width: 70%;">
                                                                <div class="flex-fill">
                                                                    <label class="form-label small mb-1">Desde</label>
                                                                    <div class="input-group input-group-merge group-form">
                                                                        <input type="number" class="form-control" id="rango-desde" placeholder="Número inicial" style="border-radius: 30px;">
                                                                    </div>
                                                                </div>
                                                                <div class="flex-fill">
                                                                    <label class="form-label small mb-1">Hasta</label>
                                                                    <div class="input-group input-group-merge group-form">
                                                                        <input type="number" class="form-control" id="rango-hasta" placeholder="Número final" style="border-radius: 30px;">
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                        <div class="d-flex align-items-center p-3">
                                                            <div class="me-3">
                                                                <img src="{{url('icons_/participaciones.svg')}}" alt="" width="40px">
                                                            </div>
                                                            <div class="flex-grow-1">
                                                                <h4 class="m-0 fw-bold">Participación</h4>
                                                                <small class="text-muted">Participación Unidad</small>
                                                            </div>
                                                            <div class="d-flex gap-2 align-items-end" style="width: 70%;">
                                                                <div style="width: 50%;">
                                                                    <label class="form-label small mb-1">Participación</label>
                                                                    <div class="input-group input-group-merge group-form">
                                                                        <input type="number" class="form-control" id="participacion-unidad" placeholder="Número de participación" style="border-radius: 30px;">
                                                                    </div>
                                                                </div>
                                                                <div style="width: 50%;">
                                                                    <button type="button" class="btn btn-warning w-100" id="btn-asignar-participacion" style="border-radius: 30px; background-color: #e78307; color: #333; font-weight: bold;">
                                                                        Añadir
                                                                    </button>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>

                                            <div id="resumen-asignacion" style="display: block;">
                                                <div class="d-flex justify-content-between align-items-center mb-2">
                                                    <div>
                                                        <h4 class="mb-0 mt-1">Resumen de Devolución</h4>
                                                        <small><i>Comprueba las participaciones a devolver</i></small>
                                                    </div>
                                                </div>

                                                <!-- Estado vacío compacto para que los botones quepan de un golpe de vista -->
                                                <div id="estado-vacio-resumen" class="d-flex align-items-center justify-content-center py-3 px-3 mb-2" style="background: #f8f9fa; border: 1px dashed #dee2e6; border-radius: 16px;">
                                                    <div class="text-center py-2">
                                                        <img src="{{url('icons_/participaciones.svg')}}" alt="" width="44px" class="mb-2 opacity-75">
                                                        <h5 class="mb-0 fw-bold text-dark">No hay Participaciones</h5>
                                                        <small class="text-muted">Añade las participaciones a devolver</small>
                                                    </div>
                                                </div>

                                                <!-- Lista de participaciones asignadas -->
                                                <div id="lista-participaciones-asignadas" style="display: none;">
                                                    <div class="form-card bs" style="max-height: 400px; overflow-y: auto;">
                                                        <div class="grid-participaciones" id="grid-participaciones">
                                                            <!-- Las participaciones se cargarán dinámicamente aquí -->
                                                        </div>
                                                    </div>
                                                    
                                    <div class="d-flex justify-content-between align-items-center mt-3">
                                        <div class="d-flex align-items-center gap-3">
                                            <span class="fw-bold">Total a devolver:</span>
                                            <div class="form-card bs px-3 py-2">
                                                <span id="total-asignadas" class="fw-bold fs-4">0</span>
                                            </div>
                                            <span class="text-muted">|</span>
                                            <span class="fw-bold">Sets:</span>
                                            <div class="form-card bs px-3 py-2">
                                                <span id="total-sets" class="fw-bold fs-4">0</span>
                                            </div>
                                        </div>
                                    </div>
                                                </div>

                                                <!-- Barra unificada de acciones: Vender disponibles, Guardar, Guardar / Liquidar -->
                                                <div id="btn-continuar-sin-participaciones-container" class="d-flex flex-wrap justify-content-end gap-2 mt-2">
                                                    <button type="button" class="btn d-none" id="btn-ir-pago-premios-directo" style="border-radius: 30px; background-color: #e78307; color: #111827; font-weight: bold; padding: 10px 26px;">
                                                        <i class="ri-money-euro-circle-line me-1"></i> <span id="btn-ir-pago-premios-directo-text">Continuar a Resumen y Cierre</span>
                                                    </button>
                                                    <button type="button" class="btn d-none" id="btn-vender-disponibles" style="border-radius: 30px; background-color: #e78307; color: #333; font-weight: bold; padding: 10px 26px;">
                                                        <i class="ri-shopping-bag-3-line me-1"></i> Vender disponibles
                                                    </button>
                                                    <button type="button" class="btn" id="btn-aceptar-solo-devolucion" disabled style="border-radius: 30px; background-color: #333; color: #fff; font-weight: bold; padding: 10px 28px;">
                                                        Guardar
                                                    </button>
                                                    <button type="button" class="btn btn-warning" id="btn-terminar-asignacion" disabled style="border-radius: 30px; background-color: #e78307; color: #333; font-weight: bold; padding: 10px 28px;">
                                                        Guardar / Liquidar
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Paso: Anulación -->
                                    <div class="tab-pane fade" id="paso-anulacion">
                                        <div class="form-card bs" style="min-height: 658px;">
                                            <div class="d-flex justify-content-between align-items-center">
                                                <div>
                                                    <h4 class="mb-0 mt-1">Confirmar Anulación</h4>
                                                    <small><i>Revisa las participaciones a anular</i></small>
                                                </div>
                                                <button id="btn-volver-anulacion" class="btn btn-secondary btn-sm">
                                                    <i class="ri-arrow-left-line"></i> Volver
                                                </button>
                                            </div>

                                            <hr>

                                            <div class="alert alert-warning mb-4">
                                                <strong>La anulaci&oacute;n es para casos excepcionales</strong> (robo o p&eacute;rdida). Las participaciones anuladas <strong>no se podr&aacute;n volver a emitir</strong> y su importe no vuelve a estar disponible en la reserva.<br>
                                                Si quieres volver a emitirlas (por ejemplo, porque se han quemado o estropeado), no las anules: haz una <strong>devoluci&oacute;n</strong>.
                                            </div>

                                            <!-- Resumen de Participaciones a Anular -->
                                            <div class="row mb-4">
                                                <div class="col-12">
                                                    <h5>Participaciones Seleccionadas para Anular</h5>
                                                    <div id="anulacion-resumen-participaciones">
                                                        <!-- Se llenará dinámicamente -->
                                                    </div>
                                                </div>
                                            </div>

                                            <!-- Información de la Anulación -->
                                            <div class="row mb-4">
                                                <div class="col-md-6">
                                                    <div class="card">
                                                        <div class="card-header">
                                                            <h6 class="mb-0">Información de la Anulación</h6>
                                                        </div>
                                                        <div class="card-body">
                                                            <p><strong>Entidad:</strong> <span id="anulacion-entidad-nombre">-</span></p>
                                                            <p><strong>Sorteo:</strong> <span id="anulacion-sorteo-nombre">-</span></p>
                                                            <p><strong>Set:</strong> <span id="anulacion-set-nombre">-</span></p>
                                                            <p><strong>Total Participaciones:</strong> <span id="anulacion-total-participaciones" class="fw-bold">0</span></p>
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="col-md-6">
                                                    <div class="card">
                                                        <div class="card-header">
                                                            <h6 class="mb-0">Impacto en la Reserva</h6>
                                                        </div>
                                                        <div class="card-body">
                                                            <p><strong>Importe anulado:</strong> <span id="anulacion-monto-liberado" class="text-danger fw-bold">0.00&euro;</span></p>
                                                            <small class="text-muted">Importe (jugado + donativo) de las participaciones anuladas seg&uacute;n el precio de su set. <strong>No vuelve a estar disponible en la reserva.</strong></small>
                                                            <small id="anulacion-monto-aviso" class="text-warning d-block"></small>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>

                                            <!-- Motivo de Anulación -->
                                            <div class="row mb-4">
                                                <div class="col-12">
                                                    <label class="form-label fw-bold">Motivo de la Anulación</label>
                                                    <textarea class="form-control" id="anulacion-motivo" rows="3" placeholder="Describe el motivo de la anulación de estas participaciones..."></textarea>
                                                </div>
                                            </div>

                                            <!-- Botones de Acción -->
                                            <div class="row">
                                                <div class="col-12 text-end">
                                                    <button id="btn-cancelar-anulacion" class="btn btn-secondary me-2">
                                                        <i class="ri-close-line"></i> Cancelar
                                                    </button>
                                                    <button id="btn-confirmar-anulacion" class="btn btn-danger">
                                                        <i class="ri-check-line"></i> Confirmar Anulación
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Paso: Liquidación -->
                                    <div class="tab-pane fade" id="paso-liquidacion">
                                        <div class="form-card bs" style="min-height: 658px;">
                                            <div class="d-flex justify-content-between align-items-center">
                                                <div>
                                                    <h4 class="mb-0 mt-1" id="liquidacion-titulo">Liquidación</h4>
                                                    <small id="liquidacion-subtitulo"><i>Procesa la liquidación</i></small>
                                                </div>
                                                <button id="btn-volver-participaciones-final" class="btn btn-secondary btn-sm">
                                                    <i class="ri-arrow-left-line"></i> <span id="btn-volver-text">Volver</span>
                                                </button>
                                            </div>

                                            <hr>

                                            <!-- Contenedor para liquidación de VENDEDOR -->
                                            <div id="liquidacion-vendedor-container" style="display: none;">
                                                
                                                <!-- Selector de Sorteo -->
                                                <div class="row mb-4">
                                                    <div class="col-md-6">
                                                        <label class="form-label fw-bold">Selecciona un Sorteo</label>
                                                        <select class="form-select" id="vendedor-selector-sorteo-liquidacion">
                                                            <option value="">-- Selecciona un sorteo --</option>
                                                        </select>
                                                    </div>
                                                </div>

                                                <!-- Resumen de Liquidación -->
                                                <div id="vendedor-resumen-liquidacion-container" style="display: none;">
                                                <div class="row">
                                                    <div class="col-md-6">
                                                        <div class="card">
                                                            <div class="card-header">Resumen de Participaciones</div>
                                                            <div class="card-body">
                                                                <p><strong>Total Participaciones Asignadas:</strong> <span id="vendedor-settlement-total-participations" class="fw-bold fs-4">0</span></p>
                                                                <p><strong>Precio por Participación:</strong> <span id="vendedor-settlement-price-per-participation">0.00€</span></p>
                                                                <p><strong>Total a Liquidar:</strong> <span id="vendedor-settlement-total-amount" class="text-danger fw-bold">0.00€</span></p>
                                                </div>
                                                </div>
                                                    </div>
                                                    <div class="col-md-6">
                                                        <div class="card">
                                                            <div class="card-header">Liquidación Actual</div>
                                                            <div class="card-body">
                                                                <p><strong>Total Pagado:</strong> <span id="vendedor-settlement-total-paid" class="text-success fw-bold">0.00€</span></p>
                                                                <p><strong>Participaciones cubiertas por lo pagado:</strong> <span id="vendedor-settlement-liquidated-participations">0</span></p>
                                                                <p><strong>Pendiente por Liquidar:</strong> <span id="vendedor-settlement-pending-amount" class="text-warning fw-bold">0.00€</span></p>
                                                                <p><strong>Participaciones Pendientes:</strong> <span id="vendedor-settlement-pending-participations">0</span></p>
                                                            </div>
                                                        </div>
                                                </div>
                                            </div>

                                                <!-- Formas de Pago -->
                                                <div class="card mt-3">
                                                    <div class="card-body">
                                                        <h5 class="card-title">Registrar Pagos</h5>
                                                        <small class="text-muted">Puedes registrar múltiples formas de pago. Las participaciones no se fraccionan: el importe debe cubrir participaciones completas<span id="vendedor-settlement-multiplo-hint"></span>.</small>
                                                        
                                                        <div class="row mt-3">
                                                            <div class="col-8">
                                                                <!-- Pago en Efectivo -->
                                                                <div class="d-flex align-items-center mb-3 p-2 border rounded">
                                                                    <div class="me-3">
                                                                        <i class="ri-wallet-line text-success" style="font-size: 24px;"></i>
                                            </div>
                                                                    <div class="flex-grow-1">
                                                                        <strong>Pago en Efectivo</strong>
                                                                    </div>
                                                                    <div class="col-3">
                                                                        <input type="number" step="0.01" class="form-control vendedor-settlement-payment-input" placeholder="0.00€" id="vendedor-settlement-pago-efectivo">
                                        </div>
                                    </div>

                                                                <!-- Pago por Bizum -->
                                                                <div class="d-flex align-items-center mb-3 p-2 border rounded">
                                                                    <div class="me-3">
                                                                        <i class="ri-percent-line text-info" style="font-size: 24px;"></i>
                                                </div>
                                                                    <div class="flex-grow-1">
                                                                        <strong>Pago por Bizum</strong>
                                                                    </div>
                                                                    <div class="col-3">
                                                                        <input type="number" step="0.01" class="form-control vendedor-settlement-payment-input" placeholder="0.00€" id="vendedor-settlement-pago-bizum">
                                                                    </div>
                                                                </div>

                                                                <!-- Pago por Transferencia -->
                                                                <div class="d-flex align-items-center mb-3 p-2 border rounded">
                                                                    <div class="me-3">
                                                                        <i class="ri-building-line text-primary" style="font-size: 24px;"></i>
                                                                    </div>
                                                                    <div class="flex-grow-1">
                                                                        <strong>Pago por Transferencia</strong>
                                                                    </div>
                                                                    <div class="col-3">
                                                                        <input type="number" step="0.01" class="form-control vendedor-settlement-payment-input" placeholder="0.00€" id="vendedor-settlement-pago-transferencia">
                                                                    </div>
                                                                </div>

                                                                <div class="mb-3">
                                                                    <label for="vendedor-settlement-concepto" class="form-label mb-1"><strong>Concepto</strong> <small class="text-muted">(opcional, lo verá el vendedor en el aviso)</small></label>
                                                                    <input type="text" maxlength="255" class="form-control" id="vendedor-settlement-concepto" placeholder="Ej.: Entrega de 20 participaciones del Sorteo de Navidad">
                                                                </div>
                                                                <div class="alert alert-warning py-2 d-none" id="vendedor-settlement-importe-aviso"></div>
                                                            </div>

                                                            <div class="col-4">
                                                                <div class="text-center">
                                                                    <div class="border rounded p-3 mb-3 bg-light">
                                                                        <small class="text-muted">Pendiente a Pagar</small>
                                                                        <div class="text-danger h4" id="vendedor-settlement-pendiente-display">0,00€</div>
                                                                    </div>
                                                                    <div class="border rounded p-3 mb-3 bg-success bg-opacity-10">
                                                                        <small class="text-muted">A Pagar Ahora</small>
                                                                        <div class="text-success h4" id="vendedor-settlement-pagar-ahora">0,00€</div>
                                                                    </div>
                                                                    <div class="border rounded p-3 mb-3" id="vendedor-settlement-quedara-pendiente-container">
                                                                        <small class="text-muted">Quedará Pendiente</small>
                                                                        <div class="h5" id="vendedor-settlement-quedara-pendiente">0,00€</div>
                                                                    </div>
                                                                    <button type="button" class="btn btn-warning" id="btn-registrar-liquidacion-vendedor" style="border-radius: 30px; width: 100%;">
                                                                        <i class="ri-add-line"></i> Registrar Liquidación
                                                </button>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>
                                            </div>

                                                <!-- Historial de Liquidaciones -->
                                                <div class="card mt-3">
                                                    <div class="card-header">
                                                        <h5 class="card-title mb-0">Historial de Liquidaciones</h5>
                                                    </div>
                                                    <div class="card-body">
                                                        <div id="vendedor-historial-liquidaciones-container">
                                                            <p class="text-muted text-center">Selecciona un sorteo para ver el historial</p>
                                                        </div>
                                                    </div>
                                                </div>
                                                </div> <!-- Cierre vendedor-resumen-liquidacion-container -->
                                            </div> <!-- Cierre liquidacion-vendedor-container -->

                                            <!-- Contenedor para liquidación de ADMINISTRACIÓN -->
                                            <div id="liquidacion-administracion-container" style="display: none;">
                                                    <!-- Resumen del Vendedor en Liquidación (idéntico al de Indica las participaciones) -->
                                                    <div id="bloque-resumen-vendedor-liquidacion" class="mb-3" style="display: none;">
                                                        <div style="background: #ffffff; border: 1px solid #e5e7eb; border-radius: 16px; padding: 12px 18px; box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);">
                                                            <div class="table-responsive">
                                                                <table class="table pl-table mb-0 w-100">
                                                                    <thead>
                                                                        <tr>
                                                                            <th id="liq-resumen-sujeto-col">Vendedor</th>
                                                                            <th>Sorteo</th>
                                                                            <th>Número</th>
                                                                            <th id="liq-resumen-entregadas-col">Entregadas</th>
                                                                            <th>Vendidas</th>
                                                                            <th>Disponibles</th>
                                                                            <th>Devueltas</th>
                                                                            <th>Anuladas</th>
                                                                        </tr>
                                                                    </thead>
                                                                    <tbody>
                                                                        <tr>
                                                                            <td class="fw-semibold" id="liq-resumen-vendedor-nombre">—</td>
                                                                            <td id="liq-seller-sum-sorteo">—</td>
                                                                            <td id="liq-seller-sum-numero">—</td>
                                                                            <td id="liq-seller-sum-entregadas">0</td>
                                                                            <td id="liq-seller-sum-vendidas">0</td>
                                                                            <td class="fw-bold text-primary" id="liq-seller-sum-disponibles">0</td>
                                                                            <td class="fw-bold text-success" id="liq-seller-sum-devueltas">0</td>
                                                                            <td class="fw-bold text-danger" id="liq-seller-sum-anuladas">0</td>
                                                                        </tr>
                                                                    </tbody>
                                                                </table>
                                                            </div>
                                                        </div>
                                                    </div>

                                                    <!-- Resumen Devolución -->
                                                    <div class="card mb-3" id="card-resumen-devolucion-admin">
                                                        <div class="card-body">
                                                            <h5 class="card-title mb-1">Resumen Devolución</h5>
                                                            <small class="text-muted d-block mb-2" id="liquidacion-resumen-subtitulo">Resumen Devolución Administración</small>
                                                            <div class="alert alert-info py-2 mb-2 small" id="liquidacion-resumen-aviso-digitales">
                                                                <strong>Digitales (pool de la entidad):</strong> en una devolución parcial (Aceptar) no se tocan; al liquidar, las no vendidas se devuelven automáticamente a administración.
                                                                Las vendidas entran en la liquidación. Las físicas no devueltas se liquidan como vendidas.
                                                            </div>

                                                            <div class="row">
                                                                <div class="col-6">
                                                                    <div class="mb-2">
                                                                        <strong>Total Participaciones:</strong>
                                                                        <span id="liquidacion-total-participaciones">0</span>
                                                                    </div>
                                                                    <div class="mb-2">
                                                                        <strong>Ventas registradas:</strong>
                                                                        <span id="liquidacion-ventas-registradas">0</span>
                                                                    </div>
                                                                </div>
                                                                <div class="col-6">
                                                                    <div class="mb-2">
                                                                        <strong>Participaciones devueltas:</strong>
                                                                        <span id="liquidacion-participaciones-devueltas">0</span>
                                                                        <small class="text-muted d-block" id="liquidacion-devueltas-detalle"></small>
                                                                    </div>
                                                                    <div class="mb-2">
                                                                        <strong>Físicas pendientes:</strong>
                                                                        <span id="liquidacion-disponibles">0</span>
                                                                        <small class="text-muted d-block">Solo físicas; las digitales del pool solo se auto-devuelven al liquidar</small>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>

                                                    <!-- Liquidación Actual (estética unificada tabla pl-table) -->
                                                    <div id="liquidacion-actual-section" class="mb-3" style="background: #ffffff; border: 1px solid #e5e7eb; border-radius: 16px; padding: 12px 18px; box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);">
                                                        <div class="table-responsive">
                                                            <table class="table pl-table mb-0 w-100">
                                                                <thead>
                                                                    <tr>
                                                                        <th>Físicas Vend.</th>
                                                                        <th>Digitales Vend.</th>
                                                                        <th>Jugado Exacto</th>
                                                                        <th>Donativo</th>
                                                                        <th class="col-decimo-rounding">Décimos / Redondeo</th>
                                                                        <th>Total Liquidación</th>
                                                                        <th>Pagos Registrados</th>
                                                                        <th id="liquidacion-total-pagar-label">Saldo Pendiente</th>
                                                                    </tr>
                                                                </thead>
                                                                <tbody>
                                                                    <tr>
                                                                        <td class="fw-semibold" id="liquidacion-part-vendidas">0</td>
                                                                        <td class="fw-semibold" id="liquidacion-dig-vendidas">0</td>
                                                                        <td class="fw-semibold" id="liquidacion-jugado-exacto">0,00€</td>
                                                                        <td class="fw-semibold text-muted" id="liquidacion-donativo-vendido">0,00€</td>
                                                                        <td class="fw-semibold text-dark col-decimo-rounding" id="liquidacion-decimos-info">0 décimos</td>
                                                                        <td class="fw-bold text-dark" id="liquidacion-total-liquidacion">0,00€</td>
                                                                        <td class="fw-semibold text-success" id="liquidacion-pagos-registrados">0,00€</td>
                                                                        <td class="fw-bold text-danger" id="liquidacion-total-pagar">0,00€</td>
                                                                    </tr>
                                                                </tbody>
                                                            </table>
                                                        </div>
                                                    </div>

                                                    <div id="liquidacion-decimos-por-numero-box" class="mb-3" style="display: none; background: #ffffff; border: 1px solid #e5e7eb; border-radius: 16px; padding: 14px 18px; box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);">
                                                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                                                            <div class="d-flex align-items-center gap-2">
                                                                <i class="ri-ticket-2-line text-warning fs-5"></i>
                                                                <h6 class="fw-bold mb-0 text-dark">Décimos a entregar a la entidad (por cada número)</h6>
                                                            </div>
                                                            <span class="badge bg-dark-subtle text-dark fw-semibold" id="liquidacion-decimos-por-numero-resumen"></span>
                                                        </div>
                                                        <div class="table-responsive">
                                                            <table class="table table-sm mb-0 align-middle" style="font-size: 0.88rem;">
                                                                <thead>
                                                                    <tr class="text-muted">
                                                                        <th>Número</th>
                                                                        <th>Jugado en este número</th>
                                                                        <th>Décimos a entregar</th>
                                                                        <th>Importe décimos</th>
                                                                        <th>Redondeo</th>
                                                                    </tr>
                                                                </thead>
                                                                <tbody id="liquidacion-decimos-por-numero-body"></tbody>
                                                            </table>
                                                        </div>
                                                    </div>

                                                    <!-- Resumen explicativo claro para el Gestor de la Entidad -->
                                                    <div id="entidad-explicacion-liquidacion" class="mb-3" style="display: none; background: #ffffff; border: 1px solid #e5e7eb; border-radius: 16px; padding: 16px 20px; box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);">
                                                        <div class="d-flex align-items-center gap-2 mb-2">
                                                            <i class="ri-information-line text-primary fs-5"></i>
                                                            <h6 class="fw-bold mb-0 text-dark">Detalle de liquidación con la Administración y Donativo</h6>
                                                        </div>
                                                        <div class="table-responsive">
                                                            <table class="table table-sm mb-0 align-middle" style="font-size: 0.9rem;">
                                                                <tbody>
                                                                    <tr>
                                                                        <td class="text-secondary border-0 py-1" style="width: 38%;"><strong>1. Compra de décimos (redondeo al alza):</strong></td>
                                                                        <td class="text-dark border-0 py-1" id="entidad-exp-decimos">—</td>
                                                                    </tr>
                                                                    <tr>
                                                                        <td class="text-secondary border-0 py-1"><strong>2. Pagos ya registrados y saldo pendiente:</strong></td>
                                                                        <td class="text-dark border-0 py-1" id="entidad-exp-saldo">—</td>
                                                                    </tr>
                                                                    <tr>
                                                                        <td class="text-secondary border-0 py-1"><strong>3. Donativo recaudado (para la entidad):</strong></td>
                                                                        <td class="text-dark border-0 py-1" id="entidad-exp-donativo">—</td>
                                                                    </tr>
                                                                </tbody>
                                                            </table>
                                                        </div>
                                                    </div>

                                                    <!-- Asignación obligatoria para premio especial -->
                                                    <div class="card mb-3 special-prize-card" id="bloque-premio-especial" style="display:none;">
                                                        <div class="card-body">
                                                            <div class="d-flex justify-content-between align-items-start mb-2">
                                                                <div>
                                                                    <h5 class="card-title mb-1">Premio especial: Serie y fracción</h5>
                                                                    <small class="text-muted" id="special-prize-resumen-text">Debes registrar series/fracciones vendidas para poder cerrar la liquidación.</small>
                                                                </div>
                                                                <span class="badge bg-warning text-dark" id="special-prize-badge">Opcional</span>
                                                            </div>
                                                            <div class="alert alert-info py-2 mb-3" id="special-prize-requirement-alert">
                                                                Puedes registrar esta información de forma opcional en este sorteo.
                                                            </div>
                                                            <div class="alert alert-success py-2 mb-3" id="special-prize-match-alert" style="display:none;">
                                                                Esta entidad declara el décimo del premio especial. Corresponde cobrarlo a Loterías y Apuestas.
                                                            </div>

                                                            <div class="row g-3">
                                                                <div class="col-md-9">
                                                                    <div class="form-card bs mb-2" style="background:#f3f3f3;">
                                                                        <div class="d-flex align-items-center p-3">
                                                                            <div class="me-3">
                                                                                <img src="{{url('icons_/participaciones.svg')}}" alt="" width="28px">
                                                                            </div>
                                                                            <div class="flex-grow-1">
                                                                                <h5 class="m-0 fw-bold">Series Completas</h5>
                                                                                <small class="text-muted">Por Rango</small>
                                                                            </div>
                                                                            <div class="d-flex gap-2" style="width:70%;">
                                                                                <div class="flex-fill">
                                                                                    <label class="form-label small mb-1">Desde</label>
                                                                                    <input type="number" min="1" class="form-control" id="special-serie-rango-desde" placeholder="Número inicial" style="border-radius: 30px;">
                                                                                </div>
                                                                                <div class="flex-fill">
                                                                                    <label class="form-label small mb-1">Hasta</label>
                                                                                    <input type="number" min="1" class="form-control" id="special-serie-rango-hasta" placeholder="Número final" style="border-radius: 30px;">
                                                                                </div>
                                                                            </div>
                                                                        </div>
                                                                        <div class="d-flex align-items-center p-3 pt-0">
                                                                            <div class="me-3">
                                                                                <img src="{{url('icons_/participaciones.svg')}}" alt="" width="28px">
                                                                            </div>
                                                                            <div class="flex-grow-1">
                                                                                <h5 class="m-0 fw-bold">Serie</h5>
                                                                                <small class="text-muted">Por Unidad</small>
                                                                            </div>
                                                                            <div class="d-flex gap-2 align-items-end" style="width:70%;">
                                                                                <div style="width:50%;">
                                                                                    <label class="form-label small mb-1">Serie</label>
                                                                                    <input type="number" min="1" class="form-control" id="special-serie-unidad" placeholder="Número de serie" style="border-radius: 30px;">
                                                                                </div>
                                                                                <div style="width:50%;">
                                                                                    <button type="button" class="btn btn-warning w-100" id="btn-special-add-serie-unidad" style="border-radius: 30px; background-color: #e78307; color: #333; font-weight: bold;">Asignar</button>
                                                                                </div>
                                                                            </div>
                                                                        </div>
                                                                    </div>

                                                                    <div class="form-card bs" style="background:#f3f3f3;">
                                                                        <div class="d-flex align-items-center p-3">
                                                                            <div class="me-3">
                                                                                <img src="{{url('icons_/participaciones.svg')}}" alt="" width="28px">
                                                                            </div>
                                                                            <div class="flex-grow-1">
                                                                                <h5 class="m-0 fw-bold">Fracciones</h5>
                                                                                <small class="text-muted">Por Rango</small>
                                                                            </div>
                                                                            <div class="d-flex gap-2" style="width:70%;">
                                                                                <div class="flex-fill">
                                                                                    <label class="form-label small mb-1">Desde</label>
                                                                                    <input type="number" min="1" max="10" class="form-control" id="special-fraccion-rango-desde" placeholder="Número inicial" style="border-radius: 30px;">
                                                                                </div>
                                                                                <div class="flex-fill">
                                                                                    <label class="form-label small mb-1">Hasta</label>
                                                                                    <input type="number" min="1" max="10" class="form-control" id="special-fraccion-rango-hasta" placeholder="Número final" style="border-radius: 30px;">
                                                                                </div>
                                                                            </div>
                                                                        </div>
                                                                        <div class="d-flex align-items-center p-3 pt-0">
                                                                            <div class="me-3">
                                                                                <img src="{{url('icons_/participaciones.svg')}}" alt="" width="28px">
                                                                            </div>
                                                                            <div class="flex-grow-1">
                                                                                <h5 class="m-0 fw-bold">Fracción</h5>
                                                                                <small class="text-muted">Indica serie + fracción(es)</small>
                                                                            </div>
                                                                            <div class="d-flex gap-2 align-items-end" style="width:70%;">
                                                                                <div style="width:28%;">
                                                                                    <label class="form-label small mb-1">Serie</label>
                                                                                    <input type="number" min="1" class="form-control" id="special-fraccion-serie" placeholder="Serie" style="border-radius: 30px;">
                                                                                </div>
                                                                                <div style="width:28%;">
                                                                                    <label class="form-label small mb-1">Fracción</label>
                                                                                    <input type="number" min="1" max="10" class="form-control" id="special-fraccion-unidad" placeholder="Nº" style="border-radius: 30px;">
                                                                                </div>
                                                                                <div style="width:44%;">
                                                                                    <button type="button" class="btn btn-warning w-100" id="btn-special-add-fraccion-unidad" style="border-radius: 30px; background-color: #e78307; color: #333; font-weight: bold;">Asignar</button>
                                                                                </div>
                                                                            </div>
                                                                        </div>
                                                                    </div>
                                                                </div>

                                                                <div class="col-md-3">
                                                                    <div class="special-prize-side-panel">
                                                                        <div class="form-card bs asignaciones-box" style="background:#f8f8f8;">
                                                                            <div class="special-prize-table-wrap mb-0">
                                                                                <table class="table table-sm align-middle mb-0">
                                                                                    <thead>
                                                                                        <tr>
                                                                                            <th>SERIE</th>
                                                                                            <th>FRACCIONES</th>
                                                                                        </tr>
                                                                                    </thead>
                                                                                    <tbody id="special-prize-table-body">
                                                                                        <tr><td colspan="2" class="text-center text-muted">Sin asignaciones</td></tr>
                                                                                    </tbody>
                                                                                </table>
                                                                            </div>
                                                                        </div>

                                                                        <div class="form-card bs" style="background:#f8f8f8;">
                                                                            <div class="text-center fw-bold mb-2">RESTANTE</div>
                                                                            <div class="d-flex justify-content-between">
                                                                                <small class="text-muted">DÉCIMOS</small>
                                                                                <small class="text-muted">IMPORTE RESTANTE</small>
                                                                            </div>
                                                                            <div class="d-flex justify-content-between align-items-center">
                                                                                <div id="special-prize-restante-decimos" class="fw-bold fs-5 text-dark">0</div>
                                                                                <div id="special-prize-restante-importe" class="fw-bold fs-4 text-success">0,00€</div>
                                                                            </div>
                                                                        </div>
                                                                    </div>
                                                                </div>

                                                                <div class="col-md-3 offset-md-9">
                                                                    <div>
                                                                        <button type="button" class="btn btn-warning w-100" id="btn-special-reset" style="border-radius: 30px; background-color: #e78307; color: #333; font-weight: bold;">Limpiar</button>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>

                                                    <!-- Forma de Pago -->
                                                    <div id="forma-pago-section">
                                                    <div class="mb-2">
                                                        <h5 class="fw-bold mb-0">Forma de Pago</h5>
                                                        <small class="text-muted"><i>Registra una forma de pago</i></small>
                                                    </div>
                                                    <div style="background: #ffffff; border: 1px solid #eceef2; border-radius: 20px; padding: 20px; box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04);">
                                                        <div class="row g-3 align-items-stretch">
                                                            <div class="col-md-8 d-flex flex-column gap-3">
                                                                <!-- Pago en Efectivo -->
                                                                <div class="d-flex align-items-center justify-content-between gap-3" style="background: #f5f6f8; border-radius: 14px; padding: 14px 20px;">
                                                                    <div class="d-flex align-items-center gap-3">
                                                                        <i class="ri-money-euro-box-line text-dark" style="font-size: 26px;"></i>
                                                                        <div class="fw-bold" style="line-height: 1.2;">Pago<br>en Efectivo</div>
                                                                    </div>
                                                                    <div style="width: 55%;">
                                                                        <label class="form-label small text-muted mb-1" for="pago-efectivo-monto">Importe</label>
                                                                        <input type="number" step="0.01" class="form-control payment-input border-0 bg-white" placeholder="0.00€" id="pago-efectivo-monto" style="border-radius: 999px; height: 42px; padding: 0 16px;">
                                                                    </div>
                                                                </div>

                                                                <!-- Pago por Bizum -->
                                                                <div class="d-flex align-items-center justify-content-between gap-3" style="background: #f5f6f8; border-radius: 14px; padding: 14px 20px;">
                                                                    <div class="d-flex align-items-center gap-3">
                                                                        <i class="ri-percent-line text-dark" style="font-size: 26px;"></i>
                                                                        <div class="fw-bold" style="line-height: 1.2;">Pago<br>por Bizum</div>
                                                                    </div>
                                                                    <div style="width: 55%;">
                                                                        <label class="form-label small text-muted mb-1" for="pago-bizum-monto">Importe</label>
                                                                        <input type="number" step="0.01" class="form-control payment-input border-0 bg-white" placeholder="0.00€" id="pago-bizum-monto" style="border-radius: 999px; height: 42px; padding: 0 16px;">
                                                                    </div>
                                                                </div>

                                                                <!-- Pago por Transferencia -->
                                                                <div class="d-flex align-items-center justify-content-between gap-3" style="background: #f5f6f8; border-radius: 14px; padding: 14px 20px;">
                                                                    <div class="d-flex align-items-center gap-3">
                                                                        <i class="ri-bank-line text-dark" style="font-size: 26px;"></i>
                                                                        <div class="fw-bold" style="line-height: 1.2;">Pago<br>por Transferencia</div>
                                                                    </div>
                                                                    <div style="width: 55%;">
                                                                        <label class="form-label small text-muted mb-1" for="pago-transferencia-monto">Importe</label>
                                                                        <input type="number" step="0.01" class="form-control payment-input border-0 bg-white" placeholder="0.00€" id="pago-transferencia-monto" style="border-radius: 999px; height: 42px; padding: 0 16px;">
                                                                    </div>
                                                                </div>
                                                            </div>

                                                            <div class="col-md-4 d-flex flex-column justify-content-between gap-3">
                                                                <div class="d-flex flex-column justify-content-center align-items-center text-center flex-grow-1" style="background: #f5f6f8; border-radius: 16px; padding: 24px 16px;">
                                                                    <div class="fw-bold text-dark mb-2" style="font-size: 1rem;">Importe total</div>
                                                                    <div class="fw-bold text-success" id="liquidacion-importe-total" style="font-size: 1.9rem; line-height: 1.1;">0,00€</div>
                                                                    <div class="mt-3 small text-muted">
                                                                        Pagado ahora: <span class="fw-bold text-dark" id="total-pagado">0,00€</span>
                                                                    </div>
                                                                    <div class="mt-1 small text-danger" id="pendiente-container" style="display: none;">
                                                                        Pendiente: <span class="fw-bold" id="total-pendiente">0,00€</span>
                                                                    </div>
                                                                </div>

                                                                <button type="button" class="btn w-100" id="btn-aceptar-liquidacion" style="border-radius: 999px; background-color: #e78307; color: #111827; font-weight: 700; padding: 12px 20px;">
                                                                    Aceptar
                                                                </button>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    </div>

                                                    <!-- Cierre y Modalidad de Pago de Premios (Gestor de Entidad) -->
                                                    <div id="entidad-cierre-pago-premios-section" style="display: none;">
                                                        <div class="mb-2">
                                                            <h5 class="fw-bold mb-0">Definir forma de pago de premios</h5>
                                                            <small class="text-muted"><i>Indica cómo cobrarán los ganadores sus premios para finalizar el cierre</i></small>
                                                        </div>
                                                        <div style="background: #ffffff; border: 1px solid #eceef2; border-radius: 20px; padding: 20px; box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04);">
                                                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                                                                <div class="text-secondary small" style="max-width: 560px;">
                                                                    <strong class="text-dark d-block mb-1">¿Cómo se pagarán los premios de este sorteo?</strong>
                                                                    Al confirmar el cierre podrás elegir entre <strong>Pago presencial</strong> (fecha de inicio, días y horarios de cobro, dirección con Google Maps y contacto) o <strong>Pago online</strong> gestionado por Partilot.
                                                                    <div id="entidad-modalidad-pago-estado" class="mt-2 d-none"></div>
                                                                </div>
                                                                <button type="button" class="btn px-4" id="btn-entidad-elegir-modalidad-pago" style="border-radius: 999px; background-color: #e78307; color: #111827; font-weight: 700; padding: 12px 24px;">
                                                                    Definir forma de pago de premios y cerrar
                                                                </button>
                                                            </div>
                                                        </div>
                                                    </div>
                                        </div>
                                    </div>

                                </div>
                            </div>
                        </div>
                    </div>

                </div>
            </div>
        </div>
    </div>

</div>
</div>
<!-- End Content-->

<div class="modal fade" id="modal-premio-especial-obligatorio" tabindex="-1" aria-labelledby="modal-premio-especial-obligatorio-label" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 500px;">
        <div class="modal-content border-0 text-center" style="border-radius: 26px; box-shadow: 0 24px 60px rgba(15, 23, 42, 0.22); padding: 10px 14px;">
            <div class="modal-body px-4 py-4">
                <div class="mb-4 px-3 py-3" style="background-color: #ff0000; color: #ffffff; border-radius: 12px;">
                    <h4 class="fw-bold mb-0 text-white" id="modal-premio-especial-obligatorio-label" style="font-size: 21px; line-height: 1.25;">
                        ⚠️ ¡Atención! Se requiere Serie y fracción
                    </h4>
                </div>
                <p class="text-dark mb-2" style="font-size: 15px; line-height: 1.5;">
                    El sorteo que está liquidando incluye un <strong>Premio Especial a serie y fracción</strong>.
                </p>
                <p class="text-dark mb-4" style="font-size: 14.5px; line-height: 1.5;">
                    Para completar la liquidación, es necesario indicar las series y fracciones concretas vendidas a la entidad.
                    Sin esta información, el sistema no podrá calcular correctamente la posible asignación de premios a las participaciones.
                </p>
                <div class="d-flex justify-content-center gap-3">
                    <button type="button" class="btn fw-bold text-white px-4 py-2" data-bs-dismiss="modal"
                            style="background-color: #1e2329; border-color: #1e2329; border-radius: 30px; min-width: 150px; font-size: 15px;">
                        Cerrar
                    </button>
                    <button type="button" class="btn fw-bold text-dark px-4 py-2" id="btn-modal-premio-especial-gestionar"
                            style="background-color: #f59e0b; border-color: #f59e0b; border-radius: 30px; min-width: 150px; font-size: 15px;">
                        Gestionar
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modal-disponibles-antes-liquidar" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 520px;">
        <div class="modal-content border-0 text-center" style="border-radius: 26px; box-shadow: 0 24px 60px rgba(15, 23, 42, 0.22); padding: 10px 14px;">
            <div class="modal-body px-4 py-4">
                <h3 class="fw-bold text-dark mb-3" style="font-size: 25px;">Liquidación</h3>
                <p class="text-dark mb-1" style="font-size: 15.5px; line-height: 1.5;">
                    <strong>¡IMPORTANTE! Todas las participaciones que estén disponibles pasarán a considerarse vendidas.</strong>
                </p>
                <p class="text-muted mb-3" style="font-size: 14.5px;">
                    Seguidamente te enviamos al panel de liquidación (<span id="modal-disponibles-count">0</span> disponibles).
                </p>

                <div class="text-start mb-3">
                    <button class="btn btn-sm btn-light border rounded-pill px-3 w-100" type="button" data-bs-toggle="collapse" data-bs-target="#collapseDisponiblesList" aria-expanded="false">
                        <i class="ri-list-check me-1"></i> Ver detalle de participaciones disponibles
                    </button>
                    <div class="collapse mt-2" id="collapseDisponiblesList">
                        <div class="table-responsive border rounded" style="max-height: 200px; overflow-y: auto; border-radius: 12px !important;">
                            <table class="table table-sm table-striped align-middle mb-0">
                                <thead class="table-light sticky-top">
                                    <tr>
                                        <th>Participación</th>
                                        <th>Set</th>
                                        <th>Estado actual</th>
                                    </tr>
                                </thead>
                                <tbody id="modal-disponibles-tbody"></tbody>
                            </table>
                        </div>
                        <small id="modal-disponibles-trunc-note" class="text-muted d-none mt-1 d-block">
                            Mostrando las primeras 250 participaciones disponibles.
                        </small>
                    </div>
                </div>

                <div class="d-grid gap-2 mx-auto" style="max-width: 240px;">
                    <button type="button" class="btn fw-bold text-dark py-2" id="btn-continuar-desde-disponibles"
                            style="background-color: #f59e0b; border-color: #f59e0b; border-radius: 30px; font-size: 15px;">
                        Aceptar
                    </button>
                    <button type="button" class="btn fw-bold text-white py-2" data-bs-dismiss="modal"
                            style="background-color: #1e2329; border-color: #1e2329; border-radius: 30px; font-size: 15px;">
                        Cancelar
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modal-liquidacion-definitiva" tabindex="-1" aria-labelledby="modal-liquidacion-definitiva-label" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modal-liquidacion-definitiva-label">{{ config('legal_prizes.definitive_liquidation.title') }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-danger small mb-3">
                    <strong>Acción irreversible.</strong> {{ config('legal_prizes.definitive_liquidation.warning') }}
                </div>
                <label for="confirmacion-liquidacion-definitiva" class="form-label fw-semibold">
                    {{ config('legal_prizes.definitive_liquidation.confirmation_label') }}
                </label>
                <input type="text" class="form-control" id="confirmacion-liquidacion-definitiva" autocomplete="off" spellcheck="false">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-warning" id="btn-confirmar-liquidacion-definitiva" disabled style="border-radius: 30px;">
                    {{ config('legal_prizes.definitive_liquidation.confirm_button') }}
                </button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modal-modalidad-pago-premios" tabindex="-1" aria-labelledby="modal-modalidad-pago-premios-label" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modal-modalidad-pago-premios-label">Modalidad de pago de premios</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted">Selecciona cómo se gestionarán los premios de las participaciones vendidas tras el escrutinio.</p>
                <div class="alert alert-danger small mb-3">
                    <strong>Acción irreversible.</strong> {{ config('legal_prizes.payment_mode.irreversibility_warning') }}
                </div>

                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="card h-100 border p-3 mb-0" style="cursor: pointer;">
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="prize_payment_mode" id="prize-mode-presencial" value="presencial">
                                <span class="form-check-label fw-semibold">Opción A · Pago presencial</span>
                            </div>
                            <small class="text-muted d-block mt-2">La entidad paga en persona las participaciones físicas. Sin ingreso en PARTILOT salvo que existan participaciones digitales nativas vendidas.</small>
                        </label>
                    </div>
                    <div class="col-md-6">
                        <label class="card h-100 border p-3 mb-0" style="cursor: pointer;">
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="prize_payment_mode" id="prize-mode-online" value="online" data-online-payer="partilot">
                                <span class="form-check-label fw-semibold">Opción B · Pago online (PARTILOT)</span>
                            </div>
                            <small class="text-muted d-block mt-2">PARTILOT gestiona el cobro y la remesa SEPA. Requiere ingreso del 100% del importe premiado, firma de contrato y activación por superadministrador.</small>
                        </label>
                    </div>
                </div>

                {{-- Formulario flexible de datos de cobro presencial (visible solo al elegir Pago presencial) --}}
                <div id="bloque-pago-presencial-datos" class="border rounded p-3 mt-3 bg-light" style="display: none;">
                    <h6 class="fw-bold mb-2"><i class="ri-map-pin-time-line me-1"></i> Datos de pago presencial (visibles para los ganadores en la App)</h6>
                    <p class="small text-muted mb-3">Puedes indicar cuándo empezáis a pagar, los días y el sitio. Si falta el horario, el ganador verá los datos que sí hayáis cargado y el aviso de que la entidad está organizando los horarios. Luego se puede completar desde el panel de pago.</p>

                    <div class="row g-2 mb-3">
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold mb-1" for="presencial-start-date">Fecha inicio de pagos</label>
                            <input type="date" id="presencial-start-date" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold mb-1" for="presencial-phone">Teléfono de contacto</label>
                            <input type="text" id="presencial-phone" class="form-control form-control-sm" placeholder="Ej. 600 123 456">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold mb-1" for="presencial-email">Email de contacto</label>
                            <input type="email" id="presencial-email" class="form-control form-control-sm" placeholder="Ej. pagos@entidad.org">
                        </div>
                    </div>

                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label small fw-semibold mb-0">Días y horarios de pago</label>
                            <button type="button" id="btn-add-presencial-schedule" class="btn btn-outline-primary btn-sm py-0 px-2">
                                + Añadir horario
                            </button>
                        </div>
                        <div id="presencial-schedules-list" class="d-flex flex-column gap-2"></div>
                        <div class="mt-2">
                            <label class="form-label small text-muted mb-1" for="presencial-schedule-text">Resumen editable del horario (también puedes escribir días salteados o texto libre):</label>
                            <textarea id="presencial-schedule-text" class="form-control form-control-sm" rows="2" placeholder="Ej. Martes y Jueves de 17:00 a 19:00 · Sábados de 10:00 a 13:00"></textarea>
                        </div>
                    </div>

                    <div class="row g-2 mb-2">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold mb-1" for="presencial-address">Dirección del punto de pago</label>
                            <input type="text" id="presencial-address" class="form-control form-control-sm" placeholder="Calle, número, local o sede">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold mb-1" for="presencial-city">Localidad</label>
                            <input type="text" id="presencial-city" class="form-control form-control-sm" placeholder="Ciudad / municipio">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold mb-1" for="presencial-province">Provincia</label>
                            <input type="text" id="presencial-province" class="form-control form-control-sm" placeholder="Provincia">
                        </div>
                    </div>

                    <div class="row g-2 mb-2">
                        <div class="col-md-8">
                            <label class="form-label small fw-semibold mb-1" for="presencial-maps-url">Enlace / ubicación Google Maps</label>
                            <input type="url" id="presencial-maps-url" class="form-control form-control-sm" placeholder="https://maps.google.com/?q=...">
                        </div>
                        <div class="col-md-4 d-flex align-items-end gap-1">
                            <button type="button" id="btn-presencial-open-maps" class="btn btn-outline-secondary btn-sm w-50">
                                Buscar Maps
                            </button>
                            <button type="button" id="btn-presencial-geolocate" class="btn btn-outline-success btn-sm w-50">
                                Geolocalizar
                            </button>
                        </div>
                    </div>

                    <div>
                        <label class="form-label small fw-semibold mb-1" for="presencial-notes">Observaciones adicionales (opcional)</label>
                        <textarea id="presencial-notes" class="form-control form-control-sm" rows="2" placeholder="Ej. Imprescindible presentar la participación física original y DNI"></textarea>
                    </div>
                </div>

                <div class="form-check mt-4">
                    <input class="form-check-input" type="checkbox" id="prize-payment-mode-confirm">
                    <label class="form-check-label" for="prize-payment-mode-confirm">
                        {{ config('legal_prizes.payment_mode.confirm_checkbox_label') }}
                    </label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-warning" id="btn-confirmar-modalidad-pago" disabled>Aceptar y liquidar</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal información: Participaciones digitales autogestionadas -->
<div class="modal fade" id="modal-info-digitales" tabindex="-1" aria-labelledby="modalInfoDigitalesLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius: 18px; border: 1px solid #e5e7eb;">
            <div class="modal-header border-0 pb-1">
                <h5 class="modal-title fw-bold" id="modalInfoDigitalesLabel">
                    <i class="ri-information-line text-info me-1"></i> Participaciones digitales
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body pt-2">
                <div class="alert alert-info mb-3" style="border-radius: 12px;">
                    Las participaciones digitales se <strong>autogestionan</strong> en el sistema: al cerrar la devolución y proceder a liquidar, todas las participaciones digitales disponibles pasarán automáticamente a <strong>devueltas</strong> y se sumará el importe de las <strong>vendidas</strong> a la hora de la liquidación.
                </div>
                <div class="row g-2 text-center">
                    <div class="col-4">
                        <div class="p-2 rounded-3 bg-light border">
                            <div class="small text-muted">Emitidas</div>
                            <div class="fw-bold fs-5" id="modal-dig-total">0</div>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="p-2 rounded-3 bg-light border">
                            <div class="small text-muted">Vendidas</div>
                            <div class="fw-bold fs-5 text-success" id="modal-dig-vendidas">0</div>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="p-2 rounded-3 bg-light border">
                            <div class="small text-muted">Disponibles</div>
                            <div class="fw-bold fs-5 text-primary" id="modal-dig-disponibles">0</div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-dark rounded-pill px-4" data-bs-dismiss="modal">Entendido</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal confirmación: Guardar / Liquidar -->
<div class="modal fade" id="modal-guardar-liquidar" tabindex="-1" aria-labelledby="modalGuardarLiquidarLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius: 20px; border: 1px solid #e5e7eb; box-shadow: 0 18px 40px rgba(15, 23, 42, 0.14);">
            <div class="modal-header border-0 pb-2 pt-4 px-4">
                <div class="d-flex align-items-center gap-3">
                    <div class="d-flex align-items-center justify-content-center flex-shrink-0" style="width: 42px; height: 42px; border-radius: 12px; background: #fef3c7; color: #d97706;">
                        <i class="ri-alert-line fs-4"></i>
                    </div>
                    <div>
                        <h5 class="modal-title fw-bold mb-0 text-dark" id="modalGuardarLiquidarLabel">Confirmar cierre y liquidación</h5>
                        <div class="small text-muted">Revisa el resumen antes de confirmar</div>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body px-4 pt-2 pb-3">
                <div id="guardar-liquidar-warning-text" class="p-3 mb-3" style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 14px; font-size: 0.9rem; color: #334155;">
                    Se guardará la devolución de las participaciones indicadas y las disponibles restantes pasarán automáticamente a estado <strong>vendida</strong> para proceder a la liquidación.
                </div>
                <div class="p-3" style="background: #fef2f2; border: 1px solid #fecaca; border-radius: 12px; font-size: 0.85rem; color: #991b1b;">
                    <strong>Cierre definitivo e irreversible:</strong> una vez confirmado, el botón de devolución quedará deshabilitado y <strong>no podrá modificarse ni admitirse devoluciones posteriores de participaciones bajo ningún concepto</strong>. ¿Está seguro?
                </div>
                <div class="text-danger small mt-2 d-none" id="guardar-liquidar-error"></div>
            </div>
            <div class="modal-footer border-0 px-4 pb-4 pt-1">
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn rounded-pill px-4 fw-bold" id="btn-confirm-guardar-liquidar" style="background-color: #e78307; color: #111827;">Aceptar y Liquidar</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal confirmación genérica irreversible (Guardar devolución / Liquidar vendedor) -->
<div class="modal fade" id="modal-confirm-irreversible" tabindex="-1" aria-labelledby="modalConfirmIrreversibleLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius: 20px; border: 1px solid #e5e7eb; box-shadow: 0 18px 40px rgba(15, 23, 42, 0.14);">
            <div class="modal-header border-0 pb-2 pt-4 px-4">
                <div class="d-flex align-items-center gap-3">
                    <div class="d-flex align-items-center justify-content-center flex-shrink-0" style="width: 42px; height: 42px; border-radius: 12px; background: #fee2e2; color: #dc2626;">
                        <i class="ri-shield-check-line fs-4"></i>
                    </div>
                    <div>
                        <h5 class="modal-title fw-bold mb-0 text-dark" id="modalConfirmIrreversibleLabel">
                            <span id="confirm-irreversible-title">Confirmar acción definitiva</span>
                        </h5>
                        <div class="small text-muted">Operación irreversible</div>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body px-4 pt-2 pb-3">
                <div id="confirm-irreversible-body" class="p-3 mb-3" style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 14px; font-size: 0.9rem; color: #334155;"></div>
                <div class="p-3" style="background: #fef2f2; border: 1px solid #fecaca; border-radius: 12px; font-size: 0.85rem; color: #991b1b;">
                    <strong>Acción definitiva:</strong> esta operación no podrá modificarse ni deshacerse bajo ningún concepto. ¿Está seguro de continuar?
                </div>
            </div>
            <div class="modal-footer border-0 px-4 pb-4 pt-1">
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn rounded-pill px-4 fw-bold" id="btn-confirm-irreversible-accept" style="background-color: #e78307; color: #111827;">Sí, confirmar</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal opcional: enviar firma de vendedor offline a la App -->
<div class="modal fade" id="modal-offline-sign-to-app" tabindex="-1" aria-labelledby="modalOfflineSignToAppLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius: 20px; border: 1px solid #e5e7eb; box-shadow: 0 18px 40px rgba(15, 23, 42, 0.14);">
            <div class="modal-header border-0 pb-2 pt-4 px-4">
                <div class="d-flex align-items-center gap-3">
                    <div class="d-flex align-items-center justify-content-center flex-shrink-0" style="width: 42px; height: 42px; border-radius: 12px; background: #e0f2fe; color: #0284c7;">
                        <i class="ri-smartphone-line fs-4"></i>
                    </div>
                    <div>
                        <h5 class="modal-title fw-bold mb-0 text-dark" id="modalOfflineSignToAppLabel">Firma del vendedor offline</h5>
                        <div class="small text-muted">Notificación opcional a tu aplicación</div>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body px-4 pt-2 pb-3">
                <div class="p-3" style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 14px; font-size: 0.9rem; color: #334155;">
                    El vendedor seleccionado es <strong>offline</strong>. ¿Quieres enviar una notificación a tu aplicación móvil para que el vendedor firme en el momento, o prefieres no enviarla (podrás imprimir el PDF o recoger la firma desde el panel)?
                </div>
            </div>
            <div class="modal-footer border-0 px-4 pb-4 pt-1">
                <button type="button" class="btn btn-light rounded-pill px-4" id="btn-offline-sign-no">No enviar, solo guardar</button>
                <button type="button" class="btn rounded-pill px-4 fw-bold" id="btn-offline-sign-yes" style="background-color: #e78307; color: #111827;">Sí, enviar a mi App</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal confirmación: Vender todas las disponibles -->
<div class="modal fade" id="modal-sell-available" tabindex="-1" aria-labelledby="modalSellAvailableLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius: 16px;">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold" id="modalSellAvailableLabel">
                    <i class="ri-alert-line text-warning me-1"></i> Confirmar venta de disponibles
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-warning mb-3" id="sell-available-warning-text" style="border-radius: 12px;">
                    Esta acción es <strong>irreversible</strong>: todas las participaciones disponibles de la reserva seleccionada pasarán a estado <strong>vendida</strong> (devolución = 0) para poder terminar y transmitir el cierre a la administración.
                </div>
                <label for="sell-available-confirm-word" class="form-label fw-semibold">
                    Para confirmar, escribe exactamente la palabra <code>vender</code>:
                </label>
                <input type="text" class="form-control" id="sell-available-confirm-word" placeholder="vender" autocomplete="off" style="border-radius: 30px;">
                <div class="text-danger small mt-2 d-none" id="sell-available-error"></div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal" style="border-radius: 30px;">Cancelar</button>
                <button type="button" class="btn btn-dark" id="btn-confirm-sell-available" disabled style="border-radius: 30px;">Aceptar</button>
            </div>
        </div>
    </div>
</div>

@endsection

@section('scripts')

<script id="devolution-create-config" type="application/json">
{!! json_encode([
    'autoSelectEntityId' => $autoSelectEntityId ?? null,
    'liquidateBootstrap' => $liquidateBootstrap ?? null,
    'confirmationPhrase' => config('legal_prizes.definitive_liquidation.confirmation_phrase'),
    'doubleConfirmMessage' => config('legal_prizes.payment_mode.double_confirm_message'),
]) !!}
</script>

<script>
const DEVOLUTION_CONFIG = JSON.parse(document.getElementById('devolution-create-config')?.textContent || '{}');
function manejarAdvertenciaLiquidacionVendedores(xhr, payload, reenviarFn) {
    var data = xhr.responseJSON;
    if (!data) return false;

    // Bloqueo: vendedores con participaciones asignadas sin devolver.
    if ((xhr.status === 422 || xhr.status === 409) && data.warning_code === 'seller_assigned_pending') {
        mostrarAvisoLiquidacionVendedores(data, null);
        return true;
    }

    if (xhr.status === 409 && data.requires_confirmation
        && data.warning_code === 'seller_liquidation_pending'
        && !payload.acknowledge_seller_liquidation_warning) {
        mostrarAvisoLiquidacionVendedores(data, function () {
            payload.acknowledge_seller_liquidation_warning = true;
            reenviarFn(payload);
        });
        return true;
    }
    return false;
}

function escapeHtmlAviso(value) {
    return String(value == null ? '' : value).replace(/[&<>"']/g, function (c) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
}

function mostrarAvisoLiquidacionVendedores(data, onContinue) {
    var sellers = Array.isArray(data.sellers) ? data.sellers : [];
    var assignedTotal = parseInt(data.assigned_unsold_total, 10) || 0;
    var physicalTotal = parseInt(data.physical_in_hand_total, 10) || 0;
    var blocking = !!data.blocking || data.warning_code === 'seller_assigned_pending' || typeof onContinue !== 'function';
    var showAssigned = assignedTotal > 0 || physicalTotal > 0;
    var rows = sellers.map(function (s) {
        var assigned = parseInt(s.assigned_unsold, 10) || parseInt(s.physical_in_hand, 10) || 0;
        return '<tr><td>' + escapeHtmlAviso(s.name) + '</td>'
            + '<td class="text-end">' + (parseFloat(s.pending_amount) || 0).toFixed(2) + ' \u20ac</td>'
            + (showAssigned ? '<td class="text-end">' + assigned + '</td>' : '')
            + '</tr>';
    }).join('');
    var table = rows
        ? '<div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>Vendedor</th><th class="text-end">Importe pendiente</th>'
            + (showAssigned ? '<th class="text-end">Sin devolver</th>' : '')
            + '</tr></thead><tbody>' + rows + '</tbody></table></div>'
        : '';
    var physicalAlert = blocking
        ? '<div class="alert alert-danger" style="display:block;">Primero hay que hacer la <strong>devoluci\u00f3n vendedor \u2192 entidad</strong> de las participaciones no vendidas. Mientras sigan asignadas a vendedores no se puede liquidar ni devolver a la administraci\u00f3n.</div>'
        : '';
    var title = blocking ? 'Vendedores con participaciones sin devolver' : 'Vendedores con liquidaci\u00f3n pendiente';
    var footer = blocking
        ? '<button type="button" class="btn btn-warning" data-bs-dismiss="modal">Entendido</button>'
        : '<button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Revisar antes</button>'
            + '<button type="button" class="btn btn-danger" id="aviso-liquidacion-continuar">Continuar de todas formas</button>';
    var html = '<div class="modal fade" id="aviso-liquidacion-vendedores" tabindex="-1" data-bs-backdrop="static">'
        + '<div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content">'
        + '<div class="modal-header"><h5 class="modal-title">' + title + '</h5></div>'
        + '<div class="modal-body">' + physicalAlert
        + '<p>' + escapeHtmlAviso(data.message || 'Hay vendedores con liquidaci\u00f3n pendiente.') + '</p>' + table + '</div>'
        + '<div class="modal-footer">' + footer + '</div></div></div></div>';

    $('#aviso-liquidacion-vendedores').remove();
    $('body').append(html);
    var $modal = $('#aviso-liquidacion-vendedores');
    if (!blocking) {
        $modal.find('#aviso-liquidacion-continuar').on('click', function () {
            $modal.modal('hide');
            onContinue();
        });
    }
    $modal.on('hidden.bs.modal', function () { $modal.remove(); });
    $modal.modal('show');
}

$(document).ready(function() {
    // Variables globales
    let entidadSeleccionada = null;
    let sorteoSeleccionado = null;
    let setSeleccionado = null; // legacy / anulacion
    let reservaSeleccionada = null; // para asignación/devolución por reserva
    let participacionesAsignadas = [];
    let tipoDevolucion = null; // 'vendedor' o 'administracion'
    let vendedorSeleccionado = null;
    let liquidacionSummaryActual = null;
    let specialPrizeRequirement = { required: false, max_series: 0 };
    let specialPrizeRequirementKey = null;
    let specialPrizeAssignments = {};
    let specialPrizeIntroShown = false;
    let pendingLiquidacionData = null;
    
    // DataTables
    let tablaEntidades = null;
    let tablaSorteos = null;
    let tablaVendedores = null;

    // Asegurar que el primer paso está activo al cargar
    $('#step-1').addClass('active');
    
    // Inicializar DataTable de entidades al cargar la página
    inicializarDataTableEntidades();

    // Variable global para rastrear el paso actual
    let pasoActualGlobal = 'paso-entidad';
    
    const IS_ADMIN_PANEL_USER = @json(Auth::user()->isSuperAdmin() || Auth::user()->isAdministration());
    const CAN_FINALIZE_ENTITY_TO_ADMIN = @json(!empty($canFinalizeEntityToAdministration));

    function syncEntityAdminActionButtons() {
        const isEntityAdminCierre = tipoDevolucion === 'administracion' && !IS_ADMIN_PANEL_USER;
        if (isEntityAdminCierre) {
            $('#btn-terminar-asignacion').removeClass('d-none').text('Aceptar y liquidar');
            $('#btn-aceptar-solo-devolucion').text('Aceptar');
            $('#btn-confirmar-modalidad-pago').text('Finalizar cierre');
        } else {
            $('#btn-terminar-asignacion').removeClass('d-none').text('Guardar / Liquidar');
            $('#btn-aceptar-solo-devolucion').text('Guardar');
            $('#btn-confirmar-modalidad-pago').text('Aceptar y liquidar');
        }
    }

    // Función para construir dinámicamente los pasos del wizard
    function construirWizardPasos() {
        const wizardSteps = $('#wizard-steps');
        
        // Mantener los primeros 2 pasos siempre
        // Limpiar solo desde el paso 3 en adelante
        wizardSteps.find('li:gt(1)').remove();
        
        if (tipoDevolucion === 'vendedor') {
            // Flujo: Entidad -> Opción -> Vendedor -> Sorteo -> Participaciones -> Liquidación
            wizardSteps.append(`
                <li class="nav-item">
                    <div class="form-wizard-element" id="step-3">
                        <span>&nbsp;&nbsp;</span>
                        <img src="{{url('icons_/usuarios.svg')}}" alt="">
                        <label>Selec. Vendedor</label>
                    </div>
                </li>
                <li class="nav-item">
                    <div class="form-wizard-element" id="step-4">
                        <span>&nbsp;&nbsp;</span>
                        <img src="{{url('icons_/participaciones.svg')}}" alt="">
                        <label>Seleccionar Sorteo</label>
                    </div>
                </li>
                <li class="nav-item">
                    <div class="form-wizard-element" id="step-5">
                        <span>&nbsp;&nbsp;</span>
                        <img src="{{url('icons_/participaciones.svg')}}" alt="">
                        <label>Seleccionar Participaciones</label>
                    </div>
                </li>
                <li class="nav-item">
                    <div class="form-wizard-element" id="step-6">
                        <span>&nbsp;&nbsp;</span>
                        <i class="ri-money-euro-circle-line"></i>
                        <label>Liquidación</label>
                    </div>
                </li>
            `);
        } else if (tipoDevolucion === 'administracion') {
            // Flujo: Entidad -> Opción -> Sorteo -> Participaciones -> Liquidación
            wizardSteps.append(`
                <li class="nav-item">
                    <div class="form-wizard-element" id="step-3">
                        <span>&nbsp;&nbsp;</span>
                        <img src="{{url('icons_/participaciones.svg')}}" alt="">
                        <label>Seleccionar Sorteo</label>
                    </div>
                </li>
                <li class="nav-item">
                    <div class="form-wizard-element" id="step-4">
                        <span>&nbsp;&nbsp;</span>
                        <img src="{{url('icons_/participaciones.svg')}}" alt="">
                        <label>Seleccionar Participaciones</label>
                    </div>
                </li>
                <li class="nav-item">
                    <div class="form-wizard-element" id="step-5">
                        <span>&nbsp;&nbsp;</span>
                        <i class="ri-money-euro-circle-line"></i>
                        <label>${IS_ADMIN_PANEL_USER ? 'Liquidación' : 'Resumen y Cierre'}</label>
                    </div>
                </li>
            `);
        } else if (tipoDevolucion === 'anulacion') {
            // Flujo: Entidad -> Opción -> Sorteo -> Participaciones -> Confirmar Anulación
            wizardSteps.append(`
                <li class="nav-item">
                    <div class="form-wizard-element" id="step-3">
                        <span>&nbsp;&nbsp;</span>
                        <img src="{{url('icons_/participaciones.svg')}}" alt="">
                        <label>Seleccionar Sorteo</label>
                    </div>
                </li>
                <li class="nav-item">
                    <div class="form-wizard-element" id="step-4">
                        <span>&nbsp;&nbsp;</span>
                        <img src="{{url('icons_/participaciones.svg')}}" alt="">
                        <label>Seleccionar Participaciones</label>
                    </div>
                </li>
                <li class="nav-item">
                    <div class="form-wizard-element" id="step-5">
                        <span>&nbsp;&nbsp;</span>
                        <img src="{{url('icons_/cancel.svg')}}" alt="">
                        <label>Confirmar Anulación</label>
                    </div>
                </li>
            `);
        }
    }

    // Función para mostrar un paso específico
    function mostrarPaso(pasoId) {
        console.log('=== MOSTRAR PASO ===');
        console.log('Paso solicitado:', pasoId);
        console.log('Paso anterior:', pasoActualGlobal);
        
        $('.tab-pane').removeClass('active show');
        $('#' + pasoId).addClass('active show');
        
        // Actualizar la variable global del paso actual
        pasoActualGlobal = pasoId;
        console.log('pasoActualGlobal actualizado a:', pasoActualGlobal);
        
        // Actualizar indicadores de pasos con lógica de progreso
        actualizarIndicadoresPasos(pasoId);
        
        // En paso sorteo: texto del botón volver según tipo (Vendedor € Vendedores, Administración/Anulación € Opciones)
        if (pasoId === 'paso-sorteo') {
            const textoVolver = tipoDevolucion === 'vendedor' ? 'Volver a Vendedores' : 'Volver a Opciones';
            $('#btn-volver-desde-sorteo-text').text(textoVolver);
        }
        // En paso participaciones: actualizar conteo de disponibles para devolver (entidad o vendedor)
        if (pasoId === 'paso-participaciones' && typeof actualizarDisponiblesParaDevolver === 'function') {
            actualizarDisponiblesParaDevolver();
        }
        
        // Inicializar DataTables según el paso
        if (pasoId === 'paso-entidad' && !tablaEntidades) {
            inicializarDataTableEntidades();
        }
        
        console.log('=== FIN MOSTRAR PASO ===');
    }

    // Función para actualizar los indicadores de pasos (dinámico según tipo de devolución)
    function actualizarIndicadoresPasos(pasoActual) {
        console.log('=== ACTUALIZANDO INDICADORES ===');
        console.log('Paso actual recibido:', pasoActual);
        console.log('Tipo devolución:', tipoDevolucion);
        
        let pasosOrden = [];
        
        if (tipoDevolucion === 'vendedor') {
            // Flujo con vendedor: Entidad -> Opción -> Vendedor -> Sorteo -> Participaciones -> Liquidación
            pasosOrden = [
                'paso-entidad',
                'paso-opcion',
                'paso-vendedor',
                'paso-sorteo',
                'paso-participaciones',
                'paso-liquidacion'
            ];
        } else if (tipoDevolucion === 'administracion') {
            // Flujo sin vendedor: Entidad -> Opción -> Sorteo -> Participaciones -> Liquidación / Pago de premios
            pasosOrden = ['paso-entidad', 'paso-opcion', 'paso-sorteo', 'paso-participaciones', 'paso-liquidacion'];
        } else if (tipoDevolucion === 'anulacion') {
            // Flujo anulación: Entidad -> Opción -> Sorteo -> Participaciones -> Confirmar Anulación
            pasosOrden = [
                'paso-entidad',
                'paso-opcion',
                'paso-sorteo',
                'paso-participaciones',
                'paso-anulacion'
            ];
        } else {
            // Flujo inicial (solo mostrar entidad y opción)
            pasosOrden = [
                'paso-entidad',
                'paso-opcion'
            ];
        }
        
        // Encontrar el índice del paso actual
        const indiceActual = pasosOrden.indexOf(pasoActual);
        console.log('Índice encontrado:', indiceActual);
        
        if (indiceActual === -1) {
            console.error('Paso no encontrado:', pasoActual);
            return;
        }
        
        // Limpiar todas las clases activas primero
        $('.form-wizard-element').removeClass('active');
        
        // Activar SOLO el paso actual
        const stepId = `step-${indiceActual + 1}`;
        const elemento = $('#' + stepId);
        
        console.log('Activando elemento:', stepId, 'Elemento encontrado:', elemento.length > 0);
        
        if (elemento.length > 0) {
            elemento.addClass('active');
        }
        
        console.log('=== FIN ACTUALIZACIÓN ===');
    }


    // Función para inicializar DataTable de entidades
    function inicializarDataTableEntidades() {
        if (tablaEntidades) return;
        
        tablaEntidades = $('#tabla-entidades').DataTable({
            "select": { style: "single" },
            "ordering": true,
            "sorting": true,
            "scrollX": true,
            "scrollCollapse": true,
            "language": {
                url: '//cdn.datatables.net/plug-ins/1.13.7/i18n/es-ES.json'
            },
            "pageLength": 20,
            "lengthMenu": [[20, 50, 100, -1], [20, 50, 100, "Todos"]],
            "ajax": {
                "url": "{{ route('devolutions.entities') }}",
                "type": "GET",
                "dataSrc": "entities"
            },
            "columns": [
                {
                    "data": "image",
                    "orderable": false,
                    "render": function(data, type, row) {
                        if (data) {
                            const url = "{{ asset('uploads/') }}/" + data;
                            return `<div class="photo-preview-3 logo-round" style="width: 40px; height: 40px; min-width: 40px; min-height: 40px; background-image: url('${url}');"></div>`;
                        }
                        return `<div class="photo-preview-3 logo-round" style="width: 40px; height: 40px; min-width: 40px; min-height: 40px;"><img src="{{ url('assets/entidad.svg') }}" alt="" width="24" style="object-fit: contain;"></div>`;
                    }
                },
                { "data": "id" },
                { "data": "name" },
                { "data": "province" },
                { "data": "city" },
                { "data": "administration_name", "defaultContent": "N/A" },
                { 
                    "data": "status",
                    "render": function(data, type, row) {
                        const badgeClass = data === 'activo' ? 'bg-success' : (data === 'inactivo' ? 'bg-danger' : 'bg-secondary');
                        return `<span class="badge ${badgeClass}">${data}</span>`;
                    }
                },
                {
                    "data": null,
                    "render": function(data, type, row) {
                        const isActive = row.status === 'activo';
                        const disabled = isActive ? '' : ' disabled';
                        return `
                            <div class="form-check">
                                <input class="form-check-input seleccionar-entidad" type="radio" name="entity_id" value="${row.id}" id="entity_${row.id}" data-entity-id="${row.id}"${disabled}>
                                <label class="form-check-label" for="entity_${row.id}">Seleccionar</label>
                            </div>
                        `;
                    },
                    "orderable": false
                }
            ],
            "columnDefs": [
                { "targets": -1, "className": "d-none" }
            ],
            "createdRow": function(row, data) {
                $(row).addClass('selectable-row');
                if (data.status !== 'activo') {
                    $(row).addClass('entity-inactive').css('cursor', 'not-allowed');
                } else {
                    $(row).css('cursor', 'pointer');
                }
            },
            "initComplete": function(settings, json) {
                actualizarIndicadoresPasos(pasoActualGlobal);
            },
            "drawCallback": function(settings) {
                actualizarIndicadoresPasos(pasoActualGlobal);
                if (DEVOLUTION_CONFIG.liquidateBootstrap && DEVOLUTION_CONFIG.liquidateBootstrap.from_liquidate) {
                    return;
                }
                if (DEVOLUTION_CONFIG.autoSelectEntityId && !entidadSeleccionada && tablaEntidades) {
                    const $radio = $('#tabla-entidades .seleccionar-entidad[value="' + Number(DEVOLUTION_CONFIG.autoSelectEntityId) + '"]:not(:disabled)').first();
                    if ($radio.length) {
                        $radio.prop('checked', true).trigger('change');
                        $('#btn-siguiente-entidad').prop('disabled', false);
                        setTimeout(function() { $('#btn-siguiente-entidad').trigger('click'); }, 150);
                    }
                }
            }
        });
    }

    function inicializarDataTableSorteos() {
        if (tablaSorteos) return;
        
        tablaSorteos = $('#tabla-sorteos').DataTable({
            "select": { style: "single" },
            "ordering": true,
            "sorting": true,
            "scrollX": true,
            "scrollCollapse": true,
            "language": {
                url: '//cdn.datatables.net/plug-ins/1.13.7/i18n/es-ES.json'
            },
            "pageLength": 20,
            "lengthMenu": [[20, 50, 100, -1], [20, 50, 100, "Todos"]],
            "ajax": {
                "url": "{{ route('devolutions.lotteries') }}",
                "type": "GET",
                "data": function(d) {
                    d.entity_id = entidadSeleccionada.id;
                },
                "dataSrc": "lotteries"
            },
            "columns": [
                { "data": "id" },
                { "data": "name" },
                { 
                    "data": "draw_date",
                    "render": function(data, type, row) {
                        return data ? new Date(data).toLocaleDateString('es-ES') : 'N/A';
                    }
                },
                { "data": "description", "defaultContent": "N/A" },
                {
                    "data": null,
                    "render": function(data, type, row) {
                        return `
                            <div class="form-check">
                                <input class="form-check-input seleccionar-sorteo" type="radio" name="lottery_id" value="${row.id}" id="lottery_${row.id}" data-lottery-id="${row.id}" data-lottery-name="${row.name || ''}">
                                <label class="form-check-label" for="lottery_${row.id}">Seleccionar</label>
                            </div>
                        `;
                    },
                    "orderable": false
                }
            ],
            "columnDefs": [
                { "targets": -1, "className": "d-none" }
            ],
            "createdRow": function(row) {
                $(row).addClass('selectable-row').css('cursor', 'pointer');
            },
            "initComplete": function(settings, json) {
                actualizarIndicadoresPasos(pasoActualGlobal);
            },
            "drawCallback": function(settings) {
                actualizarIndicadoresPasos(pasoActualGlobal);
            }
        });
    }

    // Función para inicializar DataTable de vendedores
    function inicializarDataTableVendedores() {
        if (tablaVendedores) {
            tablaVendedores.ajax.reload();
            return;
        }
        
        tablaVendedores = $('#tabla-vendedores').DataTable({
            "select": { style: "single" },
            "ordering": true,
            "sorting": true,
            "scrollX": true,
            "scrollCollapse": true,
            "language": {
                url: '//cdn.datatables.net/plug-ins/1.13.7/i18n/es-ES.json'
            },
            "pageLength": 20,
            "lengthMenu": [[20, 50, 100, -1], [20, 50, 100, "Todos"]],
            "ajax": {
                "url": "{{ route('devolutions.sellers') }}",
                "type": "GET",
                "data": function(d) {
                    d.entity_id = entidadSeleccionada.id;
                },
                "dataSrc": "sellers"
            },
            "columns": [
                { "data": "id" },
                { 
                    "data": null,
                    "render": function(data, type, row) {
                        const nombre = row.user ? `${row.user.name || ''} ${row.user.last_name || ''}`.trim() : 'N/A';
                        return nombre || 'Sin nombre';
                    }
                },
                { 
                    "data": null,
                    "render": function(data, type, row) {
                        return row.user && row.user.email ? row.user.email : 'N/A';
                    }
                },
                { 
                    "data": null,
                    "render": function(data, type, row) {
                        return row.user && row.user.phone ? row.user.phone : 'N/A';
                    }
                },
                { 
                    "data": "status",
                    "render": function(data, type, row) {
                        const statusMap = { active: ['Activo', 'bg-success'], pending: ['Pendiente', 'bg-warning text-dark'], blocked: ['Bloqueado', 'bg-secondary'], inactive: ['Inactivo', 'bg-danger'] };
                        const [statusText, badgeClass] = statusMap[data] || ['Inactivo', 'bg-danger'];
                        return `<span class="badge ${badgeClass}">${statusText}</span>`;
                    }
                },
                {
                    "data": null,
                    "render": function(data, type, row) {
                        return `
                            <div class="form-check">
                                <input class="form-check-input seleccionar-vendedor" type="radio" name="seller_id" value="${row.id}" id="seller_${row.id}" data-seller-id="${row.id}">
                                <label class="form-check-label" for="seller_${row.id}">Seleccionar</label>
                            </div>
                        `;
                    },
                    "orderable": false
                }
            ],
            "columnDefs": [
                { "targets": -1, "className": "d-none" }
            ],
            "createdRow": function(row) {
                $(row).addClass('selectable-row').css('cursor', 'pointer');
            },
            "initComplete": function(settings, json) {
                actualizarIndicadoresPasos(pasoActualGlobal);
            },
            "drawCallback": function(settings) {
                actualizarIndicadoresPasos(pasoActualGlobal);
            }
        });
    }

    // Event listeners
    $(document).on('change', '.seleccionar-entidad', function() {
        const entityId = $(this).data('entity-id');
        const row = $(this).closest('tr');
        const rowData = tablaEntidades && tablaEntidades.row(row).data ? tablaEntidades.row(row).data() : null;
        const entityData = {
            id: entityId,
            name: rowData ? rowData.name : row.find('td:eq(2)').text(),
            province: rowData ? rowData.province : row.find('td:eq(3)').text(),
            city: rowData ? rowData.city : row.find('td:eq(4)').text(),
            administration: rowData ? rowData.administration_name : row.find('td:eq(5)').text(),
            image: rowData ? rowData.image : null,
            address: 'N/A',
            phone: 'N/A'
        };
        
        entidadSeleccionada = entityData;
        
        // Mostrar información de la entidad en varias secciones
        $('#entity-name').text(entityData.name);
        $('#entity-location').text(`${entityData.province}, ${entityData.city}`);
        const $imgDiv = $('#entity-info-image');
        if (entityData.image) {
            $imgDiv.css('background-image', "url('{{ asset('uploads/') }}/" + entityData.image.replace(/'/g, "\\'") + "')");
            $imgDiv.find('i').remove();
        } else {
            $imgDiv.css('background-image', '');
            if (!$imgDiv.find('i').length) $imgDiv.append('<i class="ri-building-line"></i>');
        }
        $('#entity-info').show();
        
        // También en la sección de opciones
        $('#opcion-entity-name').text(entityData.name);
        $('#opcion-entity-province').text(entityData.province);
        $('#opcion-entity-admin').text(entityData.administration);
        $('#opcion-entity-province-2').text(entityData.province);
        $('#opcion-entity-city').text(entityData.city);
        $('#opcion-entity-address').text(entityData.address);
        $('#opcion-entity-phone').text(entityData.phone);
        
        $('#btn-siguiente-entidad').prop('disabled', false);
    });

    $(document).on('change', '.seleccionar-vendedor', function() {
        const sellerId = $(this).data('seller-id');
        const row = $(this).closest('tr');
        vendedorSeleccionado = {
            id: sellerId,
            name: row.find('td:eq(1)').text(),
            email: row.find('td:eq(2)').text()
        };
        $('#btn-siguiente-vendedor').prop('disabled', false);
    });

    $(document).on('change', '.seleccionar-sorteo', function() {
        const lotteryId = $(this).data('lottery-id');
        const lotteryName = $(this).data('lottery-name');
        sorteoSeleccionado = { 
            id: lotteryId,
            name: lotteryName,
            lottery_name: lotteryName
        };
        console.log('Sorteo seleccionado:', sorteoSeleccionado);
        $('#btn-siguiente-sorteo').prop('disabled', false);
    });

    // Clic en fila para seleccionar (tablas con selectable-row); no permitir seleccionar entidad inactiva
    $(document).on('click', '#tabla-entidades tbody tr.selectable-row', function(e) {
        if ($(this).hasClass('entity-inactive')) return;
        if (!$(e.target).closest('.form-check').length) {
            $(this).find('.seleccionar-entidad').prop('checked', true).trigger('change');
        }
    });
    $(document).on('click', '#tabla-vendedores tbody tr.selectable-row', function(e) {
        if (!$(e.target).closest('.form-check').length) {
            $(this).find('.seleccionar-vendedor').prop('checked', true).trigger('change');
        }
    });
    $(document).on('click', '#tabla-sorteos tbody tr.selectable-row', function(e) {
        if (!$(e.target).closest('.form-check').length) {
            $(this).find('.seleccionar-sorteo').prop('checked', true).trigger('change');
        }
    });

    // Navegación entre pasos
    $('#btn-siguiente-entidad').click(function() {
        if (entidadSeleccionada) {
            mostrarPaso('paso-opcion');
        }
    });

    // Botones de selección de tipo de devolución
    $('#btn-devolucion-vendedor').click(function() {
        // Resetear participaciones seleccionadas al cambiar tipo
        participacionesAsignadas = [];
        actualizarResumenAsignacion();
        
        tipoDevolucion = 'vendedor';
        specialPrizeRequirement = { required: false, max_series: 0 };
        specialPrizeAssignments = {};
        specialPrizeIntroShown = false;
        renderSpecialPrizeSection();
        syncEntityAdminActionButtons();
        construirWizardPasos();
        mostrarPaso('paso-vendedor');
        inicializarDataTableVendedores();
    });

    $('#btn-devolucion-administracion').click(function() {
        // Resetear participaciones seleccionadas al cambiar tipo
        participacionesAsignadas = [];
        actualizarResumenAsignacion();
        
        tipoDevolucion = 'administracion';
        syncEntityAdminActionButtons();
        construirWizardPasos();
        mostrarPaso('paso-sorteo');
        inicializarDataTableSorteos();
    });

    $('#btn-anulacion-participaciones').click(function() {
        // Resetear participaciones seleccionadas al cambiar tipo
        participacionesAsignadas = [];
        actualizarResumenAsignacion();
        
        tipoDevolucion = 'anulacion';
        syncEntityAdminActionButtons();
        construirWizardPasos();
        mostrarPaso('paso-sorteo');
        inicializarDataTableSorteos();
    });

    $('#btn-siguiente-vendedor').click(function() {
        if (!vendedorSeleccionado) {
            return;
        }
        const boot = DEVOLUTION_CONFIG.liquidateBootstrap || {};
        if (boot.from_liquidate && boot.lottery_id && sorteoSeleccionado) {
            mostrarPaso('paso-participaciones');
            cargarReservasVendedor();
            return;
        }
        mostrarPaso('paso-sorteo');
        inicializarDataTableSorteos();
    });

    $('#btn-siguiente-sorteo').click(function() {
        if (sorteoSeleccionado) {
            mostrarPaso('paso-participaciones');
            // Cargar sets según el tipo de devolución
            if (tipoDevolucion === 'vendedor') {
                cargarReservasVendedor();
            } else {
            cargarReservasEntidad();
            }
        }
    });

    // Botones de volver
    $('#btn-volver-entidad').click(function() {
        mostrarPaso('paso-entidad');
    });

    // Desde paso sorteo: volver a vendedores (si tipo vendedor) o a opciones (si administración/anulación)
    $('#btn-volver-desde-sorteo').click(function() {
        if (tipoDevolucion === 'vendedor') {
            mostrarPaso('paso-vendedor');
        } else {
            mostrarPaso('paso-opcion');
        }
    });

    $('#btn-volver-opcion').click(function() {
        mostrarPaso('paso-opcion');
    });

    $('#back-option-button').click(function() {
        mostrarPaso('paso-entidad');
    });

    $('#btn-volver-sorteo-desde-participaciones').click(function() {
        mostrarPaso('paso-sorteo');
    });

    $('#btn-volver-participaciones-final').click(function() {
        // Siempre volver a participaciones (vendedor) o a opciones (administración), según el texto del botón
        if ($('#btn-volver-text').text().indexOf('Opciones') !== -1) {
            mostrarPaso('paso-opcion');
        } else {
            mostrarPaso('paso-participaciones');
        }
    });

    // Funcionalidad de asignación de participaciones
    function actualizarResumenAsignacion() {
        $('#resumen-asignacion').show();
        $('#estado-vacio-resumen').addClass('d-none');
        
        if (participacionesAsignadas.length === 0) {
            $('#estado-vacio-resumen').removeClass('d-none');
            $('#lista-participaciones-asignadas').hide();
            $('#btn-aceptar-solo-devolucion').prop('disabled', true);
            if (reservaSeleccionada || setSeleccionado) {
                const fisicasDisp = window.sellerSummaryBase
                    ? (parseInt(window.sellerSummaryBase.disponibles, 10) || 0)
                    : 0;
                const digitalesDisp = (tipoDevolucion === 'administracion' && window.sellerSummaryBase)
                    ? (parseInt(window.sellerSummaryBase.digitales_disponibles || 0, 10) || 0)
                    : 0;
                const hayDisponiblesParaVender = (fisicasDisp + digitalesDisp) > 0;

                $('#btn-continuar-sin-participaciones-container').show();
                if ((tipoDevolucion === 'vendedor' || tipoDevolucion === 'administracion') && hayDisponiblesParaVender) {
                    $('#btn-vender-disponibles').show().prop('disabled', false);
                } else {
                    $('#btn-vender-disponibles').hide().prop('disabled', true);
                }
                $('#btn-terminar-asignacion').prop('disabled', !hayDisponiblesParaVender);
            } else {
                $('#btn-continuar-sin-participaciones-container').hide();
                $('#btn-vender-disponibles').hide().prop('disabled', true);
                $('#btn-terminar-asignacion').prop('disabled', true);
            }
            actualizarResumenVendedorTiempoReal();
            actualizarResumenLiquidacion();
        } else {
            $('#lista-participaciones-asignadas').show();
            $('#btn-continuar-sin-participaciones-container').show();
            if (tipoDevolucion === 'vendedor' || tipoDevolucion === 'administracion') {
                $('#btn-vender-disponibles').show().prop('disabled', true);
            } else {
                $('#btn-vender-disponibles').hide().prop('disabled', true);
            }
            $('#btn-aceptar-solo-devolucion').prop('disabled', false);
            $('#btn-terminar-asignacion').removeClass('d-none').prop('disabled', false);
            $('#total-asignadas').text(participacionesAsignadas.length);
            actualizarResumenVendedorTiempoReal();
            
            // Calcular cuántos sets diferentes se han seleccionado
            const setsUnicos = [...new Set(participacionesAsignadas.map(p => p.set_id))];
            $('#total-sets').text(setsUnicos.length);
            
            // Actualizar resumen de liquidación
            actualizarResumenLiquidacion();
            
            // Generar grid de participaciones
            const gridHtml = participacionesAsignadas.map(participation => {
                const fecha = new Date(participation.assigned_at);
                const fechaStr = fecha.toLocaleDateString('es-ES');
                const horaStr = fecha.toLocaleTimeString('es-ES', { hour: '2-digit', minute: '2-digit' });
                
                return `
                    <div class="participacion-item">
                        <div class="d-flex align-items-center">
                            <div class="participacion-icon">
                                <img src="{{url('assets/ticket.svg')}}" alt="" width="20px">
                            </div>
                            <div class="participacion-info">
                                <div class="participacion-numero">${participation.participation_code}</div>
                                <div class="participacion-fecha">
                                    <i class="ri-calendar-line"></i>
                                    <span>${fechaStr} - ${horaStr}h</span>
                                </div>
                                <div class="participacion-fecha">
                                    <i class="ri-folder-line"></i>
                                    <span style="font-size: 0.85em; color: #888;">${participation.set_name || 'Set desconocido'}</span>
                                </div>
                                <span class="participacion-estado">Asignada</span>
                            </div>
                        </div>
                        <button class="btn-eliminar-participacion" onclick="eliminarParticipacion('${participation.participation_code}')">
                            <i class="ri-delete-bin-line"></i>
                        </button>
                    </div>
                `;
            }).join('');

            $('#grid-participaciones').html(gridHtml);
        }
    }

    // Función para eliminar participación
    window.eliminarParticipacion = function(codigo) {
        participacionesAsignadas = participacionesAsignadas.filter(p => p.participation_code !== codigo);
        actualizarResumenAsignacion();
    };

    // Función para actualizar el resumen de liquidación
    function actualizarResumenLiquidacion() {
        console.log('=== ACTUALIZANDO RESUMEN LIQUIDACIÓN ===');
        console.log('entidadSeleccionada:', entidadSeleccionada);
        console.log('sorteoSeleccionado:', sorteoSeleccionado);
        console.log('participacionesAsignadas:', participacionesAsignadas);
        
        // Validar solo que haya entidad y sorteo seleccionados (las participaciones pueden estar vacías)
        if (!entidadSeleccionada || !sorteoSeleccionado) {
            console.log('Limpiando resumen - no hay entidad o sorteo seleccionado');
            // Limpiar resumen si no hay datos básicos
            $('#liquidacion-total-participaciones').text('0');
            $('#liquidacion-ventas-registradas').text('0');
            $('#liquidacion-participaciones-devueltas').text('0');
            $('#liquidacion-disponibles').text('0');
            $('#liquidacion-total-liquidacion').text('0,00€');
            $('#liquidacion-pagos-registrados').text('0,00€');
            $('#liquidacion-total-pagar').text('0,00€');
            $('#liquidacion-importe-total').text('0,00€');
            $('#liquidacion-decimos-por-numero-box').hide();
            liquidacionSummaryActual = null;
            specialPrizeRequirement = { required: false, max_series: 0 };
            specialPrizeRequirementKey = null;
            specialPrizeAssignments = {};
            specialPrizeIntroShown = false;
            renderSpecialPrizeSection();
            return;
        }

        // Permitir continuar sin participaciones (solo para registrar pago)
        const participationIds = participacionesAsignadas.length > 0 ? participacionesAsignadas.map(p => p.id) : [];
        console.log('Enviando IDs de participaciones:', participationIds);
        console.log('Set seleccionado:', setSeleccionado);

        // Preparar datos para el resumen: con reserva usamos solo reserve_id para que los totales sean siempre de la reserva completa
        const bootResumen = DEVOLUTION_CONFIG.liquidateBootstrap || {};
        const datosResumen = {
            entity_id: entidadSeleccionada.id,
            lottery_id: sorteoSeleccionado.id,
            set_id: reservaSeleccionada ? null : (setSeleccionado ? setSeleccionado.id : null),
            reserve_id: reservaSeleccionada
                ? reservaSeleccionada.id
                : (bootResumen.reserve_id ? Number(bootResumen.reserve_id) : null),
            participations: participationIds,
            tipo_devolucion: tipoDevolucion || null
        };

        if (tipoDevolucion === 'vendedor' && vendedorSeleccionado) {
            datosResumen.seller_id = vendedorSeleccionado.id;
        }

        // Obtener resumen del servidor
        $.ajax({
            url: "{{ route('devolutions.liquidation-summary') }}",
            method: 'GET',
            data: datosResumen,
            success: function(response) {
                console.log('Respuesta del servidor:', response);
                if (response.success) {
                    const summary = response.summary;
                    liquidacionSummaryActual = summary;
                    actualizarEstadoBotonModalidadPago(summary);
                    console.log('Resumen calculado:', summary);
                    
                    $('#liquidacion-total-participaciones').text(summary.total_participations);
                    if (summary.participation_info) {
                        actualizarCajaParticipacionSidebar(summary.participation_info);
                    }
                    if (tipoDevolucion === 'vendedor' && summary.seller_summary) {
                        window.sellerSummaryBase = summary.seller_summary;
                        actualizarResumenVendedorTiempoReal();
                    } else if (tipoDevolucion !== 'vendedor' && summary.entity_summary) {
                        window.sellerSummaryBase = summary.entity_summary;
                        actualizarResumenVendedorTiempoReal();
                    }
                    $('#liquidacion-ventas-registradas').text(summary.ventas_registradas !== undefined ? summary.ventas_registradas : summary.sold_participations);
                    $('#liquidacion-participaciones-devueltas').text(summary.returned_participations);
                    $('#liquidacion-disponibles').text(summary.available_participations);
                    if (tipoDevolucion !== 'vendedor' && (summary.returned_digitales_auto > 0 || summary.returned_fisicas_manual > 0)) {
                        const partes = [];
                        if (summary.returned_fisicas_manual > 0) {
                            partes.push(summary.returned_fisicas_manual + ' físicas seleccionadas');
                        }
                        if (summary.returned_digitales_auto > 0) {
                            partes.push(summary.returned_digitales_auto + ' digitales automáticas (pool)');
                        }
                        $('#liquidacion-devueltas-detalle').text(partes.join(' ? '));
                    } else {
                        $('#liquidacion-devueltas-detalle').text('');
                    }
                    $('#liquidacion-part-vendidas').text(summary.fisicas_vendidas ?? 0);
                    $('#liquidacion-dig-vendidas').text(summary.digitales_vendidas ?? 0);
                    const playedExactVal = parseFloat(summary.played_exact ?? 0) || 0;
                    const donationVal = parseFloat(summary.donation_amount ?? 0) || 0;
                    const fullDecimos = parseInt(summary.full_decimos_count ?? 0, 10) || 0;
                    const roundingDiff = parseFloat(summary.decimo_rounding_diff ?? 0) || 0;
                    const ticketPriceVal = parseFloat(summary.ticket_price ?? 20) || 20;
                    $('#liquidacion-jugado-exacto').text(playedExactVal.toFixed(2) + '€');
                    $('#liquidacion-donativo-vendido').text(donationVal.toFixed(2) + '€');
                    if (tipoDevolucion !== 'vendedor') {
                        $('.col-decimo-rounding').show();
                        let decimoTxt = `${fullDecimos} × ${ticketPriceVal.toFixed(0)}€`;
                        if (roundingDiff > 0.009) {
                            decimoTxt += ` (+${roundingDiff.toFixed(2)}€)`;
                        }
                        $('#liquidacion-decimos-info').text(decimoTxt);
                        const numbersBreakdown = Array.isArray(summary.numbers_breakdown) ? summary.numbers_breakdown : [];
                        if (numbersBreakdown.length > 0) {
                            const rowsHtml = numbersBreakdown.map(nb => {
                                const dec = parseInt(nb.decimos || 0, 10) || 0;
                                const tp = parseFloat(nb.ticket_price || ticketPriceVal) || ticketPriceVal;
                                const pe = parseFloat(nb.played_exact || 0) || 0;
                                const tot = parseFloat(nb.total || 0) || 0;
                                const rd = parseFloat(nb.rounding_diff || 0) || 0;
                                return `<tr>
                                    <td class="fw-bold text-dark">${String(nb.number || '—')}</td>
                                    <td>${pe.toFixed(2)}€</td>
                                    <td><span class="badge bg-warning text-dark fw-bold">${dec} décimo(s)</span> <span class="text-muted small">× ${tp.toFixed(0)}€</span></td>
                                    <td class="fw-semibold text-dark">${tot.toFixed(2)}€</td>
                                    <td class="text-muted">${rd > 0.009 ? '+' + rd.toFixed(2) + '€' : '0,00€'}</td>
                                </tr>`;
                            }).join('');
                            $('#liquidacion-decimos-por-numero-body').html(rowsHtml);
                            $('#liquidacion-decimos-por-numero-resumen').text(
                                `Total: ${fullDecimos} décimos (${(parseFloat(summary.total_liquidation || 0) || 0).toFixed(2)}€)`
                            );
                            $('#liquidacion-decimos-por-numero-box').show();
                        } else {
                            $('#liquidacion-decimos-por-numero-box').hide();
                        }
                    } else {
                        $('.col-decimo-rounding').hide();
                        $('#liquidacion-decimos-por-numero-box').hide();
                    }
                    $('#liquidacion-total-liquidacion').text((parseFloat(summary.total_liquidation || 0) || 0).toFixed(2) + '€');
                    $('#liquidacion-pagos-registrados').text((parseFloat(summary.registered_payments || 0) || 0).toFixed(2) + '€');
                    const refundToSeller = parseFloat(summary.refund_to_seller || 0) || 0;
                    const surplusAmount = parseFloat(summary.surplus_amount || 0) || 0;
                    const isPositiveCredit = refundToSeller > 0.009 || surplusAmount > 0.009;
                    const displayAmount = refundToSeller > 0.009
                        ? refundToSeller
                        : (surplusAmount > 0.009 ? surplusAmount : (parseFloat(summary.total_to_pay || 0) || 0));
                    $('#liquidacion-total-pagar-label').text(
                        refundToSeller > 0.009
                            ? 'A devolver al vendedor:'
                            : (surplusAmount > 0.009 ? 'Superávit a devolver:' : 'Saldo Pendiente:')
                    );
                    $('#liquidacion-total-pagar')
                        .text(displayAmount.toFixed(2) + '€')
                        .toggleClass('text-success', isPositiveCredit)
                        .toggleClass('text-danger', !isPositiveCredit);
                    $('#liquidacion-importe-total').text(displayAmount.toFixed(2) + '€');

                    const totalLiqNum = parseFloat(summary.total_liquidation || 0) || 0;
                    const regPaidNum = parseFloat(summary.registered_payments || 0) || 0;
                    if (!IS_ADMIN_PANEL_USER && tipoDevolucion !== 'vendedor') {
                        const fisVend = parseInt(summary.fisicas_vendidas ?? 0, 10) || 0;
                        const digVend = parseInt(summary.digitales_vendidas ?? 0, 10) || 0;
                        const totVend = fisVend + digVend;
                        $('#entidad-exp-decimos').html(
                            `Se liquidan <strong>${totVend}</strong> participaciones (${playedExactVal.toFixed(2)}€ jugados). ` +
                            `Al redondear al valor del décimo (${ticketPriceVal.toFixed(2)}€), corresponden <strong>${fullDecimos} décimo(s) completo(s)</strong> = <strong>${totalLiqNum.toFixed(2)}€</strong> a pagar a la Administración.`
                        );
                        $('#entidad-exp-saldo').html(
                            surplusAmount > 0.009
                                ? `Pagos registrados: <strong>${regPaidNum.toFixed(2)}€</strong>. Hay un <strong class="text-success">superávit a favor de la entidad de ${surplusAmount.toFixed(2)}€</strong>.`
                                : `Pagos registrados: <strong>${regPaidNum.toFixed(2)}€</strong>. Saldo pendiente de abonar a la Administración: <strong class="text-danger">${displayAmount.toFixed(2)}€</strong>.`
                        );
                        $('#entidad-exp-donativo').html(
                            `<strong class="text-dark">${donationVal.toFixed(2)}€</strong> recaudados en donativos (este importe pertenece íntegramente a la entidad y no se entrega a la Administración).`
                        );
                        $('#entidad-explicacion-liquidacion').show();
                    } else {
                        $('#entidad-explicacion-liquidacion').hide();
                    }

                    specialPrizeRequirement = summary.special_prize_requirement || { required: false, max_series: 0 };
                    const nextRequirementKey = JSON.stringify({
                        lottery: sorteoSeleccionado?.id || null,
                        numero: specialPrizeRequirement.premio_especial_numero || null,
                        serie: specialPrizeRequirement.premio_especial_serie || null,
                        fraccion: specialPrizeRequirement.premio_especial_fraccion || null,
                        maxSeries: specialPrizeRequirement.max_series || 0,
                    });
                    if (specialPrizeRequirementKey !== nextRequirementKey) {
                        specialPrizeAssignments = {};
                        specialPrizeIntroShown = false;
                        specialPrizeRequirementKey = nextRequirementKey;
                    }
                    if (!specialPrizeRequirement.required) {
                        specialPrizeAssignments = {};
                        specialPrizeIntroShown = false;
                    }
                    renderSpecialPrizeSection();
                    refrescarBotonAceptarLiquidar();
                    
                    console.log('Resumen actualizado en la interfaz');
                } else {
                    console.error('Error en respuesta del servidor:', response);
                }
            },
            error: function(xhr, status, error) {
                console.error('Error al cargar resumen de liquidación:', error);
                console.error('Detalles del error:', xhr.responseText);
            }
        });
    }

    function escapeHtmlAttr(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/"/g, '&quot;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');
    }

    function formatearNumerosReserva(numbers) {
        if (Array.isArray(numbers) && numbers.length > 0) {
            return numbers.join(' · ');
        }
        return '—';
    }

    function actualizarVistaReservaSeleccionada() {
        const $wrapper = $('#wrapper-seleccion-reserva');
        const $resumen = $('#reserva-inventario-resumen');
        const $aviso = $('#reserva-pool-aviso');
        const $numeros = $('#reserva-numeros-visibles');
        const $avisoTexto = $('#reserva-pool-aviso-texto');

        if (!reservaSeleccionada) {
            $resumen.hide();
            $aviso.hide();
            $numeros.text('—');
            return;
        }

        $wrapper.removeClass('d-none');
        $resumen.show();
        $numeros.text(formatearNumerosReserva(reservaSeleccionada.reservation_numbers));

        const poolCount = parseInt(reservaSeleccionada.pool_count, 10) || 1;
        if (poolCount > 1) {
            $avisoTexto.text(
                'Inventario unificado: se agrupan ' + poolCount + ' reservas con los mismos números'
            );
            $aviso.show();
        } else {
            $aviso.hide();
        }
    }

    function aplicarReservasEnSelector(reserves, emptyMessage) {
        const selector = $('#selector-reserva');
        selector.empty().append('<option value="">Seleccionar reserva...</option>');
        reservaSeleccionada = null;

        if (!reserves || reserves.length === 0) {
            const bootVacio = DEVOLUTION_CONFIG.liquidateBootstrap || {};
            if (bootVacio.from_liquidate && bootVacio.reserve_id) {
                reservaSeleccionada = {
                    id: Number(bootVacio.reserve_id),
                    display_label: 'Reserva',
                    pool_count: 1,
                    reservation_numbers: []
                };
                $('#wrapper-seleccion-reserva').addClass('d-none');
                return;
            }
            $('#wrapper-seleccion-reserva').removeClass('d-none');
            $('#contenedor-selector-reserva').removeClass('d-none');
            actualizarVistaReservaSeleccionada();
            mostrarMensaje(emptyMessage, 'warning');
            return;
        }

        reserves.forEach(reserve => {
            const poolCount = reserve.pool_count || 1;
            const numsJson = escapeHtmlAttr(JSON.stringify(reserve.reservation_numbers || []));
            selector.append(
                `<option value="${reserve.id}" data-display-label="${escapeHtmlAttr(reserve.display_label)}" data-pool-count="${poolCount}" data-reservation-numbers='${numsJson}'>${escapeHtmlAttr(reserve.display_label)}</option>`
            );
        });

        $('#wrapper-seleccion-reserva').removeClass('d-none');

        const bootCfg = DEVOLUTION_CONFIG.liquidateBootstrap || {};
        const bootReserveId = bootCfg.reserve_id ? Number(bootCfg.reserve_id) : null;
        const matchedBootReserve = bootReserveId
            ? (reserves.find(r => Number(r.id) === bootReserveId) || (bootCfg.from_liquidate ? reserves[0] : null))
            : null;

        if (reserves.length === 1) {
            // Una sola opción: se selecciona sola y el selector no se muestra
            reservaSeleccionada = {
                id: reserves[0].id,
                display_label: reserves[0].display_label,
                pool_count: reserves[0].pool_count || 1,
                reservation_numbers: reserves[0].reservation_numbers || []
            };
            selector.val(String(reservaSeleccionada.id));
            $('#contenedor-selector-reserva').addClass('d-none');
        } else {
            $('#contenedor-selector-reserva').removeClass('d-none');
            if (matchedBootReserve) {
                reservaSeleccionada = {
                    id: matchedBootReserve.id,
                    display_label: matchedBootReserve.display_label,
                    pool_count: matchedBootReserve.pool_count || 1,
                    reservation_numbers: matchedBootReserve.reservation_numbers || []
                };
                selector.val(String(reservaSeleccionada.id));
            }
        }

        actualizarVistaReservaSeleccionada();
    }

    function refrescarBotonAceptarLiquidar() {
        if (tipoDevolucion !== 'vendedor' && tipoDevolucion !== 'administracion') {
            return;
        }
        if (participacionesAsignadas.length > 0) {
            $('#btn-terminar-asignacion').removeClass('d-none').prop('disabled', false);
            return;
        }
        const base = window.sellerSummaryBase || {};
        const fisicasDisp = parseInt(base.disponibles, 10) || 0;
        const digitalesDisp = tipoDevolucion === 'administracion'
            ? (parseInt(base.digitales_disponibles || 0, 10) || 0)
            : 0;
        const hay = !!reservaSeleccionada && (fisicasDisp + digitalesDisp) > 0;
        $('#btn-terminar-asignacion').removeClass('d-none').prop('disabled', !hay);
    }

    function continuarALiquidacionSiVenimosDelListado() {
        const boot = DEVOLUTION_CONFIG.liquidateBootstrap || {};
        if (boot.step !== 'liquidacion' || !reservaSeleccionada) {
            return;
        }
        mostrarPaso('paso-liquidacion');
        configurarLiquidacionPorTipo();
        $('#devolucion-bootstrap-loader').remove();
        $('.devolucion-wizard-content').show();
    }

    function aplicarContextoConocido() {
        const boot = DEVOLUTION_CONFIG.liquidateBootstrap || {};
        if (!boot.from_liquidate || !boot.entity_id || !boot.tipo) {
            return;
        }
        entidadSeleccionada = {
            id: Number(boot.entity_id),
            name: boot.entity_name || 'Entidad',
            province: '',
            city: '',
            administration: '',
            image: null,
            address: 'N/A',
            phone: 'N/A'
        };
        $('#entity-name').text(entidadSeleccionada.name);
        $('#entity-location').text('');
        $('#entity-info').show();
        $('#opcion-entity-name').text(entidadSeleccionada.name);
        tipoDevolucion = boot.tipo;
        if (boot.lottery_id) {
            sorteoSeleccionado = {
                id: Number(boot.lottery_id),
                name: boot.lottery_name || '',
                lottery_name: boot.lottery_name || ''
            };
        }
        if (boot.seller_id) {
            vendedorSeleccionado = {
                id: Number(boot.seller_id),
                name: boot.seller_name || 'Vendedor',
                email: ''
            };
        }
        syncEntityAdminActionButtons();
        construirWizardPasos();
        const reveal = function() {
            $('#devolucion-bootstrap-loader').remove();
            $('.devolucion-wizard-content').show();
        };
        if (boot.tipo === 'vendedor' && !vendedorSeleccionado) {
            mostrarPaso('paso-vendedor');
            inicializarDataTableVendedores();
            reveal();
            return;
        }
        if (!sorteoSeleccionado) {
            mostrarPaso('paso-sorteo');
            inicializarDataTableSorteos();
            reveal();
            return;
        }
        mostrarPaso('paso-participaciones');
        if (boot.tipo === 'vendedor') {
            cargarReservasVendedor();
        } else {
            cargarReservasEntidad();
        }
        if (boot.step === 'liquidacion') {
            setTimeout(reveal, 4500);
        } else {
            reveal();
        }
    }

    // Función para cargar reservas de la entidad (asignación/devolución por reserva)
    function cargarReservasEntidad() {
        if (!entidadSeleccionada || !sorteoSeleccionado) return;
        
        $.ajax({
            url: "{{ route('devolutions.reserves-by-entity') }}",
            method: 'GET',
            data: {
                entity_id: entidadSeleccionada.id,
                lottery_id: sorteoSeleccionado.id
            },
            success: function(response) {
                aplicarReservasEnSelector(
                    (response.success && response.reserves) ? response.reserves : [],
                    'No hay reservas disponibles para este sorteo'
                );
                actualizarResumenAsignacion();
                if (typeof actualizarDisponiblesParaDevolver === 'function') actualizarDisponiblesParaDevolver();
                continuarALiquidacionSiVenimosDelListado();
            },
            error: function(xhr, status, error) {
                console.error('Error al cargar reservas:', error);
                mostrarMensaje('Error al cargar las reservas de la entidad', 'error');
            }
        });
    }

    // Función para cargar reservas del vendedor (devolución vendedor € entidad)
    function cargarReservasVendedor() {
        if (!entidadSeleccionada || !sorteoSeleccionado || !vendedorSeleccionado) return;
        
        $.ajax({
            url: "{{ route('devolutions.reserves-by-entity') }}",
            method: 'GET',
            data: {
                entity_id: entidadSeleccionada.id,
                lottery_id: sorteoSeleccionado.id,
                seller_id: vendedorSeleccionado.id
            },
            success: function(response) {
                aplicarReservasEnSelector(
                    (response.success && response.reserves) ? response.reserves : [],
                    'No hay reservas con participaciones de este vendedor'
                );
                actualizarResumenAsignacion();
                if (typeof actualizarDisponiblesParaDevolver === 'function') actualizarDisponiblesParaDevolver();
                continuarALiquidacionSiVenimosDelListado();
            },
            error: function(xhr, status, error) {
                console.error('Error al cargar reservas del vendedor:', error);
                mostrarMensaje('Error al cargar las reservas del vendedor', 'error');
            }
        });
    }

    // Event listener para selección de reserva
    $('#selector-reserva').on('change', function() {
        const reserveId = $(this).val();
        const selectedOption = $(this).find('option:selected');
        
        if (reserveId) {
            let numbers = [];
            try {
                const raw = selectedOption.attr('data-reservation-numbers');
                numbers = raw ? JSON.parse(raw) : [];
            } catch (e) {
                numbers = [];
            }
            reservaSeleccionada = {
                id: reserveId,
                display_label: selectedOption.data('display-label') || selectedOption.text(),
                pool_count: parseInt(selectedOption.data('pool-count'), 10) || 1,
                reservation_numbers: numbers
            };
        } else {
            reservaSeleccionada = null;
        }
        actualizarVistaReservaSeleccionada();
        actualizarResumenAsignacion();
        actualizarDisponiblesParaDevolver();
    });

    // Actualizar bloque "Participaciones disponibles para devolver" (entidad o vendedor en la reserva)
    function toggleDevolucionInputsDisponibles(hayDisponibles) {
        const disabled = !hayDisponibles;
        $('#rango-desde, #rango-hasta, #participacion-unidad, #btn-asignar-participacion').prop('disabled', disabled);
        $('#card-asignar-participaciones-devolver').css('opacity', disabled ? '0.55' : '1');
        $('#aviso-sin-disponibles-devolver').toggleClass('d-none', !disabled);

        if (tipoDevolucion === 'administracion') {
            $('#btn-vender-disponibles').removeClass('d-none').show().prop('disabled', disabled);
            if (disabled) {
                $('#btn-ir-pago-premios-directo-text').text(IS_ADMIN_PANEL_USER ? 'Continuar a Liquidación' : 'Continuar a Resumen y Cierre');
                $('#btn-ir-pago-premios-directo').removeClass('d-none').show();
            } else {
                $('#btn-ir-pago-premios-directo').addClass('d-none').hide();
            }
        } else {
            $('#btn-ir-pago-premios-directo').addClass('d-none').hide();
            $('#btn-vender-disponibles').toggleClass('d-none', disabled).prop('disabled', disabled);
        }
    }

    function actualizarDisponiblesParaDevolver() {
        const $bloque = $('#bloque-disponibles-devolver');
        const bootDisp = DEVOLUTION_CONFIG.liquidateBootstrap || {};
        const fallbackReserveId = bootDisp.reserve_id ? Number(bootDisp.reserve_id) : null;
        const effectiveReserveId = reservaSeleccionada ? reservaSeleccionada.id : fallbackReserveId;
        if (!effectiveReserveId || !entidadSeleccionada || !sorteoSeleccionado) {
            $('#bloque-resumen-vendedor').hide();
            $bloque.hide();
            return;
        }
        if (tipoDevolucion === 'vendedor' && !vendedorSeleccionado) {
            $('#bloque-resumen-vendedor').hide();
            $bloque.hide();
            return;
        }
        const datos = {
            entity_id: entidadSeleccionada.id,
            lottery_id: sorteoSeleccionado.id,
            reserve_id: effectiveReserveId,
            participations: [],
            tipo_devolucion: tipoDevolucion || null
        };
        if (tipoDevolucion === 'vendedor' && vendedorSeleccionado) {
            datos.seller_id = vendedorSeleccionado.id;
        }
        const esDevolucionVendedor = tipoDevolucion === 'vendedor';
        $('#texto-tipo-disponibles').text(
            esDevolucionVendedor
                ? 'Solo físicas asignadas al vendedor (las digitales no se asignan)'
                : 'Físicas seleccionables; digitales en pool de la entidad'
        );
        $.ajax({
            url: "{{ route('devolutions.liquidation-summary') }}",
            method: 'GET',
            data: datos,
            success: function(response) {
                if (response.success && response.summary) {
                    const s = response.summary;
                    if (s.participation_info) {
                        actualizarCajaParticipacionSidebar(s.participation_info);
                    }
                    const total = s.available_to_return !== undefined ? s.available_to_return : s.available_participations;
                    const fisicas = s.available_to_return_fisicas !== undefined ? s.available_to_return_fisicas : (s.total_fisicas || 0);
                    const digitales = s.available_to_return_digitales !== undefined ? s.available_to_return_digitales : (s.total_digitales || 0);
                    if (esDevolucionVendedor) {
                        $('#disponibles-devolver-total').text(fisicas);
                        $('#disponibles-devolver-desglose').hide();
                        $('#mensaje-digitales-entidad').hide();
                        $bloque.hide();
                        if (reservaSeleccionada) {
                            $('#wrapper-seleccion-reserva').addClass('d-none');
                        }
                        if (s.seller_summary) {
                            window.sellerSummaryBase = s.seller_summary;
                            if (vendedorSeleccionado && vendedorSeleccionado.name) {
                                $('#resumen-vendedor-nombre').text(vendedorSeleccionado.name);
                            }
                            $('#bloque-resumen-vendedor').show();
                            actualizarResumenVendedorTiempoReal();
                            if (participacionesAsignadas.length === 0) {
                                const hayDisp = (parseInt(s.seller_summary.disponibles, 10) || 0) > 0;
                                $('#btn-continuar-sin-participaciones-container').toggle(hayDisp);
                                toggleDevolucionInputsDisponibles(hayDisp);
                            }
                        } else {
                            window.sellerSummaryBase = null;
                            $('#bloque-resumen-vendedor').hide();
                        }
                    } else {
                        $('#disponibles-devolver-total').text(total);
                        $('#disponibles-devolver-fisicas').text(fisicas);
                        $('#disponibles-devolver-digitales').text(digitales);
                        $('#disponibles-devolver-desglose').show();
                        $('#mensaje-digitales-entidad').hide();
                        $bloque.hide();
                        if (reservaSeleccionada) {
                            $('#wrapper-seleccion-reserva').addClass('d-none');
                        }
                        if (s.entity_summary) {
                            window.sellerSummaryBase = s.entity_summary;
                            $('#bloque-resumen-vendedor').show();
                            actualizarResumenVendedorTiempoReal();
                            if (participacionesAsignadas.length === 0) {
                                const hayDispEnt = ((parseInt(s.entity_summary.disponibles, 10) || 0) + (parseInt(s.entity_summary.digitales_disponibles, 10) || 0)) > 0;
                                $('#btn-continuar-sin-participaciones-container').show();
                                toggleDevolucionInputsDisponibles(hayDispEnt);
                            }
                        } else {
                            window.sellerSummaryBase = null;
                            $('#bloque-resumen-vendedor').hide();
                        }
                    }
                } else {
                    window.sellerSummaryBase = null;
                    $('#bloque-resumen-vendedor').hide();
                    $bloque.hide();
                }
            },
            error: function() {
                window.sellerSummaryBase = null;
                $('#bloque-resumen-vendedor').hide();
                $bloque.hide();
            }
        });
    }

    $(document).on('click', '#btn-info-digitales-entidad', function() {
        const base = window.sellerSummaryBase || {};
        $('#modal-dig-total').text(parseInt(base.total_digitales || 0, 10));
        $('#modal-dig-vendidas').text(parseInt(base.digitales_vendidas || 0, 10));
        $('#modal-dig-disponibles').text(parseInt(base.digitales_disponibles || 0, 10));
        const modalEl = document.getElementById('modal-info-digitales');
        if (modalEl && typeof bootstrap !== 'undefined') {
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }
    });

    function actualizarCajaParticipacionSidebar(info) {
        if (!info) return;
        $('#participation-info-image').attr('src', info.image_url || "{{ url('icons_/participaciones.svg') }}");
        $('#part-info-numero').text(info.numero_label || '—');
        $('#part-info-sorteo').text(info.lottery_name || '—');
        $('#part-info-fecha').text(info.draw_date || '—');
        $('#part-info-juega').text((parseFloat(info.played_amount || 0)).toFixed(2).replace('.', ',') + '€');
        $('#part-info-donativo').text((parseFloat(info.donation_amount || 0)).toFixed(2).replace('.', ',') + '€');
        $('#participation-info').show();
    }

    function actualizarResumenVendedorTiempoReal() {
        const base = window.sellerSummaryBase;
        if (!base) {
            return;
        }
        const seleccionadas = Array.isArray(participacionesAsignadas) ? participacionesAsignadas.length : 0;
        const disponiblesActuales = Math.max(0, (parseInt(base.disponibles, 10) || 0) - seleccionadas);
        const devueltasActuales = (parseInt(base.devueltas, 10) || 0) + seleccionadas;

        const esVendedor = tipoDevolucion === 'vendedor';
        $('#resumen-sujeto-col').text(esVendedor ? 'Vendedor' : 'Entidad');
        $('#liq-resumen-sujeto-col').text(esVendedor ? 'Vendedor' : 'Entidad');
        $('#resumen-entregadas-col').text(esVendedor ? 'Entregadas' : 'Generadas');
        $('#liq-resumen-entregadas-col').text(esVendedor ? 'Entregadas' : 'Generadas');

        if (!esVendedor && parseInt(base.total_digitales || 0, 10) > 0) {
            $('#btn-digitales-info-wrap').attr('style', 'display: flex !important;');
        } else {
            $('#btn-digitales-info-wrap').attr('style', 'display: none !important;');
        }

        const sujetoNombre = esVendedor
            ? ((vendedorSeleccionado && vendedorSeleccionado.name) ? vendedorSeleccionado.name : ($('#resumen-vendedor-nombre').text() || '—'))
            : (base.entity_name || (entidadSeleccionada && entidadSeleccionada.name) || '—');

        $('#resumen-vendedor-nombre').text(sujetoNombre);
        $('#seller-sum-sorteo').text(base.lottery_name || (sorteoSeleccionado ? sorteoSeleccionado.name : '—'));
        $('#seller-sum-numero').text(base.numero_label || '—');
        $('#seller-sum-entregadas').text(parseInt(base.entregadas, 10) || 0);
        $('#seller-sum-vendidas').text(parseInt(base.vendidas, 10) || 0);
        $('#seller-sum-disponibles').text(disponiblesActuales);
        $('#seller-sum-devueltas').text(devueltasActuales);
        $('#seller-sum-anuladas').text(parseInt(base.anuladas, 10) || 0);

        $('#liq-resumen-vendedor-nombre').text(sujetoNombre);
        $('#liq-seller-sum-sorteo').text(base.lottery_name || (sorteoSeleccionado ? sorteoSeleccionado.name : '—'));
        $('#liq-seller-sum-numero').text(base.numero_label || '—');
        $('#liq-seller-sum-entregadas').text(parseInt(base.entregadas, 10) || 0);
        $('#liq-seller-sum-vendidas').text(parseInt(base.vendidas, 10) || 0);
        $('#liq-seller-sum-disponibles').text(disponiblesActuales);
        $('#liq-seller-sum-devueltas').text(devueltasActuales);
        $('#liq-seller-sum-anuladas').text(parseInt(base.anuladas, 10) || 0);
    }

    // Función para validar participaciones (por reserva o por set legacy)
    function validarParticipacionesDisponibles(desde, hasta, participationId) {
        return new Promise((resolve, reject) => {
            const datosValidacion = {
                    entity_id: entidadSeleccionada.id,
                    lottery_id: sorteoSeleccionado.id,
                    desde: desde,
                    hasta: hasta,
                    participation_id: participationId,
                    _token: '{{ csrf_token() }}'
            };
            if (reservaSeleccionada) {
                datosValidacion.reserve_id = reservaSeleccionada.id;
            } else if (setSeleccionado) {
                datosValidacion.set_id = setSeleccionado.id;
            }

            // Agregar seller_id si es devolución de vendedor
            if (tipoDevolucion === 'vendedor' && vendedorSeleccionado) {
                datosValidacion.seller_id = vendedorSeleccionado.id;
            }

            $.ajax({
                url: "{{ route('devolutions.validate') }}",
                method: 'POST',
                data: datosValidacion,
                success: function(response) {
                    if (response.success) {
                        resolve(response);
                    } else {
                        reject(response.message || 'Error al validar participaciones');
                    }
                },
                error: function(xhr, status, error) {
                    const msg = (xhr.responseJSON && xhr.responseJSON.message)
                        ? xhr.responseJSON.message
                        : ('Error al validar participaciones' + (error ? (': ' + error) : ''));
                    reject(msg);
                }
            });
        });
    }

    // Event listener para asignar participaciones (requiere reserva o set seleccionado)
    $('#btn-asignar-participacion').click(function() {
        if (!reservaSeleccionada && !setSeleccionado) {
            mostrarMensaje('Por favor selecciona una reserva antes de asignar participaciones', 'warning');
            return;
        }

        const desde = $('#rango-desde').val();
        const hasta = $('#rango-hasta').val();
        const unidad = $('#participacion-unidad').val();
        const displayName = reservaSeleccionada ? reservaSeleccionada.display_label : (setSeleccionado ? setSeleccionado.name : '');

        if (desde && hasta) {
            $('#btn-asignar-participacion').prop('disabled', true).text('Validando...');
            
            validarParticipacionesDisponibles(desde, hasta, null)
                .then(response => {
                    if (response.participations && response.participations.length > 0) {
                        response.participations.forEach(participation => {
                            const participacionExistente = participacionesAsignadas.find(p => p.id === participation.id);
                            if (!participacionExistente) {
                                participacionesAsignadas.push({
                                    id: participation.id,
                                    number: participation.number,
                                    participation_code: participation.participation_code,
                                    set_id: participation.set_id || (setSeleccionado && setSeleccionado.id),
                                    set_name: participation.set_name || displayName,
                                    assigned_at: new Date().toISOString()
                                });
                            }
                        });
                        actualizarResumenAsignacion();
                        if (response.warning_message) {
                            mostrarMensaje(response.warning_message, 'warning');
                        } else {
                            mostrarMensaje('Participaciones asignadas correctamente', 'success');
                        }
                        // Solo vaciar tras éxito real.
                        $('#rango-desde').val('');
                        $('#rango-hasta').val('');
                        $('#participacion-unidad').prop('disabled', false);
                    } else {
                        mostrarMensaje(response.warning_message || 'No hay participaciones disponibles en ese rango', 'warning');
                    }
                })
                .catch(error => {
                    mostrarMensaje(error, 'error');
                })
                .finally(() => {
                    $('#btn-asignar-participacion').prop('disabled', false).text('Asignar');
                    // Tras intentar rango, rehabilitar unidad (se deshabilita en el input handler).
                    if (!$('#rango-desde').val() && !$('#rango-hasta').val()) {
                        $('#participacion-unidad').prop('disabled', false);
                    }
                });
        } else if (unidad) {
            $('#btn-asignar-participacion').prop('disabled', true).text('Validando...');
            
            validarParticipacionesDisponibles(null, null, unidad)
                .then(response => {
                    if (response.participations && response.participations.length > 0) {
                        const participation = response.participations[0];
                        const participacionExistente = participacionesAsignadas.find(p => p.id === participation.id);
                        
                        if (!participacionExistente) {
                            participacionesAsignadas.push({
                                id: participation.id,
                                number: participation.number,
                                participation_code: participation.participation_code,
                                set_id: participation.set_id || (setSeleccionado && setSeleccionado.id),
                                set_name: participation.set_name || displayName,
                                assigned_at: new Date().toISOString()
                            });
                            actualizarResumenAsignacion();
                            mostrarMensaje('Participación asignada correctamente', 'success');
                        } else {
                            mostrarMensaje('Esta participación ya está asignada', 'warning');
                        }
                        // Solo vaciar tras respuesta válida.
                        $('#participacion-unidad').val('');
                        $('#rango-desde, #rango-hasta').prop('disabled', false);
                    } else {
                        mostrarMensaje('La participación no está disponible', 'warning');
                    }
                })
                .catch(error => {
                    mostrarMensaje(error, 'error');
                })
                .finally(() => {
                    $('#btn-asignar-participacion').prop('disabled', false).text('Asignar');
                    if (!$('#participacion-unidad').val()) {
                        $('#rango-desde, #rango-hasta').prop('disabled', false);
                    }
                });
        } else {
            alert('Debes especificar un rango o una participación individual');
        }
    });

    // Event listener para Guardar / Liquidar (guarda devueltas + pasa disponibles restantes a vendidas tras aviso)
    $('#btn-terminar-asignacion').click(function() {
        if (tipoDevolucion === 'anulacion') {
            mostrarPaso('paso-anulacion');
            return;
        }

        const devCount = participacionesAsignadas.length;
        const base = window.sellerSummaryBase || {};
        const baseDisp = parseInt(base.disponibles || 0, 10) || 0;
        const fisicasRestantes = Math.max(0, baseDisp - devCount);
        const digitalesRestantes = (tipoDevolucion === 'administracion') ? (parseInt(base.digitales_disponibles || 0, 10) || 0) : 0;

        if (devCount === 0 && fisicasRestantes === 0 && digitalesRestantes === 0) {
            mostrarMensaje('No hay participaciones para devolver ni para pasar a vendidas.', 'warning');
            return;
        }

        const lineas = [];
        if (devCount > 0) {
            lineas.push(`Se guardará la devolución de <strong>${devCount}</strong> participación(es).`);
        }
        if (fisicasRestantes > 0) {
            lineas.push(`Las <strong>${fisicasRestantes}</strong> participaciones físicas disponibles restantes pasarán automáticamente a estado <strong>vendida</strong>.`);
        }
        if (digitalesRestantes > 0) {
            lineas.push(`Las <strong>${digitalesRestantes}</strong> participaciones digitales disponibles pasarán automáticamente a estado <strong>devuelta</strong>.`);
        }

        $('#guardar-liquidar-warning-text').html(
            `<ul class="mb-0 ps-3">${lineas.map(l => `<li class="mb-1">${l}</li>`).join('')}</ul>`
        );
        $('#guardar-liquidar-error').addClass('d-none').text('');
        const modalEl = document.getElementById('modal-guardar-liquidar');
        if (modalEl && typeof bootstrap !== 'undefined') {
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }
    });

    let guardarLiquidarInFlight = false;
    $('#btn-confirm-guardar-liquidar').on('click', function() {
        if (guardarLiquidarInFlight) return;
        const $btn = $(this);
        $('#guardar-liquidar-error').addClass('d-none').text('');

        const payload = {
            entity_id: entidadSeleccionada.id,
            lottery_id: sorteoSeleccionado.id,
            return_reason: tipoDevolucion === 'vendedor' ? 'Devolución de vendedor a entidad' : 'Devolución de entidad a administración',
            tipo_devolucion: tipoDevolucion,
            solo_devolucion: true,
            force_sync: true,
            liquidacion: {
                devolver: participacionesAsignadas.map(p => p.id),
                vender: [],
                pagos: []
            },
            _token: '{{ csrf_token() }}'
        };
        if (tipoDevolucion === 'vendedor' && vendedorSeleccionado) {
            payload.seller_id = vendedorSeleccionado.id;
        }

        const ejecutarGuardarLiquidar = async (finalPayload) => {
            if (guardarLiquidarInFlight) return;
            guardarLiquidarInFlight = true;
            $btn.prop('disabled', true).text('Procesando...');
            const payload = finalPayload;

        try {
            const hayDevolucion = Array.isArray(payload.liquidacion?.devolver) && payload.liquidacion.devolver.length > 0;
            if (!hayDevolucion && !reservaSeleccionada) {
                throw new Error('No hay reserva para pasar las participaciones a vendidas.');
            }
            if (hayDevolucion) {
                if (reservaSeleccionada) {
                    payload.reserve_id = reservaSeleccionada.id;
                }
                const storeRes = await fetch("{{ route('devolutions.store') }}", {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify(payload)
                });
                const storeData = await storeRes.json().catch(() => ({}));
                if (!storeRes.ok || !storeData.success) {
                    throw new Error(storeData.message || 'Error al guardar la devolución.');
                }
            }

            if (reservaSeleccionada) {
                const sellRes = await fetch('{{ route("devolutions.sell-available") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({
                        entity_id: entidadSeleccionada.id,
                        lottery_id: sorteoSeleccionado.id,
                        reserve_id: reservaSeleccionada.id,
                        seller_id: (tipoDevolucion === 'vendedor' && vendedorSeleccionado) ? vendedorSeleccionado.id : null,
                        tipo_devolucion: tipoDevolucion,
                        confirm_word: 'vender'
                    })
                });
                const sellData = await sellRes.json().catch(() => ({}));
                if (!sellRes.ok || !sellData.success) {
                    throw new Error(sellData.message || 'Se guardó la devolución pero falló el paso de disponibles a vendidas.');
                }
            }

            const modalEl = document.getElementById('modal-guardar-liquidar');
            if (modalEl && typeof bootstrap !== 'undefined') {
                bootstrap.Modal.getOrCreateInstance(modalEl).hide();
            }
            participacionesAsignadas = [];
            if (reservaSeleccionada) {
                reservaSeleccionada.all_sold = true;
            }
            toggleDevolucionInputsDisponibles(false);
            actualizarResumenAsignacion();
            actualizarDisponiblesParaDevolver();
            mostrarPaso('paso-liquidacion');
            configurarLiquidacionPorTipo();
            $btn.text('Hecho');
        } catch (err) {
            guardarLiquidarInFlight = false;
            $('#guardar-liquidar-error').removeClass('d-none').text(err.message || 'Error al procesar Guardar / Liquidar.');
            $btn.prop('disabled', false).text('Aceptar y Liquidar');
        }
        };

        const isOfflineSeller = tipoDevolucion === 'vendedor' && vendedorSeleccionado && vendedorSeleccionado.seller_type === 'externo';
        if (isOfflineSeller) {
            const modalEl = document.getElementById('modal-guardar-liquidar');
            if (modalEl && typeof bootstrap !== 'undefined') {
                bootstrap.Modal.getOrCreateInstance(modalEl).hide();
            }
        }
        preguntarFirmaOfflineEnApp(payload, ejecutarGuardarLiquidar);
    });

    // Event listener para continuar sin participaciones (ir directo a liquidación)
    $('#btn-continuar-sin-participaciones').click(function() {
        if (tipoDevolucion === 'vendedor' || (tipoDevolucion === 'administracion' && reservaSeleccionada && reservaSeleccionada.all_sold)) {
            mostrarPaso('paso-liquidacion');
            configurarLiquidacionPorTipo();
            return;
        }

        const confirmContinue = confirm('¿Deseas continuar sin seleccionar participaciones? Solo podrás registrar un pago de liquidación.');
        if (!confirmContinue) {
            return;
        }

        // Ir directo a liquidación
        mostrarPaso('paso-liquidacion');
        configurarLiquidacionPorTipo();
    });

    // Vender todas las participaciones disponibles (con confirmación "vender")
    $('#btn-vender-disponibles').on('click', function() {
        if (!entidadSeleccionada || !sorteoSeleccionado || !reservaSeleccionada) {
            return;
        }
        const base = window.sellerSummaryBase || {};
        const fisicasDisp = parseInt(base.disponibles || 0, 10) || 0;
        const digitalesDisp = (tipoDevolucion === 'administracion') ? (parseInt(base.digitales_disponibles || 0, 10) || 0) : 0;

        const lineas = [];
        if (fisicasDisp > 0) {
            lineas.push(`Las <strong>${fisicasDisp}</strong> participaciones físicas disponibles pasarán automáticamente a estado <strong>vendida</strong>.`);
        }
        if (digitalesDisp > 0) {
            lineas.push(`Las <strong>${digitalesDisp}</strong> participaciones digitales disponibles (al venderse exclusivamente por la app) pasarán automáticamente a estado <strong>devuelta</strong> para no incrementar la deuda.`);
        }
        const warningMsg = lineas.length > 0
            ? `Esta acción es <strong>definitiva e irreversible</strong>:<br><ul class="mb-2 mt-1 ps-3"><li>${lineas.join('</li><li>')}</li></ul><div class="small fw-bold text-danger mt-2 pt-2 border-top border-warning">El bloque quedará cerrado, el botón de devolución se deshabilitará y no podrá modificarse ni admitirse devoluciones posteriores de participaciones bajo ningún concepto.</div>`
            : 'No hay participaciones disponibles para procesar.';

        $('#sell-available-warning-text').html(warningMsg);
        $('#sell-available-confirm-word').val('');
        $('#btn-confirm-sell-available').prop('disabled', true);
        $('#sell-available-error').addClass('d-none').text('');
        const modalEl = document.getElementById('modal-sell-available');
        if (modalEl && typeof bootstrap !== 'undefined') {
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }
    });

    $('#sell-available-confirm-word').on('input', function() {
        const ok = $(this).val().trim().toLowerCase() === 'vender';
        $('#btn-confirm-sell-available').prop('disabled', !ok);
    });

    $('#btn-confirm-sell-available').on('click', function() {
        const btn = $(this);
        const word = $('#sell-available-confirm-word').val().trim();
        if (word.toLowerCase() !== 'vender') {
            return;
        }
        btn.prop('disabled', true).text('Procesando...');
        $('#sell-available-error').addClass('d-none').text('');

        fetch('{{ route("devolutions.sell-available") }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Accept': 'application/json'
            },
            body: JSON.stringify({
                entity_id: entidadSeleccionada.id,
                lottery_id: sorteoSeleccionado.id,
                reserve_id: reservaSeleccionada.id,
                seller_id: (tipoDevolucion === 'vendedor' && vendedorSeleccionado) ? vendedorSeleccionado.id : null,
                tipo_devolucion: tipoDevolucion,
                confirm_word: word
            })
        })
        .then(async function(r) {
            const data = await r.json().catch(() => ({}));
            if (!r.ok || !data.success) {
                throw new Error(data.message || 'No se pudieron marcar como vendidas.');
            }
            return data;
        })
        .then(function(data) {
            const modalEl = document.getElementById('modal-sell-available');
            if (modalEl && typeof bootstrap !== 'undefined') {
                bootstrap.Modal.getOrCreateInstance(modalEl).hide();
            }
            participacionesAsignadas = [];
            if (reservaSeleccionada) {
                reservaSeleccionada.all_sold = true;
            }
            toggleDevolucionInputsDisponibles(false);
            actualizarResumenAsignacion();
            if (typeof window.partilotNotify === 'function') {
                window.partilotNotify('success', data.message || 'Disponibles marcadas como vendidas.');
            }
            mostrarPaso('paso-liquidacion');
            configurarLiquidacionPorTipo();
        })
        .catch(function(err) {
            $('#sell-available-error').removeClass('d-none').text(err.message || 'Error al procesar.');
        })
        .finally(function() {
            btn.prop('disabled', false).text('Aceptar');
        });
    });

    // Función para configurar la liquidación según el tipo
    function configurarLiquidacionPorTipo() {
        if (tipoDevolucion === 'vendedor') {
            // Devolución vendedor: liquidar por las participaciones que QUEDAN con el vendedor (ej. 90 x 6€ = 540€)
            $('#liquidacion-titulo').text('Liquidación de Vendedor');
            $('#liquidacion-subtitulo').html('<i>Registra pagos por las participaciones que siguen asignadas al vendedor</i>');
            $('#liquidacion-resumen-subtitulo').text('Resumen Devolución Vendedor');
            $('#liquidacion-resumen-aviso-digitales').hide();
            $('#card-resumen-devolucion-admin').hide();
            $('#bloque-resumen-vendedor-liquidacion').show();
            actualizarResumenVendedorTiempoReal();
            $('#btn-volver-text').text('Volver a Participaciones');
            $('#liquidacion-vendedor-container').hide();
            $('#liquidacion-administracion-container').show();
            $('#liquidacion-actual-section, #forma-pago-section').show();
            $('#entidad-cierre-pago-premios-section').hide();
            cargarParticipacionesParaLiquidacion();
            actualizarResumenLiquidacion();
        } else {
            // Liquidación de administración: la entidad no puede hacerse apuntes económicos a sí misma
            $('#liquidacion-titulo').text(IS_ADMIN_PANEL_USER ? 'Liquidación de Administración' : 'Devolución a Administración');
            $('#liquidacion-subtitulo').html(IS_ADMIN_PANEL_USER ? '<i>Procesa la liquidación de participaciones</i>' : '<i>Confirma el cierre de participaciones y elige cómo pagar los premios</i>');
            $('#liquidacion-resumen-subtitulo').text('Resumen Devolución Administración');
            $('#liquidacion-resumen-aviso-digitales').show();
            $('#card-resumen-devolucion-admin').show();
            $('#bloque-resumen-vendedor-liquidacion').show();
            actualizarResumenVendedorTiempoReal();
            $('#btn-volver-text').text('Volver a Participaciones');
            $('#liquidacion-vendedor-container').hide();
            $('#liquidacion-administracion-container').show();
            $('#liquidacion-actual-section').show();
            if (IS_ADMIN_PANEL_USER) {
                $('#forma-pago-section').show();
                $('#entidad-cierre-pago-premios-section').hide();
            } else {
                $('#forma-pago-section').hide();
                $('#entidad-cierre-pago-premios-section').show();
            }
            cargarParticipacionesParaLiquidacion();
            actualizarResumenLiquidacion();
        }
    }

    // Función para cargar participaciones para liquidación
    function cargarParticipacionesParaLiquidacion() {
        let html = '';
        
        if (participacionesAsignadas.length === 0) {
            const isTodoVendido = tipoDevolucion === 'administracion';
            html = `
                <div class="alert ${isTodoVendido ? 'alert-warning' : 'alert-info'}" role="alert" style="border-radius: 12px;">
                    <i class="${isTodoVendido ? 'ri-checkbox-circle-line' : 'ri-information-line'} me-2"></i>
                    ${isTodoVendido
                        ? '<strong>Devolución = 0 (Todo vendido / Sin participaciones a devolver).</strong> Confirma el cierre del juego y selecciona la modalidad de pago de premios para dejarlo listo para el pago a la administración (se informará por email al gestor y a la administración).'
                        : 'No hay participaciones seleccionadas. Puedes continuar para registrar solo un pago de liquidación.'}
                </div>
            `;
        } else {
            participacionesAsignadas.forEach(participation => {
                html += `
                    <div class="liquidacion-card">
                        <div class="liquidacion-header">
                            <div class="liquidacion-icon">
                                <img src="{{url('assets/ticket.svg')}}" alt="" width="25px">
                            </div>
                            <div class="liquidacion-info">
                                <h5>${participation.participation_code}</h5>
                                <small>Participación #${participation.number}</small>
                            </div>
                        </div>
                        <div class="liquidacion-stats">
                            <div class="stat-item">
                                <div class="stat-number">5€</div>
                                <div class="stat-label">Valor</div>
                            </div>
                        </div>
                        <div class="d-flex gap-2">
                            <div class="form-check">
                                <input class="form-check-input liquidacion-option" type="radio" name="liquidacion_${participation.id}" value="devolver" id="devolver_${participation.id}" checked>
                                <label class="form-check-label" for="devolver_${participation.id}">
                                    <i class="ri-arrow-go-back-line me-1"></i>Devolver
                                </label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input liquidacion-option" type="radio" name="liquidacion_${participation.id}" value="vender" id="vender_${participation.id}">
                                <label class="form-check-label" for="vender_${participation.id}">
                                    <i class="ri-money-dollar-circle-line me-1"></i>Vender
                                </label>
                            </div>
                        </div>
                    </div>
                `;
            });
        }
        
        $('#liquidacion-participaciones').html(html);
    }

    // Event listener para procesar liquidación
    $('#btn-procesar-liquidacion').click(function() {
        // Permitir procesar liquidación sin participaciones (solo para registrar pago)
        $('#btn-procesar-liquidacion').prop('disabled', true).text('Procesando...');

        const liquidacion = {
            devolver: [],
            vender: []
        };

        participacionesAsignadas.forEach(participation => {
            const opcion = $(`input[name="liquidacion_${participation.id}"]:checked`).val();
            if (opcion === 'devolver') {
                liquidacion.devolver.push(participation.id);
            } else if (opcion === 'vender') {
                liquidacion.vender.push(participation.id);
            }
        });

        // Enviar datos al servidor: liquidacion.devolver y liquidacion.vender desde los radios; reserve_id si hay reserva
        const payload = {
            entity_id: entidadSeleccionada.id,
            lottery_id: sorteoSeleccionado.id,
            participations: participacionesAsignadas.map(p => p.id),
            return_reason: 'Devolución de entidad a administración',
            tipo_devolucion: tipoDevolucion || 'administracion',
            liquidacion: liquidacion,
            _token: '{{ csrf_token() }}'
        };
        if (reservaSeleccionada) payload.reserve_id = reservaSeleccionada.id;
        // El backend exige liquidacion.pagos con al menos un pago con importe; si no hay, enviar array vacío y el backend puede rechazar
        if (!payload.liquidacion.pagos) payload.liquidacion.pagos = [];
        function enviarLiquidacionEntidad(payloadData) {
            $.ajax({
                url: "{{ route('devolutions.store') }}",
                method: 'POST',
                data: JSON.stringify(payloadData),
                contentType: 'application/json',
                headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
                success: function(response) {
                    if (response.queued && response.success) {
                        if (response.task_uuid && typeof window.partilotWatchBackgroundTask === 'function') {
                            window.partilotWatchBackgroundTask(response.task_uuid);
                        }
                        try {
                            sessionStorage.setItem('partilot_bg_job_started', JSON.stringify({
                                title: 'Tramitación en segundo plano',
                                text: 'La operación está en cola. Puedes seguir navegando; al terminar verás un aviso y el listado se actualizar?.',
                                type: 'notice'
                            }));
                        } catch (e) {}
                        window.location.href = "{{ route('devolutions.index') }}";
                        return;
                    }
                    if (response.success) {
                        mostrarMensaje('Liquidación procesada correctamente', 'success');
                        setTimeout(() => {
                            window.location.href = "{{ route('devolutions.index') }}";
                        }, 2000);
                    } else {
                        mostrarMensaje(response.message || 'Error al procesar la liquidación', 'error');
                    }
                },
                error: function(xhr, status, error) {
                    if (manejarAdvertenciaLiquidacionVendedores(xhr, payloadData, enviarLiquidacionEntidad)) {
                        return;
                    }
                    mostrarMensaje(xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : 'Error de conexión al procesar la liquidación', 'error');
                },
                complete: function() {
                    $('#btn-procesar-liquidacion').prop('disabled', false).text('Procesar Liquidación');
                }
            });
        }
        enviarLiquidacionEntidad(payload);
    });

    // Función para mostrar mensajes
    function mostrarMensaje(mensaje, tipo) {
        const alertClass = tipo === 'success' ? 'alert-success' : 
                          tipo === 'warning' ? 'alert-warning' : 
                          tipo === 'error' ? 'alert-danger' : 'alert-info';
       
        const alertHtml = `
            <div class="alert ${alertClass} alert-dismissible fade show partilot-flash-msg" role="alert">
                ${mensaje}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        `;

        $('.partilot-flash-msg').remove();
        // Preferir el bloque visible más cercano al contexto (premio especial / liquidación),
        // para no saltar al título de la página.
        let $anchor = null;
        if ($('#bloque-premio-especial').is(':visible')) {
            $anchor = $('#bloque-premio-especial');
        } else if ($('#card-asignar-participaciones-devolver').is(':visible')) {
            $anchor = $('#card-asignar-participaciones-devolver');
        } else if ($('#btn-aceptar-liquidacion').closest('.card').length) {
            $anchor = $('#btn-aceptar-liquidacion').closest('.card');
        } else if ($('.page-title-box').length) {
            $anchor = $('.page-title-box');
        } else {
            $anchor = $('body');
        }
        $anchor.before(alertHtml);

        const $msg = $('.partilot-flash-msg').first();
        const msgTop = $msg.offset()?.top ?? 0;
        const viewTop = $(window).scrollTop();
        const viewBottom = viewTop + $(window).height();
        const inView = msgTop >= viewTop + 40 && msgTop <= viewBottom - 80;
        if (!inView) {
            $('html, body').stop(true).animate({ scrollTop: Math.max(0, msgTop - 100) }, 200);
        }
        
        setTimeout(() => {
            $('.partilot-flash-msg').fadeOut(function() { $(this).remove(); });
        }, 5000);
    }

    // Event listeners para inputs
    $('#rango-desde, #rango-hasta').on('input', function() {
        const desde = $('#rango-desde').val();
        const hasta = $('#rango-hasta').val();
        
        if (desde && hasta) {
            $('#participacion-unidad').val('').prop('disabled', true);
        } else {
            $('#participacion-unidad').prop('disabled', false);
        }
    });

    $('#participacion-unidad').on('input', function() {
        const unidad = $(this).val();
        
        if (unidad) {
            $('#rango-desde, #rango-hasta').val('').prop('disabled', true);
        } else {
            $('#rango-desde, #rango-hasta').prop('disabled', false);
        }
    });

    // Función para actualizar el total pagado
    function actualizarTotalPagado() {
        const efectivoMonto = parseFloat($('#pago-efectivo-monto').val()) || 0;
        const bizumMonto = parseFloat($('#pago-bizum-monto').val()) || 0;
        const transferenciaMonto = parseFloat($('#pago-transferencia-monto').val()) || 0;
        
        const totalPagado = efectivoMonto + bizumMonto + transferenciaMonto;
        $('#total-pagado').text(totalPagado.toFixed(2) + '€');
        
        // Calcular pendiente
        const totalAPagar = parseFloat($('#liquidacion-total-pagar').text().replace('€', '').replace(',', '.')) || 0;
        const pendiente = totalAPagar - totalPagado;
        
        $('#total-pendiente').text(pendiente.toFixed(2) + '€');
        
        if (totalPagado > 0) {
            $('#pendiente-container').show();
            // Cambiar color según si está completo o no
            if (pendiente <= 0) {
                $('#total-pendiente').removeClass('text-warning').addClass('text-success');
            } else {
                $('#total-pendiente').removeClass('text-success').addClass('text-warning');
            }
        } else {
            $('#pendiente-container').hide();
        }
    }

    function obtenerTotalDecimosObjetivo() {
        // Entidad→admin: solo participaciones vendidas (no stock asignado al vendedor).
        const required = parseInt(liquidacionSummaryActual?.special_prize_required_fractions, 10);
        if (!Number.isNaN(required) && required >= 0) {
            return required;
        }
        const disponibles = parseInt(liquidacionSummaryActual?.available_participations || 0, 10);
        if (!Number.isNaN(disponibles) && disponibles >= 0) {
            return disponibles;
        }
        return Math.max(0, parseInt(liquidacionSummaryActual?.total_participations || 0, 10));
    }

    function obtenerImportePorDecimo() {
        const totalDecimos = obtenerTotalDecimosObjetivo();
        if (!totalDecimos) return 0;
        const importeBase = parseFloat(
            liquidacionSummaryActual?.special_prize_amount ?? liquidacionSummaryActual?.total_to_pay ?? 0
        );
        return importeBase / totalDecimos;
    }

    function obtenerDecimosAsignados() {
        let total = 0;
        Object.values(specialPrizeAssignments).forEach(fracciones => {
            total += fracciones.size;
        });
        return total;
    }

    function entidadDeclaraDecimoPremioEspecial() {
        const winSerie = parseInt(specialPrizeRequirement?.premio_especial_serie || 0, 10);
        const winFrac = parseInt(specialPrizeRequirement?.premio_especial_fraccion || 0, 10);
        if (!winSerie || !winFrac) return false;
        const fracs = specialPrizeAssignments[winSerie];
        return !!(fracs && fracs.has(winFrac));
    }

    function actualizarAlertaPremioEspecialMatch() {
        const $alert = $('#special-prize-match-alert');
        if (!$alert.length) return;
        if (!entidadDeclaraDecimoPremioEspecial()) {
            $alert.hide();
            return;
        }
        const num = specialPrizeRequirement?.premio_especial_numero || '-';
        const serie = specialPrizeRequirement?.premio_especial_serie || '-';
        const frac = specialPrizeRequirement?.premio_especial_fraccion || '-';
        const importe = specialPrizeRequirement?.premio_especial_importe;
        const importeTxt = (importe != null && !isNaN(parseFloat(importe)))
            ? new Intl.NumberFormat('es-ES', { style: 'currency', currency: 'EUR' }).format(parseFloat(importe))
            : null;
        $alert
            .html(
                `<strong>Premio especial de esta entidad.</strong> ` +
                `Número ${num} · Serie ${serie} · Fracción ${frac}` +
                (importeTxt ? ` · ${importeTxt}` : '') +
                `. Corresponde cobrarlo a Loterías y Apuestas.`
            )
            .show();
    }

    function renderSpecialPrizeTable() {
        const $tbody = $('#special-prize-table-body');
        const series = Object.keys(specialPrizeAssignments)
            .map(Number)
            .sort((a, b) => a - b);

        if (!series.length) {
            $tbody.html('<tr><td colspan="2" class="text-center text-muted">Sin asignaciones</td></tr>');
            return;
        }

        const winSerie = parseInt(specialPrizeRequirement?.premio_especial_serie || 0, 10);
        const winFrac = parseInt(specialPrizeRequirement?.premio_especial_fraccion || 0, 10);
        const rows = series.map(serie => {
            const fraccionesOrdenadas = Array.from(specialPrizeAssignments[serie]).sort((a, b) => a - b);
            const fraccionesTxt = fraccionesOrdenadas.map(f => {
                if (serie === winSerie && f === winFrac) {
                    return `<span class="badge bg-success">${f}</span>`;
                }
                return String(f);
            }).join('-');
            return `<tr>
                <td>${serie}${serie === winSerie ? ' <span class="badge bg-success">PE</span>' : ''}</td>
                <td>${fraccionesTxt}</td>
            </tr>`;
        });
        $tbody.html(rows.join(''));
    }

    function renderSpecialPrizeSection() {
        const $bloque = $('#bloque-premio-especial');
        // Solo entidad→administración; nunca en devolución de vendedor.
        if (tipoDevolucion === 'vendedor' || tipoDevolucion === 'anulacion' || !liquidacionSummaryActual) {
            $bloque.hide();
            return;
        }

        const required = !!specialPrizeRequirement?.required;
        const objetivo = obtenerTotalDecimosObjetivo();
        if (!required || objetivo <= 0) {
            $bloque.hide();
            return;
        }

        $bloque.show();
        const maxSeries = parseInt(specialPrizeRequirement.max_series || 0, 10);
        const asignados = obtenerDecimosAsignados();
        const restantes = Math.max(0, objetivo - asignados);
        const importePorDecimo = obtenerImportePorDecimo();
        const importeRestante = restantes * importePorDecimo;

        if (required) {
            $('#special-prize-badge').removeClass('bg-warning text-dark bg-info').addClass('bg-danger').text('Obligatorio');
            $('#special-prize-requirement-alert')
                .removeClass('alert-info')
                .addClass('alert-warning')
                .text(`Debes completar ${objetivo} décimos para cerrar la liquidación. Premio especial ${specialPrizeRequirement.premio_especial_numero || '-'} ? Serie ${specialPrizeRequirement.premio_especial_serie || '-'} ? Fracción ${specialPrizeRequirement.premio_especial_fraccion || '-'} ? Series válidas: 1-${maxSeries}`);
            $('#special-prize-resumen-text').text('Este sorteo requiere informar serie/fracción para completar la liquidación.');
        } else {
            $('#special-prize-badge').removeClass('bg-danger bg-info').addClass('bg-warning text-dark').text('Opcional');
            $('#special-prize-requirement-alert')
                .removeClass('alert-warning')
                .addClass('alert-info')
                .text('Puedes completar esta asignación de forma opcional en este sorteo.');
            $('#special-prize-resumen-text').text(`Rango de series permitido: 1-${maxSeries > 0 ? maxSeries : 'N/A'}.`);
        }
        $('#special-prize-restante-decimos').text(restantes);
        $('#special-prize-restante-importe').text(importeRestante.toFixed(2).replace('.', ',') + '€');

        renderSpecialPrizeTable();
        actualizarAlertaPremioEspecialMatch();

        if (required && !specialPrizeIntroShown) {
            const modalEl = document.getElementById('modal-premio-especial-obligatorio');
            if (modalEl && window.bootstrap) {
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
            }
            specialPrizeIntroShown = true;
        }
    }

    function agregarFraccionesASerie(serie, fracciones) {
        const maxSeries = parseInt(specialPrizeRequirement.max_series || 0, 10);
        if (serie < 1 || serie > maxSeries) {
            mostrarMensaje(`La serie ${serie} no es válida. Debe estar entre 1 y ${maxSeries}.`, 'warning');
            return false;
        }

        if (!specialPrizeAssignments[serie]) {
            specialPrizeAssignments[serie] = new Set();
        }

        for (const fraccion of fracciones) {
            if (fraccion < 1 || fraccion > 10) {
                mostrarMensaje(`La fracción ${fraccion} no es válida. Debe estar entre 1 y 10.`, 'warning');
                return false;
            }
            if (specialPrizeAssignments[serie].has(fraccion)) {
                mostrarMensaje(`La serie ${serie}, fracción ${fraccion}, ya fue asignada.`, 'warning');
                return false;
            }
        }

        const objetivo = obtenerTotalDecimosObjetivo();
        const asignados = obtenerDecimosAsignados();
        if ((asignados + fracciones.length) > objetivo) {
            mostrarMensaje(`No puedes superar los ${objetivo} décimos requeridos.`, 'warning');
            return false;
        }

        fracciones.forEach(f => specialPrizeAssignments[serie].add(f));
        renderSpecialPrizeSection();
        return true;
    }

    function construirPayloadPremioEspecial() {
        if (tipoDevolucion === 'vendedor' || tipoDevolucion === 'anulacion') {
            return null;
        }
        const assignments = Object.keys(specialPrizeAssignments).map(serie => ({
            serie: parseInt(serie, 10),
            fracciones: Array.from(specialPrizeAssignments[serie]).sort((a, b) => a - b),
        })).sort((a, b) => a.serie - b.serie);

        if (!assignments.length) {
            return null;
        }

        return {
            assignments: assignments,
            required_fractions: obtenerTotalDecimosObjetivo(),
            assigned_fractions: obtenerDecimosAsignados(),
            max_series: parseInt(specialPrizeRequirement.max_series || 0, 10),
        };
    }

    function validarPremioEspecialCompleto() {
        if (tipoDevolucion === 'vendedor' || tipoDevolucion === 'anulacion') return true;
        if (!specialPrizeRequirement?.required) return true;
        const objetivo = obtenerTotalDecimosObjetivo();
        const asignados = obtenerDecimosAsignados();
        return objetivo > 0 && asignados === objetivo;
    }
    
    // Event listeners para actualizar total al cambiar montos
    $('.payment-input').on('input', actualizarTotalPagado);

    function fraccionesParaDecimosRestantes(maxFracciones) {
        const restantes = Math.max(0, obtenerTotalDecimosObjetivo() - obtenerDecimosAsignados());
        const n = Math.min(10, Math.max(0, maxFracciones), restantes);
        return Array.from({ length: n }, (_, i) => i + 1);
    }

    function resolverSerieParaFracciones() {
        const serieCampo = parseInt($('#special-fraccion-serie').val(), 10);
        if (serieCampo) return serieCampo;
        const serieUnidad = parseInt($('#special-serie-unidad').val(), 10);
        if (serieUnidad) return serieUnidad;
        const desde = parseInt($('#special-serie-rango-desde').val(), 10);
        const hasta = parseInt($('#special-serie-rango-hasta').val(), 10);
        if (desde && hasta && desde === hasta) return desde;
        if (desde && !hasta) return desde;
        return null;
    }

    $('#btn-special-add-serie-unidad').on('click', function(e) {
        e.preventDefault();
        e.stopPropagation();
        const desde = parseInt($('#special-serie-rango-desde').val(), 10);
        const hasta = parseInt($('#special-serie-rango-hasta').val(), 10);
        const restantes = Math.max(0, obtenerTotalDecimosObjetivo() - obtenerDecimosAsignados());
        if (restantes <= 0) {
            mostrarMensaje(`Ya están asignados los ${obtenerTotalDecimosObjetivo()} décimos requeridos.`, 'warning');
            return;
        }

        if (desde || hasta) {
            if (!desde || !hasta || hasta < desde) {
                mostrarMensaje('Indica un rango de series válido.', 'warning');
                return;
            }
            let ok = 0;
            let pendientes = restantes;
            for (let s = desde; s <= hasta && pendientes > 0; s++) {
                const fracs = fraccionesParaDecimosRestantes(pendientes);
                if (!fracs.length) break;
                if (!agregarFraccionesASerie(s, fracs)) break;
                pendientes -= fracs.length;
                ok++;
            }
            if (ok > 0) {
                $('#special-serie-rango-desde').val('');
                $('#special-serie-rango-hasta').val('');
                $('#special-serie-unidad').val('');
            } else {
                mostrarMensaje('No se pudo asignar ninguna serie con los décimos restantes.', 'warning');
            }
            return;
        }

        const serie = parseInt($('#special-serie-unidad').val(), 10);
        if (!serie) {
            mostrarMensaje('Indica una serie válida.', 'warning');
            return;
        }
        const fracs = fraccionesParaDecimosRestantes(10);
        if (!fracs.length) {
            mostrarMensaje(`Ya están asignados los ${obtenerTotalDecimosObjetivo()} décimos requeridos.`, 'warning');
            return;
        }
        if (agregarFraccionesASerie(serie, fracs)) {
            $('#special-serie-unidad').val('');
        }
    });

    $('#btn-special-add-fraccion-unidad').on('click', function(e) {
        e.preventDefault();
        e.stopPropagation();
        const desde = parseInt($('#special-fraccion-rango-desde').val(), 10);
        const hasta = parseInt($('#special-fraccion-rango-hasta').val(), 10);
        let fracciones = [];
        if (desde || hasta) {
            if (!desde || !hasta || hasta < desde || desde < 1 || hasta > 10) {
                mostrarMensaje('Indica un rango de fracciones válido (1 a 10).', 'warning');
                return;
            }
            for (let f = desde; f <= hasta; f++) fracciones.push(f);
        } else {
            const unidad = parseInt($('#special-fraccion-unidad').val(), 10);
            if (!unidad || unidad < 1 || unidad > 10) {
                mostrarMensaje('Indica una fracción válida (1 a 10), o un rango Desde/Hasta.', 'warning');
                return;
            }
            fracciones = [unidad];
        }

        const serie = resolverSerieParaFracciones();
        if (!serie) {
            mostrarMensaje('Indica la serie de esas fracciones (campo Serie junto a Fracción).', 'warning');
            return;
        }
        if (agregarFraccionesASerie(serie, fracciones)) {
            $('#special-fraccion-rango-desde').val('');
            $('#special-fraccion-rango-hasta').val('');
            $('#special-fraccion-unidad').val('');
            $('#special-fraccion-serie').val('');
        }
    });

    $('#btn-special-reset').on('click', function(e) {
        e.preventDefault();
        e.stopPropagation();
        specialPrizeAssignments = {};
        renderSpecialPrizeSection();
    });

    $('#btn-modal-premio-especial-gestionar').on('click', function() {
        const modalEl = document.getElementById('modal-premio-especial-obligatorio');
        if (modalEl && window.bootstrap) {
            bootstrap.Modal.getOrCreateInstance(modalEl).hide();
        }
        $('html, body').animate({ scrollTop: $('#bloque-premio-especial').offset().top - 120 }, 250);
    });

    let pendingOfflineSignCallback = null;
    let pendingOfflineSignPayload = null;
    function preguntarFirmaOfflineEnApp(payloadData, onSend) {
        const isOfflineSeller = tipoDevolucion === 'vendedor'
            && vendedorSeleccionado
            && vendedorSeleccionado.seller_type === 'externo';
        if (!isOfflineSeller) {
            onSend(payloadData);
            return;
        }
        pendingOfflineSignPayload = payloadData;
        pendingOfflineSignCallback = onSend;
        const modalEl = document.getElementById('modal-offline-sign-to-app');
        if (modalEl && window.bootstrap) {
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        } else {
            payloadData.send_offline_sign_to_app = false;
            onSend(payloadData);
        }
    }
    function resolverModalFirmaOffline(sendToApp) {
        const modalEl = document.getElementById('modal-offline-sign-to-app');
        if (modalEl && window.bootstrap) {
            bootstrap.Modal.getOrCreateInstance(modalEl).hide();
        }
        if (pendingOfflineSignPayload && typeof pendingOfflineSignCallback === 'function') {
            pendingOfflineSignPayload.send_offline_sign_to_app = !!sendToApp;
            const p = pendingOfflineSignPayload;
            const cb = pendingOfflineSignCallback;
            pendingOfflineSignPayload = null;
            pendingOfflineSignCallback = null;
            cb(p);
        }
    }
    $('#btn-offline-sign-no').on('click', function() { resolverModalFirmaOffline(false); });
    $('#btn-offline-sign-yes').on('click', function() { resolverModalFirmaOffline(true); });

    let pendingIrreversibleAction = null;
    function pedirConfirmacionIrreversible(titulo, cuerpoHtml, onConfirm) {
        $('#confirm-irreversible-title').text(titulo);
        $('#confirm-irreversible-body').html(cuerpoHtml);
        pendingIrreversibleAction = onConfirm;
        const modalEl = document.getElementById('modal-confirm-irreversible');
        if (modalEl && window.bootstrap) {
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        } else if (typeof onConfirm === 'function') {
            onConfirm();
        }
    }
    $('#btn-confirm-irreversible-accept').on('click', function() {
        const modalEl = document.getElementById('modal-confirm-irreversible');
        if (modalEl && window.bootstrap) {
            bootstrap.Modal.getOrCreateInstance(modalEl).hide();
        }
        if (typeof pendingIrreversibleAction === 'function') {
            const fn = pendingIrreversibleAction;
            pendingIrreversibleAction = null;
            fn();
        }
    });

    // Event listener para solo devolución (sin liquidar) € botón "Aceptar" #333
    $('#btn-aceptar-solo-devolucion').click(function() {
        if (participacionesAsignadas.length === 0) {
            mostrarMensaje('Selecciona al menos una participación para devolver', 'warning');
            return;
        }
        const $btnSave = $(this);
        const countDev = participacionesAsignadas.length;
        const destinoLabel = tipoDevolucion === 'vendedor' ? 'de vendedor a entidad' : 'de entidad a administración';
        pedirConfirmacionIrreversible(
            'Confirmar devolución de participaciones',
            `Se va a registrar la devolución ${destinoLabel} de <strong>${countDev}</strong> participación(es). Las participaciones devueltas quedarán registradas y no podrán revertirse.`,
            function() {
                const liquidacionData = {
                    entity_id: entidadSeleccionada.id,
                    lottery_id: sorteoSeleccionado.id,
                    return_reason: tipoDevolucion === 'vendedor' ? 'Devolución de vendedor a entidad' : 'Devolución de entidad a administración',
                    tipo_devolucion: tipoDevolucion,
                    solo_devolucion: true,
                    liquidacion: {
                        devolver: participacionesAsignadas.map(p => p.id),
                        vender: [],
                        pagos: []
                    },
                    _token: '{{ csrf_token() }}'
                };
                if (tipoDevolucion === 'vendedor' && vendedorSeleccionado) {
                    liquidacionData.seller_id = vendedorSeleccionado.id;
                }
                $btnSave.prop('disabled', true).text('Procesando...');
        function enviarSoloDevolucion(payloadData) {
            $.ajax({
                url: "{{ route('devolutions.store') }}",
                method: 'POST',
                data: JSON.stringify(payloadData),
                contentType: 'application/json',
                headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
                success: function(response) {
                    if (response.queued && response.success) {
                        if (response.task_uuid && typeof window.partilotWatchBackgroundTask === 'function') {
                            window.partilotWatchBackgroundTask(response.task_uuid);
                        }
                        try {
                            sessionStorage.setItem('partilot_bg_job_started', JSON.stringify({
                                title: 'Tramitación en segundo plano',
                                text: 'La operación está en cola. Te llevamos al listado; al terminar verás un aviso.',
                                type: 'notice'
                            }));
                        } catch (e) {}
                        window.location.href = "{{ route('devolutions.index') }}";
                        return;
                    }
                    if (response.success) {
                        mostrarMensaje('Devolución registrada correctamente (sin liquidar)', 'success');
                        if (response.devolution_id) {
                            window.location.href = "{{ route('devolutions.index') }}/" + response.devolution_id;
                        } else {
                            setTimeout(() => { window.location.href = "{{ route('devolutions.index') }}"; }, 1500);
                        }
                    } else {
                        mostrarMensaje(response.message || 'Error al registrar la devolución', 'error');
                    }
                },
                error: function(xhr, status, error) {
                    if (manejarAdvertenciaLiquidacionVendedores(xhr, payloadData, enviarSoloDevolucion)) {
                        return;
                    }
                    console.error('Error en solo devolución:', error);
                    mostrarMensaje(xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : 'Error al registrar la devolución', 'error');
                },
                complete: function() {
                    $('#btn-aceptar-solo-devolucion').prop('disabled', participacionesAsignadas.length === 0).text('Guardar');
                }
            });
        }
                preguntarFirmaOfflineEnApp(liquidacionData, enviarSoloDevolucion);
            }
        );
    });

    let liquidacionInFlight = false;

    // Event listener para aceptar liquidación
    $('#btn-aceptar-liquidacion').click(function() {
        if (liquidacionInFlight) return;
        if (!entidadSeleccionada || !sorteoSeleccionado) {
            mostrarMensaje('No se han cargado los datos de la entidad. Ábrela otra vez desde el listado de devoluciones.', 'error');
            return;
        }
        if (!liquidacionSummaryActual) {
            mostrarMensaje('El resumen de liquidación todavía no ha cargado. Espera un momento o vuelve a entrar desde el listado.', 'warning');
            return;
        }
        if (specialPrizeRequirement?.required && !validarPremioEspecialCompleto()) {
            const modalEl = document.getElementById('modal-premio-especial-obligatorio');
            if (modalEl && window.bootstrap) {
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
            }
            mostrarMensaje('Debes completar la asignación de serie/fracción del premio especial antes de aceptar la liquidación.', 'warning');
            return;
        }

        // Recopilar todos los pagos
        const pagos = [];
        
        // Pago en efectivo
        const efectivoMonto = parseFloat($('#pago-efectivo-monto').val()) || 0;
        if (efectivoMonto > 0) {
            pagos.push({
                payment_method: 'efectivo',
                amount: efectivoMonto
            });
        }
        
        // Pago por Bizum
        const bizumMonto = parseFloat($('#pago-bizum-monto').val()) || 0;
        if (bizumMonto > 0) {
            pagos.push({
                payment_method: 'bizum',
                amount: bizumMonto
            });
        }
        
        // Pago por transferencia
        const transferenciaMonto = parseFloat($('#pago-transferencia-monto').val()) || 0;
        if (transferenciaMonto > 0) {
            pagos.push({
                payment_method: 'transferencia',
                amount: transferenciaMonto
            });
        }

        const totalAPagar = parseFloat((liquidacionSummaryActual?.refund_to_seller > 0.009 ? liquidacionSummaryActual.refund_to_seller : liquidacionSummaryActual?.total_to_pay) ?? 0) || 0;
        const liquidacionYaCubierta = totalAPagar <= 0.009;
        const pagosSum = pagos.reduce((sum, p) => sum + (parseFloat(p.amount) || 0), 0);

        const esCierreSoloEntidad = tipoDevolucion === 'administracion' && !IS_ADMIN_PANEL_USER;

        if (!esCierreSoloEntidad) {
            // Ya liquidado (0 €): se puede aceptar sin pagos ni devoluciones. Si aún hay pendiente, hace falta pago o participaciones.
            if (participacionesAsignadas.length === 0 && pagos.length === 0 && !liquidacionYaCubierta) {
                mostrarMensaje('Debes seleccionar participaciones o registrar al menos un pago', 'warning');
                return;
            }
            if (liquidacionYaCubierta && pagosSum > 0.009) {
                mostrarMensaje('Esta liquidación es de 0,00 €: no registres pagos.', 'warning');
                return;
            }
            if (!liquidacionYaCubierta && Math.abs(pagosSum - totalAPagar) > 0.009) {
                mostrarMensaje('La suma de los pagos (' + pagosSum.toFixed(2) + ' €) debe coincidir con lo pendiente (' + totalAPagar.toFixed(2) + ' €).', 'warning');
                return;
            }
        }

        // Preparar datos para la liquidación: liquidacion.devolver con las IDs a devolver; reserve_id si hay reserva
        const liquidacionData = {
            entity_id: entidadSeleccionada.id,
            lottery_id: sorteoSeleccionado.id,
            set_id: reservaSeleccionada ? null : (setSeleccionado ? setSeleccionado.id : null),
            reserve_id: reservaSeleccionada
                ? reservaSeleccionada.id
                : (((DEVOLUTION_CONFIG.liquidateBootstrap || {}).reserve_id) || null),
            return_reason: tipoDevolucion === 'vendedor' ? 'Devolución de vendedor a entidad' : 'Devolución de entidad a administración',
            tipo_devolucion: tipoDevolucion,
            participations: participacionesAsignadas.map(p => p.id),
            liquidacion: {
                pagos: pagos,
                devolver: participacionesAsignadas.map(p => p.id),
                vender: [],
                special_prize: construirPayloadPremioEspecial()
            },
            _token: '{{ csrf_token() }}'
        };

        // Agregar seller_id si es devolución de vendedor
        if (tipoDevolucion === 'vendedor' && vendedorSeleccionado) {
            liquidacionData.seller_id = vendedorSeleccionado.id;
        }

        if (tipoDevolucion === 'administracion') {
            pendingLiquidacionData = liquidacionData;
            const availCount = parseInt(liquidacionSummaryActual?.available_participations ?? 0, 10) || 0;
            const availList = Array.isArray(liquidacionSummaryActual?.available_participations_list)
                ? liquidacionSummaryActual.available_participations_list
                : [];

            $('#confirmacion-liquidacion-definitiva').val('');
            $('#btn-confirmar-liquidacion-definitiva').prop('disabled', true);

            if (availCount > 0) {
                $('#modal-disponibles-count').text(availCount);
                const $tbody = $('#modal-disponibles-tbody').empty();
                availList.forEach(item => {
                    const badgeClass = item.status_badge || 'bg-success';
                    $tbody.append(
                        '<tr>'
                        + '<td><strong>' + escapeHtmlAttr(item.code) + '</strong></td>'
                        + '<td>' + escapeHtmlAttr(item.set_name) + '</td>'
                        + '<td><span class="badge ' + escapeHtmlAttr(badgeClass) + '">' + escapeHtmlAttr(item.status_text) + '</span></td>'
                        + '</tr>'
                    );
                });
                if (availCount > availList.length) {
                    $('#modal-disponibles-trunc-note').removeClass('d-none');
                } else {
                    $('#modal-disponibles-trunc-note').addClass('d-none');
                }
                const dispModal = document.getElementById('modal-disponibles-antes-liquidar');
                if (dispModal && window.bootstrap) {
                    bootstrap.Modal.getOrCreateInstance(dispModal).show();
                    return;
                }
            }

            if (IS_ADMIN_PANEL_USER) {
                const $btnAdmin = $('#btn-aceptar-liquidacion');
                $btnAdmin.prop('disabled', true).text('Procesando...');
                enviarLiquidacionCompleta(liquidacionData, $btnAdmin);
                return;
            }

            const l8Modal = document.getElementById('modal-liquidacion-definitiva');
            if (l8Modal && window.bootstrap) {
                bootstrap.Modal.getOrCreateInstance(l8Modal).show();
            } else {
                mostrarMensaje('No se pudo abrir la confirmación de liquidación definitiva.', 'error');
            }
            return;
        }

        const $btnLiq = $(this);
        const totalPagosConfirm = pagos.reduce((sum, p) => sum + (parseFloat(p.amount) || 0), 0);
        const devCountConfirm = participacionesAsignadas.length;
        pedirConfirmacionIrreversible(
            'Confirmar liquidación de vendedor',
            `Se va a registrar la liquidación del vendedor` +
            (devCountConfirm > 0 ? ` con <strong>${devCountConfirm}</strong> participación(es) devuelta(s)` : '') +
            ` y un pago total de <strong>${totalPagosConfirm.toFixed(2)} €</strong>.`,
            function() {
                preguntarFirmaOfflineEnApp(liquidacionData, function(finalPayload) {
                    $btnLiq.prop('disabled', true).text('Procesando...');
                    enviarLiquidacionCompleta(finalPayload, $btnLiq);
                });
            }
        );
    });

    $('#btn-ir-pago-premios-directo').on('click', function() {
        mostrarPaso('paso-liquidacion');
        configurarLiquidacionPorTipo();
    });

    function actualizarEstadoBotonModalidadPago(summary) {
        const $btn = $('#btn-entidad-elegir-modalidad-pago');
        const $estado = $('#entidad-modalidad-pago-estado');
        if (!$btn.length) return;

        const isLocked = Boolean(summary && summary.prize_mode_locked);
        const mode = summary ? summary.prize_payment_mode : null;
        const canEdit = !summary || summary.can_edit_prize_mode !== false;
        const drawDate = summary && summary.draw_date_formatted ? summary.draw_date_formatted : null;

        let estadoHtml = '';
        if (isLocked) {
            const modeLabel = mode === 'online' ? 'Pago online (PARTILOT)' : 'Pago presencial';
            estadoHtml += `<span class="badge bg-light text-dark border me-2">Modalidad actual: <strong>${modeLabel}</strong></span>`;
        }

        if (!canEdit) {
            $btn.prop('disabled', true)
                .css({ opacity: '0.55', cursor: 'not-allowed' })
                .text('Forma de pago bloqueada (fecha de sorteo alcanzada)');
            estadoHtml += `<span class="text-danger fw-semibold d-block mt-1">El plazo para modificar la forma de pago finalizó al llegar la fecha del sorteo${drawDate ? ' (' + drawDate + ')' : ''}. Solo el Super Administrador puede cambiarla por urgencia.</span>`;
        } else {
            $btn.prop('disabled', false)
                .css({ opacity: '1', cursor: 'pointer' })
                .text(isLocked ? 'Cambiar forma de pago de premios' : 'Definir forma de pago de premios y cerrar');
            if (isLocked) {
                estadoHtml += `<span class="text-muted">Puedes cambiar de opinión hasta el día anterior al sorteo${drawDate ? ' (' + drawDate + ')' : ''}.</span>`;
            }
        }

        if (estadoHtml) {
            $estado.html(estadoHtml).removeClass('d-none');
        } else {
            $estado.empty().addClass('d-none');
        }
    }

    $('#btn-entidad-elegir-modalidad-pago').on('click', function() {
        if ($(this).prop('disabled')) {
            return;
        }
        $('#btn-aceptar-liquidacion').trigger('click');
    });

    $('#btn-continuar-desde-disponibles').on('click', function() {
        const dispModal = document.getElementById('modal-disponibles-antes-liquidar');
        if (dispModal && window.bootstrap) {
            bootstrap.Modal.getOrCreateInstance(dispModal).hide();
        }
        if (IS_ADMIN_PANEL_USER && pendingLiquidacionData) {
            const $btnAdmin = $('#btn-aceptar-liquidacion');
            $btnAdmin.prop('disabled', true).text('Procesando...');
            enviarLiquidacionCompleta(pendingLiquidacionData, $btnAdmin);
            pendingLiquidacionData = null;
            return;
        }
        const l8Modal = document.getElementById('modal-liquidacion-definitiva');
        if (l8Modal && window.bootstrap) {
            bootstrap.Modal.getOrCreateInstance(l8Modal).show();
        }
    });

    const expectedLiquidacionPhrase = DEVOLUTION_CONFIG.confirmationPhrase || '';

    $('#confirmacion-liquidacion-definitiva').on('input', function() {
        const matches = $(this).val().trim() === expectedLiquidacionPhrase;
        $('#btn-confirmar-liquidacion-definitiva').prop('disabled', !matches);
    });

    $('#btn-confirmar-liquidacion-definitiva').click(function() {
        if (!pendingLiquidacionData) {
            return;
        }
        const phrase = $('#confirmacion-liquidacion-definitiva').val().trim();
        if (phrase !== expectedLiquidacionPhrase) {
            mostrarMensaje('Debes escribir exactamente ?' + expectedLiquidacionPhrase + '?.', 'warning');
            return;
        }
        pendingLiquidacionData.confirmacion_liquidacion_definitiva = phrase;
        const l8Modal = document.getElementById('modal-liquidacion-definitiva');
        if (l8Modal && window.bootstrap) {
            bootstrap.Modal.getOrCreateInstance(l8Modal).hide();
        }
        $('input[name="prize_payment_mode"]').prop('checked', false);
        $('#prize-payment-mode-confirm').prop('checked', false);
        $('#btn-confirmar-modalidad-pago').prop('disabled', true);
        const modalEl = document.getElementById('modal-modalidad-pago-premios');
        if (modalEl && window.bootstrap) {
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        } else {
            mostrarMensaje('No se pudo abrir el selector de modalidad de pago.', 'error');
        }
    });

    const PRESENCIAL_DAYS = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];

    function addPresencialScheduleRow() {
        const idx = $('#presencial-schedules-list .presencial-schedule-row').length;
        const dayChecks = PRESENCIAL_DAYS.map((d, i) => `
            <label class="form-check form-check-inline mb-0 small me-2">
                <input type="checkbox" class="form-check-input presencial-day-chk" value="${d}">
                <span class="form-check-label">${d.slice(0, 3)}</span>
            </label>
        `).join('');
        const rowHtml = `
            <div class="presencial-schedule-row border rounded p-2 bg-white">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-1">
                    <div class="d-flex flex-wrap align-items-center">${dayChecks}</div>
                    <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2 btn-remove-presencial-schedule" title="Quitar franja">&times;</button>
                </div>
                <div class="row g-2 align-items-center">
                    <div class="col-md-4">
                        <input type="text" class="form-control form-control-sm presencial-custom-day" placeholder="O fecha / día concreto (ej. 26 Dic)">
                    </div>
                    <div class="col-md-3">
                        <input type="time" class="form-control form-control-sm presencial-time-from" value="17:00">
                    </div>
                    <div class="col-md-1 text-center small text-muted">a</div>
                    <div class="col-md-3">
                        <input type="time" class="form-control form-control-sm presencial-time-to" value="19:00">
                    </div>
                </div>
            </div>`;
        $('#presencial-schedules-list').append(rowHtml);
    }

    function syncPresencialScheduleTextFromRows() {
        const lines = [];
        $('#presencial-schedules-list .presencial-schedule-row').each(function() {
            const $row = $(this);
            const days = $row.find('.presencial-day-chk:checked').map((_, el) => el.value).get();
            const customDay = ($row.find('.presencial-custom-day').val() || '').trim();
            const from = ($row.find('.presencial-time-from').val() || '').trim();
            const to = ($row.find('.presencial-time-to').val() || '').trim();
            const labelParts = [];
            if (days.length > 0) labelParts.push(days.join(', '));
            if (customDay) labelParts.push(customDay);
            if (labelParts.length === 0) return;
            const timePart = (from && to) ? ` de ${from} a ${to}` : (from ? ` desde ${from}` : '');
            lines.push(labelParts.join(' / ') + timePart);
        });
        if (lines.length > 0) {
            $('#presencial-schedule-text').val(lines.join(' · '));
        }
    }

    $(document).on('click', '#btn-add-presencial-schedule', function() {
        addPresencialScheduleRow();
    });

    $(document).on('click', '.btn-remove-presencial-schedule', function() {
        $(this).closest('.presencial-schedule-row').remove();
        syncPresencialScheduleTextFromRows();
    });

    $(document).on('change input', '.presencial-day-chk, .presencial-custom-day, .presencial-time-from, .presencial-time-to', syncPresencialScheduleTextFromRows);

    $(document).on('click', '#btn-presencial-open-maps', function() {
        const q = [$('#presencial-address').val(), $('#presencial-city').val(), $('#presencial-province').val()]
            .map(s => (s || '').trim()).filter(Boolean).join(', ');
        const url = q ? ('https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(q)) : 'https://www.google.com/maps';
        if (q && !$('#presencial-maps-url').val().trim()) {
            $('#presencial-maps-url').val(url);
        }
        window.open(url, '_blank', 'noopener');
    });

    $(document).on('click', '#btn-presencial-geolocate', function() {
        if (!navigator.geolocation) {
            mostrarMensaje('Tu navegador no soporta geolocalización. Puedes pegar el enlace de Google Maps manualmente.', 'warning');
            return;
        }
        const $btn = $(this);
        $btn.prop('disabled', true).text('Ubicando...');
        navigator.geolocation.getCurrentPosition(function(pos) {
            const lat = pos.coords.latitude.toFixed(6);
            const lng = pos.coords.longitude.toFixed(6);
            $('#presencial-maps-url').val(`https://maps.google.com/?q=${lat},${lng}`);
            $btn.prop('disabled', false).text('Geolocalizar');
            mostrarMensaje('Ubicación geolocalizada en Google Maps.', 'success');
        }, function() {
            $btn.prop('disabled', false).text('Geolocalizar');
            mostrarMensaje('No se pudo obtener la ubicación actual. Puedes usar "Buscar Maps" o pegar el enlace.', 'warning');
        });
    });

    function actualizarBotonModalidadPago() {
        const modo = $('input[name="prize_payment_mode"]:checked').val();
        const confirmado = $('#prize-payment-mode-confirm').is(':checked');
        if (modo === 'presencial') {
            $('#bloque-pago-presencial-datos').slideDown(150);
            if ($('#presencial-schedules-list .presencial-schedule-row').length === 0) {
                addPresencialScheduleRow();
            }
        } else {
            $('#bloque-pago-presencial-datos').slideUp(150);
        }
        $('#btn-confirmar-modalidad-pago').prop('disabled', !(modo && confirmado));
    }

    $(document).on('change', 'input[name="prize_payment_mode"], #prize-payment-mode-confirm', actualizarBotonModalidadPago);

    $('#btn-confirmar-modalidad-pago').click(function() {
        if (!pendingLiquidacionData) {
            return;
        }
        const modo = $('input[name="prize_payment_mode"]:checked').val();
        if (!modo || !$('#prize-payment-mode-confirm').is(':checked')) {
            mostrarMensaje('Debes seleccionar la modalidad de pago y confirmarla.', 'warning');
            return;
        }
        if (modo === 'presencial') {
            const addr = ($('#presencial-address').val() || '').trim();
            const mapsUrl = ($('#presencial-maps-url').val() || '').trim();
            const scheduleText = ($('#presencial-schedule-text').val() || '').trim();
            const startDate = ($('#presencial-start-date').val() || '').trim();
            pendingLiquidacionData.presencial_contact = {
                start_date: startDate || null,
                schedule: scheduleText || null,
                address: addr || null,
                city: ($('#presencial-city').val() || '').trim() || null,
                province: ($('#presencial-province').val() || '').trim() || null,
                maps_url: mapsUrl || null,
                phone: ($('#presencial-phone').val() || '').trim() || null,
                email: ($('#presencial-email').val() || '').trim() || null,
                notes: ($('#presencial-notes').val() || '').trim() || null,
            };
        }
        const confirmMsg = DEVOLUTION_CONFIG.doubleConfirmMessage || '';
        if (!window.confirm(confirmMsg)) {
            return;
        }
        pendingLiquidacionData.prize_payment_mode = modo;
        if (modo === 'online') {
            pendingLiquidacionData.online_payer = 'partilot';
        }
        const modalEl = document.getElementById('modal-modalidad-pago-premios');
        if (modalEl && window.bootstrap) {
            bootstrap.Modal.getOrCreateInstance(modalEl).hide();
        }
        const $btn = $('#btn-aceptar-liquidacion');
        $btn.prop('disabled', true).text('Procesando...');
        enviarLiquidacionCompleta(pendingLiquidacionData, $btn);
        pendingLiquidacionData = null;
    });

    function enviarLiquidacionCompleta(payloadData, $triggerBtn) {
        if (liquidacionInFlight) return;
        liquidacionInFlight = true;
        if ($triggerBtn && $triggerBtn.length) {
            $triggerBtn.prop('disabled', true).text('Procesando...');
        }
        $('#btn-confirmar-liquidacion-definitiva').prop('disabled', true);
        $('#btn-confirmar-modalidad-pago').prop('disabled', true);

        $.ajax({
            url: "{{ route('devolutions.store') }}",
            method: 'POST',
            data: JSON.stringify(payloadData),
            contentType: 'application/json',
            headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
            success: function(response) {
                if (response.queued && response.success) {
                    if (response.task_uuid && typeof window.partilotWatchBackgroundTask === 'function') {
                        window.partilotWatchBackgroundTask(response.task_uuid);
                    }
                    try {
                        sessionStorage.setItem('partilot_bg_job_started', JSON.stringify({
                            title: 'Tramitacion en segundo plano',
                            text: 'La operacion esta en cola. Te llevamos al listado; al terminar veras un aviso.',
                            type: 'notice'
                        }));
                    } catch (e) {}
                    window.location.href = "{{ route('devolutions.index') }}";
                    return;
                }
                if (response.success) {
                    if (response.devolution_id) {
                        window.open('/devolutions/' + response.devolution_id + '/pdf', '_blank');
                    }
                    mostrarMensaje('Liquidación procesada correctamente. Se ha generado el PDF justificante.', 'success');
                    if ($triggerBtn && $triggerBtn.length) {
                        $triggerBtn.text('Hecho');
                    }
                    setTimeout(() => {
                        window.location.href = response.devolution_id
                            ? ('/devolutions/' + response.devolution_id)
                            : "{{ route('devolutions.index') }}";
                    }, 1800);
                } else {
                    liquidacionInFlight = false;
                    mostrarMensaje(response.message || 'Error al procesar la liquidacion', 'error');
                    if ($triggerBtn && $triggerBtn.length) {
                        $triggerBtn.prop('disabled', false).text('Aceptar Liquidación');
                    }
                    $('#btn-confirmar-liquidacion-definitiva').prop('disabled', false);
                    $('#btn-confirmar-modalidad-pago').prop('disabled', false);
                }
            },
            error: function(xhr, status, error) {
                if (manejarAdvertenciaLiquidacionVendedores(xhr, payloadData, function (p) {
                    liquidacionInFlight = false;
                    enviarLiquidacionCompleta(p, $triggerBtn);
                })) {
                    liquidacionInFlight = false;
                    if ($triggerBtn && $triggerBtn.length) {
                        $triggerBtn.prop('disabled', false).text('Aceptar Liquidación');
                    }
                    return;
                }
                liquidacionInFlight = false;
                console.error('Error en liquidacion:', error);
                mostrarMensaje(xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : 'Error al procesar la liquidacion', 'error');
                if ($triggerBtn && $triggerBtn.length) {
                    $triggerBtn.prop('disabled', false).text('Aceptar Liquidación');
                }
                $('#btn-confirmar-liquidacion-definitiva').prop('disabled', false);
                $('#btn-confirmar-modalidad-pago').prop('disabled', false);
            }
        });
    }

    // Event listener para cerrar liquidación
    $('#btn-cerrar-liquidacion').click(function() {
        window.location.href = "{{ route('devolutions.index') }}";
    });

    // ==================== LIQUIDACIÓN DE VENDEDOR ====================
    
    let sorteoSeleccionadoLiquidacionVendedor = null;

    // Función para cargar sorteos disponibles del vendedor
    function cargarSorteosVendedor() {
        if (!vendedorSeleccionado || !entidadSeleccionada) {
            console.error('Falta vendedor o entidad seleccionada');
            return;
        }

        $.ajax({
            url: '{{ route("devolutions.lotteries") }}',
            method: 'GET',
            data: {
                entity_id: entidadSeleccionada.id,
                seller_id: vendedorSeleccionado.id
            },
            success: function(response) {
                if (response.success && response.lotteries) {
                    const selector = $('#vendedor-selector-sorteo-liquidacion');
                    selector.empty().append('<option value="">-- Selecciona un sorteo --</option>');
                    
                    response.lotteries.forEach(lottery => {
                        selector.append(`<option value="${lottery.id}">${lottery.name} - ${lottery.description}</option>`);
                    });
                } else {
                    mostrarMensaje('No hay sorteos disponibles para este vendedor', 'warning');
                }
            },
            error: function(xhr, status, error) {
                console.error('Error al cargar sorteos:', error);
                mostrarMensaje('Error al cargar sorteos', 'error');
            }
        });
    }

    // Event listener para cambio de sorteo en liquidación de vendedor
    $('#vendedor-selector-sorteo-liquidacion').on('change', function() {
        const lotteryId = $(this).val();
        
        if (lotteryId) {
            sorteoSeleccionadoLiquidacionVendedor = lotteryId;
            cargarResumenLiquidacionVendedor();
            cargarHistorialLiquidacionesVendedor();
            $('#vendedor-resumen-liquidacion-container').show();
        } else {
            sorteoSeleccionadoLiquidacionVendedor = null;
            $('#vendedor-resumen-liquidacion-container').hide();
        }
    });

    // Función para cargar resumen de liquidación de vendedor (COPIA EXACTA DE SELLERS)
    function cargarResumenLiquidacionVendedor() {
        if (!sorteoSeleccionadoLiquidacionVendedor) return;

        $.ajax({
            url: '{{ route("sellers.settlement-summary") }}',
            method: 'GET',
            data: {
                seller_id: vendedorSeleccionado.id,
                lottery_id: sorteoSeleccionadoLiquidacionVendedor
            },
            success: function(response) {
                console.log('=== RESPUESTA SETTLEMENT SUMMARY ===');
                console.log(response);
                
                if (response.success) {
                    const summary = response.summary;
                    console.log('Summary:', summary);
                    
                    // Parsear valores a números
                    const pricePerParticipation = parseFloat(summary.price_per_participation) || 0;
                    const totalAmount = parseFloat(summary.total_amount) || 0;
                    const totalPaid = parseFloat(summary.total_paid) || 0;
                    const pendingAmount = parseFloat(summary.pending_amount) || 0;
                    const liquidatedParticipations = parseFloat(summary.liquidated_participations) || 0;
                    const pendingParticipations = parseFloat(summary.pending_participations) || 0;
                    vendedorSettlementPrecios = (summary.participation_prices || []).map(p => parseFloat(p) || 0).filter(p => p > 0);
                    vendedorSettlementTotalPagado = totalPaid;
                    $('#vendedor-settlement-multiplo-hint').text(vendedorSettlementPrecios.length
                        ? ' (' + vendedorSettlementPrecios.map(p => p.toFixed(2) + '€').join(', ') + ' cada una)'
                        : '');
                    const pasoSettlement = pasoImporteSettlementVendedor(vendedorSettlementPrecios);
                    $('.vendedor-settlement-payment-input').attr({ step: pasoSettlement, min: 0, placeholder: '0.00' });
                    
                    $('#vendedor-settlement-total-participations').text(summary.total_participations);
                    if (vendedorSettlementPrecios.length > 1) {
                        $('#vendedor-settlement-price-per-participation').text(
                            vendedorSettlementPrecios.map(p => p.toFixed(2) + '€').join(' / ')
                        );
                    } else {
                        $('#vendedor-settlement-price-per-participation').text(pricePerParticipation.toFixed(2) + '€');
                    }
                    $('#vendedor-settlement-total-amount').text(totalAmount.toFixed(2) + '€');
                    $('#vendedor-settlement-total-paid').text(totalPaid.toFixed(2) + '€');
                    const totalParticipationsCount = parseInt(summary.total_participations, 10) || 0;
                    const coveredParticipations = Math.min(
                        totalParticipationsCount,
                        Math.max(0, Math.floor(liquidatedParticipations + 1e-6))
                    );
                    $('#vendedor-settlement-liquidated-participations').text(coveredParticipations);
                    $('#vendedor-settlement-pending-amount').text(pendingAmount.toFixed(2) + '€');
                    $('#vendedor-settlement-pending-participations').text(Math.max(0, totalParticipationsCount - coveredParticipations));
                    $('#vendedor-settlement-pendiente-display').text(pendingAmount.toFixed(2) + '€');
                    
                    console.log('Datos actualizados en la vista');
                    
                    // Resetear campos de pago
                    actualizarTotalPagarAhoraSettlementVendedor();
                } else {
                    console.error('Response no exitoso:', response);
                }
            },
            error: function(xhr, status, error) {
                console.error('Error al cargar resumen:', error);
                mostrarMensaje('Error al cargar el resumen de liquidación', 'error');
            }
        });
    }

    let vendedorSettlementPrecios = [];
    let vendedorSettlementTotalPagado = 0;

    // Paso de los inputs de pago: precio de la participación (o el máximo común divisor si hay varios precios).
    function pasoImporteSettlementVendedor(precios) {
        const cents = precios.map(p => Math.round(p * 100)).filter(c => c > 0);
        if (!cents.length) return '0.01';
        const mcd = (a, b) => b ? mcd(b, a % b) : a;
        return (cents.reduce(mcd) / 100).toFixed(2);
    }

    // Motivo por el que el importe no es válido (supera lo pendiente o fracciona participaciones), o null.
    function motivoImporteSettlementVendedorInvalido(totalPagarAhora, pendiente) {
        if (totalPagarAhora <= 0) return null;
        if (pendiente <= 0.009) return 'No queda importe pendiente de liquidar para este vendedor en este sorteo.';
        if (totalPagarAhora > pendiente + 0.009) {
            return 'El importe (' + totalPagarAhora.toFixed(2) + '€) supera el pendiente (' + pendiente.toFixed(2) + '€). No se puede dejar saldo a favor del vendedor.';
        }
        if (vendedorSettlementPrecios.length === 1) {
            const precio = Math.round(vendedorSettlementPrecios[0] * 100);
            const pagadoCents = Math.round(vendedorSettlementTotalPagado * 100);
            const objetivo = pagadoCents + Math.round(totalPagarAhora * 100);
            if (objetivo % precio !== 0) {
                const inferior = Math.floor(objetivo / precio) * precio - pagadoCents;
                const opciones = [inferior, inferior + precio]
                    .filter(c => c > 0 && c <= Math.round(pendiente * 100))
                    .map(c => (c / 100).toFixed(2) + '€');
                return 'Las participaciones no se pueden fraccionar: el importe debe cubrir participaciones completas de '
                    + (precio / 100).toFixed(2) + '€.' + (opciones.length ? ' Puedes registrar ' + opciones.join(' o ') + '.' : '');
            }
        }
        return null;
    }

    // Función para actualizar total a pagar ahora (COPIA EXACTA DE SELLERS)
    function actualizarTotalPagarAhoraSettlementVendedor() {
        const efectivo = parseFloat($('#vendedor-settlement-pago-efectivo').val()) || 0;
        const bizum = parseFloat($('#vendedor-settlement-pago-bizum').val()) || 0;
        const transferencia = parseFloat($('#vendedor-settlement-pago-transferencia').val()) || 0;
        
        const totalPagarAhora = efectivo + bizum + transferencia;
        $('#vendedor-settlement-pagar-ahora').text(totalPagarAhora.toFixed(2) + '€');
        
        const pendiente = parseFloat($('#vendedor-settlement-pending-amount').text().replace('€', '').replace(',', '.')) || 0;
        const quedaraPendiente = Math.max(0, pendiente - totalPagarAhora);
        const motivo = motivoImporteSettlementVendedorInvalido(totalPagarAhora, pendiente);
        $('#vendedor-settlement-importe-aviso').text(motivo || '').toggleClass('d-none', !motivo);
        $('#btn-registrar-liquidacion-vendedor').prop('disabled', !!motivo);
        
        $('#vendedor-settlement-quedara-pendiente').text(quedaraPendiente.toFixed(2) + '€');
        
        if (quedaraPendiente <= 0 && totalPagarAhora > 0) {
            $('#vendedor-settlement-quedara-pendiente').removeClass('text-warning').addClass('text-success');
        } else if (totalPagarAhora > 0) {
            $('#vendedor-settlement-quedara-pendiente').removeClass('text-success').addClass('text-warning');
        } else {
            $('#vendedor-settlement-quedara-pendiente').removeClass('text-success text-warning');
        }
    }

    // Event listeners para actualizar totales
    $('.vendedor-settlement-payment-input').on('input', actualizarTotalPagarAhoraSettlementVendedor);

    // Botón para registrar liquidación (COPIA EXACTA DE SELLERS)
    $('#btn-registrar-liquidacion-vendedor').on('click', function() {
        if (!sorteoSeleccionadoLiquidacionVendedor) {
            mostrarMensaje('Debes seleccionar un sorteo primero', 'warning');
            return;
        }

        // Recopilar pagos
        const pagos = [];
        
        const efectivo = parseFloat($('#vendedor-settlement-pago-efectivo').val()) || 0;
        if (efectivo > 0) {
            pagos.push({ payment_method: 'efectivo', amount: efectivo });
        }
        
        const bizum = parseFloat($('#vendedor-settlement-pago-bizum').val()) || 0;
        if (bizum > 0) {
            pagos.push({ payment_method: 'bizum', amount: bizum });
        }
        
        const transferencia = parseFloat($('#vendedor-settlement-pago-transferencia').val()) || 0;
        if (transferencia > 0) {
            pagos.push({ payment_method: 'transferencia', amount: transferencia });
        }

        if (pagos.length === 0) {
            mostrarMensaje('Debes ingresar al menos un monto de pago', 'warning');
            return;
        }

        const pendienteActual = parseFloat(($('#vendedor-settlement-pending-amount').text().match(/[\d.,]+/) || ['0'])[0].replace(',', '.')) || 0;
        const totalPagos = pagos.reduce((sum, p) => sum + p.amount, 0);
        const motivo = motivoImporteSettlementVendedorInvalido(totalPagos, pendienteActual);
        if (motivo) {
            mostrarMensaje(motivo, 'warning');
            return;
        }

        // Deshabilitar botón
        $(this).prop('disabled', true).text('Procesando...');

        $.ajax({
            url: '{{ route("sellers.settlement.store") }}',
            method: 'POST',
            data: {
                seller_id: vendedorSeleccionado.id,
                lottery_id: sorteoSeleccionadoLiquidacionVendedor,
                pagos: pagos,
                concept: ($('#vendedor-settlement-concepto').val() || '').trim(),
                _token: '{{ csrf_token() }}'
            },
            success: function(response) {
                if (response.success) {
                    mostrarMensaje(response.message || 'Liquidación registrada correctamente', 'success');
                    
                    // Limpiar campos de pago
                    $('#vendedor-settlement-pago-efectivo, #vendedor-settlement-pago-bizum, #vendedor-settlement-pago-transferencia, #vendedor-settlement-concepto').val('');
                    
                    // Recargar datos
                    setTimeout(() => {
                        cargarResumenLiquidacionVendedor();
                        cargarHistorialLiquidacionesVendedor();
                    }, 1000);
                } else {
                    mostrarMensaje(response.message || 'Error al registrar liquidación', 'error');
                }
            },
            error: function(xhr, status, error) {
                console.error('Error:', error);
                const serverMessage = xhr.responseJSON && xhr.responseJSON.message;
                mostrarMensaje(serverMessage || 'Error al registrar la liquidación', xhr.status === 422 ? 'warning' : 'error');
            },
            complete: function() {
                $('#btn-registrar-liquidacion-vendedor').prop('disabled', false).html('<i class="ri-add-line"></i> Registrar Liquidación');
            }
        });
    });

    // Función para cargar historial de liquidaciones (COPIA EXACTA DE SELLERS)
    function cargarHistorialLiquidacionesVendedor() {
        if (!sorteoSeleccionadoLiquidacionVendedor) return;

        $.ajax({
            url: '{{ route("sellers.settlement-history") }}',
            method: 'GET',
            data: {
                seller_id: vendedorSeleccionado.id,
                lottery_id: sorteoSeleccionadoLiquidacionVendedor
            },
            success: function(response) {
                if (response.success && response.settlements.length > 0) {
                    let html = '<div class="table-responsive"><table class="table table-sm table-hover"><thead class="table-light"><tr><th>Fecha</th><th>Importe pagado</th><th>Pendiente tras el pago</th><th>Métodos de Pago</th><th>Concepto</th></tr></thead><tbody>';
                    
                    response.settlements.forEach(settlement => {
                        const fecha = new Date(settlement.settlement_date).toLocaleDateString('es-ES');
                        
                        let metodos = [];
                        settlement.payments.forEach(payment => {
                            let icono = '';
                            if (payment.payment_method == 'efectivo') {
                                icono = '<i class="ri-wallet-line text-success"></i>';
                            } else if (payment.payment_method == 'bizum') {
                                icono = '<i class="ri-smartphone-line text-info"></i>';
                            } else if (payment.payment_method == 'transferencia') {
                                icono = '<i class="ri-bank-line text-primary"></i>';
                            }
                            const paymentAmount = parseFloat(payment.amount) || 0;
                            metodos.push(`${icono} ${paymentAmount.toFixed(2)}€`);
                        });
                        
                        const pendingAfter = Math.max(0, parseFloat(settlement.pending_amount) || 0);
                        const paidAmount = parseFloat(settlement.paid_amount) || 0;
                        
                        html += `
                            <tr>
                                <td>${fecha}</td>
                                <td class="fw-bold text-success">${paidAmount.toFixed(2)}€</td>
                                <td>${pendingAfter.toFixed(2)}€</td>
                                <td>${metodos.join(', ')}</td>
                                <td>${$('<div>').text(settlement.notes || '').html()}</td>
                            </tr>
                        `;
                    });
                    
                    html += '</tbody></table></div>';
                    $('#vendedor-historial-liquidaciones-container').html(html);
                } else {
                    $('#vendedor-historial-liquidaciones-container').html('<p class="text-muted text-center">No hay liquidaciones registradas para este sorteo</p>');
                }
            },
            error: function(xhr, status, error) {
                console.error('Error al cargar historial:', error);
                $('#vendedor-historial-liquidaciones-container').html('<p class="text-danger text-center">Error al cargar el historial</p>');
            }
        });
    }

    // ===== PASO DE ANULACIÓN =====
    
    // Event listeners para el paso de anulación
    $('#btn-volver-anulacion').click(function() {
        mostrarPaso('paso-participaciones');
    });

    $('#btn-cancelar-anulacion').click(function() {
        if (confirm('¿Estás seguro de que quieres cancelar la anulación?')) {
            mostrarPaso('paso-entidad');
            // Resetear variables
            participacionesAsignadas = [];
            entidadSeleccionada = null;
            sorteoSeleccionado = null;
            setSeleccionado = null;
            tipoDevolucion = null;
        }
    });

    $('#btn-confirmar-anulacion').click(function() {
        if (participacionesAsignadas.length === 0) {
            alert('No hay participaciones seleccionadas para anular');
            return;
        }

        const motivo = $('#anulacion-motivo').val().trim();
        if (!motivo) {
            alert('Debes especificar un motivo para la anulación');
            return;
        }

        if (!confirm(`\u00bfSeguro que quieres anular ${participacionesAsignadas.length} participaciones?\n\nLas participaciones anuladas NO se podr\u00e1n volver a emitir y su importe NO vuelve a estar disponible en la reserva.\n\nSi quieres volver a emitirlas (por ejemplo, porque se han quemado o estropeado), cancela y haz una devoluci\u00f3n.`)) {
            return;
        }

        // Mostrar loading
        $('#btn-confirmar-anulacion').prop('disabled', true).html('<i class="ri-loader-4-line ri-spin"></i> Procesando...');

        // Enviar datos de anulación
        const datosAnulacion = {
            entity_id: entidadSeleccionada.id,
            lottery_id: sorteoSeleccionado.id,
            set_id: setSeleccionado ? setSeleccionado.id : null,
            reserve_id: reservaSeleccionada ? reservaSeleccionada.id : null,
            participations: participacionesAsignadas.map(p => p.id),
            motivo: motivo,
            tipo_devolucion: 'anulacion',
            _token: '{{ csrf_token() }}'
        };

        $.ajax({
            url: '{{ route("devolutions.store") }}',
            method: 'POST',
            data: JSON.stringify(datosAnulacion),
            contentType: 'application/json',
            headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
            success: function(response) {
                if (response.success) {
                    alert('Anulación procesada correctamente');
                    // Redirigir o resetear
                    window.location.href = '{{ route("devolutions.index") }}';
                } else {
                    alert('Error: ' + (response.message || 'Error desconocido'));
                }
            },
            error: function(xhr, status, error) {
                console.error('Error en anulación:', error);
                var msg = (xhr.responseJSON && (xhr.responseJSON.message || (xhr.responseJSON.errors && Object.values(xhr.responseJSON.errors)[0][0]))) || ('HTTP ' + xhr.status);
                alert('Error al procesar la anulación: ' + msg);
            },
            complete: function() {
                $('#btn-confirmar-anulacion').prop('disabled', false).html('<i class="ri-check-line"></i> Confirmar Anulación');
            }
        });
    });

    // Función para obtener el precio de un set desde el backend
    function obtenerPrecioSet(setId, callback) {
        $.ajax({
            url: '{{ route("sets.get-price") }}',
            method: 'GET',
            data: { set_id: setId },
            success: function(response) {
                if (response.success) {
                    // Precio para liquidación = total_participation_amount (jugado + donación)
                    callback(parseFloat(response.total_participation_amount) || parseFloat(response.played_amount) || 0);
                } else {
                    callback(0);
                }
            },
            error: function() {
                callback(0);
            }
        });
    }

    // Función para configurar el paso de anulación
    function configurarPasoAnulacion() {
        console.log('=== CONFIGURANDO PASO DE ANULACIÓN ===');
        console.log('Entidad seleccionada:', entidadSeleccionada);
        console.log('Sorteo seleccionado:', sorteoSeleccionado);
        console.log('Set seleccionado:', setSeleccionado);
        console.log('Participaciones asignadas:', participacionesAsignadas);
        
        // Llenar información básica
        $('#anulacion-entidad-nombre').text(entidadSeleccionada ? entidadSeleccionada.name : '-');
        $('#anulacion-sorteo-nombre').text(sorteoSeleccionado ? (sorteoSeleccionado.lottery_name || sorteoSeleccionado.name || '-') : '-');
        const nombresSets = [...new Set(participacionesAsignadas.map(p => p.set_name).filter(Boolean))];
        $('#anulacion-set-nombre').text(nombresSets.length ? nombresSets.join(', ') : (setSeleccionado ? (setSeleccionado.set_name || `Set #${setSeleccionado.id}`) : '-'));
        $('#anulacion-total-participaciones').text(participacionesAsignadas.length);

        const preciosPorSet = {};
        const setIds = [...new Set(participacionesAsignadas.map(p => p.set_id).filter(Boolean))];
        const pintarImporteLiberado = function() {
            let total = 0;
            let sinPrecio = 0;
            participacionesAsignadas.forEach(p => {
                const precio = preciosPorSet[p.set_id];
                if (precio > 0) {
                    total += precio;
                } else {
                    sinPrecio++;
                }
            });
            $('#anulacion-monto-liberado').text(total.toFixed(2) + '\u20ac');
            $('#anulacion-monto-aviso').text(sinPrecio > 0 ? (sinPrecio + ' participaci\u00f3n(es) sin precio de set conocido no se incluyen en el importe.') : '');
        };
        $('#anulacion-monto-liberado').text('Calculando...');
        $('#anulacion-monto-aviso').text('');
        if (setIds.length === 0) {
            pintarImporteLiberado();
        } else {
            let pendientes = setIds.length;
            setIds.forEach(setId => {
                obtenerPrecioSet(setId, function(precio) {
                    preciosPorSet[setId] = precio;
                    if (--pendientes === 0) {
                        pintarImporteLiberado();
                    }
                });
            });
        }

        anulacionPagina = 1;
        pintarResumenAnulacion();
    }

    let anulacionPagina = 1;
    const ANULACION_POR_PAGINA = 10;

    function pintarResumenAnulacion() {
        const total = participacionesAsignadas.length;
        const paginas = Math.max(1, Math.ceil(total / ANULACION_POR_PAGINA));
        anulacionPagina = Math.min(Math.max(1, anulacionPagina), paginas);
        const inicio = (anulacionPagina - 1) * ANULACION_POR_PAGINA;
        const pagina = participacionesAsignadas.slice(inicio, inicio + ANULACION_POR_PAGINA);

        let html = '<div class="table-responsive"><table class="table table-sm table-hover"><thead class="table-light"><tr><th>N&uacute;mero</th><th>C&oacute;digo</th><th>Set</th><th>Estado</th></tr></thead><tbody>';
        pagina.forEach(participation => {
            html += `
                <tr>
                    <td>${participation.number || participation.participation_number}</td>
                    <td>${participation.participation_code}</td>
                    <td>${participation.set_name || '-'}</td>
                    <td><span class="badge bg-warning">Se anular&aacute;</span></td>
                </tr>
            `;
        });
        html += '</tbody></table></div>';

        if (paginas > 1) {
            html += `<div class="d-flex justify-content-between align-items-center mt-2">
                <small class="text-muted">Mostrando ${inicio + 1}-${Math.min(inicio + ANULACION_POR_PAGINA, total)} de ${total}</small>
                <div class="btn-group btn-group-sm">
                    <button type="button" class="btn btn-outline-secondary anulacion-pag" data-pag="1" ${anulacionPagina === 1 ? 'disabled' : ''}>&laquo;</button>
                    <button type="button" class="btn btn-outline-secondary anulacion-pag" data-pag="${anulacionPagina - 1}" ${anulacionPagina === 1 ? 'disabled' : ''}>&lsaquo;</button>
                    <span class="btn btn-outline-secondary disabled">${anulacionPagina} / ${paginas}</span>
                    <button type="button" class="btn btn-outline-secondary anulacion-pag" data-pag="${anulacionPagina + 1}" ${anulacionPagina === paginas ? 'disabled' : ''}>&rsaquo;</button>
                    <button type="button" class="btn btn-outline-secondary anulacion-pag" data-pag="${paginas}" ${anulacionPagina === paginas ? 'disabled' : ''}>&raquo;</button>
                </div>
            </div>`;
        }
        $('#anulacion-resumen-participaciones').html(html);
    }

    $(document).on('click', '.anulacion-pag', function() {
        anulacionPagina = parseInt($(this).data('pag'), 10) || 1;
        pintarResumenAnulacion();
    });

    // Modificar la función mostrarPaso para incluir anulación
    const mostrarPasoOriginal = mostrarPaso;
    mostrarPaso = function(pasoId) {
        if (pasoId === 'paso-anulacion') {
            configurarPasoAnulacion();
        }
        return mostrarPasoOriginal(pasoId);
    };

    // La entidad, el tipo, el sorteo y la reserva ya vienen del listado: no se vuelven a pedir.
    aplicarContextoConocido();

    @if(app()->environment('local') && request()->query('preview_modal') === 'guardar_liquidar')
    setTimeout(function() {
        $('#guardar-liquidar-warning-text').html(
            `<ul class="mb-0 ps-3">` +
            `<li class="mb-1">Se guardará la devolución de <strong>120</strong> participación(es).</li>` +
            `<li class="mb-1">Las <strong>380</strong> participaciones físicas disponibles restantes pasarán automáticamente a estado <strong>vendida</strong>.</li>` +
            `<li>Las <strong>50</strong> participaciones digitales disponibles pasarán automáticamente a estado <strong>devuelta</strong>.</li>` +
            `</ul>`
        );
        const modalEl = document.getElementById('modal-guardar-liquidar');
        if (modalEl && window.bootstrap) {
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }
    }, 350);
    @endif
});


</script>

@endsection

