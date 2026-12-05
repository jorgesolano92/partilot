@php
    $fmtMoney = fn ($n) => number_format((float) $n, 2, ',', '.') . ' €';
    $adminName = $administration->name ?? 'Administración de Lotería';
    $lotteryName = $lottery->name ?? 'Sorteo';
    $drawDateLabel = $lottery->draw_date
        ? \Carbon\Carbon::parse($lottery->draw_date)->format('d/m/Y')
        : '—';
    $scrutinyDateLabel = $scrutiny->saved_at
        ? \Carbon\Carbon::parse($scrutiny->saved_at)->format('d/m/Y H:i')
        : now()->format('d/m/Y H:i');
    $scrutinyCode = 'ESC-' . str_pad((string) $scrutiny->id, 4, '0', STR_PAD_LEFT);
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Liquidación de Premios tras Escrutinio - PARTILOT</title>
</head>
<body style="margin:0; padding:0; background-color:#f1f5f9; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; color:#1e293b; -webkit-font-smoothing:antialiased;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#f1f5f9; padding:28px 14px;">
        <tr>
            <td align="center">
                <table role="presentation" width="640" cellpadding="0" cellspacing="0" style="max-width:640px; width:100%; background-color:#ffffff; border:1px solid #dce3ec; border-radius:12px; overflow:hidden;">

                    <!-- Cabecera oficial PARTILOT -->
                    <tr>
                        <td style="padding:20px 26px; border-bottom:1px solid #e2e8f0; background-color:#ffffff;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                                <tr>
                                    <td width="108" valign="middle" style="padding-right:14px; border-right:1px solid #cbd5e1; text-align:center;">
                                        <img src="{{ asset('logo.svg') }}" width="64" height="32" alt="PARTILOT" style="display:block; margin:0 auto 4px auto; border:0;">
                                        <div style="font-size:12px; font-weight:800; letter-spacing:1px; color:#0f172a; line-height:1;">
                                            PARTI<span style="color:#eab308;">LOT</span>
                                        </div>
                                    </td>
                                    <td valign="middle" style="padding-left:16px;">
                                        <div style="font-size:18px; font-weight:700; color:#0f172a; margin:0 0 3px 0;">
                                            Liquidación de Premios · Escrutinio
                                        </div>
                                        <div style="font-size:12px; color:#64748b; margin:0;">
                                            Comunicación oficial de importes premiados a abonar por entidad
                                        </div>
                                    </td>
                                    <td width="132" valign="middle" align="right">
                                        <div style="display:inline-block; background-color:#fef7e6; border:1px solid #f3e2b8; color:#92400e; font-size:10px; font-weight:700; padding:4px 10px; border-radius:6px; margin-bottom:5px;">
                                            Documento oficial
                                        </div>
                                        <br>
                                        <div style="display:inline-block; background-color:#eef2f6; border:1px solid #e2e8f0; color:#0f172a; font-size:11px; font-weight:700; padding:4px 10px; border-radius:6px;">
                                            {{ $scrutinyCode }}
                                        </div>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <!-- Cuerpo del mensaje -->
                    <tr>
                        <td style="padding:26px 26px 10px 26px;">
                            <p style="margin:0 0 12px 0; font-size:15px; color:#0f172a;">
                                Hola <strong>{{ $recipientName }}</strong>,
                            </p>
                            <p style="margin:0 0 18px 0; font-size:14px; line-height:1.6; color:#334155;">
                                Se ha guardado el escrutinio oficial del sorteo <strong>{{ $lotteryName }}</strong> para <strong>{{ $adminName }}</strong>. A continuación detallamos el importe total de premios asignados que la Administración debe abonar a cada Entidad:
                            </p>

                            <!-- Tarjeta de Datos del Sorteo -->
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #dce3ec; border-radius:8px; overflow:hidden; margin-bottom:18px;">
                                <tr>
                                    <td colspan="2" style="background-color:#f8fafc; border-bottom:1px solid #dce3ec; padding:9px 14px; font-size:12.5px; font-weight:700; color:#0f172a;">
                                        Datos del escrutinio ({{ $scrutinyCode }})
                                    </td>
                                </tr>
                                <tr>
                                    <td width="40%" style="padding:8px 14px; font-size:12.5px; color:#64748b; border-bottom:1px solid #f1f5f9;">Administración</td>
                                    <td style="padding:8px 14px; font-size:12.5px; font-weight:600; color:#0f172a; border-bottom:1px solid #f1f5f9;">{{ $adminName }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:8px 14px; font-size:12.5px; color:#64748b; border-bottom:1px solid #f1f5f9;">Sorteo</td>
                                    <td style="padding:8px 14px; font-size:12.5px; font-weight:600; color:#0f172a; border-bottom:1px solid #f1f5f9;">{{ $lotteryName }} ({{ $drawDateLabel }})</td>
                                </tr>
                                <tr>
                                    <td style="padding:8px 14px; font-size:12.5px; color:#64748b;">Fecha de cierre de escrutinio</td>
                                    <td style="padding:8px 14px; font-size:12.5px; font-weight:600; color:#0f172a;">{{ $scrutinyDateLabel }}</td>
                                </tr>
                            </table>

                            <!-- KPI Total a abonar por la Administración -->
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:20px;">
                                <tr>
                                    <td width="49%" valign="top" style="background-color:#ecfdf5; border:1px solid #a7f3d0; border-radius:8px; padding:12px 14px;">
                                        <div style="font-size:11px; text-transform:uppercase; letter-spacing:0.4px; color:#047857; font-weight:700; margin-bottom:4px;">
                                            Total premios a abonar
                                        </div>
                                        <div style="font-size:20px; font-weight:800; color:#065f46; line-height:1.1;">
                                            {{ $fmtMoney($grandTotalPrize) }}
                                        </div>
                                    </td>
                                    <td width="2%"></td>
                                    <td width="49%" valign="top" style="background-color:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:12px 14px;">
                                        <div style="font-size:11px; text-transform:uppercase; letter-spacing:0.4px; color:#64748b; font-weight:700; margin-bottom:4px;">
                                            Entidades premiadas
                                        </div>
                                        <div style="font-size:20px; font-weight:800; color:#0f172a; line-height:1.1;">
                                            {{ count($entitySummaries) }}
                                        </div>
                                    </td>
                                </tr>
                            </table>

                            <!-- Tabla resumen por Entidad -->
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #dce3ec; border-radius:8px; overflow:hidden; margin-bottom:20px;">
                                <tr>
                                    <td colspan="3" style="background-color:#f8fafc; border-bottom:1px solid #dce3ec; padding:9px 14px; font-size:12.5px; font-weight:700; color:#0f172a;">
                                        Desglose por Entidad
                                    </td>
                                </tr>
                                <tr style="background-color:#f1f5f9;">
                                    <th align="left" style="padding:8px 12px; font-size:11.5px; color:#475569; border-bottom:1px solid #e2e8f0;">Entidad</th>
                                    <th align="left" style="padding:8px 12px; font-size:11.5px; color:#475569; border-bottom:1px solid #e2e8f0;">Modalidad elegida</th>
                                    <th align="right" style="padding:8px 12px; font-size:11.5px; color:#475569; border-bottom:1px solid #e2e8f0;">Importe a abonar</th>
                                </tr>
                                @foreach($entitySummaries as $item)
                                    <tr>
                                        <td style="padding:9px 12px; font-size:12.5px; color:#0f172a; border-bottom:1px solid #f1f5f9;">
                                            <strong>{{ $item['entity_name'] }}</strong><br>
                                            <span style="font-size:11px; color:#64748b;">NIF/CIF: {{ $item['entity_nif'] }}</span>
                                        </td>
                                        <td style="padding:9px 12px; font-size:12px; color:#334155; border-bottom:1px solid #f1f5f9;">
                                            {{ $item['mode_label'] }}
                                        </td>
                                        <td align="right" style="padding:9px 12px; font-size:13px; font-weight:700; color:#065f46; border-bottom:1px solid #f1f5f9;">
                                            {{ $fmtMoney($item['total_prize']) }}
                                        </td>
                                    </tr>
                                @endforeach
                            </table>

                            @if($panelUrl !== '')
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; margin-bottom:22px;">
                                    <tr>
                                        <td style="padding:16px 18px; text-align:center;">
                                            <p style="margin:0 0 12px 0; font-size:13px; color:#334155; line-height:1.5;">
                                                Puedes consultar el detalle completo por número y set directamente desde el panel de Administración:
                                            </p>
                                            <a href="{{ $panelUrl }}" target="_blank" style="display:inline-block; background-color:#0f172a; color:#ffffff; text-decoration:none; font-size:13px; font-weight:700; padding:11px 22px; border-radius:7px; border-bottom:3px solid #eab308;">
                                                Ver escrutinio en el panel
                                            </a>
                                        </td>
                                    </tr>
                                </table>
                            @endif

                            <p style="margin:0 0 18px 0; font-size:13.5px; color:#0f172a;">
                                Atentamente,<br>
                                <strong>Equipo de Gestión · PARTILOT</strong>
                            </p>
                        </td>
                    </tr>

                    <!-- Footer oficial -->
                    <tr>
                        <td style="background-color:#f8fafc; border-top:1px solid #e2e8f0; padding:16px 26px; text-align:center;">
                            <p style="margin:0 0 4px 0; font-size:11.5px; color:#64748b;">
                                Documento generado automáticamente por el sistema oficial de PARTILOT. Por favor, no respondas a este correo.
                            </p>
                            <p style="margin:0; font-size:11px; color:#94a3b8;">
                                © {{ date('Y') }} PARTILOT · Gestión integral de participaciones de lotería
                            </p>
                        </td>
                    </tr>

                </table>
            </td>
        </tr>
    </table>
</body>
</html>
