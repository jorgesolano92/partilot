@extends('layouts.layout')

@section('title','Panel')

@section('styles')
<style>
    /* Cero scroll de página en Dashboard: todo se ajusta a calc(100vh - 28px) con footer debajo sin solaparse */
    @media (min-width: 992px) {
        body:has(.dashboard-panel) #wrapper .content-page {
            height: calc(100vh - 28px) !important;
            max-height: calc(100vh - 28px) !important;
            min-height: 0 !important;
            overflow: hidden !important;
            display: flex !important;
            flex-direction: column !important;
        }
        body:has(.dashboard-panel) #wrapper .content-page > .content {
            flex: 1 1 0 !important;
            min-height: 0 !important;
            overflow: hidden !important;
            padding-bottom: 0 !important;
            display: flex !important;
            flex-direction: column !important;
        }
    }
    body:has(.dashboard-panel) #wrapper .content-page footer.footer {
        display: flex !important;
        position: relative !important;
        flex: 0 0 34px !important;
        height: 34px !important;
        margin: 6px 14px 0 !important;
        padding: 0 12px !important;
        border: 0 !important;
        background: transparent !important;
        box-shadow: none !important;
        font-size: 0.78rem !important;
    }

    .dashboard-panel {
        padding-bottom: 2px !important;
        flex: 1 1 0 !important;
        min-height: 0 !important;
        display: flex !important;
        flex-direction: column !important;
        gap: 10px;
        overflow: hidden !important;
    }
    .dashboard-panel > .row {
        margin-top: 0 !important;
        margin-bottom: 0 !important;
    }
    .dashboard-panel > .row:first-of-type {
        display: none !important;
    }
    .dashboard-panel > .pl-kpi-row {
        flex: 0 0 auto !important;
    }
    .dashboard-panel .page-title-box {
        margin-bottom: 12px;
    }
    .dashboard-panel .page-title {
        font-size: 2rem;
        font-weight: 700;
        color: #1f2430;
        margin: 0;
    }
    .dashboard-panel .metric-card.card,
    .dashboard-panel .panel-card.card {
        border: 1px solid #d9dde8 !important;
        border-radius: 18px !important;
        box-shadow: none;
        background: #fff;
    }

    .content-page .content .container-fluid.dashboard-panel > .row > [class*="col-"] > .metric-card.card,
    .content-page .content .container-fluid.dashboard-panel > .row > [class*="col-"] > .panel-card.card {
        border-bottom: 1px solid #d9dde8 !important;
    }
    .content-page .content .container-fluid.dashboard-panel > .row.panel-row-footer-join > [class*="col-"] > .panel-card.card {
        border-radius: 18px !important;
        border-bottom: 1px solid #d9dde8 !important;
        margin-bottom: 0 !important;
    }
    .dashboard-panel .metric-card .card-body {
        padding: 16px 18px 14px 18px;
    }
    .dashboard-panel .metric-title {
        font-size: .74rem;
        font-weight: 700;
        color: #1e2328;
        text-transform: uppercase;
        letter-spacing: .02em;
        margin-bottom: 4px;
    }
    .dashboard-panel .metric-value {
        font-size: 2.15rem;
        font-weight: 800;
        line-height: 1.05;
        color: #1e2328;
        margin-bottom: 5px;
        font-variant-numeric: tabular-nums;
    }
    .dashboard-panel .metric-note {
        font-size: .78rem;
        color: #6c757d;
        margin-bottom: 10px;
    }
    .dashboard-panel .metric-sparkline {
        width: 100%;
        height: 28px;
        display: block;
    }
    .dashboard-panel .panel-row-paired {
        flex: 1.25 1 0 !important;
        min-height: 0 !important;
        align-items: stretch;
    }
    .dashboard-panel .panel-row-paired > [class*="col-"] {
        display: flex !important;
        height: 100% !important;
        min-height: 0 !important;
    }
    .dashboard-panel .panel-row-paired .panel-card {
        width: 100% !important;
        min-height: 0 !important;
        height: 100% !important;
        margin-bottom: 0 !important;
    }
    .dashboard-panel .panel-row-paired .panel-card .card-body {
        height: 100% !important;
        min-height: 0 !important;
        display: flex;
        flex-direction: column;
        overflow: hidden;
    }
    .dashboard-panel .panel-row-bottom-fill {
        flex: 1 1 0 !important;
        min-height: 0 !important;
        display: flex !important;
    }
    .dashboard-panel .panel-row-bottom-fill > [class*="col-"] {
        display: flex !important;
        height: 100% !important;
        min-height: 0 !important;
        padding-bottom: 39px !important;
    }
    .dashboard-panel .panel-row-bottom-fill .panel-card,
    .dashboard-panel .panel-row-bottom-fill .panel-card.card {
        width: 100% !important;
        height: 100% !important;
        min-height: 0 !important;
        margin-bottom: 0 !important;
        border-radius: 18px !important;
        border: 1px solid #d9dde8 !important;
    }
    .dashboard-panel .panel-row-bottom-fill .panel-card .card-body {
        height: 100% !important;
        min-height: 0 !important;
        display: flex !important;
        flex-direction: column !important;
        overflow: hidden !important;
    }
    .dashboard-panel .panel-table-wrap {
        flex: 1 1 auto;
        min-height: 0;
        overflow-y: auto;
        overflow-x: auto;
    }
    .dashboard-panel .panel-row-entity .panel-card {
        height: 280px !important;
        min-height: 280px !important;
    }
    .dashboard-panel .panel-row-entity .panel-card .card-body {
        height: 100%;
        overflow: auto;
    }
    .dashboard-panel .panel-row-entity .panel-empty {
        min-height: 120px;
    }
    .dashboard-panel .panel-card--auto {
        min-height: auto;
    }
    .dashboard-panel .panel-card .card-body {
        padding: 18px 20px;
    }
    .dashboard-panel .panel-head {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 12px;
    }
    .dashboard-panel .panel-title {
        font-size: 1.08rem;
        font-weight: 700;
        color: #1e2328;
        margin: 0;
    }
    .dashboard-panel .panel-subtitle {
        font-size: .8rem;
        color: #7a8194;
        margin: 0;
    }
    .dashboard-panel .panel-link {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        font-size: .78rem;
        font-weight: 600;
        color: #2b3137;
        border: 1px solid #e0e4ef;
        border-radius: 999px;
        padding: 5px 12px;
        text-decoration: none;
        background: #fff;
        transition: all 0.15s ease;
    }
    .dashboard-panel .panel-link:hover {
        border-color: #1e2328;
        background: #f8f9fb;
        color: #1e2328;
    }
    .dashboard-panel .users-table {
        margin: 0;
        font-size: .83rem;
        width: 100%;
    }
    .dashboard-panel .users-table thead th {
        background: transparent !important;
        font-size: .72rem !important;
        font-weight: 600 !important;
        color: #8c95a3 !important;
        text-transform: none !important;
        letter-spacing: 0 !important;
        border-bottom: 1px solid #eef1f6 !important;
        padding: 4px 8px 10px 0 !important;
    }
    .dashboard-panel .users-table thead th,
    .dashboard-panel .users-table tbody td {
        text-align: left !important;
    }
    .dashboard-panel .users-table thead th.text-end,
    .dashboard-panel .users-table tbody td.text-end {
        text-align: right !important;
    }
    .dashboard-panel .users-table tbody td {
        border-bottom: 1px solid #f1f3f7 !important;
        color: #2b3137;
        padding: 9px 8px 9px 0 !important;
        vertical-align: middle;
        font-variant-numeric: tabular-nums;
    }
    .dashboard-panel .pl-status-pill {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 2px 10px;
        border-radius: 6px;
        font-size: .74rem;
        font-weight: 600;
        line-height: 1.4;
    }
    .dashboard-panel .pl-status-pill.is-active {
        background: #dcfce7;
        color: #15803d;
        border: 1px solid #86efac;
    }
    .dashboard-panel .pl-status-pill.is-blocked {
        background: #fee2e2;
        color: #b91c1c;
        border: 1px solid #fca5a5;
    }
    .dashboard-panel .users-table .col-id {
        width: 74px;
        white-space: nowrap;
    }
    .dashboard-panel .users-table .col-name {
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .dashboard-panel .users-table .col-meta {
        width: 42%;
        text-align: right;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        color: #6f778a;
        font-size: .78rem;
        padding-right: 0;
    }
    .dashboard-panel .users-table tr:last-child td {
        border-bottom: 0;
    }
    .dashboard-panel .panel-empty {
        min-height: 170px;
        border: 1px dashed #e6e9f2;
        border-radius: 12px;
        background: #fafbfd;
        display: flex;
        align-items: center;
        justify-content: center;
        color: #8a91a3;
        font-size: .84rem;
    }

    /* Scroll interno limpio dentro de las tarjetas sin desbordar el viewport */
    .dashboard-panel .panel-row-entity > [class*="col-"] > .panel-card {
        height: 260px !important;
        min-height: 260px !important;
    }
    .dashboard-panel .operational-tasks {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        margin-bottom: 12px;
    }
    .dashboard-panel .operational-task-link {
        font-size: .78rem;
        color: #3b4356;
        border: 1px solid #e0e4ef;
        border-radius: 999px;
        padding: 6px 12px;
        text-decoration: none;
        background: #fafbfd;
    }
    .dashboard-panel .operational-task-link:hover {
        border-color: #fcb941;
        background: #fff8eb;
        color: #1f2430;
    }
</style>
@endsection

@section('content')

<!-- Start Content-->
<div class="container-fluid dashboard-panel">
    
    <div class="row">
        <div class="col-12">
            <div class="page-title-box">
                <h4 class="page-title">Panel</h4>
            </div>
        </div>
    </div>     

    <div class="row g-3 pl-kpi-row">
        @php
            $metricColClass = ($dashboard['show_users_metric'] ?? true) ? 'col-md-6 col-xl-3' : 'col-md-6 col-xl-4';
            $sparkColors = ['#e78307', '#1d64f2', '#e11d48', '#84cc16'];
            $sparkPaths = [
                'M 2 22 C 32 8, 52 10, 82 22 C 115 26, 145 14, 178 13 C 202 12, 222 10, 238 24',
                'M 2 24 C 35 20, 62 18, 95 14 C 128 11, 145 20, 175 18 C 202 15, 222 10, 238 8',
                'M 2 14 C 28 5, 48 20, 76 15 C 102 9, 128 18, 158 13 C 185 8, 210 22, 238 23',
                'M 2 21 C 32 22, 54 11, 82 10 C 108 18, 124 8, 152 16 C 178 25, 208 17, 238 14',
            ];
            $metricItems = array_values(array_filter([
                ($dashboard['show_users_metric'] ?? false) ? ['key' => 'users', 'title' => 'Total Usuarios'] : null,
                ['key' => 'entities', 'title' => 'Total Entidades'],
                ['key' => 'sellers', 'title' => 'Total Vendedores'],
                ['key' => 'participations', 'title' => 'Total Participaciones'],
            ]));
        @endphp

        @foreach($metricItems as $index => $metricItem)
            @php
                $metric = $dashboard['metrics'][$metricItem['key']];
                $sparkColor = $sparkColors[$index % count($sparkColors)];
                $sparkPath = $sparkPaths[$index % count($sparkPaths)];
                $isNeg = $metric['change_positive'] === false;
                $isPos = $metric['change_positive'] === true;
            @endphp
            <div class="{{ $metricColClass }}">
                <div class="metric-card card">
                    <div class="card-body">
                        <div class="metric-title">{{ $metricItem['title'] }}</div>
                        <div class="metric-value">{{ $metric['formatted'] }}</div>
                        <div class="metric-note">
                            @if($isPos)
                                <span class="text-success fw-semibold">↑</span>
                            @elseif($isNeg)
                                <span class="text-danger fw-semibold">↓</span>
                            @endif
                            {{ $metric['change_label'] }}
                        </div>
                        <svg class="metric-sparkline" viewBox="0 0 240 28" preserveAspectRatio="none" aria-hidden="true">
                            <path d="{{ $sparkPath }}" fill="none" stroke="{{ $sparkColor }}" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    @if(!empty($dashboard['entity_operational_home']) && !empty($dashboard['operational_tasks']))
        <div class="row g-3 mt-1">
            <div class="col-12">
                <div class="operational-tasks" aria-label="Accesos operativos">
                    @foreach($dashboard['operational_tasks'] as $task)
                        <a href="{{ $task['url'] }}" class="operational-task-link">{{ $task['label'] }}</a>
                    @endforeach
                </div>
            </div>
        </div>
    @endif

    @if(!empty($dashboard['entity_operational_home']))
        <div class="row g-3 mt-1">
            <div class="col-12">
                <div class="panel-card card">
                    <div class="card-body">
                        <div class="panel-head">
                            <div>
                                <h5 class="panel-title">Estado de reservas</h5>
                                <p class="panel-subtitle">Ventas netas = sets emitidos − devoluciones históricas (no reserva − Σ devoluciones)</p>
                            </div>
                            <a href="{{ url('/reserves') }}" class="panel-link">Ver reservas</a>
                        </div>
                        @if(($dashboard['reserves_estado'] ?? collect())->isEmpty())
                            <div class="panel-empty">No hay reservas activas</div>
                        @else
                            <div class="panel-table-wrap" style="overflow-x: auto;">
                                <table class="table users-table mb-0">
                                    <thead>
                                        <tr>
                                            <th>Reserva</th>
                                            <th>Sorteo</th>
                                            <th class="text-end">Importe</th>
                                            <th class="text-end">Sets emitidos</th>
                                            <th class="text-end">Físicas</th>
                                            <th class="text-end">Digitales</th>
                                            <th class="text-end">Dev. hist.</th>
                                            <th class="text-end">Dev. efectiva</th>
                                            <th class="text-end">Anulado</th>
                                            <th class="text-end">Ventas netas</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($dashboard['reserves_estado'] as $estado)
                                            <tr>
                                                <td>
                                                    <a href="{{ route('reserves.show', $estado['reserve_id']) }}" class="text-dark text-decoration-none">
                                                        #{{ $estado['reserve_id'] }}
                                                    </a>
                                                    <div class="text-muted small">{{ $estado['reservation_numbers_label'] }}</div>
                                                </td>
                                                <td>{{ $estado['lottery_name'] ?? '—' }}</td>
                                                <td class="text-end">{{ number_format($estado['reserve_amount'], 2, ',', '.') }} €</td>
                                                <td class="text-end">{{ number_format($estado['sets_issued_amount'], 2, ',', '.') }} €</td>
                                                <td class="text-end">{{ number_format($estado['physical_sold_amount'], 2, ',', '.') }} €</td>
                                                <td class="text-end">{{ number_format($estado['digital_sold_amount'], 2, ',', '.') }} €</td>
                                                <td class="text-end">{{ number_format($estado['returns_historical_amount'], 2, ',', '.') }} €</td>
                                                <td class="text-end">{{ number_format($estado['returns_effective_amount'], 2, ',', '.') }} €</td>
                                                <td class="text-end">{{ number_format($estado['annulled_amount'], 2, ',', '.') }} €</td>
                                                <td class="text-end fw-semibold">{{ number_format($estado['net_sales_amount'], 2, ',', '.') }} €</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if($dashboard['show_administrations_panel'] ?? false)
    {{-- Diseño SuperAdmin: Fila superior emparejada (Administraciones 60% + Usuarios 40%) y Fila inferior (Entidades 100%) --}}
    <div class="row g-3 mt-1 panel-row-paired">
        <div class="col-xl-7">
            <div class="panel-card card">
                <div class="card-body">
                    <div class="panel-head">
                        <div>
                            <h5 class="panel-title">Administraciones</h5>
                            <p class="panel-subtitle">Últimas administraciones registradas en <strong>PARTILOT</strong></p>
                        </div>
                        <a href="{{ url('administrations') }}" class="panel-link"><i class="ri-search-line"></i> Ver más</a>
                    </div>
                    @if($dashboard['recent_administrations']->isEmpty())
                        <div class="panel-empty">No hay administraciones registradas</div>
                    @else
                        <div class="panel-table-wrap">
                            <table class="table users-table mb-0">
                                <thead>
                                    <tr>
                                        <th style="width: 86px;">Orden ID</th>
                                        <th style="width: 30%;">Administración</th>
                                        <th style="width: 96px;">Nº Receptor</th>
                                        <th style="width: 16%;">Provincia</th>
                                        <th style="width: 16%;">Localidad</th>
                                        <th style="width: 96px;" class="text-end">Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($dashboard['recent_administrations'] as $administration)
                                        @php $admActive = (int) ($administration->status ?? 1) === 1; @endphp
                                        <tr>
                                            <td><a href="{{ url('administrations/view', $administration->id) }}" class="text-dark text-decoration-none fw-medium">#AD{{ str_pad($administration->id, 5, '0', STR_PAD_LEFT) }}</a></td>
                                            <td class="col-name fw-medium" title="{{ $administration->name }}">{{ $administration->name }}</td>
                                            <td class="text-muted">{{ $administration->receiving ?: ($administration->admin_number ?: '—') }}</td>
                                            <td class="col-meta">{{ $administration->province ?: '—' }}</td>
                                            <td class="col-meta">{{ $administration->city ?: '—' }}</td>
                                            <td class="text-end">
                                                <span class="pl-status-pill {{ $admActive ? 'is-active' : 'is-blocked' }}">
                                                    {{ $admActive ? 'Activo' : 'Bloqueado' }}
                                                </span>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        @if($dashboard['show_users_panel'] ?? false)
        <div class="col-xl-5">
            <div class="panel-card card">
                <div class="card-body">
                    <div class="panel-head">
                        <div>
                            <h5 class="panel-title">USUARIOS</h5>
                            <p class="panel-subtitle">Últimos usuarios registrados en <strong>PARTILOT</strong></p>
                        </div>
                        <a href="{{ url('users') }}" class="panel-link"><i class="ri-search-line"></i> Ver más</a>
                    </div>
                    @if($dashboard['recent_users']->isEmpty())
                        <div class="panel-empty">No hay usuarios registrados</div>
                    @else
                        <div class="panel-table-wrap">
                            <table class="table users-table mb-0">
                                <thead>
                                    <tr>
                                        <th style="width: 82px;">Orden ID</th>
                                        <th>Usuario</th>
                                        <th>Email</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($dashboard['recent_users'] as $user)
                                        <tr>
                                            <td><a href="{{ route('users.show', $user->id) }}" class="text-dark text-decoration-none fw-medium">#US{{ str_pad($user->id, 4, '0', STR_PAD_LEFT) }}</a></td>
                                            <td class="col-name fw-medium" title="{{ trim(($user->name ?? '') . ' ' . ($user->last_name ?? '') . ' ' . ($user->last_name2 ?? '')) ?: 'Sin nombre' }}">{{ trim(($user->name ?? '') . ' ' . ($user->last_name ?? '') . ' ' . ($user->last_name2 ?? '')) ?: 'Sin nombre' }}</td>
                                            <td class="col-meta" title="{{ $user->email ?? 'Sin email' }}">{{ $user->email ?? 'Sin email' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
        </div>
        @endif
    </div>

    <div class="row g-3 mt-1 panel-row-bottom-fill">
        <div class="col-12">
            <div class="panel-card card">
                <div class="card-body">
                    <div class="panel-head">
                        <div>
                            <h5 class="panel-title">Entidades</h5>
                            <p class="panel-subtitle">Últimas entidades registradas en <strong>PARTILOT</strong></p>
                        </div>
                        <a href="{{ url('entities') }}" class="panel-link"><i class="ri-search-line"></i> Ver más</a>
                    </div>
                    @if($dashboard['recent_entities']->isEmpty())
                        <div class="panel-empty">No hay entidades registradas</div>
                    @else
                        <div class="panel-table-wrap">
                            <table class="table users-table mb-0">
                                <thead>
                                    <tr>
                                        <th style="width: 96px;">Orden ID</th>
                                        <th style="width: 34%;">Entidad</th>
                                        <th style="width: 20%;">Provincia</th>
                                        <th style="width: 20%;">Localidad</th>
                                        <th style="width: 110px;" class="text-end">Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($dashboard['recent_entities'] as $entity)
                                        @php $entActive = (int) ($entity->status ?? 1) === 1; @endphp
                                        <tr>
                                            <td><a href="{{ url('entities/view', $entity->id) }}" class="text-dark text-decoration-none fw-medium">#EN{{ str_pad($entity->id, 4, '0', STR_PAD_LEFT) }}</a></td>
                                            <td class="col-name fw-medium" title="{{ $entity->name ?? 'Sin nombre' }}">{{ $entity->name ?? 'Sin nombre' }}</td>
                                            <td class="col-meta">{{ $entity->province ?: '—' }}</td>
                                            <td class="col-meta">{{ $entity->city ?: '—' }}</td>
                                            <td class="text-end">
                                                <span class="pl-status-pill {{ $entActive ? 'is-active' : 'is-blocked' }}">
                                                    {{ $entActive ? 'Activo' : 'Bloqueado' }}
                                                </span>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
    @else
    <div class="row g-3 mt-1 panel-row-paired @if($dashboard['show_sellers_panel'] ?? false) panel-row-entity @endif">
        @php
            $entitiesPanelCol = ($dashboard['show_users_panel'] ?? false) || ($dashboard['show_sellers_panel'] ?? false)
                ? (($dashboard['show_sellers_panel'] ?? false) ? 'col-md-6' : 'col-xl-7')
                : 'col-12';
            $sidePanelCol = ($dashboard['show_sellers_panel'] ?? false) ? 'col-md-6' : 'col-xl-5';
        @endphp
        <div class="{{ $entitiesPanelCol }}">
            <div class="panel-card card">
                <div class="card-body">
                    @if(!empty($dashboard['entity_operational_home']))
                        <div class="panel-head">
                            <div>
                                <h5 class="panel-title">Sets de participaciones</h5>
                                <p class="panel-subtitle">Tacos recientes de tu entidad</p>
                            </div>
                            <a href="{{ url('/sets') }}" class="panel-link">Ver más</a>
                        </div>
                        @if($dashboard['recent_sets']->isEmpty())
                            <div class="panel-empty">No hay sets registrados</div>
                        @else
                            <div class="panel-table-wrap">
                                <table class="table users-table mb-0">
                                    <thead>
                                        <tr>
                                            <th class="col-id">ID</th>
                                            <th class="col-name">Nombre</th>
                                            <th class="col-meta">Sorteo</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($dashboard['recent_sets'] as $set)
                                            <tr>
                                                <td class="col-id"><a href="{{ route('sets.show', $set->id) }}" class="text-dark text-decoration-none">#SP{{ str_pad($set->id, 4, '0', STR_PAD_LEFT) }}</a></td>
                                                <td class="col-name" title="{{ $set->set_name ?? 'Sin nombre' }}">{{ $set->set_name ?? 'Sin nombre' }}</td>
                                                <td class="col-meta" title="{{ $set->reserve?->lottery?->name ?? 'Sin sorteo' }}">{{ $set->reserve?->lottery?->name ?? 'Sin sorteo' }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    @else
                        <div class="panel-head">
                            <div>
                                <h5 class="panel-title">Entidades</h5>
                                <p class="panel-subtitle">Últimas entidades registradas en PARTILOT</p>
                            </div>
                            <a href="{{ url('entities') }}" class="panel-link">Ver más</a>
                        </div>
                        @if($dashboard['recent_entities']->isEmpty())
                            <div class="panel-empty">No hay entidades registradas</div>
                        @else
                            <div class="panel-table-wrap">
                                <table class="table users-table mb-0">
                                    <thead>
                                        <tr>
                                            <th class="col-id">ID</th>
                                            <th class="col-name">Nombre</th>
                                            <th class="col-meta">Ubicación</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($dashboard['recent_entities'] as $entity)
                                            <tr>
                                                <td class="col-id"><a href="{{ url('entities/view', $entity->id) }}" class="text-dark text-decoration-none">#EN{{ str_pad($entity->id, 4, '0', STR_PAD_LEFT) }}</a></td>
                                                <td class="col-name" title="{{ $entity->name ?? 'Sin nombre' }}">{{ $entity->name ?? 'Sin nombre' }}</td>
                                                <td class="col-meta" title="{{ trim(($entity->province ?? 'Sin provincia') . ' / ' . ($entity->city ?? 'Sin localidad'), ' /') }}">{{ trim(($entity->province ?? 'Sin provincia') . ' / ' . ($entity->city ?? 'Sin localidad'), ' /') }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    @endif
                </div>
            </div>
        </div>

        @if($dashboard['show_users_panel'] ?? false)
            <div class="{{ $sidePanelCol }}">
                <div class="panel-card card">
                    <div class="card-body">
                        <div class="panel-head">
                            <div>
                                <h5 class="panel-title">Usuarios</h5>
                                <p class="panel-subtitle">Últimos usuarios registrados en PARTILOT</p>
                            </div>
                            <a href="{{ url('users') }}" class="panel-link">Ver más</a>
                        </div>
                        @if($dashboard['recent_users']->isEmpty())
                            <div class="panel-empty">No hay usuarios registrados</div>
                        @else
                            <div class="panel-table-wrap">
                                <table class="table users-table mb-0">
                                    <thead>
                                        <tr>
                                            <th class="col-id">ID</th>
                                            <th class="col-name">Nombre</th>
                                            <th class="col-meta">Email</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($dashboard['recent_users'] as $user)
                                            <tr>
                                                <td class="col-id"><a href="{{ route('users.show', $user->id) }}" class="text-dark text-decoration-none">#US{{ str_pad($user->id, 4, '0', STR_PAD_LEFT) }}</a></td>
                                                <td class="col-name" title="{{ trim(($user->name ?? '') . ' ' . ($user->last_name ?? '') . ' ' . ($user->last_name2 ?? '')) ?: 'Sin nombre' }}">{{ trim(($user->name ?? '') . ' ' . ($user->last_name ?? '') . ' ' . ($user->last_name2 ?? '')) ?: 'Sin nombre' }}</td>
                                                <td class="col-meta" title="{{ $user->email ?? 'Sin email' }}">{{ $user->email ?? 'Sin email' }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        @elseif($dashboard['show_sellers_panel'] ?? false)
            <div class="{{ $sidePanelCol }}">
                <div class="panel-card card">
                    <div class="card-body">
                        <div class="panel-head">
                            <div>
                                <h5 class="panel-title">Vendedores</h5>
                                <p class="panel-subtitle">Últimos vendedores registrados en PARTILOT</p>
                            </div>
                            <a href="{{ url('sellers') }}" class="panel-link">Ver más</a>
                        </div>
                        @if($dashboard['recent_sellers']->isEmpty())
                            <div class="panel-empty">No hay vendedores registrados</div>
                        @else
                            <div class="panel-table-wrap">
                                <table class="table users-table mb-0">
                                    <thead>
                                        <tr>
                                            <th class="col-id">ID</th>
                                            <th class="col-name">Nombre</th>
                                            <th class="col-meta">Email</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($dashboard['recent_sellers'] as $seller)
                                            <tr>
                                                <td class="col-id"><a href="{{ route('sellers.show', $seller->id) }}" class="text-dark text-decoration-none">#VE{{ str_pad($seller->id, 4, '0', STR_PAD_LEFT) }}</a></td>
                                                <td class="col-name" title="{{ $seller->user ? trim($seller->user->name . ' ' . $seller->user->last_name) : ($seller->name ?? 'Sin nombre') }}">{{ $seller->user ? trim($seller->user->name . ' ' . $seller->user->last_name) : ($seller->name ?? 'Sin nombre') }}</td>
                                                <td class="col-meta" title="{{ $seller->user?->email ?? ($seller->email ?? 'Sin email') }}">{{ $seller->user?->email ?? ($seller->email ?? 'Sin email') }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        @endif
    </div>
    @endif
    
</div> <!-- container -->

@endsection