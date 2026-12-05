<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Informe de devolución {{ $code }}</title>
    <style>
        @page { margin: 10mm 11mm; }
        body {
            font-family: DejaVu Sans, Arial, sans-serif;
            font-size: 9.5px;
            line-height: 1.35;
            color: #1e293b;
            background: #ffffff;
            margin: 0;
        }
        table { width: 100%; border-collapse: collapse; }
        .header-table { margin-bottom: 12px; border-bottom: 1px solid #e2e8f0; padding-bottom: 10px; }
        .logo-box { width: 88px; vertical-align: middle; text-align: center; padding-right: 8px; }
        .logo-box img { max-width: 72px; max-height: 26px; display: block; margin: 0 auto 2px auto; }
        .logo-wordmark { font-size: 11.5px; font-weight: bold; letter-spacing: 0.8px; color: #1e293b; line-height: 1; }
        .logo-wordmark span { color: #eab308; }
        .title-cell { vertical-align: middle; padding-left: 12px; border-left: 1px solid #cbd5e1; }
        .doc-title { font-size: 15.5px; font-weight: bold; color: #0f172a; margin: 0 0 2px 0; }
        .doc-sub { font-size: 8.8px; color: #64748b; margin: 0; }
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

        .two-col { margin-bottom: 10px; }
        .card {
            background: #ffffff;
            border: 1px solid #dce3ec;
            border-radius: 8px;
            padding: 8px 10px;
        }
        .card-top-eq { min-height: 114px; }
        .card-header-bar {
            background: #f1f5f9;
            border-bottom: 1px solid #dce3ec;
            margin: -8px -10px 7px -10px;
            padding: 6px 10px;
            font-weight: bold;
            font-size: 10px;
            color: #0f172a;
            border-top-left-radius: 8px;
            border-top-right-radius: 8px;
        }
        .hdr-icon {
            width: 12px;
            height: 12px;
            vertical-align: middle;
            margin-right: 5px;
        }
        .kv-table td { padding: 2px 3px; vertical-align: top; font-size: 8.8px; }
        .kv-label { color: #1e293b; font-weight: bold; width: 42%; }
        .kv-val { color: #334155; }

        .section-box {
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 8px 10px;
            margin-bottom: 10px;
            background: #ffffff;
        }

        .kpi-cell {
            width: 19%;
            background: #f4f6f8;
            border: 1px solid #e2e8f0;
            border-radius: 7px;
            text-align: center;
            padding: 7px 4px;
            vertical-align: top;
        }
        .kpi-cell.highlight {
            background: #fef7e6;
            border-color: #f3d9a4;
        }
        .kpi-icon { margin-bottom: 3px; height: 14px; }
        .kpi-icon img { width: 13px; height: 13px; }
        .kpi-title { font-size: 7.6px; color: #475569; margin-bottom: 3px; line-height: 1.15; }
        .kpi-val { font-size: 13.5px; font-weight: bold; color: #0f172a; }

        .amounts-box {
            background: #f4f6f8;
            border: 1px solid #e2e8f0;
            border-radius: 7px;
            overflow: hidden;
        }
        .amounts-top { padding: 6px 9px; }
        .amounts-top td { padding: 2.5px 2px; font-size: 8.4px; }
        .amounts-liq-bar {
            background: #e7f3ea;
            border-top: 1px solid #d1e7d6;
            padding: 5px 9px;
        }
        .amounts-liq-bar td { font-size: 8.8px; font-weight: bold; color: #0f172a; }

        .ticket-wrap {
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            background: #ffffff;
            padding: 6px;
            text-align: center;
        }
        .ticket-wrap img.design-img {
            width: 100%;
            max-height: 118px;
            border-radius: 5px;
            display: block;
        }
        .ticket-fallback {
            border-left: 5px solid #eab308;
            border-top: 1px solid #e2e8f0;
            border-right: 1px solid #e2e8f0;
            border-bottom: 1px solid #e2e8f0;
            border-radius: 6px;
            padding: 10px 12px;
            background: #ffffff;
            text-align: left;
        }
        .ticket-numbers {
            display: inline-block;
            background: #eef2f6;
            color: #0f172a;
            font-weight: bold;
            font-size: 12px;
            padding: 4px 12px;
            border-radius: 5px;
            margin-top: 6px;
            letter-spacing: 0.8px;
        }
        .ref-kv td {
            padding: 4px 3px;
            border-bottom: 1px solid #f1f5f9;
            font-size: 8.6px;
            vertical-align: middle;
        }
        .ref-kv tr:last-child td { border-bottom: none; }
        .ref-kv-icon { width: 18px; text-align: center; }
        .ref-kv-icon img { width: 11px; height: 11px; vertical-align: middle; }
        .ref-kv-label { color: #1e293b; font-weight: bold; width: 42%; }
        .ref-kv-val { color: #334155; }

        .status-pill {
            display: inline-block;
            background: #e6f4ea;
            color: #166534;
            font-size: 7.6px;
            font-weight: bold;
            padding: 2px 8px;
            border-radius: 8px;
        }
        .status-sold { background: #eef2f6; color: #334155; }
        .status-annul { background: #fee2e2; color: #991b1b; }

        .detail-table {
            border: 1px solid #cbd5e1;
        }
        .detail-table th {
            background: #f1f5f9;
            color: #1e293b;
            font-size: 7.8px;
            font-weight: bold;
            text-align: left;
            padding: 4.5px 5px;
            border-bottom: 1px solid #cbd5e1;
            border-right: 1px solid #e2e8f0;
        }
        .detail-table th:last-child { border-right: none; }
        .detail-table td {
            font-size: 7.8px;
            padding: 3.5px 5px;
            border-bottom: 1px solid #e2e8f0;
            border-right: 1px solid #e2e8f0;
            color: #1e293b;
        }
        .detail-table td:last-child { border-right: none; }
        .detail-table tr:last-child td { border-bottom: none; }

        .footer-box {
            margin-top: 10px;
            border-top: 1px solid #e2e8f0;
            padding-top: 8px;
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
                @if($logoDataUri)
                    <img src="{{ $logoDataUri }}" alt="PARTILOT">
                @endif
                <div class="logo-wordmark">PARTI<span>LOT</span></div>
            </td>
            <td class="title-cell">
                <p class="doc-title">Informe de {{ $isAnnulment ? 'anulación' : 'devolución' }} de participaciones</p>
                <p class="doc-sub">Documento acreditativo del movimiento de {{ $isAnnulment ? 'anulación' : 'devolución' }} de participaciones</p>
            </td>
            <td class="badge-cell">
                <div class="pill-official">
                    <img src="{{ $icons['award'] }}" width="10" height="10" style="vertical-align: middle; margin-right: 3px;" alt="">Documento oficial
                </div><br>
                <span class="pill-code">{{ $code }}</span>
            </td>
        </tr>
    </table>

    <!-- Datos de la entidad y del movimiento -->
    <table class="two-col">
        <tr>
            <td style="width: 49%; vertical-align: top; padding-right: 6px;">
                <div class="card card-top-eq">
                    <div class="card-header-bar">
                        <img class="hdr-icon" src="{{ $icons['building'] }}" alt="">Datos de la entidad
                    </div>
                    <table class="kv-table">
                        <tr><td class="kv-label">Entidad:</td><td class="kv-val">{{ $devolution->entity->name ?? 'N/A' }}</td></tr>
                        <tr><td class="kv-label">Responsable:</td><td class="kv-val">{{ $responsibleName }}</td></tr>
                        <tr><td class="kv-label">DNI:</td><td class="kv-val">{{ $responsibleDni }}</td></tr>
                        <tr><td class="kv-label">CIF:</td><td class="kv-val">{{ $entityCif }}</td></tr>
                        @if(!$isAnnulment && $devolution->seller)
                            <tr><td class="kv-label">Vendedor:</td><td class="kv-val">{{ $devolution->seller->full_name ?: $devolution->seller->name }}</td></tr>
                        @endif
                    </table>
                </div>
            </td>
            <td style="width: 49%; vertical-align: top; padding-left: 6px;">
                <div class="card card-top-eq">
                    <div class="card-header-bar">
                        <img class="hdr-icon" src="{{ $icons['layers'] }}" alt="">Datos del movimiento
                    </div>
                    <table class="kv-table">
                        <tr><td class="kv-label">Tipo:</td><td class="kv-val">{{ $typeLabel }}</td></tr>
                        <tr><td class="kv-label">Sorteo:</td><td class="kv-val">{{ $devolution->lottery->name ?? 'N/A' }}</td></tr>
                        <tr><td class="kv-label">Fecha de devolución:</td><td class="kv-val">{{ $dateLabel }}</td></tr>
                        <tr><td class="kv-label">Hora de generación:</td><td class="kv-val">{{ $timeLabel }}</td></tr>
                        <tr><td class="kv-label">Código del movimiento:</td><td class="kv-val">{{ $code }}</td></tr>
                        <tr><td class="kv-label">Reserva:</td><td class="kv-val">{{ $reserveId ? '#'.$reserveId : '—' }}</td></tr>
                    </table>
                </div>
            </td>
        </tr>
    </table>

    <!-- Resumen de la reserva -->
    <div class="section-box">
        <div class="card-header-bar">
            <img class="hdr-icon" src="{{ $icons['ticket'] }}" alt="">Resumen de la reserva
        </div>
        <table>
            <tr>
                <td style="width: 67%; vertical-align: middle; padding-right: 10px; border-right: 1px solid #e2e8f0;">
                    <table style="border-collapse: separate; border-spacing: 4px 0;">
                        <tr>
                            <td class="kpi-cell">
                                <div class="kpi-icon"><img src="{{ $icons['ticket'] }}" alt=""></div>
                                <div class="kpi-title">Participaciones hechas</div>
                                <div class="kpi-val">{{ $reserveCounts['hechas_total'] }}</div>
                                @if($reserveCounts['has_digitales'])
                                    <div style="font-size:6.8px; color:#475569; margin-top:2px;">Fís: {{ $reserveCounts['fisicas_hechas'] }} · Dig: {{ $reserveCounts['digitales_hechas'] }}</div>
                                @endif
                            </td>
                            <td class="kpi-cell">
                                <div class="kpi-icon"><img src="{{ $icons['cart'] }}" alt=""></div>
                                <div class="kpi-title">Vendidas</div>
                                <div class="kpi-val">{{ $reserveCounts['vendidas_total'] }}</div>
                                @if($reserveCounts['has_digitales'])
                                    <div style="font-size:6.8px; color:#475569; margin-top:2px;">Fís: {{ $reserveCounts['fisicas_vendidas'] }} · Dig: {{ $reserveCounts['digitales_vendidas'] }}</div>
                                @endif
                            </td>
                            <td class="kpi-cell highlight">
                                <div class="kpi-icon"><img src="{{ $icons['return'] }}" alt=""></div>
                                <div class="kpi-title">Devueltas</div>
                                <div class="kpi-val">{{ $reserveCounts['devueltas_total'] }}</div>
                                @if($reserveCounts['has_digitales'])
                                    <div style="font-size:6.8px; color:#92400e; margin-top:2px;">Fís: {{ $reserveCounts['fisicas_devueltas'] }} · Dig: {{ $reserveCounts['digitales_devueltas'] }}</div>
                                @endif
                            </td>
                            <td class="kpi-cell">
                                <div class="kpi-icon"><img src="{{ $icons['layers'] }}" alt=""></div>
                                <div class="kpi-title">Disponibles</div>
                                <div class="kpi-val">{{ $reserveCounts['disponibles'] }}</div>
                            </td>
                            <td class="kpi-cell">
                                <div class="kpi-icon"><img src="{{ $icons['cancel'] }}" alt=""></div>
                                <div class="kpi-title">Anuladas</div>
                                <div class="kpi-val">{{ $reserveCounts['anuladas'] }}</div>
                            </td>
                        </tr>
                    </table>
                </td>
                <td style="width: 33%; vertical-align: middle; padding-left: 10px;">
                    <div class="amounts-box">
                        <div class="amounts-top">
                            <table>
                                <tr>
                                    <td rowspan="2" style="width: 18px; vertical-align: top; padding-top: 3px;">
                                        <img src="{{ $icons['coins'] }}" width="14" height="14" alt="">
                                    </td>
                                    <td style="color:#475569;">Importe jugado:</td>
                                    <td style="text-align:right; font-weight:bold; color:#0f172a;">{{ number_format($totalPlayed, 2, ',', '.') }} €</td>
                                </tr>
                                <tr>
                                    <td style="color:#475569; border-top: 1px solid #e2e8f0;">Importe de donación:</td>
                                    <td style="text-align:right; font-weight:bold; color:#0f172a; border-top: 1px solid #e2e8f0;">{{ number_format($totalDonation, 2, ',', '.') }} €</td>
                                </tr>
                            </table>
                        </div>
                        <div class="amounts-liq-bar">
                            <table>
                                <tr>
                                    <td>Importe de lotería:</td>
                                    <td style="text-align:right;">{{ number_format($lotteryAmount ?? 0, 2, ',', '.') }} €</td>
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
                <td style="width: 52%; vertical-align: middle; padding-right: 12px; border-right: 1px solid #e2e8f0;">
                    <div class="ticket-wrap">
                        @if($designImageDataUri)
                            <img class="design-img" src="{{ $designImageDataUri }}" alt="Diseño de participación">
                        @else
                            <div class="ticket-fallback">
                                <div style="font-size:8.5px; font-weight:bold; color:#0f172a;">Participación de Lotería</div>
                                <div style="font-size:9px; color:#475569; margin-top:1px;">{{ $devolution->entity->name ?? 'Entidad' }}</div>
                                <div style="font-size:7.8px; color:#64748b; margin-top:2px;">Sorteo: {{ $devolution->lottery->name ?? '—' }} · {{ $serieLabel }}</div>
                                <div class="ticket-numbers">{{ $reservationNumbers }}</div>
                            </div>
                        @endif
                    </div>
                </td>
                <td style="width: 48%; vertical-align: middle; padding-left: 12px;">
                    <table class="ref-kv">
                        <tr>
                            <td class="ref-kv-icon"><img src="{{ $icons['dice'] }}" alt=""></td>
                            <td class="ref-kv-label">Números jugados:</td>
                            <td class="ref-kv-val"><strong>{{ $reservationNumbers }}</strong></td>
                        </tr>
                        <tr>
                            <td class="ref-kv-icon"><img src="{{ $icons['coins'] }}" alt=""></td>
                            <td class="ref-kv-label">Importe jugado:</td>
                            <td class="ref-kv-val"><strong>{{ number_format($unitPlayed, 2, ',', '.') }} €</strong></td>
                        </tr>
                        <tr>
                            <td class="ref-kv-icon"><img src="{{ $icons['heart'] }}" alt=""></td>
                            <td class="ref-kv-label">Importe de donación:</td>
                            <td class="ref-kv-val"><strong>{{ number_format($unitDonation, 2, ',', '.') }} €</strong></td>
                        </tr>
                        <tr>
                            <td class="ref-kv-icon"><img src="{{ $icons['layers'] }}" alt=""></td>
                            <td class="ref-kv-label">Serie/Lote:</td>
                            <td class="ref-kv-val">{{ $serieLabel }}</td>
                        </tr>
                        <tr>
                            <td class="ref-kv-icon"><img src="{{ $icons['bookmark'] }}" alt=""></td>
                            <td class="ref-kv-label">Estado:</td>
                            <td class="ref-kv-val"><span class="status-pill">{{ $isAnnulment ? 'Anulada' : 'Devuelta / disponible' }}</span></td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>
    </div>

    <!-- Detalle de la devolución -->
    <div class="section-box">
        <div class="card-header-bar">
            <img class="hdr-icon" src="{{ $icons['grid'] }}" alt="">Detalle de la {{ $isAnnulment ? 'anulación' : 'devolución' }}
        </div>
        @if(count($rows) === 0)
            <p style="color:#64748b; margin:6px 0;">Sin líneas de detalle.</p>
        @else
            <table class="detail-table">
                <thead>
                    <tr>
                        <th style="width: 8%;">Nº mov.</th>
                        <th style="width: 14%;">Nº de control</th>
                        <th style="width: 28%;">Dígito de control (21 dígitos)</th>
                        <th style="width: 16%;">Números jugados</th>
                        <th style="width: 17%;">Estado origen</th>
                        <th style="width: 17%; text-align:center;">Estado actual</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($rows as $row)
                        <tr>
                            <td><strong>{{ $row['mov'] }}</strong></td>
                            <td>{{ $row['control_visible'] }}</td>
                            <td style="font-family: DejaVu Sans Mono, monospace; font-size: 7.4px;">{{ $row['security_code'] }}</td>
                            <td>{{ $row['numbers'] }}</td>
                            <td>{{ $row['origin_status'] }}</td>
                            <td style="text-align:center;">
                                @if(count($rows) <= 300)
                                    <span class="status-pill {{ $row['action'] === 'Vendida' ? 'status-sold' : ($row['action'] === 'Anulada' ? 'status-annul' : '') }}">{{ $row['action'] }}</span>
                                @else
                                    <strong>{{ $row['action'] }}</strong>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @if(!empty($truncatedPdfRows))
                <p style="margin:6px 0 0 0; font-size:7.8px; color:#64748b;">
                    * Mostrando {{ count($rows) }} de {{ $totalDetailRows }} participaciones individuales en este PDF (límite de renderizado PDF).
                </p>
            @endif
        @endif
    </div>

    @if(!empty($isOfflineSeller))
        <!-- Bloque de doble firma para vendedor offline -->
        <div class="section-box" style="page-break-inside: avoid;">
            <div class="card-header-bar">
                <img class="hdr-icon" src="{{ $icons['shield'] }}" alt="">Conformidad y firmas (Vendedor offline)
            </div>
            <table>
                <tr>
                    <td style="width: 50%; vertical-align: top; padding: 8px 10px; border-right: 1px solid #e2e8f0;">
                        <div style="font-size: 8.5px; font-weight: bold; color: #0f172a; margin-bottom: 3px;">
                            Firma del Gestor de la Entidad
                        </div>
                        <div style="font-size: 7.8px; color: #64748b; margin-bottom: 6px;">
                            {{ $responsibleName }} · DNI: {{ $responsibleDni }}
                        </div>
                        <div style="height: 54px; border: 1px dashed #cbd5e1; border-radius: 5px; background: #f8fafc; text-align: center; padding: 4px;">
                            @if(!empty($managerSignatureDataUri))
                                <img src="{{ $managerSignatureDataUri }}" alt="Firma gestor" style="max-height: 44px; max-width: 100%;">
                            @else
                                <span style="font-size: 7.4px; color: #94a3b8; line-height: 46px;">Espacio para firma del gestor</span>
                            @endif
                        </div>
                        @if(!empty($managerSignedAtLabel))
                            <div style="font-size: 7.2px; color: #16a34a; margin-top: 3px;">Firmado el {{ $managerSignedAtLabel }}</div>
                        @endif
                    </td>
                    <td style="width: 50%; vertical-align: top; padding: 8px 10px;">
                        <div style="font-size: 8.5px; font-weight: bold; color: #0f172a; margin-bottom: 3px;">
                            Firma del Vendedor
                        </div>
                        <div style="font-size: 7.8px; color: #64748b; margin-bottom: 6px;">
                            {{ $sellerName }} · DNI: {{ $sellerDni }}
                        </div>
                        <div style="height: 54px; border: 1px dashed #cbd5e1; border-radius: 5px; background: #f8fafc; text-align: center; padding: 4px;">
                            @if(!empty($sellerSignatureDataUri))
                                <img src="{{ $sellerSignatureDataUri }}" alt="Firma vendedor" style="max-height: 44px; max-width: 100%;">
                            @else
                                <span style="font-size: 7.4px; color: #94a3b8; line-height: 46px;">Espacio para firma del vendedor</span>
                            @endif
                        </div>
                        @if(!empty($sellerSignedAtLabel))
                            <div style="font-size: 7.2px; color: #16a34a; margin-top: 3px;">Firmado en pantalla el {{ $sellerSignedAtLabel }}</div>
                        @endif
                    </td>
                </tr>
            </table>
        </div>
    @elseif(!empty($isOnlineSeller))
        <!-- Estado de confirmación en App para vendedor online -->
        <div class="section-box" style="page-break-inside: avoid;">
            <div class="card-header-bar">
                <img class="hdr-icon" src="{{ $icons['shield'] }}" alt="">Conformidad digital del vendedor (App PARTILOT)
            </div>
            <div style="padding: 7px 10px; font-size: 8.4px;">
                @if(!empty($sellerAcceptedAtLabel))
                    <span class="status-pill">Aceptada por el vendedor en App</span>
                    <span style="color:#475569; margin-left: 8px;">{{ $sellerName }} confirmó esta devolución el <strong>{{ $sellerAcceptedAtLabel }}</strong>.</span>
                @else
                    <span class="status-pill status-sold">Pendiente de aceptación en App</span>
                    <span style="color:#475569; margin-left: 8px;">Se ha enviado notificación a <strong>{{ $sellerName }}</strong> para confirmar la devolución desde la aplicación.</span>
                @endif
            </div>
        </div>
    @endif

    <!-- Pie oficial -->
    <table class="footer-box">
        <tr>
            <td style="width: 24px; vertical-align: middle;">
                <img src="{{ $icons['info'] }}" width="18" height="18" alt="">
            </td>
            <td style="width: 65%; vertical-align: middle; padding-right: 10px; border-right: 1px solid #e2e8f0;">
                <strong style="color:#0f172a;">Documento generado automáticamente por PARTILOT</strong><br>
                Este informe acredita la {{ $isAnnulment ? 'anulación' : 'devolución' }} de las participaciones asociadas a la reserva indicada.<br>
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
