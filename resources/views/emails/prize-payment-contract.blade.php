@php
    $entityName = $setting->entity->name ?? 'Entidad';
    $lotteryName = $setting->lottery->name ?? 'Sorteo';
    $drawDateLabel = $setting->lottery?->draw_date
        ? \Carbon\Carbon::parse($setting->lottery->draw_date)->format('d/m/Y')
        : '—';
    $requiredAmount = (float) ($setting->funds_required_amount ?? 0);
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Firma de Contrato de Cobro de Premios - PARTILOT</title>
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
                                            Firma de Contrato de Premios
                                        </div>
                                        <div style="font-size:12px; color:#64748b; margin:0;">
                                            Paso previo obligatorio antes de realizar el ingreso de fondos
                                        </div>
                                    </td>
                                    <td align="right" valign="middle">
                                        <span style="display:inline-block; background-color:#fffbeb; border:1px solid #fde68a; color:#92400e; font-size:11px; font-weight:700; padding:5px 10px; border-radius:999px;">
                                            Firma pendiente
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
                                Hola <strong>{{ $entityName }}</strong>,
                            </p>
                            <p style="margin:0 0 18px 0; font-size:14.5px; line-height:1.6; color:#334155;">
                                Para poder gestionar y activar el pago de los premios del sorteo <strong>{{ $lotteryName }}</strong> a través de <strong>PARTILOT</strong>, es imprescindible que firmes primero el contrato específico de cobro de premios.
                            </p>

                            <div style="margin:0 0 20px 0; padding:14px 16px; background-color:#fffbeb; border:1px solid #fde68a; border-radius:10px; font-size:13.5px; line-height:1.55; color:#92400e;">
                                <strong>Orden del proceso:</strong><br>
                                <strong>1.</strong> Revisa y firma este contrato específico desde el botón inferior.<br>
                                <strong>2.</strong> Realiza la transferencia de fondos a PARTILOT siguiendo las instrucciones del correo de escrutinio.
                            </div>

                            <!-- Resumen -->
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e2e8f0; border-radius:10px; overflow:hidden; margin-bottom:22px;">
                                <tr>
                                    <td colspan="2" style="background-color:#f8fafc; padding:10px 14px; font-size:12px; font-weight:700; text-transform:uppercase; letter-spacing:0.6px; color:#475569; border-bottom:1px solid #e2e8f0;">
                                        Datos del contrato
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
                                @if($requiredAmount > 0)
                                    <tr>
                                        <td style="padding:10px 14px; font-size:13px; color:#64748b;">Importe de premios a gestionar</td>
                                        <td style="padding:10px 14px; font-size:14px; font-weight:800; color:#0f172a; text-align:right;">{{ number_format($requiredAmount, 2, ',', '.') }} €</td>
                                    </tr>
                                @endif
                            </table>

                            <div style="text-align:center; margin:10px 0 18px 0;">
                                <a href="{{ $signUrl }}" style="display:inline-block; background-color:#e78307; color:#111827; text-decoration:none; font-size:14px; font-weight:700; padding:13px 28px; border-radius:999px;">
                                    Revisar y firmar contrato
                                </a>
                            </div>

                            <p style="margin:0; font-size:12px; color:#64748b; line-height:1.5; word-break:break-all;">
                                Si el botón no funciona, copia y pega este enlace en tu navegador:<br>
                                <a href="{{ $signUrl }}" style="color:#0f172a;">{{ $signUrl }}</a>
                            </p>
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
