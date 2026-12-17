@php
    $fmtMoney = fn ($n) => number_format((float) $n, 2, ',', '.') . ' €';
    $entityName = $entity->name ?? 'Entidad';
    $adminName = $administration?->name ?? 'Administración de Lotería';
    $lotteryName = $lottery->name ?? 'Sorteo';
    $drawDateLabel = $lottery->draw_date
        ? \Carbon\Carbon::parse($lottery->draw_date)->format('d/m/Y')
        : '—';
    $scrutinyCode = 'ESC-' . str_pad((string) $scrutiny->id, 4, '0', STR_PAD_LEFT);
    $totalScrutiny = round((float) ($breakdown['total_scrutiny_prize'] ?? 0), 2);
    $totalPartilot = round((float) ($breakdown['total_partilot_required'] ?? 0), 2);
    $lines = $breakdown['lines'] ?? [];

    $ibanRaw = strtoupper(preg_replace('/\s+/', '', (string) ($partilotBank['iban'] ?? '')));
    $ibanFormatted = $ibanRaw !== '' ? trim(chunk_split($ibanRaw, 4, ' ')) : 'Consultar con PARTILOT';
    $holderName = $partilotBank['holder'] ?? 'PARTILOT S.L.';
    $holderNif = $partilotBank['nif_cif'] ?? '';

    $scenarioTitle = match ($scenarioCode) {
        'presencial_only' => 'Pago presencial gestionado por la Entidad',
        'presencial_with_digital' => 'Pago mixto: Físicas presencial · Digitales vía PARTILOT',
        'online_partilot' => 'Pago completo vía PARTILOT (Físicas + Digitales)',
        'online_entity' => 'Pago online gestionado por la Entidad',
        default => 'Resultado de escrutinio',
    };
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Resultado de Escrutinio y Gestión de Premios - PARTILOT</title>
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
                                            Premios tras Escrutinio
                                        </div>
                                        <div style="font-size:12px; color:#64748b; margin:0;">
                                            {{ $scenarioTitle }}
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
                                Ya se ha publicado el escrutinio oficial del sorteo <strong>{{ $lotteryName }}</strong> para <strong>{{ $entityName }}</strong>. A continuación te resumimos el importe total que debes recibir de la Administración de Lotería <strong>{{ $adminName }}</strong> y el procedimiento de pago según la modalidad que seleccionaste al cerrar la devolución:
                            </p>

                            <!-- Tarjeta de Datos -->
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #dce3ec; border-radius:8px; overflow:hidden; margin-bottom:18px;">
                                <tr>
                                    <td colspan="2" style="background-color:#f8fafc; border-bottom:1px solid #dce3ec; padding:9px 14px; font-size:12.5px; font-weight:700; color:#0f172a;">
                                        Resumen del sorteo ({{ $scrutinyCode }})
                                    </td>
                                </tr>
                                <tr>
                                    <td width="42%" style="padding:8px 14px; font-size:12.5px; color:#64748b; border-bottom:1px solid #f1f5f9;">Entidad</td>
                                    <td style="padding:8px 14px; font-size:12.5px; font-weight:600; color:#0f172a; border-bottom:1px solid #f1f5f9;">{{ $entityName }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:8px 14px; font-size:12.5px; color:#64748b; border-bottom:1px solid #f1f5f9;">Administración pagadora</td>
                                    <td style="padding:8px 14px; font-size:12.5px; font-weight:600; color:#0f172a; border-bottom:1px solid #f1f5f9;">{{ $adminName }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:8px 14px; font-size:12.5px; color:#64748b; border-bottom:1px solid #f1f5f9;">Sorteo</td>
                                    <td style="padding:8px 14px; font-size:12.5px; font-weight:600; color:#0f172a; border-bottom:1px solid #f1f5f9;">{{ $lotteryName }} ({{ $drawDateLabel }})</td>
                                </tr>
                                <tr>
                                    <td style="padding:8px 14px; font-size:12.5px; color:#64748b;">Modalidad de pago definida</td>
                                    <td style="padding:8px 14px; font-size:12.5px; font-weight:600; color:#0f172a;">{{ $scenarioTitle }}</td>
                                </tr>
                            </table>

                            <!-- KPIs -->
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:20px;">
                                <tr>
                                    <td width="49%" valign="top" style="background-color:#ecfdf5; border:1px solid #a7f3d0; border-radius:8px; padding:12px 14px;">
                                        <div style="font-size:11px; text-transform:uppercase; letter-spacing:0.4px; color:#047857; font-weight:700; margin-bottom:4px;">
                                            A cobrar de la Administración
                                        </div>
                                        <div style="font-size:20px; font-weight:800; color:#065f46; line-height:1.1;">
                                            {{ $fmtMoney($totalScrutiny) }}
                                        </div>
                                    </td>
                                    <td width="2%"></td>
                                    <td width="49%" valign="top" style="background-color:{{ $totalPartilot > 0 ? '#fff7ed' : '#f8fafc' }}; border:1px solid {{ $totalPartilot > 0 ? '#fed7aa' : '#e2e8f0' }}; border-radius:8px; padding:12px 14px;">
                                        <div style="font-size:11px; text-transform:uppercase; letter-spacing:0.4px; color:{{ $totalPartilot > 0 ? '#c2410c' : '#64748b' }}; font-weight:700; margin-bottom:4px;">
                                            A ingresar en PARTILOT
                                        </div>
                                        <div style="font-size:20px; font-weight:800; color:{{ $totalPartilot > 0 ? '#9a3412' : '#0f172a' }}; line-height:1.1;">
                                            {{ $fmtMoney($totalPartilot) }}
                                        </div>
                                    </td>
                                </tr>
                            </table>

                            <!-- Bloque específico por escenario -->
                            @if(in_array($scenarioCode, ['presencial_with_digital', 'online_partilot'], true) && $totalPartilot > 0)
                                @if($setting->contract_status === \App\Models\EntityLotteryPrizeSetting::CONTRACT_PENDING)
                                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#eff6ff; border:1px solid #bfdbfe; border-radius:8px; margin-bottom:14px;">
                                        <tr>
                                            <td style="padding:12px 16px; font-size:12.5px; color:#1e3a8a; line-height:1.5;">
                                                <strong>Paso 1 · Firma del contrato (obligatorio antes del ingreso):</strong> Acabamos de enviarte un correo aparte con el enlace para firmar el contrato específico de cobro de premios de este sorteo. <strong>Fírmalo primero</strong> y realiza después la transferencia indicada a continuación.
                                            </td>
                                        </tr>
                                    </table>
                                @endif
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#fffbeb; border:1px solid #fde68a; border-radius:8px; margin-bottom:20px;">
                                    <tr>
                                        <td style="padding:14px 16px;">
                                            <div style="font-size:13px; font-weight:700; color:#92400e; margin-bottom:6px;">
                                                {{ $setting->contract_status === \App\Models\EntityLotteryPrizeSetting::CONTRACT_PENDING ? 'Paso 2 · Instrucciones de ingreso para activar el pago en PARTILOT' : 'Instrucciones de ingreso para activar el pago en PARTILOT' }}
                                            </div>
                                            <p style="margin:0 0 10px 0; font-size:12.5px; color:#78350f; line-height:1.5;">
                                                @if($scenarioCode === 'presencial_with_digital')
                                                    Las participaciones físicas se abonan de forma presencial por tu Entidad, pero las <strong>participaciones digitales vendidas</strong> se gestionan a través de PARTILOT. Realiza la transferencia por el importe exacto indicado para que podamos activar el cobro a los premiados:
                                                @else
                                                    Has seleccionado gestionar el pago completo (participaciones físicas y digitales vendidas) a través de PARTILOT. Realiza la transferencia por el importe exacto indicado para que podamos activar el cobro a los premiados:
                                                @endif
                                            </p>
                                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#ffffff; border:1px solid #fcd34d; border-radius:6px;">
                                                <tr>
                                                    <td width="35%" style="padding:7px 12px; font-size:12px; color:#64748b; border-bottom:1px solid #fef3c7;">Titular</td>
                                                    <td style="padding:7px 12px; font-size:12px; font-weight:700; color:#0f172a; border-bottom:1px solid #fef3c7;">
                                                        {{ $holderName }}@if($holderNif !== '') ({{ $holderNif }})@endif
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td style="padding:7px 12px; font-size:12px; color:#64748b; border-bottom:1px solid #fef3c7;">IBAN de ingreso</td>
                                                    <td style="padding:7px 12px; font-size:12.5px; font-weight:800; color:#0f172a; font-family:monospace; border-bottom:1px solid #fef3c7;">{{ $ibanFormatted }}</td>
                                                </tr>
                                                <tr>
                                                    <td style="padding:7px 12px; font-size:12px; color:#64748b; border-bottom:1px solid #fef3c7;">Importe exacto</td>
                                                    <td style="padding:7px 12px; font-size:13px; font-weight:800; color:#9a3412; border-bottom:1px solid #fef3c7;">{{ $fmtMoney($totalPartilot) }}</td>
                                                </tr>
                                                <tr>
                                                    <td style="padding:7px 12px; font-size:12px; color:#64748b;">Concepto obligatorio</td>
                                                    <td style="padding:7px 12px; font-size:12.5px; font-weight:800; color:#0f172a; font-family:monospace;">{{ $depositConcept }}</td>
                                                </tr>
                                            </table>
                                        </td>
                                    </tr>
                                </table>
                            @elseif($scenarioCode === 'presencial_only')
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#f8fafc; border:1px solid #dce3ec; border-radius:8px; margin-bottom:20px;">
                                    <tr>
                                        <td style="padding:14px 16px;">
                                            <div style="font-size:13px; font-weight:700; color:#0f172a; margin-bottom:6px;">
                                                Pago presencial sin ingreso a PARTILOT
                                            </div>
                                            <p style="margin:0; font-size:12.5px; color:#334155; line-height:1.5;">
                                                Al no existir participaciones digitales vendidas y haber elegido pago presencial, <strong>no debes realizar ningún ingreso a PARTILOT</strong>. Los usuarios que consulten sus participaciones en la App verán el aviso de premio junto con la información presencial configurada por tu Entidad.
                                            </p>
                                        </td>
                                    </tr>
                                </table>
                            @endif

                            <!-- Desglose por sets premiados -->
                            @if(! empty($lines))
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #dce3ec; border-radius:8px; overflow:hidden; margin-bottom:20px;">
                                    <tr>
                                        <td colspan="4" style="background-color:#f8fafc; border-bottom:1px solid #dce3ec; padding:9px 14px; font-size:12.5px; font-weight:700; color:#0f172a;">
                                            Desglose de premios por set
                                        </td>
                                    </tr>
                                    <tr style="background-color:#f1f5f9;">
                                        <th align="left" style="padding:8px 10px; font-size:11px; color:#475569; border-bottom:1px solid #e2e8f0;">Set / Tipo</th>
                                        <th align="center" style="padding:8px 10px; font-size:11px; color:#475569; border-bottom:1px solid #e2e8f0;">Número</th>
                                        <th align="right" style="padding:8px 10px; font-size:11px; color:#475569; border-bottom:1px solid #e2e8f0;">Part.</th>
                                        <th align="right" style="padding:8px 10px; font-size:11px; color:#475569; border-bottom:1px solid #e2e8f0;">Subtotal</th>
                                    </tr>
                                    @foreach($lines as $line)
                                        <tr>
                                            <td style="padding:8px 10px; font-size:12px; color:#0f172a; border-bottom:1px solid #f1f5f9;">
                                                <strong>{{ $line['set_name'] }}</strong>
                                                <span style="font-size:11px; color:#64748b;">({{ $line['type_label'] }})</span>
                                            </td>
                                            <td align="center" style="padding:8px 10px; font-size:12px; font-weight:700; color:#0f172a; border-bottom:1px solid #f1f5f9;">
                                                {{ $line['winning_number'] }}
                                            </td>
                                            <td align="right" style="padding:8px 10px; font-size:12px; color:#334155; border-bottom:1px solid #f1f5f9;">
                                                {{ $line['participations'] }}
                                            </td>
                                            <td align="right" style="padding:8px 10px; font-size:12.5px; font-weight:700; color:#065f46; border-bottom:1px solid #f1f5f9;">
                                                {{ $fmtMoney($line['subtotal']) }}
                                            </td>
                                        </tr>
                                    @endforeach
                                </table>
                            @endif

                            @if($panelUrl !== '')
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; margin-bottom:22px;">
                                    <tr>
                                        <td style="padding:16px 18px; text-align:center;">
                                            <p style="margin:0 0 12px 0; font-size:13px; color:#334155; line-height:1.5;">
                                                Puedes seguir el estado de tus fondos y pagos en cualquier momento desde tu panel de Entidad:
                                            </p>
                                            <a href="{{ $panelUrl }}" target="_blank" style="display:inline-block; background-color:#0f172a; color:#ffffff; text-decoration:none; font-size:13px; font-weight:700; padding:11px 22px; border-radius:7px; border-bottom:3px solid #eab308;">
                                                Acceder a Liquidación de Premios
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
