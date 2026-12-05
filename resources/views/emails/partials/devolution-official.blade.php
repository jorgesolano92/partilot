@php
    $fmtMoney = fn ($n) => number_format((float) $n, 2, ',', '.') . ' €';
    $entityName = $devolution->entity?->name ?? '—';
    $lotteryName = $devolution->lottery?->name ?? '—';
    $dateLabel = $devolution->devolution_date
        ? \Carbon\Carbon::parse($devolution->devolution_date)->format('d/m/Y')
        : '—';
    $reasonLabel = $devolution->return_reason ?: 'Devolución estándar';
    $reasonLabel = str_ireplace(['papeletas', 'papeleta'], ['participaciones', 'participación'], $reasonLabel);
    $sellerName = $devolution->seller
        ? trim((string) ($devolution->seller->full_name ?: $devolution->seller->name ?: $devolution->seller->email))
        : null;
    $isSellerDevolution = (bool) $devolution->seller_id;
    $isZeroReturn = ($returnedCount === 0 && ! $isSellerDevolution);
    $headerTitle = $isZeroReturn
        ? 'Cierre de Sorteo (Todo Vendido)'
        : ($isSellerDevolution ? 'Devolución de Vendedor' : 'Justificante de Devolución');
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $headerTitle }} - PARTILOT</title>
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
                                            {{ $headerTitle }}
                                        </div>
                                        <div style="font-size:12px; color:#64748b; margin:0;">
                                            Notificación oficial de trazabilidad y liquidación
                                        </div>
                                    </td>
                                    <td width="128" valign="middle" align="right">
                                        <div style="display:inline-block; background-color:#fef7e6; border:1px solid #f3e2b8; color:#92400e; font-size:10px; font-weight:700; padding:4px 10px; border-radius:6px; margin-bottom:5px;">
                                            Documento oficial
                                        </div>
                                        <br>
                                        <div style="display:inline-block; background-color:#eef2f6; border:1px solid #e2e8f0; color:#0f172a; font-size:11px; font-weight:700; padding:4px 10px; border-radius:6px;">
                                            {{ $devolutionCode }}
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
                                @if($audience === 'admin')
                                    Te informamos de que la entidad <strong>{{ $entityName }}</strong> ha registrado correctamente una operación de {{ $isZeroReturn ? 'cierre de sorteo (todo vendido)' : 'devolución de participaciones' }} para el sorteo <strong>{{ $lotteryName }}</strong>.
                                @else
                                    Te confirmamos que hemos registrado correctamente tu {{ $isZeroReturn ? 'cierre de sorteo (todo vendido)' : 'devolución de participaciones' }} de <strong>{{ $entityName }}</strong> para el sorteo <strong>{{ $lotteryName }}</strong>.
                                @endif
                                A continuación puedes consultar el resumen oficial de la operación:
                            </p>

                            <!-- Tarjeta de Datos de la Operación -->
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #dce3ec; border-radius:8px; overflow:hidden; margin-bottom:18px;">
                                <tr>
                                    <td colspan="2" style="background-color:#f8fafc; border-bottom:1px solid #dce3ec; padding:9px 14px; font-size:12.5px; font-weight:700; color:#0f172a;">
                                        Datos de la operación ({{ $devolutionCode }})
                                    </td>
                                </tr>
                                <tr>
                                    <td width="38%" style="padding:8px 14px; font-size:12.5px; color:#64748b; border-bottom:1px solid #f1f5f9;">Entidad</td>
                                    <td style="padding:8px 14px; font-size:12.5px; font-weight:600; color:#0f172a; border-bottom:1px solid #f1f5f9;">{{ $entityName }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:8px 14px; font-size:12.5px; color:#64748b; border-bottom:1px solid #f1f5f9;">Sorteo</td>
                                    <td style="padding:8px 14px; font-size:12.5px; font-weight:600; color:#0f172a; border-bottom:1px solid #f1f5f9;">{{ $lotteryName }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:8px 14px; font-size:12.5px; color:#64748b; border-bottom:1px solid #f1f5f9;">Números reservados</td>
                                    <td style="padding:8px 14px; font-size:12.5px; font-weight:600; color:#0f172a; border-bottom:1px solid #f1f5f9;">{{ $reservationNumbers }}</td>
                                </tr>
                                @if($sellerName)
                                    <tr>
                                        <td style="padding:8px 14px; font-size:12.5px; color:#64748b; border-bottom:1px solid #f1f5f9;">Vendedor</td>
                                        <td style="padding:8px 14px; font-size:12.5px; font-weight:600; color:#0f172a; border-bottom:1px solid #f1f5f9;">{{ $sellerName }}</td>
                                    </tr>
                                @endif
                                <tr>
                                    <td style="padding:8px 14px; font-size:12.5px; color:#64748b; border-bottom:1px solid #f1f5f9;">Fecha de registro</td>
                                    <td style="padding:8px 14px; font-size:12.5px; font-weight:600; color:#0f172a; border-bottom:1px solid #f1f5f9;">{{ $dateLabel }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:8px 14px; font-size:12.5px; color:#64748b;">Motivo / Observaciones</td>
                                    <td style="padding:8px 14px; font-size:12.5px; font-weight:600; color:#0f172a;">{{ $reasonLabel }}</td>
                                </tr>
                            </table>

                            <!-- Resumen de Inventario -->
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #dce3ec; border-radius:8px; overflow:hidden; margin-bottom:18px;">
                                <tr>
                                    <td colspan="5" style="background-color:#f8fafc; border-bottom:1px solid #dce3ec; padding:9px 14px; font-size:12.5px; font-weight:700; color:#0f172a;">
                                        Estado actual de la reserva
                                    </td>
                                </tr>
                                <tr>
                                    <td width="20%" align="center" style="padding:12px 6px; border-right:1px solid #f1f5f9;">
                                        <div style="font-size:11px; color:#64748b; margin-bottom:4px;">Totales</div>
                                        <div style="font-size:17px; font-weight:700; color:#0f172a;">{{ $reserveTotal }}</div>
                                    </td>
                                    <td width="20%" align="center" style="padding:12px 6px; border-right:1px solid #f1f5f9;">
                                        <div style="font-size:11px; color:#64748b; margin-bottom:4px;">Vendidas</div>
                                        <div style="font-size:17px; font-weight:700; color:#0f172a;">{{ $reserveSold }}</div>
                                    </td>
                                    <td width="20%" align="center" style="padding:12px 6px; border-right:1px solid #f1f5f9; background-color:#fefce8;">
                                        <div style="font-size:11px; color:#92400e; font-weight:600; margin-bottom:4px;">Devueltas</div>
                                        <div style="font-size:17px; font-weight:700; color:#b45309;">{{ $reserveReturned }}</div>
                                    </td>
                                    <td width="20%" align="center" style="padding:12px 6px; border-right:1px solid #f1f5f9;">
                                        <div style="font-size:11px; color:#64748b; margin-bottom:4px;">Disponibles</div>
                                        <div style="font-size:17px; font-weight:700; color:#0f172a;">{{ $reserveAvailable }}</div>
                                    </td>
                                    <td width="20%" align="center" style="padding:12px 6px;">
                                        <div style="font-size:11px; color:#64748b; margin-bottom:4px;">Anuladas</div>
                                        <div style="font-size:17px; font-weight:700; color:#0f172a;">{{ $reserveAnnulled }}</div>
                                    </td>
                                </tr>
                            </table>

                            <!-- Resumen de la devolución -->
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #dce3ec; border-radius:8px; overflow:hidden; margin-bottom:22px;">
                                <tr>
                                    <td colspan="2" style="background-color:#f8fafc; border-bottom:1px solid #dce3ec; padding:9px 14px; font-size:12.5px; font-weight:700; color:#0f172a;">
                                        Resumen de esta devolución
                                    </td>
                                </tr>
                                <tr>
                                    <td width="58%" style="padding:8px 14px; font-size:12.5px; color:#475569; border-bottom:1px solid #f1f5f9;">Participaciones devueltas en esta operación</td>
                                    <td align="right" style="padding:8px 14px; font-size:12.5px; font-weight:700; color:#0f172a; border-bottom:1px solid #f1f5f9;">
                                        {{ $returnedCount }} ud. @if($returnedCount > 0)({{ $fmtMoney($returnedAmount) }})@endif
                                    </td>
                                </tr>
                                @if(!$isSellerDevolution)
                                    <tr>
                                        <td style="padding:8px 14px; font-size:12.5px; color:#475569; border-bottom:1px solid #f1f5f9;">Importe jugado vendido</td>
                                        <td align="right" style="padding:8px 14px; font-size:12.5px; font-weight:700; color:#0f172a; border-bottom:1px solid #f1f5f9;">{{ $fmtMoney($playedAmount) }}</td>
                                    </tr>
                                    <tr>
                                        <td style="padding:8px 14px; font-size:12.5px; color:#475569; border-bottom:1px solid #f1f5f9;">Importe de donación vendido</td>
                                        <td align="right" style="padding:8px 14px; font-size:12.5px; font-weight:700; color:#0f172a; border-bottom:1px solid #f1f5f9;">{{ $fmtMoney($donationAmount) }}</td>
                                    </tr>
                                    <tr>
                                        <td style="padding:8px 14px; font-size:12.5px; color:#0f172a; font-weight:600; background-color:#f0fdf4;">
                                            Importe de lotería (décimos)
                                        </td>
                                        <td align="right" style="padding:8px 14px; font-size:13px; font-weight:700; color:#166534; background-color:#f0fdf4;">
                                            {{ $fmtMoney($lotteryAmount) }} @if($fullDecimosCount > 0)<span style="font-weight:400; font-size:11.5px;">({{ $fullDecimosCount }} décimos)</span>@endif
                                        </td>
                                    </tr>
                                @else
                                    <tr>
                                        <td style="padding:8px 14px; font-size:12.5px; color:#475569;">Participaciones liquidadas (vendidas / retenidas)</td>
                                        <td align="right" style="padding:8px 14px; font-size:12.5px; font-weight:700; color:#0f172a;">{{ $soldCount }} ud. @if($soldCount > 0)({{ $fmtMoney($soldAmount) }})@endif</td>
                                    </tr>
                                @endif
                            </table>

                            <!-- Adjunto + Botón CTA -->
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; margin-bottom:22px;">
                                <tr>
                                    <td style="padding:16px 18px; text-align:center;">
                                        <p style="margin:0 0 12px 0; font-size:13px; color:#334155; line-height:1.5;">
                                            Hemos <strong>adjuntado el justificante oficial en PDF</strong> con el detalle completo de cada participación. También puedes descargarlo en cualquier momento desde el siguiente enlace:
                                        </p>
                                        <a href="{{ $downloadPdfUrl }}" target="_blank" style="display:inline-block; background-color:#0f172a; color:#ffffff; text-decoration:none; font-size:13px; font-weight:700; padding:11px 22px; border-radius:7px; border-bottom:3px solid #eab308;">
                                            Descargar justificante oficial (PDF)
                                        </a>
                                    </td>
                                </tr>
                            </table>

                            <!-- Firma cercana y profesional -->
                            <p style="margin:0 0 6px 0; font-size:13.5px; color:#334155; line-height:1.5;">
                                Gracias por gestionar tus participaciones con <strong>PARTILOT</strong> con total transparencia, rigor y trazabilidad.
                            </p>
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
