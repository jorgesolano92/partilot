@php
    $donation->loadMissing([
        'user',
        'entity.administration',
        'targetAdministration',
        'items.participation.set.reserve.lottery',
    ]);

    $donAmount = round((float) ($donation->importe_donacion ?? 0), 2);
    $codeAmount = round((float) ($donation->importe_codigo ?? 0), 2);
    $totalAmount = round($donAmount + $codeAmount, 2);

    $isMixed = $donAmount > 0 && $codeAmount > 0;
    $isOnlyCode = $codeAmount > 0 && $donAmount <= 0;

    if ($isMixed) {
        $docTitle = 'Justificante de donaci&oacute;n y c&oacute;digo de recarga';
        $modalityLabel = 'Mixta (Donaci&oacute;n + C&oacute;digo de recarga)';
        $opPrefix = 'D-#';
    } elseif ($isOnlyCode) {
        $docTitle = 'Justificante de c&oacute;digo de recarga';
        $modalityLabel = 'C&oacute;digo de recarga &iacute;ntegro';
        $opPrefix = 'C-#';
    } else {
        $docTitle = 'Justificante de donaci&oacute;n de premio';
        $modalityLabel = 'Donaci&oacute;n &iacute;ntegra a entidad';
        $opPrefix = 'D-#';
    }

    $operationCode = $opPrefix . str_pad((string) $donation->id, 6, '0', STR_PAD_LEFT);
    $controlRef = $opPrefix . $donation->id . ' · ' . strtoupper(substr(hash('sha256', 'partilot-don-' . $donation->id . '-' . ($donation->donated_at?->timestamp ?? $donation->created_at?->timestamp ?? 0)), 0, 8));

    $registeredAt = ($donation->donated_at ?? $donation->created_at ?? now())
        ->copy()
        ->timezone('Europe/Madrid')
        ->format('d/m/Y H:i');

    $isAnonymous = ! (bool) ($donation->certificado_fiscal ?? false) && trim((string) ($donation->nif ?? '')) === '';
    $holderName = trim((string) (($donation->nombre ?? '') . ' ' . ($donation->apellidos ?? '')));
    if ($holderName === '') {
        $holderName = trim((string) ($donation->user?->name ?? 'Usuario'));
    }

    $nifRaw = strtoupper(trim((string) ($donation->nif ?? '')));
    $nifMasked = $nifRaw !== ''
        ? (strlen($nifRaw) > 4 ? str_repeat('*', max(0, strlen($nifRaw) - 4)) . substr($nifRaw, -4) : $nifRaw)
        : null;

    $entityName = $donation->entity?->name ?? 'Entidad';
    $targetAdmin = $donation->targetAdministration ?? $donation->entity?->administration;
    $adminName = $targetAdmin?->name ?? 'Administraci&oacute;n de loter&iacute;a';
    $adminWeb = trim((string) ($targetAdmin?->web ?? ''));

    $items = $donation->items ?? collect();
    $itemCount = $items->count();
    $apiController = app(\App\Http\Controllers\ApiController::class);
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ strip_tags(html_entity_decode($docTitle)) }} - PARTILOT</title>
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
                                        <div style="font-size:17px; font-weight:700; color:#0f172a; margin:0 0 3px 0;">
                                            {!! $docTitle !!}
                                        </div>
                                        <div style="font-size:12px; color:#64748b; margin:0;">
                                            Comprobante oficial de operaci&oacute;n registrada
                                        </div>
                                    </td>
                                    <td align="right" valign="middle">
                                        <span style="display:inline-block; background-color:#ecfdf5; border:1px solid #a7f3d0; color:#065f46; font-size:11px; font-weight:700; padding:5px 10px; border-radius:999px; white-space:nowrap;">
                                            Confirmada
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
                                Hola <strong>{{ $holderName }}</strong>,
                            </p>

                            <div style="margin:0 0 20px 0; padding:14px 16px; background-color:#ecfdf5; border:1px solid #a7f3d0; border-radius:10px; font-size:13.5px; line-height:1.55; color:#065f46;">
                                @if($isMixed)
                                    Tu gesti&oacute;n mixta se ha <strong>registrado correctamente</strong>: hemos destinado <strong>{{ number_format($donAmount, 2, ',', '.') }} €</strong> como donaci&oacute;n a <strong>{{ $entityName }}</strong> y generado tu c&oacute;digo de recarga por <strong>{{ number_format($codeAmount, 2, ',', '.') }} €</strong>.
                                @elseif($isOnlyCode)
                                    Tu c&oacute;digo de recarga por importe de <strong>{{ number_format($codeAmount, 2, ',', '.') }} €</strong> se ha <strong>generado y registrado correctamente</strong>.
                                @else
                                    Tu donaci&oacute;n de <strong>{{ number_format($donAmount, 2, ',', '.') }} €</strong> a favor de <strong>{{ $entityName }}</strong> se ha <strong>registrado correctamente</strong>. &iexcl;Gracias por tu colaboraci&oacute;n!
                                @endif
                            </div>

                            <!-- Importe destacado + N.º de operación -->
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#0f172a; border-radius:10px; margin-bottom:20px;">
                                <tr>
                                    <td style="padding:18px 20px;" valign="middle">
                                        <div style="font-size:11px; text-transform:uppercase; letter-spacing:0.8px; color:#94a3b8; margin-bottom:4px;">
                                            Importe total gestionado
                                        </div>
                                        <div style="font-size:26px; font-weight:800; color:#eab308; line-height:1.1;">
                                            {{ number_format($totalAmount, 2, ',', '.') }} €
                                        </div>
                                        @if($isMixed)
                                            <div style="font-size:11.5px; color:#cbd5e1; margin-top:6px;">
                                                Donaci&oacute;n: <strong>{{ number_format($donAmount, 2, ',', '.') }} €</strong> &middot; C&oacute;digo: <strong>{{ number_format($codeAmount, 2, ',', '.') }} €</strong>
                                            </div>
                                        @endif
                                    </td>
                                    <td style="padding:18px 20px; text-align:right;" valign="middle">
                                        <div style="font-size:11px; text-transform:uppercase; letter-spacing:0.8px; color:#94a3b8; margin-bottom:4px;">
                                            N.&ordm; de operaci&oacute;n
                                        </div>
                                        <div style="font-size:15px; font-weight:700; color:#ffffff; font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;">
                                            {{ $operationCode }}
                                        </div>
                                    </td>
                                </tr>
                            </table>

                            @if($codeAmount > 0 && !empty($donation->codigo_recarga))
                            <!-- Tarjeta del código de recarga -->
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#fffbeb; border:1px solid #fde68a; border-radius:10px; margin-bottom:20px;">
                                <tr>
                                    <td style="padding:16px 18px;">
                                        <div style="font-size:11.5px; font-weight:700; text-transform:uppercase; letter-spacing:0.6px; color:#92400e; margin-bottom:8px;">
                                            Tu c&oacute;digo de recarga
                                        </div>
                                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                                            <tr>
                                                <td valign="middle">
                                                    <div style="display:inline-block; background-color:#ffffff; border:1.5px dashed #d97706; border-radius:8px; padding:10px 16px; font-size:20px; font-weight:800; letter-spacing:1.5px; color:#0f172a; font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;">
                                                        {{ $donation->codigo_recarga }}
                                                    </div>
                                                </td>
                                                <td align="right" valign="middle">
                                                    <div style="font-size:12px; color:#78350f;">Valor del c&oacute;digo</div>
                                                    <div style="font-size:18px; font-weight:800; color:#92400e;">{{ number_format($codeAmount, 2, ',', '.') }} €</div>
                                                </td>
                                            </tr>
                                        </table>
                                        <div style="margin-top:10px; font-size:12.5px; line-height:1.5; color:#78350f;">
                                            Canjeable en <strong>{{ $adminName }}</strong>
                                            @if($adminWeb !== '')
                                                &middot; <a href="{{ $adminWeb }}" target="_blank" rel="noopener" style="color:#b45309; font-weight:700; text-decoration:underline;">{{ $adminWeb }}</a>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            </table>
                            @endif

                            <!-- Datos del justificante -->
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e2e8f0; border-radius:10px; overflow:hidden; margin-bottom:20px;">
                                <tr>
                                    <td colspan="2" style="background-color:#f8fafc; padding:10px 14px; font-size:12px; font-weight:700; text-transform:uppercase; letter-spacing:0.6px; color:#475569; border-bottom:1px solid #e2e8f0;">
                                        Datos del justificante
                                    </td>
                                </tr>
                                <tr>
                                    <td style="padding:10px 14px; font-size:13px; color:#64748b; border-bottom:1px solid #f1f5f9;">C&oacute;digo de control</td>
                                    <td style="padding:10px 14px; font-size:13px; font-weight:700; color:#0f172a; text-align:right; border-bottom:1px solid #f1f5f9; font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;">{{ $controlRef }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:10px 14px; font-size:13px; color:#64748b; border-bottom:1px solid #f1f5f9;">Modalidad</td>
                                    <td style="padding:10px 14px; font-size:13px; font-weight:600; color:#0f172a; text-align:right; border-bottom:1px solid #f1f5f9;">{!! $modalityLabel !!}</td>
                                </tr>
                                @if($donAmount > 0)
                                <tr>
                                    <td style="padding:10px 14px; font-size:13px; color:#64748b; border-bottom:1px solid #f1f5f9;">Entidad beneficiaria</td>
                                    <td style="padding:10px 14px; font-size:13px; font-weight:700; color:#0f172a; text-align:right; border-bottom:1px solid #f1f5f9;">{{ $entityName }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:10px 14px; font-size:13px; color:#64748b; border-bottom:1px solid #f1f5f9;">Tipo de donaci&oacute;n</td>
                                    <td style="padding:10px 14px; font-size:13px; font-weight:600; color:#0f172a; text-align:right; border-bottom:1px solid #f1f5f9;">
                                        {{ $isAnonymous ? 'Anónima (sin certificado fiscal)' : 'Nominal (certificado fiscal)' }}
                                    </td>
                                </tr>
                                @endif
                                @if($nifMasked)
                                <tr>
                                    <td style="padding:10px 14px; font-size:13px; color:#64748b; border-bottom:1px solid #f1f5f9;">NIF / Documento</td>
                                    <td style="padding:10px 14px; font-size:13px; font-weight:600; color:#0f172a; text-align:right; border-bottom:1px solid #f1f5f9;">{{ $nifMasked }}</td>
                                </tr>
                                @endif
                                <tr>
                                    <td style="padding:10px 14px; font-size:13px; color:#64748b; border-bottom:1px solid #f1f5f9;">Fecha y hora de registro</td>
                                    <td style="padding:10px 14px; font-size:13px; font-weight:600; color:#0f172a; text-align:right; border-bottom:1px solid #f1f5f9;">{{ $registeredAt }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:10px 14px; font-size:13px; color:#64748b;">Estado de la operaci&oacute;n</td>
                                    <td style="padding:10px 14px; font-size:13px; font-weight:700; color:#065f46; text-align:right;">Confirmada &middot; Operaci&oacute;n irreversible</td>
                                </tr>
                            </table>

                            <!-- Detalle de participaciones incluidas -->
                            @if($itemCount > 0)
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e2e8f0; border-radius:10px; overflow:hidden; margin-bottom:20px;">
                                <tr>
                                    <td colspan="4" style="background-color:#f8fafc; padding:10px 14px; font-size:12px; font-weight:700; text-transform:uppercase; letter-spacing:0.6px; color:#475569; border-bottom:1px solid #e2e8f0;">
                                        Participaciones incluidas ({{ $itemCount }})
                                    </td>
                                </tr>
                                <tr style="background-color:#f8fafc;">
                                    <td style="padding:8px 12px; font-size:11.5px; font-weight:700; color:#64748b; border-bottom:1px solid #e2e8f0;">Participaci&oacute;n</td>
                                    <td style="padding:8px 12px; font-size:11.5px; font-weight:700; color:#64748b; border-bottom:1px solid #e2e8f0;">Entidad</td>
                                    <td style="padding:8px 12px; font-size:11.5px; font-weight:700; color:#64748b; border-bottom:1px solid #e2e8f0;">Sorteo</td>
                                    <td style="padding:8px 12px; font-size:11.5px; font-weight:700; color:#64748b; text-align:right; border-bottom:1px solid #e2e8f0;">Premio</td>
                                </tr>
                                @foreach($items as $item)
                                    @php
                                        $p = $item->participation;
                                        $pCode = $p?->participation_code ?: ('#' . ($p?->id ?? $item->participation_id));
                                        $lotName = $p?->set?->reserve?->lottery?->name ?? '—';
                                        $amt = $item->amount ?? $item->importe ?? null;
                                        if ($amt === null && $p && $p->set) {
                                            try {
                                                $ref = $p->set->referenceForParticipationNumber((int) $p->participation_number) ?? '';
                                                if ($ref !== '') {
                                                    $pInfo = $apiController->getPrizeInfoForReference($ref);
                                                    $amt = $pInfo['prize_amount'] ?? null;
                                                }
                                            } catch (\Throwable $e) {
                                                $amt = null;
                                            }
                                        }
                                        $amtLabel = $amt !== null ? number_format((float) $amt, 2, ',', '.') . ' €' : '—';
                                    @endphp
                                    <tr>
                                        <td style="padding:9px 12px; font-size:12.5px; font-weight:700; color:#0f172a; border-bottom:1px solid #f1f5f9; font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;">{{ $pCode }}</td>
                                        <td style="padding:9px 12px; font-size:12.5px; color:#334155; border-bottom:1px solid #f1f5f9;">{{ $entityName }}</td>
                                        <td style="padding:9px 12px; font-size:12.5px; color:#64748b; border-bottom:1px solid #f1f5f9;">{{ $lotName }}</td>
                                        <td style="padding:9px 12px; font-size:12.5px; font-weight:700; color:#0f172a; text-align:right; border-bottom:1px solid #f1f5f9;">{{ $amtLabel }}</td>
                                    </tr>
                                @endforeach
                            </table>
                            @endif

                            <!-- Nota de seguridad -->
                            <div style="background-color:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:14px 16px; font-size:12.5px; line-height:1.55; color:#475569;">
                                <strong>Nota importante:</strong> Conserva este correo como justificante de tu operaci&oacute;n. @if($codeAmount > 0) Tu c&oacute;digo de recarga es personal e intransferible: no lo compartas con terceros. @endif Si no reconoces esta operaci&oacute;n, contacta de inmediato con soporte de Partilot.
                            </div>
                        </td>
                    </tr>

                    <!-- Pie -->
                    <tr>
                        <td style="background-color:#f8fafc; border-top:1px solid #e2e8f0; padding:16px 26px; text-align:center;">
                            <div style="font-size:11.5px; color:#64748b; line-height:1.5;">
                                Este es un correo autom&aacute;tico emitido por <strong>PARTILOT</strong>. Por favor, no respondas a este mensaje.<br>
                                &copy; {{ date('Y') }} PARTILOT &middot; Todos los derechos reservados.
                            </div>
                        </td>
                    </tr>

                </table>
            </td>
        </tr>
    </table>
</body>
</html>
