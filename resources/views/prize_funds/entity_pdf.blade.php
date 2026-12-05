<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Resumen de Liquidación de Premios — {{ $summary['entity_name'] }}</title>
    <style>
        @page { margin: 18mm 15mm; }
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 11px; color: #111; line-height: 1.5; }
        h1 { font-size: 17px; margin: 0 0 4px; }
        .muted { color: #555; font-size: 10px; }
        table { width: 100%; border-collapse: collapse; margin: 16px 0; }
        th, td { border: 1px solid #333; padding: 8px 10px; }
        th { background: #f2f2f2; text-align: left; }
        .num { text-align: right; white-space: nowrap; }
        .total-row td { background: #f0fdf4; font-weight: bold; font-size: 13px; color: #0f5132; }
        .footer { margin-top: 24px; font-size: 9px; color: #666; }
    </style>
</head>
<body>
    <h1>Resumen de Liquidación de Premios</h1>
    <p class="muted">Documento emitido por Partilot · {{ $generatedAt }}</p>

    <p>
        <strong>Entidad:</strong> {{ $summary['entity_name'] }}<br>
        <strong>Sorteo:</strong> {{ $summary['lottery_name'] }} ({{ $summary['draw_date_label'] }})<br>
        <strong>Modalidad:</strong> {{ $summary['mode_label'] }}<br>
        <strong>Estado actual:</strong> {{ $summary['lifecycle_label'] ?? '—' }}<br>
        <strong>Fecha límite oficial de cobro (3 meses):</strong> {{ $summary['expiry_date_label'] }}
    </p>

    <table>
        <thead>
            <tr>
                <th>Concepto</th>
                <th class="num">Importe</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>Importe ingresado en Partilot para pago de premios</td>
                <td class="num">{{ number_format($summary['initial_deposited_amount'], 2, ',', '.') }} €</td>
            </tr>
            <tr>
                <td>Importe pagado a premiados</td>
                <td class="num">-{{ number_format($summary['total_paid_out'], 2, ',', '.') }} €</td>
            </tr>
            <tr>
                <td>Importe donado por los premiados a la entidad</td>
                <td class="num">{{ number_format($summary['donations_amount'], 2, ',', '.') }} €</td>
            </tr>
            <tr>
                <td>Importe sobrante no cobrado</td>
                <td class="num">{{ number_format($summary['remaining_unclaimed'], 2, ',', '.') }} €</td>
            </tr>
            <tr class="total-row">
                <td>TOTAL A RECUPERAR / DEVOLVER A LA ENTIDAD (Sobrante + Donaciones)</td>
                <td class="num">{{ number_format($summary['total_to_return_to_entity'], 2, ',', '.') }} €</td>
            </tr>
        </tbody>
    </table>

    <p class="footer">
        Este informe refleja únicamente el resumen contable agregado conforme a la normativa de protección de datos (RGPD/LOPDGDD), sin incluir datos identificativos de los ganadores ni desglose de operaciones individuales.
    </p>
</body>
</html>
