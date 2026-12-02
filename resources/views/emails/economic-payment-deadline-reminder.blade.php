<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Aviso de fecha límite de pago de lotería - Partilot</title>
    <style>
        body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px; background-color: #f4f4f4; }
        .container { background-color: #fff; padding: 30px; border-radius: 10px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        .header { border-bottom: 2px solid #dc3545; padding-bottom: 12px; margin-bottom: 20px; }
        .box { background-color: #fff5f5; border-left: 4px solid #dc3545; padding: 12px 16px; margin: 16px 0; border-radius: 4px; }
        .footer { text-align: center; margin-top: 24px; color: #666; font-size: 12px; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1 style="margin: 0; font-size: 20px; color: #dc3545;">Aviso de liquidación económica de lotería</h1>
        </div>

        <p>Hola,</p>

        <div class="box">
            <p style="margin: 0;">{{ $context['message'] ?? '' }}</p>
        </div>

        <ul>
            <li><strong>Entidad:</strong> {{ $context['entity_name'] ?? 'N/A' }}</li>
            <li><strong>Sorteo:</strong> {{ $context['lottery_name'] ?? 'N/A' }}</li>
            <li><strong>Fecha del sorteo:</strong> {{ $context['draw_date_label'] ?? 'N/A' }}</li>
            <li><strong>Fecha límite de pago (2 días antes del sorteo):</strong> {{ $context['payment_deadline_label'] ?? 'N/A' }}</li>
            <li><strong>Importe total lotería vendida (sin donativo):</strong> {{ number_format((float) ($context['expected_amount'] ?? 0), 2, ',', '.') }} €</li>
            <li><strong>Importe ya liquidado a la administración:</strong> {{ number_format((float) ($context['paid_amount'] ?? 0), 2, ',', '.') }} €</li>
            <li><strong>Importe pendiente de pago:</strong> <strong>{{ number_format((float) ($context['pending_economic_amount'] ?? 0), 2, ',', '.') }} €</strong></li>
        </ul>

        @if(($recipientType ?? 'entity') === 'administration')
            @if((int) ($context['days_before'] ?? 0) === 0)
                <p>Accede al panel de administración para decidir si <strong>anulas todas las participaciones por impago</strong> (devolviendo la lotería a SELAE y avisando a todos los compradores) o si <strong>asumes el riesgo</strong> manteniendo las participaciones válidas.</p>
            @else
                <p>Te recomendamos ponerte en contacto con la entidad para recordar el pago de la lotería antes de la fecha límite.</p>
            @endif
        @else
            <p><strong>Importante:</strong> si no se hace efectivo el pago antes de la fecha límite, la administración de lotería podrá decidir devolver toda la lotería a SELAE, lo que bloqueará y anulará todas las participaciones emitidas.</p>
        @endif

        <div class="footer">
            <p>&copy; {{ date('Y') }} Partilot.</p>
        </div>
    </div>
</body>
</html>
