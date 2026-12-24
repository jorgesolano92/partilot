@php
    $fmtMoney = fn ($n) => number_format((float) $n, 2, ',', '.') . ' €';
    $entityName = $entity->name ?? 'Entidad';
    $lotteryName = $lottery->name ?? 'Sorteo';
    $drawDateLabel = $lottery->draw_date
        ? \Carbon\Carbon::parse($lottery->draw_date)->format('d/m/Y')
        : '—';
    $confirmedAtLabel = $setting->funds_confirmed_at
        ? \Carbon\Carbon::parse($setting->funds_confirmed_at)->format('d/m/Y H:i')
        : now()->format('d/m/Y H:i');
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Confirmación de Ingreso de Fondos - PARTILOT</title>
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
                                            {{ $paymentsActivated ? 'Ingreso Confirmado y Cobros Activados' : 'Ingreso de Fondos Confirmado' }}
                                        </div>
                                        <div style="font-size:12px; color:#64748b; margin:0;">
                                            Justificante oficial de recepción de fondos para premios
                                        </div>
                                    </td>
                                    <td align="right" valign="middle">
                                        <span style="display:inline-block; background-color:#ecfdf5; border:1px solid #a7f3d0; color:#065f46; font-size:11px; font-weight:700; padding:5px 10px; border-radius:999px;">
                                            Ingreso confirmado
                                        </span>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <!-- Cuerpo principal -->
                    <tr>
                        <td style="padding:26px;">
                            <p style="margin:0 0 14px 0; font-size:14.5px; line-height:1.6; color:#334155;">
                                Hola <strong>{{ $recipientName }}</strong>,
                            </p>
                            <p style="margin:0 0 18px 0; font-size:14.5px; line-height:1.6; color:#334155;">
                                Te confirmamos que <strong>PARTILOT</strong> ha registrado correctamente el ingreso de fondos correspondiente a los premios de <strong>{{ $entityName }}</strong> para el sorteo <strong>{{ $lotteryName }}</strong>.
                            </p>

                            @if($paymentsActivated)
                                <div style="margin:0 0 20px 0; padding:14px 16px; background-color:#ecfdf5; border:1px solid #a7f3d0; border-radius:10px; font-size:13.5px; line-height:1.55; color:#065f46;">
                                    <strong>Pago de participaciones activado:</strong> Los ganadores ya tienen habilitado el cobro y gestión de sus premios en el sistema y en la App PARTILOT.
                                </div>
                            @else
                                <div style="margin:0 0 20px 0; padding:14px 16px; background-color:#fffbeb; border:1px solid #fde68a; border-radius:10px; font-size:13.5px; line-height:1.55; color:#92400e;">
                                    <strong>Pendiente de activación:</strong> Los fondos han quedado confirmados. El cobro a los usuarios se activará en cuanto se complete la firma del contrato y la habilitación en el panel.
                                </div>
                            @endif

                            <!-- Tabla resumen -->
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e2e8f0; border-radius:10px; overflow:hidden; margin-bottom:22px;">
                                <tr>
                                    <td colspan="2" style="background-color:#f8fafc; padding:10px 14px; font-size:12px; font-weight:700; text-transform:uppercase; letter-spacing:0.6px; color:#475569; border-bottom:1px solid #e2e8f0;">
                                        Detalle de la confirmación
                                    </td>
                                </tr>
                                <tr>
                                    <td style="padding:10px 14px; font-size:13px; color:#64748b; border-bottom:1px solid #f1f5f9;">Entidad</td>
                                    <td style="padding:10px 14px; font-size:13px; font-weight:700; color:#0f172a; text-align:right; border-bottom:1px solid #f1f5f9;">{{ $entityName }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:10px 14px; font-size:13px; color:#64748b; border-bottom:1px solid #f1f5f9;">Sorteo</td>
                                    <td style="padding:10px 14px; font-size:13px; font-weight:600; color:#0f172a; text-align:right; border-bottom:1px solid #f1f5f9;">{{ $lotteryName }} ({{ $drawDateLabel }})</td>
                                </tr>
                                <tr>
                                    <td style="padding:10px 14px; font-size:13px; color:#64748b; border-bottom:1px solid #f1f5f9;">Concepto de referencia</td>
                                    <td style="padding:10px 14px; font-size:13px; font-weight:700; color:#0f172a; text-align:right; border-bottom:1px solid #f1f5f9;">{{ $depositConcept }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:10px 14px; font-size:13px; color:#64748b; border-bottom:1px solid #f1f5f9;">Importe confirmado</td>
                                    <td style="padding:10px 14px; font-size:15px; font-weight:800; color:#059669; text-align:right; border-bottom:1px solid #f1f5f9;">{{ $fmtMoney($confirmedAmount) }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:10px 14px; font-size:13px; color:#64748b; border-bottom:1px solid #f1f5f9;">Fecha de confirmación</td>
                                    <td style="padding:10px 14px; font-size:13px; font-weight:600; color:#0f172a; text-align:right; border-bottom:1px solid #f1f5f9;">{{ $confirmedAtLabel }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:10px 14px; font-size:13px; color:#64748b;">Estado de cobro a premiados</td>
                                    <td style="padding:10px 14px; font-size:13px; font-weight:700; color:{{ $paymentsActivated ? '#059669' : '#b45309' }}; text-align:right;">
                                        {{ $paymentsActivated ? 'Activado en el sistema' : 'Pendiente de activación' }}
                                    </td>
                                </tr>
                            </table>

                            @if($panelUrl !== '')
                                <div style="text-align:center; margin:8px 0 4px 0;">
                                    <a href="{{ $panelUrl }}" style="display:inline-block; background-color:#0f172a; color:#ffffff; text-decoration:none; font-size:13.5px; font-weight:700; padding:12px 24px; border-radius:999px;">
                                        Ver estado en Liquidación de Premios
                                    </a>
                                </div>
                            @endif
                        </td>
                    </tr>

                    <!-- Pie -->
                    <tr>
                        <td style="padding:16px 26px; background-color:#f8fafc; border-top:1px solid #e2e8f0; text-align:center; font-size:11.5px; color:#64748b; line-height:1.5;">
                            Documento generado automáticamente por el sistema oficial de PARTILOT.<br>
                            © {{ date('Y') }} PARTILOT · Gestión integral de participaciones de lotería
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
