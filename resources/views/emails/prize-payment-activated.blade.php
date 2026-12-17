@php
    $userName = trim((string) (($user->name ?? '') . ' ' . ($user->last_name ?? '')));
    if ($userName === '') {
        $userName = 'usuario';
    }
    $entityName = $entity->name ?? 'Entidad';
    $lotteryName = $lottery->name ?? 'Sorteo';
    $drawDateLabel = $lottery->draw_date
        ? \Carbon\Carbon::parse($lottery->draw_date)->format('d/m/Y')
        : '—';
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cobro de premio disponible - PARTILOT</title>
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
                                            ¡Tu premio ya está disponible!
                                        </div>
                                        <div style="font-size:12px; color:#64748b; margin:0;">
                                            Aviso oficial de activación de cobro
                                        </div>
                                    </td>
                                    <td align="right" valign="middle">
                                        <span style="display:inline-block; background-color:#ecfdf5; border:1px solid #a7f3d0; color:#065f46; font-size:11px; font-weight:700; padding:5px 10px; border-radius:999px;">
                                            Cobro disponible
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
                                Hola <strong>{{ $userName }}</strong>,
                            </p>

                            <div style="margin:0 0 20px 0; padding:14px 16px; background-color:#ecfdf5; border:1px solid #a7f3d0; border-radius:10px; font-size:14px; line-height:1.55; color:#065f46;">
                                <strong>¡Enhorabuena!</strong> {{ $bodyMessage }}
                            </div>

                            <!-- Resumen del sorteo -->
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e2e8f0; border-radius:10px; overflow:hidden; margin-bottom:22px;">
                                <tr>
                                    <td colspan="2" style="background-color:#f8fafc; padding:10px 14px; font-size:12px; font-weight:700; text-transform:uppercase; letter-spacing:0.6px; color:#475569; border-bottom:1px solid #e2e8f0;">
                                        Datos de tu participación premiada
                                    </td>
                                </tr>
                                <tr>
                                    <td style="padding:10px 14px; font-size:13px; color:#64748b; border-bottom:1px solid #f1f5f9;">Entidad</td>
                                    <td style="padding:10px 14px; font-size:13px; font-weight:700; color:#0f172a; text-align:right; border-bottom:1px solid #f1f5f9;">{{ $entityName }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:10px 14px; font-size:13px; color:#64748b; border-bottom:1px solid #f1f5f9;">Sorteo</td>
                                    <td style="padding:10px 14px; font-size:13px; font-weight:600; color:#0f172a; text-align:right; border-bottom:1px solid #f1f5f9;">{{ $lotteryName }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:10px 14px; font-size:13px; color:#64748b;">Fecha del sorteo</td>
                                    <td style="padding:10px 14px; font-size:13px; font-weight:600; color:#0f172a; text-align:right;">{{ $drawDateLabel }}</td>
                                </tr>
                            </table>

                            <!-- Pasos en la app -->
                            <div style="background-color:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:16px 18px;">
                                <div style="font-size:13px; font-weight:700; color:#0f172a; margin-bottom:8px;">
                                    ¿Cómo gestionar tu premio?
                                </div>
                                <ol style="margin:0; padding-left:18px; font-size:13.5px; line-height:1.65; color:#334155;">
                                    <li>Abre la app <strong>PARTILOT</strong> y entra en <strong>Cartera &rarr; Cobrar / Gestionar</strong>.</li>
                                    <li>Selecciona tus participaciones premiadas.</li>
                                    <li>Elige si deseas <strong>cobrar por transferencia bancaria</strong>, <strong>donar</strong> a una entidad o <strong>generar un código de recarga</strong>.</li>
                                </ol>
                            </div>
                        </td>
                    </tr>

                    <!-- Pie -->
                    <tr>
                        <td style="padding:16px 26px; background-color:#f8fafc; border-top:1px solid #e2e8f0; text-align:center; font-size:11.5px; color:#64748b; line-height:1.5;">
                            Este mensaje ha sido enviado automáticamente por PARTILOT. Por favor, no respondas a este correo.<br>
                            © {{ date('Y') }} PARTILOT · Gestión integral de participaciones de lotería
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
