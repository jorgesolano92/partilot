<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Participaciones anuladas por impago - Partilot</title>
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
            <h1 style="margin: 0; font-size: 20px; color: #dc3545;">Aviso de anulación de participaciones</h1>
        </div>

        <p>Hola,</p>

        <div class="box">
            <p style="margin: 0;">
                Te informamos de que la administración de lotería ha procedido a <strong>anular las participaciones del sorteo {{ $context['lottery_name'] ?? 'N/A' }}</strong> emitidas por la entidad <strong>{{ $context['entity_name'] ?? 'N/A' }}</strong> por impago de la lotería antes de la fecha límite, devolviendo los décimos a SELAE.
            </p>
        </div>

        <p>Las siguientes participaciones vinculadas a tu cuenta han quedado <strong>anuladas y sin validez</strong>:</p>
        <ul>
            @foreach(($context['participation_codes'] ?? []) as $code)
                <li><code>{{ $code }}</code></li>
            @endforeach
        </ul>

        <p>Por favor, ponte en contacto con la entidad <strong>{{ $context['entity_name'] ?? '' }}</strong> para gestionar la devolución del importe correspondiente.</p>

        <div class="footer">
            <p>&copy; {{ date('Y') }} Partilot.</p>
        </div>
    </div>
</body>
</html>
