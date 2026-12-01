@extends('layouts.layout')

@section('title', 'Liquidar entidad')

@section('content')
<div class="container-fluid">
    <div class="row">
        <div class="col-12">
            <div class="page-title-box">
                <div class="page-title-right">
                    <ol class="breadcrumb m-0">
                        <li class="breadcrumb-item"><a href="{{ route('devolutions.index') }}">Devoluciones</a></li>
                        <li class="breadcrumb-item active">Liquidar</li>
                    </ol>
                </div>
                <h4 class="page-title">Liquidar entidad / sorteo</h4>
            </div>
        </div>
    </div>

    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif
    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-body">
                    <p class="text-muted mb-3">
                        Escritorio de cierre para administración: resume inventario e importe (lotería + donativo),
                        bloquea si hay participaciones asignadas a vendedores y permite cerrar con
                        <strong>Pagado</strong> (cobro comprobado, cierre directo), <strong>Asumir</strong> o
                        <strong>Anular</strong>. El wizard de devoluciones no se sustituye.
                    </p>

                    <form method="get" action="{{ route('devolutions.liquidate') }}" class="row g-3 align-items-end mb-4">
                        <div class="col-md-5">
                            <label class="form-label" for="entity_id">Entidad</label>
                            <select name="entity_id" id="entity_id" class="form-select" required style="border-radius: 30px;">
                                <option value="">Seleccionar entidad…</option>
                                @foreach($entities as $entity)
                                    <option value="{{ $entity->id }}" @selected((int) $entityId === (int) $entity->id)>
                                        {{ $entity->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label" for="lottery_id">Sorteo</label>
                            <select name="lottery_id" id="lottery_id" class="form-select" @disabled(!$entityId) style="border-radius: 30px;">
                                <option value="">Seleccionar sorteo…</option>
                                @foreach($lotteries as $lottery)
                                    <option value="{{ $lottery->id }}" @selected((int) $lotteryId === (int) $lottery->id)>
                                        {{ $lottery->name }}
                                        @if($lottery->draw_date)
                                            ({{ \Carbon\Carbon::parse($lottery->draw_date)->format('d/m/Y') }})
                                        @endif
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-2">
                            <button type="submit" class="btn btn-dark w-100" style="border-radius: 30px;" @disabled(!$entityId)>
                                Ver resumen
                            </button>
                        </div>
                    </form>

                    @if($desk)
                        @php
                            $c = $desk['counts'];
                            $blocking = !empty($desk['blocking_sellers']);
                        @endphp

                        @php
                            $amounts = $desk['amounts'] ?? [];
                        @endphp
                        <div class="border rounded-3 p-3 mb-3">
                            <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
                                <div>
                                    <h5 class="mb-0">{{ $desk['entity']['name'] }}</h5>
                                    <small class="text-muted">
                                        Sorteo {{ $desk['lottery']['name'] }}
                                        @if(!empty($desk['lottery']['draw_date']))
                                            · {{ $desk['lottery']['draw_date'] }}
                                        @endif
                                    </small>
                                </div>
                                <div class="text-end">
                                    <div class="text-muted small">La entidad tiene que pagar a administración</div>
                                    <div class="fs-4 fw-bold text-danger">
                                        {{ number_format($amounts['to_administration'] ?? $desk['total_liquidation'], 2, ',', '.') }} €
                                    </div>
                                    <div class="small text-muted">
                                        {{ (int) ($amounts['liquidatable_count'] ?? 0) }} participación(es) a liquidar
                                    </div>
                                </div>
                            </div>

                            <div class="row g-2 mb-2">
                                <div class="col-md-4">
                                    <div class="border rounded p-2 h-100">
                                        <small class="text-muted d-block">Lotería</small>
                                        <strong>{{ number_format($amounts['lottery'] ?? 0, 2, ',', '.') }} €</strong>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="border rounded p-2 h-100">
                                        <small class="text-muted d-block">Donativo</small>
                                        <strong>{{ number_format($amounts['donation'] ?? 0, 2, ',', '.') }} €</strong>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="border rounded p-2 h-100">
                                        <small class="text-muted d-block">PVP (lotería + donativo)</small>
                                        <strong>{{ number_format($amounts['pvp'] ?? 0, 2, ',', '.') }} €</strong>
                                    </div>
                                </div>
                            </div>

                            <div class="row g-2">
                                <div class="col-6 col-md-3"><div class="border rounded p-2"><small class="text-muted d-block">Total</small><strong>{{ $c['total'] }}</strong></div></div>
                                <div class="col-6 col-md-3"><div class="border rounded p-2"><small class="text-muted d-block">Físicas</small><strong>{{ $c['fisicas'] }}</strong></div></div>
                                <div class="col-6 col-md-3"><div class="border rounded p-2"><small class="text-muted d-block">Digitales</small><strong>{{ $c['digitales'] }}</strong></div></div>
                                <div class="col-6 col-md-3"><div class="border rounded p-2"><small class="text-muted d-block">Vendidas</small><strong>{{ $c['vendidas'] }}</strong></div></div>
                                <div class="col-6 col-md-3"><div class="border rounded p-2"><small class="text-muted d-block">Devueltas</small><strong>{{ $c['devueltas'] }}</strong></div></div>
                                <div class="col-6 col-md-3"><div class="border rounded p-2"><small class="text-muted d-block">Disponibles / asignadas</small><strong>{{ $c['disponibles'] }}</strong></div></div>
                                <div class="col-6 col-md-3"><div class="border rounded p-2"><small class="text-muted d-block">Asignadas a vendedores</small><strong>{{ $c['asignadas'] }}</strong></div></div>
                                <div class="col-6 col-md-3"><div class="border rounded p-2"><small class="text-muted d-block">Deuda vendedores</small><strong>{{ number_format($desk['seller_pending_amount'], 2, ',', '.') }} €</strong></div></div>
                            </div>
                        </div>

                        @if(!empty($desk['pools']))
                            <div class="mb-3">
                                <h5 class="mb-2">Inventarios (reservas / pools)</h5>
                                <ul class="list-group">
                                    @foreach($desk['pools'] as $pool)
                                        <li class="list-group-item d-flex justify-content-between align-items-center">
                                            <span>{{ $pool['label'] }}</span>
                                            @if(!$blocking)
                                                <a class="btn btn-sm btn-outline-dark" style="border-radius: 20px;"
                                                   href="{{ route('devolutions.create', ['entity_id' => $desk['entity']['id'], 'lottery_id' => $desk['lottery']['id'], 'tipo' => 'administracion', 'from' => 'liquidate', 'reserve_id' => $pool['reserve_id']]) }}">
                                                    Liquidar este pool
                                                </a>
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        @if($blocking)
                            <div class="alert alert-warning">
                                <strong>No se puede liquidar todavía.</strong>
                                Todavía hay {{ $desk['assigned_unsold_total'] }} participación(es) asignadas a vendedores.
                                Liquida esos vendedores (pagado / devolución) para poder continuar.
                            </div>
                            <div class="table-responsive mb-2">
                                <table class="table table-sm table-striped">
                                    <thead>
                                        <tr>
                                            <th>Vendedor</th>
                                            <th>Asignadas sin vender</th>
                                            <th>Físicas en mano</th>
                                            <th>Pendiente €</th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($desk['sellers'] as $seller)
                                            @if(($seller['assigned_unsold'] ?? 0) > 0 || ($seller['pending_amount'] ?? 0) > 0.009)
                                                <tr>
                                                    <td>{{ $seller['name'] }}</td>
                                                    <td>{{ $seller['assigned_unsold'] }}</td>
                                                    <td>{{ $seller['physical_in_hand'] }}</td>
                                                    <td>{{ number_format($seller['pending_amount'], 2, ',', '.') }} €</td>
                                                    <td class="text-end">
                                                        <a class="btn btn-sm btn-dark" style="border-radius: 20px;"
                                                           href="{{ route('devolutions.create', ['entity_id' => $desk['entity']['id'], 'lottery_id' => $desk['lottery']['id'], 'tipo' => 'vendedor', 'seller_id' => $seller['seller_id'], 'from' => 'liquidate']) }}">
                                                            Liquidar vendedor
                                                        </a>
                                                    </td>
                                                </tr>
                                            @endif
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                            @php
                                $assignedRows = [];
                                foreach ($desk['sellers'] as $seller) {
                                    foreach ($seller['participations'] ?? [] as $p) {
                                        $assignedRows[] = [
                                            'seller' => $seller['name'],
                                            'code' => $p['code'],
                                            'set_label' => $p['set_label'],
                                            'tipo' => !empty($p['is_digital']) ? 'Digital' : 'Física',
                                        ];
                                    }
                                }
                            @endphp
                            @if(!empty($assignedRows))
                                <div class="mb-3">
                                    <h6 class="mb-2">Participaciones asignadas (quién las tiene)</h6>
                                    <div class="table-responsive" style="max-height: 280px; overflow:auto;">
                                        <table class="table table-sm table-bordered mb-0">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>Código</th>
                                                    <th>Set</th>
                                                    <th>Tipo</th>
                                                    <th>Vendedor</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach($assignedRows as $row)
                                                    <tr>
                                                        <td><code>{{ $row['code'] }}</code></td>
                                                        <td>{{ $row['set_label'] }}</td>
                                                        <td>{{ $row['tipo'] }}</td>
                                                        <td>{{ $row['seller'] }}</td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                    @if($desk['assigned_unsold_total'] > count($assignedRows))
                                        <small class="text-muted">Mostrando {{ count($assignedRows) }} de {{ $desk['assigned_unsold_total'] }}.</small>
                                    @endif
                                </div>
                            @endif
                        @elseif(!empty($desk['sellers']))
                            <div class="alert alert-info">
                                Hay liquidaciones de vendedor pendientes ({{ number_format($desk['seller_pending_amount'], 2, ',', '.') }} €),
                                pero no bloquean el cierre a administración. Conviene revisarlas antes.
                            </div>
                        @endif

                        <div class="mb-2">
                            <div class="text-muted small mb-2">Elige cómo cerrar esta liquidación:</div>
                            <div class="d-flex flex-wrap gap-2 align-items-center">
                                @if(!$blocking)
                                    <form method="post" action="{{ route('devolutions.liquidate.action') }}" class="d-inline"
                                          id="form-liquidate-paid">
                                        @csrf
                                        <input type="hidden" name="entity_id" value="{{ $desk['entity']['id'] }}">
                                        <input type="hidden" name="lottery_id" value="{{ $desk['lottery']['id'] }}">
                                        <input type="hidden" name="action" value="paid">
                                        <button type="submit" class="btn btn-success" style="border-radius: 30px;" id="btn-liquidate-paid">
                                            Pagado
                                        </button>
                                    </form>
                                    <form method="post" action="{{ route('devolutions.liquidate.action') }}" class="d-inline"
                                          id="form-liquidate-assume">
                                        @csrf
                                        <input type="hidden" name="entity_id" value="{{ $desk['entity']['id'] }}">
                                        <input type="hidden" name="lottery_id" value="{{ $desk['lottery']['id'] }}">
                                        <input type="hidden" name="action" value="assume">
                                        <button type="submit" class="btn btn-warning" style="border-radius: 30px;" id="btn-liquidate-assume">
                                            Asumir deuda
                                        </button>
                                    </form>
                                    <form method="post" action="{{ route('devolutions.liquidate.action') }}" class="d-inline"
                                          id="form-liquidate-annul">
                                        @csrf
                                        <input type="hidden" name="entity_id" value="{{ $desk['entity']['id'] }}">
                                        <input type="hidden" name="lottery_id" value="{{ $desk['lottery']['id'] }}">
                                        <input type="hidden" name="action" value="annul">
                                        <button type="submit" class="btn btn-danger" style="border-radius: 30px;" id="btn-liquidate-annul">
                                            Anular
                                        </button>
                                    </form>
                                @else
                                    <button type="button" class="btn btn-success" style="border-radius: 30px;" disabled>Pagado</button>
                                    <button type="button" class="btn btn-warning" style="border-radius: 30px;" disabled>Asumir deuda</button>
                                    <button type="button" class="btn btn-danger" style="border-radius: 30px;" disabled>Anular</button>
                                @endif
                                <a href="{{ $desk['continue_url'] }}" class="btn btn-outline-secondary" style="border-radius: 30px;">
                                    Ir al wizard
                                </a>
                                <a href="{{ route('devolutions.index') }}" class="btn btn-light" style="border-radius: 30px;">
                                    Volver al listado
                                </a>
                            </div>
                        </div>
                        <small class="text-muted d-block mt-2">
                            <strong>Pagado:</strong> cobro ya comprobado → cierra y registra el pago aquí (sin pasar por el wizard).<br>
                            <strong>Asumir:</strong> no hay cobro físico; el pendiente queda liquidado y las participaciones siguen válidas al escanear.<br>
                            <strong>Anular:</strong> impago → quedan inválidas al escanear.<br>
                            En devoluciones se mantienen «Aceptar» y «Aceptar y liquidar».
                        </small>
                    @elseif($entityId && !$lotteryId)
                        <div class="alert alert-light border">Elige un sorteo y pulsa «Ver resumen».</div>
                    @elseif(!$entityId)
                        <div class="alert alert-light border">Selecciona una entidad para empezar.</div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
$(function () {
    $('#entity_id').on('change', function () {
        const entityId = $(this).val();
        if (!entityId) {
            return;
        }
        window.location = "{{ route('devolutions.liquidate') }}?entity_id=" + encodeURIComponent(entityId);
    });

    $('#form-liquidate-paid').on('submit', function (e) {
        const ok = window.confirm(
            'PAGADO\n\n' +
            'Confirmas que el cobro ya está comprobado y quieres cerrar la liquidación desde aquí:\n' +
            '· Se devolverán las digitales no vendidas pendientes.\n' +
            '· Las físicas pendientes se marcarán como vendidas/liquidadas.\n' +
            '· Se registrará el pago del importe a administración.\n' +
            '· No pasa por el wizard (Aceptar / Aceptar y liquidar siguen disponibles en devoluciones).\n\n' +
            '¿Confirmas Pagado y cerrar?'
        );
        if (!ok) {
            e.preventDefault();
        }
    });

    $('#form-liquidate-assume').on('submit', function (e) {
        const ok = window.confirm(
            'ASUMIR DEUDA\n\n' +
            'Se asumirá la deuda de esta entidad/sorteo:\n' +
            '· El inventario pendiente se tratará como vendido/liquidado.\n' +
            '· El importe a liquidar quedará a 0.\n' +
            '· Al escanear las participaciones siguen siendo válidas.\n' +
            '· Misma lógica que el modal de fecha límite.\n\n' +
            '¿Confirmas asumir la deuda?'
        );
        if (!ok) {
            e.preventDefault();
        }
    });

    $('#form-liquidate-annul').on('submit', function (e) {
        const ok = window.confirm(
            'ANULAR POR IMPAGO\n\n' +
            'Se anularán las participaciones pendientes:\n' +
            '· Quedarán no válidas al escanear.\n' +
            '· Misma lógica que el modal de fecha límite.\n\n' +
            'Esta acción no se puede deshacer fácilmente.\n\n' +
            '¿Confirmas anular?'
        );
        if (!ok) {
            e.preventDefault();
        }
    });
});
</script>
@endsection
