<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Liquidación Económica Final {{ $settlementCode }}</title>
    <style>
        @page { margin: 18px 20px; }
        * { box-sizing: border-box; }
        body {
            font-family: DejaVu Sans, sans-serif;
            color: #1e293b;
            font-size: 9.2px;
            line-height: 1.35;
            margin: 0;
        }
        table { width: 100%; border-collapse: collapse; }
        .header-table {
            border-bottom: 1px solid #e2e8f0;
            padding-bottom: 10px;
            margin-bottom: 12px;
        }
        .logo-box { width: 88px; vertical-align: middle; text-align: center; padding-right: 8px; }
        .logo-box img { max-width: 72px; max-height: 26px; display: block; margin: 0 auto 2px auto; }
        .logo-wordmark { font-size: 11.5px; font-weight: bold; letter-spacing: 0.8px; color: #1e293b; line-height: 1; }
        .logo-wordmark span { color: #eab308; }
        .title-cell { vertical-align: middle; padding-left: 12px; border-left: 1px solid #cbd5e1; }
        .doc-title {
            font-size: 15.5px;
            font-weight: bold;
            color: #0f172a;
            margin: 0 0 2px 0;
        }
        .doc-sub {
            font-size: 8.8px;
            color: #64748b;
            margin: 0;
        }
        .badge-cell { width: 132px; text-align: right; vertical-align: middle; }
        .pill-official {
            display: inline-block;
            width: 116px;
            text-align: center;
            background: #fef7e6;
            border: 1px solid #f3e2b8;
            color: #334155;
            font-size: 8.2px;
            font-weight: bold;
            padding: 4px 8px;
            border-radius: 6px;
            margin-bottom: 4px;
        }
        .pill-code {
            display: inline-block;
            width: 116px;
            text-align: center;
            background: #eef2f6;
            border: 1px solid #e2e8f0;
            color: #0f172a;
            font-size: 9.2px;
            font-weight: bold;
            padding: 4px 8px;
            border-radius: 6px;
        }

        .card {
            border: 1px solid #cbd5e1;
            border-radius: 7px;
            overflow: hidden;
            margin-bottom: 10px;
            background: #ffffff;
        }
        .card-header-bar {
            background: #f1f5f9;
            border-bottom: 1px solid #cbd5e1;
            padding: 5px 10px;
            font-size: 9.8px;
            font-weight: bold;
            color: #0f172a;
        }
        .card-header-bar img.hdr-icon {
            width: 12px;
            height: 12px;
            vertical-align: middle;
            margin-right: 6px;
        }
        .info-table td {
            padding: 3px 10px;
            font-size: 8.8px;
            vertical-align: top;
        }
        .info-label {
            color: #64748b;
            font-weight: bold;
            width: 40%;
        }
        .info-val {
            color: #0f172a;
            width: 60%;
        }

        .section-box {
            border: 1px solid #cbd5e1;
            border-radius: 7px;
            margin-bottom: 10px;
            background: #ffffff;
            overflow: hidden;
        }
        .kpi-cell {
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            background: #f8fafc;
            text-align: center;
            padding: 6px 3px;
            width: 20%;
            vertical-align: top;
        }
        .kpi-cell.highlight-gold {
            background: #fef9c3;
            border-color: #eab308;
        }
        .kpi-cell.highlight-green {
            background: #dcfce7;
            border-color: #86efac;
        }
        .kpi-cell.highlight-red {
            background: #fee2e2;
            border-color: #fca5a5;
        }
        .val-red { color: #dc2626; }
        .kpi-icon img {
            width: 14px;
            height: 14px;
            display: block;
            margin: 0 auto 3px auto;
        }
        .kpi-title {
            font-size: 7.4px;
            color: #475569;
            min-height: 18px;
        }
        .kpi-val {
            font-size: 12.5px;
            font-weight: bold;
            color: #0f172a;
            margin-top: 2px;
        }
        .kpi-sub {
            font-size: 6.9px;
            color: #64748b;
            margin-top: 2px;
        }

        .amounts-box {
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            background: #f8fafc;
            overflow: hidden;
        }
        .amounts-top { padding: 5px 8px; }
        .amounts-top td {
            padding: 2.2px 0;
            font-size: 8.3px;
        }
        .amounts-liq-bar {
            background: #dcfce7;
            border-top: 1px solid #bbf7d0;
            padding: 5px 8px;
            font-size: 9.2px;
            font-weight: bold;
            color: #0f172a;
        }
        .amounts-liq-bar.is-debt {
            background: #fee2e2;
            border-top: 1px solid #fecaca;
            color: #991b1b;
        }

        .ticket-card {
            border: 1px solid #cbd5e1;
            border-left: 5px solid #eab308;
            border-radius: 7px;
            background: #ffffff;
            padding: 8px 10px;
        }
        .ticket-design-img {
            width: 100%;
            max-height: 102px;
            border-radius: 5px;
            display: block;
        }
        .ticket-fallback-title {
            font-size: 9.5px;
            font-weight: bold;
            color: #0f172a;
            margin-bottom: 2px;
        }
        .ticket-fallback-sub {
            font-size: 8.2px;
            color: #64748b;
            margin-bottom: 5px;
        }
        .ticket-num-box {
            display: inline-block;
            background: #f1f5f9;
            border: 1px solid #cbd5e1;
            border-radius: 4px;
            padding: 4px 10px;
            font-size: 11px;
            font-weight: bold;
            letter-spacing: 0.7px;
            color: #0f172a;
        }
        .ref-meta td {
            padding: 4px 6px;
            border-bottom: 1px solid #f1f5f9;
            font-size: 8.6px;
        }
        .ref-meta tr:last-child td { border-bottom: none; }
        .ref-meta-icon { width: 16px; }
        .ref-meta-icon img { width: 11px; height: 11px; vertical-align: middle; }
        .ref-meta-label { color: #475569; font-weight: bold; width: 38%; }
        .ref-meta-val { color: #0f172a; text-align: right; font-weight: bold; }

        .badge-status {
            display: inline-block;
            background: #dcfce7;
            border: 1px solid #86efac;
            color: #166534;
            border-radius: 10px;
            padding: 1px 8px;
            font-size: 8px;
            font-weight: bold;
        }
        .badge-status.is-pending {
            background: #fef3c7;
            border-color: #fcd34d;
            color: #92400e;
        }
        .badge-status.is-attention {
            background: #fee2e2;
            border-color: #fca5a5;
            color: #991b1b;
        }

        .detail-table th {
            background: #f1f5f9;
            color: #334155;
            font-size: 8.2px;
            font-weight: bold;
            padding: 6px 8px;
            border-bottom: 1px solid #cbd5e1;
            text-align: left;
        }
        .detail-table td {
            padding: 5.5px 8px;
            border-bottom: 1px solid #f1f5f9;
            font-size: 8.3px;
            color: #0f172a;
        }
        .detail-table tr.row-total td {
            background: #f8fafc;
            border-top: 1.5px solid #cbd5e1;
            font-weight: bold;
        }
        .val-green { color: #16a34a; }
        .val-dark { color: #0f172a; }

        .footer-box {
            border-top: 1px solid #cbd5e1;
            padding-top: 8px;
            margin-top: 8px;
            font-size: 8px;
            color: #475569;
        }
    </style>
</head>
<body>
    <!-- Cabecera -->
    <table class="header-table">
        <tr>
            <td class="logo-box">
                @if(!empty($logoDataUri))
                    <img src="{{ $logoDataUri }}" alt="PARTILOT">
                @endif
                <div class="logo-wordmark">PARTI<span>LOT</span></div>
            </td>
            <td class="title-cell">
                <p class="doc-title">Liquidación Económica Final</p>
                <p class="doc-sub">{{ $subtitle }}</p>
            </td>
            <td class="badge-cell">
                <div class="pill-official">
                    <img src="{{ $icons['award'] }}" width="10" height="10" style="vertical-align: middle; margin-right: 3px;" alt="">Documento oficial
                </div><br>
                <span class="pill-code">{{ $settlementCode }}</span>
            </td>
        </tr>
    </table>

    <!-- Dos tarjetas iguales: Datos de la entidad y Datos de la liquidación -->
    <table style="margin-bottom: 10px;">
        <tr>
            <td style="width: 49%; vertical-align: top; padding-right: 7px;">
                <div class="card" style="margin-bottom: 0;">
                    <div class="card-header-bar">
                        <img class="hdr-icon" src="{{ $icons['building'] }}" alt="">Datos de la entidad
                    </div>
                    <table class="info-table" style="margin: 5px 0; height: 92px;">
                        <tr><td class="info-label">Entidad:</td><td class="info-val">{{ $entityName }}</td></tr>
                        <tr><td class="info-label">Responsable:</td><td class="info-val">{{ $responsibleName }}</td></tr>
                        <tr><td class="info-label">DNI:</td><td class="info-val">{{ $responsibleDni }}</td></tr>
                        <tr><td class="info-label">CIF:</td><td class="info-val">{{ $entityCif }}</td></tr>
                    </table>
                </div>
            </td>
            <td style="width: 49%; vertical-align: top; padding-left: 7px;">
                <div class="card" style="margin-bottom: 0;">
                    <div class="card-header-bar">
                        <img class="hdr-icon" src="{{ $icons['layers'] }}" alt="">Datos de la liquidación
                    </div>
                    <table class="info-table" style="margin: 5px 0; height: 92px;">
                        <tr><td class="info-label">Modalidad:</td><td class="info-val">{{ $modeLabel }}</td></tr>
                        <tr><td class="info-label">Sorteo:</td><td class="info-val">{{ $lotteryName }}</td></tr>
                        <tr><td class="info-label">Reserva:</td><td class="info-val">#{{ $reserveId }}</td></tr>
                        <tr><td class="info-label">Números:</td><td class="info-val">{{ $reservationNumbers }}</td></tr>
                        <tr><td class="info-label">Estado:</td><td class="info-val">{{ $estado }}</td></tr>
                    </table>
                </div>
            </td>
        </tr>
    </table>

    <!-- Resumen de inventario -->
    <div class="section-box">
        <div class="card-header-bar">
            <img class="hdr-icon" src="{{ $icons['layers'] }}" alt="">Resumen de la reserva
        </div>
        <div style="padding: 8px;">
            <table style="border-collapse: separate; border-spacing: 6px 0;">
                <tr>
                    <td class="kpi-cell">
                        <div class="kpi-icon"><img src="{{ $icons['ticket'] }}" alt=""></div>
                        <div class="kpi-title">Participaciones</div>
                        <div class="kpi-val">{{ $counts['total'] }}</div>
                        @if($hasDigital)
                            <div class="kpi-sub">Fís: {{ $counts['fisicas'] }} · Dig: {{ $counts['digitales'] }}</div>
                        @endif
                    </td>
                    <td class="kpi-cell">
                        <div class="kpi-icon"><img src="{{ $icons['cart'] }}" alt=""></div>
                        <div class="kpi-title">Vendidas</div>
                        <div class="kpi-val">{{ $counts['vendidas'] }}</div>
                        @if($hasDigital)
                            <div class="kpi-sub">Fís: {{ $counts['vendidas_fisicas'] }} · Dig: {{ $counts['vendidas_digitales'] }}</div>
                        @endif
                    </td>
                    <td class="kpi-cell highlight-gold">
                        <div class="kpi-icon"><img src="{{ $icons['return'] }}" alt=""></div>
                        <div class="kpi-title">Devueltas</div>
                        <div class="kpi-val">{{ $counts['devueltas'] }}</div>
                        @if($hasDigital)
                            <div class="kpi-sub">Fís: {{ $counts['devueltas_fisicas'] }} · Dig: {{ $counts['devueltas_digitales'] }}</div>
                        @endif
                    </td>
                    <td class="kpi-cell">
                        <div class="kpi-icon"><img src="{{ $icons['layers'] }}" alt=""></div>
                        <div class="kpi-title">Disponibles</div>
                        <div class="kpi-val">{{ $counts['disponibles'] }}</div>
                    </td>
                    <td class="kpi-cell">
                        <div class="kpi-icon"><img src="{{ $icons['cancel'] }}" alt=""></div>
                        <div class="kpi-title">Anuladas</div>
                        <div class="kpi-val">{{ $counts['anuladas'] }}</div>
                    </td>
                </tr>
            </table>
        </div>
    </div>

    <!-- Situación económica de la liquidación -->
    <div class="section-box">
        <div class="card-header-bar">
            <img class="hdr-icon" src="{{ $icons['coins'] }}" alt="">Situación económica de la liquidación
        </div>
        <table>
            <tr>
                <td style="width: 67%; vertical-align: middle; padding: 8px; border-right: 1px solid #e2e8f0;">
                    <table style="border-collapse: separate; border-spacing: 4px 0;">
                        <tr>
                            @if($isSellerFlow)
                                <td class="kpi-cell" style="width: 33%;">
                                    <div class="kpi-icon"><img src="{{ $icons['ticket'] }}" alt=""></div>
                                    <div class="kpi-title">Liquidación esperada (PVP)</div>
                                    <div class="kpi-val">{{ number_format($lotteryAmount, 2, ',', '.') }} €</div>
                                </td>
                                <td class="kpi-cell" style="width: 33%;">
                                    <div class="kpi-icon"><img src="{{ $icons['shield'] }}" alt=""></div>
                                    <div class="kpi-title">Pagos netos registrados</div>
                                    <div class="kpi-val">{{ number_format($pagosNetos, 2, ',', '.') }} €</div>
                                </td>
                                <td class="kpi-cell {{ $saldoColor === 'debt' ? 'highlight-red' : ($saldoColor === 'surplus' ? 'highlight-green' : '') }}" style="width: 34%;">
                                    <div class="kpi-icon"><img src="{{ $icons['layers'] }}" alt=""></div>
                                    <div class="kpi-title">Saldo pendiente</div>
                                    <div class="kpi-val {{ $saldoColor === 'debt' ? 'val-red' : ($saldoColor === 'surplus' ? 'val-green' : 'val-dark') }}">
                                        {{ $saldoColor === 'surplus' ? '-' : '' }}{{ number_format(abs($saldo), 2, ',', '.') }} €
                                    </div>
                                </td>
                            @else
                                <td class="kpi-cell" style="width: 25%;">
                                    <div class="kpi-icon"><img src="{{ $icons['ticket'] }}" alt=""></div>
                                    <div class="kpi-title">Importe jugado vendido</div>
                                    <div class="kpi-val">{{ number_format($playedExpected, 2, ',', '.') }} €</div>
                                </td>
                                <td class="kpi-cell" style="width: 25%;">
                                    <div class="kpi-icon"><img src="{{ $icons['heart'] }}" alt=""></div>
                                    <div class="kpi-title">Importe donativo vendido</div>
                                    <div class="kpi-val">{{ number_format($soldDonation, 2, ',', '.') }} €</div>
                                </td>
                                <td class="kpi-cell" style="width: 25%;">
                                    <div class="kpi-icon"><img src="{{ $icons['coins'] }}" alt=""></div>
                                    <div class="kpi-title">Importe a liquidar (ajustado a décimo)</div>
                                    <div class="kpi-val">{{ number_format($lotteryAmount, 2, ',', '.') }} €</div>
                                </td>
                                <td class="kpi-cell {{ $saldoColor === 'debt' ? 'highlight-red' : ($saldoColor === 'surplus' ? 'highlight-green' : '') }}" style="width: 25%;">
                                    <div class="kpi-icon"><img src="{{ $icons['layers'] }}" alt=""></div>
                                    <div class="kpi-title">Saldo pendiente</div>
                                    <div class="kpi-val {{ $saldoColor === 'debt' ? 'val-red' : ($saldoColor === 'surplus' ? 'val-green' : 'val-dark') }}">
                                        {{ $saldoColor === 'surplus' ? '-' : '' }}{{ number_format(abs($saldo), 2, ',', '.') }} €
                                    </div>
                                </td>
                            @endif
                        </tr>
                    </table>
                </td>
                <td style="width: 33%; vertical-align: middle; padding: 8px;">
                    <div class="amounts-box">
                        <div class="amounts-top">
                            <table>
                                @if($isSellerFlow)
                                    <tr>
                                        <td rowspan="2" style="width: 18px; vertical-align: top; padding-top: 3px;">
                                            <img src="{{ $icons['coins'] }}" width="14" height="14" alt="">
                                        </td>
                                        <td style="color:#475569;">Liquidación esperada:</td>
                                        <td style="text-align:right; font-weight:bold; color:#0f172a;">{{ number_format($lotteryAmount, 2, ',', '.') }} €</td>
                                    </tr>
                                    <tr>
                                        <td style="color:#475569; border-top: 1px solid #e2e8f0;">Pagos registrados:</td>
                                        <td style="text-align:right; font-weight:bold; color:#0f172a; border-top: 1px solid #e2e8f0;">{{ number_format($pagosNetos, 2, ',', '.') }} €</td>
                                    </tr>
                                @else
                                    <tr>
                                        <td rowspan="4" style="width: 18px; vertical-align: top; padding-top: 3px;">
                                            <img src="{{ $icons['coins'] }}" width="14" height="14" alt="">
                                        </td>
                                        <td style="color:#475569;">Jugado + donativo:</td>
                                        <td style="text-align:right; font-weight:bold; color:#0f172a;">{{ number_format($pvpAmount, 2, ',', '.') }} €</td>
                                    </tr>
                                    <tr>
                                        <td style="color:#475569; border-top: 1px solid #e2e8f0;">Donativo vendido:</td>
                                        <td style="text-align:right; font-weight:bold; color:#0f172a; border-top: 1px solid #e2e8f0;">-{{ number_format($soldDonation, 2, ',', '.') }} €</td>
                                    </tr>
                                    <tr>
                                        <td style="color:#475569; border-top: 1px solid #e2e8f0;">Jugado vendido:</td>
                                        <td style="text-align:right; font-weight:bold; color:#0f172a; border-top: 1px solid #e2e8f0;">{{ number_format($playedExpected, 2, ',', '.') }} €</td>
                                    </tr>
                                    <tr>
                                        <td style="color:#475569; border-top: 1px solid #e2e8f0;">Pagos netos registrados:</td>
                                        <td style="text-align:right; font-weight:bold; color:#0f172a; border-top: 1px solid #e2e8f0;">{{ number_format($pagosNetos, 2, ',', '.') }} €</td>
                                    </tr>
                                @endif
                            </table>
                        </div>
                        <div class="amounts-liq-bar {{ $saldoColor === 'debt' ? 'is-debt' : '' }}">
                            <table>
                                <tr>
                                    <td>{{ $isSellerFlow ? 'Saldo pendiente:' : 'Importe lotería (décimos):' }}</td>
                                    <td style="text-align:right;">
                                        @if($isSellerFlow)
                                            {{ $saldoColor === 'surplus' ? '-' : '' }}{{ number_format(abs($saldo), 2, ',', '.') }} €
                                        @else
                                            {{ number_format($lotteryAmount, 2, ',', '.') }} €
                                        @endif
                                    </td>
                                </tr>
                            </table>
                        </div>
                    </div>
                </td>
            </tr>
        </table>
    </div>

    <!-- Participación de referencia -->
    <div class="section-box">
        <div class="card-header-bar">
            <img class="hdr-icon" src="{{ $icons['ticket'] }}" alt="">Participación de referencia
        </div>
        <table>
            <tr>
                <td style="width: 52%; vertical-align: middle; padding: 8px 10px 8px 8px;">
                    @if(!empty($designImageDataUri))
                        <img src="{{ $designImageDataUri }}" alt="Participación" class="ticket-design-img">
                    @else
                        <div class="ticket-card">
                            <div class="ticket-fallback-title">Participación de Lotería</div>
                            <div class="ticket-fallback-sub">
                                {{ $entityName }}<br>
                                Sorteo: {{ $lotteryName }} · {{ $serieLabel }}
                            </div>
                            <div class="ticket-num-box">{{ $reservationNumbers }}</div>
                        </div>
                    @endif
                </td>
                <td style="width: 48%; vertical-align: middle; padding: 8px 10px 8px 10px; border-left: 1px solid #e2e8f0;">
                    <table class="ref-meta">
                        <tr>
                            <td class="ref-meta-icon"><img src="{{ $icons['dice'] }}" alt=""></td>
                            <td class="ref-meta-label">Números jugados:</td>
                            <td class="ref-meta-val">{{ $reservationNumbers }}</td>
                        </tr>
                        <tr>
                            <td class="ref-meta-icon"><img src="{{ $icons['coins'] }}" alt=""></td>
                            <td class="ref-meta-label">Importe jugado:</td>
                            <td class="ref-meta-val">{{ number_format($unitPlayed, 2, ',', '.') }} €</td>
                        </tr>
                        <tr>
                            <td class="ref-meta-icon"><img src="{{ $icons['heart'] }}" alt=""></td>
                            <td class="ref-meta-label">Importe de donación:</td>
                            <td class="ref-meta-val">{{ number_format($unitDonation, 2, ',', '.') }} €</td>
                        </tr>
                        <tr>
                            <td class="ref-meta-icon"><img src="{{ $icons['layers'] }}" alt=""></td>
                            <td class="ref-meta-label">Serie/Lote:</td>
                            <td class="ref-meta-val">{{ $serieLabel }}</td>
                        </tr>
                        <tr>
                            <td class="ref-meta-icon"><img src="{{ $icons['bookmark'] }}" alt=""></td>
                            <td class="ref-meta-label">Estado:</td>
                            <td class="ref-meta-val">
                                <span class="badge-status {{ $estado === 'Pendiente' ? 'is-pending' : ($estado === 'Atención' ? 'is-attention' : '') }}">
                                    {{ $estado }}
                                </span>
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>
    </div>

    <!-- Historial completo de apuntes económicos -->
    <div class="section-box">
        <div class="card-header-bar">
            <img class="hdr-icon" src="{{ $icons['grid'] }}" alt="">Apuntes económicos registrados
        </div>
        <table class="detail-table">
            <thead>
                <tr>
                    <th style="width: 12%;">Código</th>
                    <th style="width: 16%;">Fecha</th>
                    <th style="width: 24%;">Tipo</th>
                    <th style="width: 13%;">Método</th>
                    <th style="width: 22%;">Observaciones</th>
                    <th style="width: 13%; text-align:right;">Importe</th>
                </tr>
            </thead>
            <tbody>
                @forelse($entriesHistory as $item)
                    <tr>
                        <td>{{ $item['code'] }}</td>
                        <td>{{ $item['date'] }}</td>
                        <td>{{ $item['type'] }}</td>
                        <td>{{ $item['method'] }}</td>
                        <td>{{ $item['notes'] }}</td>
                        <td class="{{ $item['amount'] < 0 ? 'val-green' : 'val-dark' }}" style="text-align:right;">
                            {{ $item['amount'] < 0 ? '-' : '+' }}{{ number_format(abs($item['amount']), 2, ',', '.') }} €
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" style="text-align:center; color:#64748b; padding: 10px;">
                            Sin apuntes económicos registrados en este bloque
                        </td>
                    </tr>
                @endforelse
                <tr class="row-total">
                    <td colspan="5" style="text-align:right;">Total pagos netos registrados:</td>
                    <td style="text-align:right;">{{ number_format($pagosNetos, 2, ',', '.') }} €</td>
                </tr>
            </tbody>
        </table>
    </div>

    <!-- Pie oficial -->
    <table class="footer-box">
        <tr>
            <td style="width: 24px; vertical-align: middle;">
                <img src="{{ $icons['info'] }}" width="18" height="18" alt="">
            </td>
            <td style="width: 65%; vertical-align: middle; padding-right: 10px; border-right: 1px solid #e2e8f0;">
                <strong style="color:#0f172a;">Documento generado automáticamente por PARTILOT</strong><br>
                Este informe acredita el cierre y resumen económico de la liquidación indicada.<br>
                <strong style="color:#0f172a;">Fecha de generación:</strong> {{ $generatedAt }}
            </td>
            <td style="width: 31%; vertical-align: middle; padding-left: 12px;">
                <table>
                    <tr>
                        <td style="width: 52px; vertical-align: middle;">
                            @if(!empty($qrDataUri))
                                <img src="{{ $qrDataUri }}" alt="QR" style="width: 46px; height: 46px; display: block;">
                            @endif
                        </td>
                        <td style="vertical-align: middle; font-weight: bold; color: #0f172a; font-size: 8.8px;">
                            <img src="{{ $icons['shield'] }}" width="13" height="13" style="vertical-align: middle; margin-right: 3px;" alt="">Verificación interna
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
