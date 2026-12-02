<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Aviso de fecha límite de devolución - Partilot</title>
    <style>
        body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px; background-color: #f4f4f4; }
        .container { background-color: #fff; padding: 30px; border-radius: 10px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        .header { border-bottom: 2px solid #e78307; padding-bottom: 12px; margin-bottom: 20px; }
        .box { background-color: #fff8ee; border-left: 4px solid #e78307; padding: 12px 16px; margin: 16px 0; border-radius: 4px; }
        .footer { text-align: center; margin-top: 24px; color: #666; font-size: 12px; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>Aviso de fecha límite de devolución</h1>
        </div>

        <p>Hola,</p>

        <div class="box">
            <p style="margin: 0;">{{ $context['message'] ?? '' }}</p>
        </div>

        <ul>
            <li><strong>Entidad:</strong> {{ $context['entity_name'] ?? 'N/A' }}</li>
            <li><strong>Set:</strong> {{ $context['set_name'] ?? 'N/A' }}</li>
            <li><strong>Vendedor:</strong> {{ $context['seller_name'] ?? 'N/A' }}</li>
            <li><strong>Participaciones pendientes de devolver/liquidar:</strong> {{ (int) ($context['pending_count'] ?? 0) }}</li>
            <li><strong>Fecha límite:</strong> {{ $context['deadline_label'] ?? 'N/A' }}</li>
        </ul>

        <p>Recuerda que si no se devuelven antes de la fecha límite, quedarán automáticamente a tu cargo como vendidas.</p>

        <div class="footer">
            <p>&copy; {{ date('Y') }} Partilot.</p>
        </div>
    </div>
</body>
</html>
