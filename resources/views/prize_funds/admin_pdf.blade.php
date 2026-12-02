<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Informe Completo de Liquidación de Fondos — {{ $data['entity_name'] }}</title>
    <style>
        @page { margin: 12mm 10mm; }
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 9px; color: #111; line-height: 1.35; }
        h1 { font-size: 15px; margin: 0 0 2px; }
        h2 { font-size: 11px; margin: 12px 0 5px; border-bottom: 1px solid #333; padding-bottom: 2px; }
        .muted { color: #555; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        th, td { border: 1px solid #333; padding: 3px 5px; vertical-align: top; }
        th { background: #f2f2f2; text-align: left; font-size: 8.5px; }
        .num { text-align: right; white-space: nowrap; }
        .summary-box { background: #f3faf6; border: 1px solid #198754; padding: 8px; margin-bottom: 10px; }
    </style>
</head>
<body>
    <h1>Informe Completo de Liquidación y Trazabilidad de Fondos (SuperAdmin)</h1>
    <p class="muted">Generado por Partilot · {{ $generatedAt }}</p>

    <div class="summary-box">
        <strong>Entidad:</strong> {{ $data['entity_name'] }} ({{ $data['administration_name'] }}) ·
        <strong>Sorteo:</strong> {{ $data['lottery_name'] }} ({{ $data['draw_date_label'] }}) ·
        <strong>Caducidad (3 meses):</strong> {{ $data['expiry_date_label'] }}<br><br>
        <strong>Ingresado en Partilot:</strong> {{ number_format($data['initial_deposited_amount'], 2, ',', '.') }} € ·
        <strong>Transferencias ({{ $data['transfers_total_count'] }}):</strong> {{ number_format($data['transfers_committed_amount'], 2, ',', '.') }} € ·
        <strong>Códigos ({{ $data['codes_count'] }}):</strong> {{ number_format($data['codes_amount'], 2, ',', '.') }} € ·
        <strong>Donaciones ({{ $data['donations_count'] }}):</strong> {{ number_format($data['donations_amount'], 2, ',', '.') }} € ·
        <strong>Sobrante no cobrado:</strong> {{ number_format($data['remaining_unclaimed'], 2, ',', '.') }} €<br>
        <strong style="font-size: 11px; color: #0f5132;">TOTAL A DEVOLVER A LA ENTIDAD (Sobrante + Donaciones): {{ number_format($data['total_to_return_to_entity'], 2, ',', '.') }} €</strong>
    </div>

    <h2>1. Desglose de Solicitudes de Cobro por Transferencia ({{ $data['transfers_total_count'] }})</h2>
    <table>
        <thead>
            <tr>
                <th>#</th><th>Usuario / Email / NIF</th><th>IBAN</th><th class="num">Importe</th><th>Estado</th><th>Solicitado / Confirmado</th><th>IP / Origen</th><th>Participaciones</th>
            </tr>
        </thead>
        <tbody>
            @forelse($data['transfer_rows'] as $row)
                <tr>
                    <td>#{{ $row['id'] }}</td>
                    <td>{{ $row['user_name'] }} ({{ $row['user_email'] }} · {{ $row['nif'] }})</td>
                    <td>{{ $row['iban_masked'] }}</td>
                    <td class="num">{{ number_format($row['amount'], 2, ',', '.') }} €</td>
                    <td>{{ $row['status_label'] }}</td>
                    <td>{{ $row['requested_at'] }} / {{ $row['verified_at'] }}</td>
                    <td>{{ $row['ip_address'] }} ({{ $row['user_agent'] }})</td>
                    <td>{{ implode(', ', $row['participations']) }}</td>
                </tr>
            @empty
                <tr><td colspan="8" class="muted">Sin solicitudes de cobro por transferencia.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>2. Desglose de Códigos de Recarga Generados ({{ $data['codes_count'] }})</h2>
    <table>
        <thead>
            <tr>
                <th>#</th><th>Usuario / Email / NIF</th><th>Código</th><th class="num">Importe</th><th>Fecha y hora</th><th>IP / Origen</th><th>Participaciones</th>
            </tr>
        </thead>
        <tbody>
            @forelse($data['code_rows'] as $row)
                <tr>
                    <td>#{{ $row['id'] }}</td>
                    <td>{{ $row['user_name'] }} ({{ $row['user_email'] }} · {{ $row['nif'] }})</td>
                    <td>{{ $row['codigo_recarga'] }}</td>
                    <td class="num">{{ number_format($row['amount'], 2, ',', '.') }} €</td>
                    <td>{{ $row['when'] }}</td>
                    <td>{{ $row['ip_address'] }} ({{ $row['user_agent'] }})</td>
                    <td>{{ implode(', ', $row['participations']) }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="muted">Sin códigos de recarga generados.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>3. Desglose de Donaciones a la Entidad ({{ $data['donations_count'] }})</h2>
    <table>
        <thead>
            <tr>
                <th>#</th><th>Usuario / Email / NIF</th><th class="num">Importe donado</th><th>Certificado</th><th>Fecha y hora</th><th>IP / Origen</th><th>Participaciones</th>
            </tr>
        </thead>
        <tbody>
            @forelse($data['donation_rows'] as $row)
                <tr>
                    <td>#{{ $row['id'] }}</td>
                    <td>{{ $row['user_name'] }} ({{ $row['user_email'] }} · {{ $row['nif'] }})</td>
                    <td class="num">{{ number_format($row['amount'], 2, ',', '.') }} €</td>
                    <td>{{ $row['certificado_fiscal'] ? 'Sí' : 'No' }}</td>
                    <td>{{ $row['when'] }}</td>
                    <td>{{ $row['ip_address'] }} ({{ $row['user_agent'] }})</td>
                    <td>{{ implode(', ', $row['participations']) }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="muted">Sin donaciones registradas.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
