<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Estado de transferencia de premio - Partilot</title>
    <style>
        body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px; background-color: #f4f4f4; }
        .container { background-color: #fff; padding: 30px; border-radius: 10px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        .header-paid { border-bottom: 2px solid #198754; padding-bottom: 12px; margin-bottom: 20px; }
        .header-reverted { border-bottom: 2px solid #dc3545; padding-bottom: 12px; margin-bottom: 20px; }
        .box-paid { background-color: #f0fdf4; border-left: 4px solid #198754; padding: 12px 16px; margin: 16px 0; border-radius: 4px; }
        .box-reverted { background-color: #fff5f5; border-left: 4px solid #dc3545; padding: 12px 16px; margin: 16px 0; border-radius: 4px; }
        .footer { text-align: center; margin-top: 24px; color: #666; font-size: 12px; }
    </style>
</head>
<body>
    <div class="container">
        @if(($statusType ?? 'paid') === 'reverted')
            <div class="header-reverted">
                <h1 style="margin: 0; font-size: 20px; color: #dc3545;">Incidencia en tu transferencia de premio</h1>
            </div>
            <p>Hola {{ $context['user_name'] ?? '' }},</p>
            <div class="box-reverted">
                <p style="margin: 0;">
                    Se ha producido una incidencia bancaria al tramitar tu transferencia de <strong>{{ number_format((float) ($context['amount'] ?? 0), 2, ',', '.') }} €</strong> (IBAN terminado en <code>{{ $context['iban_last4'] ?? '****' }}</code>).
                </p>
            </div>
            <p>Tus participaciones premiadas han vuelto a quedar <strong>disponibles en tu cartera de Partilot</strong>. Revisa tu IBAN y vuelve a solicitar el cobro desde la App.</p>
        @else
            <div class="header-paid">
                <h1 style="margin: 0; font-size: 20px; color: #198754;">Transferencia de premio pagada</h1>
            </div>
            <p>Hola {{ $context['user_name'] ?? '' }},</p>
            <div class="box-paid">
                <p style="margin: 0;">
                    Tu transferencia de premio por importe de <strong>{{ number_format((float) ($context['amount'] ?? 0), 2, ',', '.') }} €</strong> hacia la cuenta terminada en <code>{{ $context['iban_last4'] ?? '****' }}</code> ya ha sido marcada como <strong>pagada</strong>.
                </p>
            </div>
            <p>Dependiendo de tu entidad bancaria, el abono puede tardar entre 24 y 48 horas hábiles en reflejarse en tu cuenta.</p>
        @endif

        <div class="footer">
            <p>&copy; {{ date('Y') }} Partilot.</p>
        </div>
    </div>
</body>
</html>
