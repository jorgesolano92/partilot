<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Alerta de modificación en escrutinio - Partilot</title>
    <style>
        body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 640px; margin: 0 auto; padding: 20px; background-color: #f4f4f4; }
        .container { background-color: #fff; padding: 28px; border-radius: 10px; box-shadow: 0 2px 4px rgba(0,0,0,0.08); }
        .header { border-bottom: 2px solid #d97706; padding-bottom: 12px; margin-bottom: 18px; }
        .alert-box { background-color: #fffbeb; border-left: 4px solid #d97706; padding: 12px 16px; margin: 16px 0; border-radius: 4px; }
        table { width: 100%; border-collapse: collapse; margin: 16px 0; font-size: 14px; }
        th, td { border: 1px solid #e5e7eb; padding: 8px 10px; text-align: left; }
        th { background-color: #f9fafb; color: #374151; }
        .btn { display: inline-block; background-color: #111827; color: #fff !important; text-decoration: none; padding: 10px 18px; border-radius: 6px; font-weight: bold; margin-top: 10px; }
        .footer { text-align: center; margin-top: 22px; color: #6b7280; font-size: 12px; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1 style="margin: 0; font-size: 20px; color: #b45309;">Modificación manual de escrutinio por Administración</h1>
        </div>

        <div class="alert-box">
            <strong>Atención SuperAdmin:</strong> Una administración ha modificado un resultado en su borrador de escrutinio (antes de confirmar). Revisa si se trata de un error de los datos cargados desde SELAE/sistema para corregirlo al resto de administraciones antes de que confirmen.
        </div>

        <p><strong>Administración:</strong> {{ $auditLog->administration?->name ?? '—' }}</p>
        <p><strong>Usuario:</strong> {{ $auditLog->user?->name ?? '—' }} ({{ $auditLog->user?->email ?? '—' }})</p>
        <p><strong>Sorteo:</strong> {{ $auditLog->lottery?->name ?? '—' }} — {{ $auditLog->lottery?->description ?? '' }}</p>
        <p><strong>Entidad afectada:</strong> {{ $auditLog->entity?->name ?? '—' }}</p>
        <p><strong>Fecha/hora:</strong> {{ $auditLog->created_at?->format('d/m/Y H:i:s') ?? now()->format('d/m/Y H:i:s') }} (IP: {{ $auditLog->ip_address ?? '—' }})</p>

        @if(!empty($fieldChanges))
            <table>
                <thead>
                    <tr>
                        <th>Campo de resultado modificado</th>
                        <th>Valor en sistema</th>
                        <th>Valor modificado por la administración</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($fieldChanges as $chg)
                        <tr>
                            <td><strong>{{ $chg['label'] ?? $chg['field'] ?? 'Campo' }}</strong></td>
                            <td>{{ $chg['old'] ?? '—' }}</td>
                            <td><strong>{{ $chg['new'] ?? '—' }}</strong></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @else
            <table>
                <thead>
                    <tr>
                        <th>Campo</th>
                        <th>Valor anterior</th>
                        <th>Valor nuevo</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>Número premiado</td>
                        <td>{{ $auditLog->old_winning_number }}</td>
                        <td><strong>{{ $auditLog->new_winning_number }}</strong></td>
                    </tr>
                    <tr>
                        <td>Premio por décimo</td>
                        <td>{{ number_format((float) $auditLog->old_premio_por_decimo, 2, ',', '.') }} €</td>
                        <td><strong>{{ number_format((float) $auditLog->new_premio_por_decimo, 2, ',', '.') }} €</strong></td>
                    </tr>
                    <tr>
                        <td>Premio por participación</td>
                        <td>{{ number_format((float) $auditLog->old_premio_por_participacion, 2, ',', '.') }} €</td>
                        <td><strong>{{ number_format((float) $auditLog->new_premio_por_participacion, 2, ',', '.') }} €</strong></td>
                    </tr>
                    <tr>
                        <td>Premio total línea</td>
                        <td>{{ number_format((float) $auditLog->old_premio_total, 2, ',', '.') }} €</td>
                        <td><strong>{{ number_format((float) $auditLog->new_premio_total, 2, ',', '.') }} €</strong></td>
                    </tr>
                </tbody>
            </table>
        @endif

        @if(!empty($auditLog->reason))
            <p><strong>Motivo indicado por la administración:</strong><br>{{ $auditLog->reason }}</p>
        @endif

        @if(!empty($panelUrl))
            <p><a href="{{ $panelUrl }}" class="btn">Revisar resultados del sorteo en el panel</a></p>
        @endif

        <div class="footer">
            Aviso automático de auditoría · Partilot Panel
        </div>
    </div>
</body>
</html>
