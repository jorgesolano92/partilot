<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title ?? 'Partilot' }}</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Arial, sans-serif; background: #f1f5f9; margin: 0; padding: 40px 16px; color: #1e293b; }
        .card { max-width: 560px; margin: 0 auto; background: #fff; border-radius: 16px; padding: 34px; box-shadow: 0 4px 20px rgba(15,23,42,.08); text-align: center; border: 1px solid #e2e8f0; }
        .icon { font-size: 48px; margin-bottom: 14px; }
        h1 { font-size: 22px; margin: 0 0 12px; }
        p { color: #475569; line-height: 1.55; margin: 0 0 14px; }
        .success { color: #15803d; }
        .error { color: #b91c1c; }
        .meta { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px 14px; font-size: 13px; color: #334155; margin: 16px 0; text-align: left; }
        .btn { display: inline-block; background: #0f172a; color: #fff; text-decoration: none; font-weight: 700; font-size: 14px; padding: 11px 22px; border-radius: 999px; margin-top: 6px; }
    </style>
</head>
<body>
    <div class="card">
        <div class="icon">{{ ($success ?? false) ? '✓' : '!' }}</div>
        <h1 class="{{ ($success ?? false) ? 'success' : 'error' }}">{{ $title ?? '' }}</h1>
        <p>{{ $message ?? '' }}</p>

        @if(!empty($agreementReference))
            <div class="meta">
                <div><strong>Referencia:</strong> {{ $agreementReference }}</div>
                @if(!empty($signedAt))
                    <div><strong>Fecha de firma:</strong> {{ $signedAt }}</div>
                @endif
                @if(!empty($documentHash))
                    <div style="word-break: break-all;"><strong>Hash SHA-256:</strong> <span style="font-family: monospace; font-size: 11.5px;">{{ $documentHash }}</span></div>
                @endif
            </div>
        @endif

        @if(!empty($pdfDownloadUrl))
            <a href="{{ $pdfDownloadUrl }}" class="btn">Descargar contrato firmado (PDF)</a>
        @endif
    </div>
</body>
</html>
