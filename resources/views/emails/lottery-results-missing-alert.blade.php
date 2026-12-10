<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Aviso de resultados pendientes (&gt;24h) - Partilot</title>
    <style>
        body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px; background-color: #f4f4f4; }
        .container { background-color: #fff; padding: 28px; border-radius: 10px; box-shadow: 0 2px 4px rgba(0,0,0,0.08); }
        .header { border-bottom: 2px solid #dc2626; padding-bottom: 12px; margin-bottom: 18px; }
        .alert-box { background-color: #fef2f2; border-left: 4px solid #dc2626; padding: 12px 16px; margin: 16px 0; border-radius: 4px; }
        .btn { display: inline-block; background-color: #111827; color: #fff !important; text-decoration: none; padding: 10px 18px; border-radius: 6px; font-weight: bold; margin-top: 10px; }
        .footer { text-align: center; margin-top: 22px; color: #6b7280; font-size: 12px; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1 style="margin: 0; font-size: 20px; color: #b91c1c;">Resultados de sorteo no obtenidos (&gt;24h)</h1>
        </div>

        <div class="alert-box">
            {{ $reason }}
        </div>

        <p><strong>Sorteo:</strong> {{ $lottery->name }} — {{ $lottery->description ?? '' }}</p>
        <p><strong>Fecha del sorteo:</strong> {{ $lottery->draw_date ? $lottery->draw_date->format('d/m/Y') : '—' }}</p>

        @if(!empty($panelUrl))
            <p><a href="{{ $panelUrl }}" class="btn">Cargar o revisar resultados en el panel</a></p>
        @endif

        <div class="footer">
            Aviso automático de sincronización SELAE · Partilot Panel
        </div>
    </div>
</body>
</html>
