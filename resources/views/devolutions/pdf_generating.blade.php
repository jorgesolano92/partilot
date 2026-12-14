<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Generando PDF</title>
    <style>
        body { margin: 0; font-family: Arial, sans-serif; background: #f3f4f8; color: #111827; }
        .box { max-width: 460px; margin: 12vh auto; background: #fff; border-radius: 16px; padding: 32px 28px; text-align: center; box-shadow: 0 8px 30px rgba(15, 23, 42, 0.08); }
        .spinner { width: 36px; height: 36px; margin: 0 auto 16px; border: 3px solid #e5e7eb; border-top-color: #e78307; border-radius: 50%; animation: spin 0.8s linear infinite; }
        h1 { font-size: 1.25rem; margin: 0 0 8px; }
        p { margin: 0; color: #4b5563; line-height: 1.45; }
        @keyframes spin { to { transform: rotate(360deg); } }
    </style>
</head>
<body>
    <div class="box">
        <div class="spinner" id="pdf-spinner"></div>
        <h1>Generando el PDF</h1>
        <p id="pdf-msg">Se incluyen todas las participaciones anuladas. Puede tardar un minuto. No cierres esta pestaña.</p>
    </div>
    <script>
        const checkUrl = @json($checkUrl);
        const spinner = document.getElementById('pdf-spinner');
        const msg = document.getElementById('pdf-msg');
        function poll() {
            fetch(checkUrl, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
                .then(function (res) { return res.json(); })
                .then(function (data) {
                    if (data && data.status === 'completed' && data.download_url) {
                        spinner.style.display = 'none';
                        msg.textContent = 'Listo. La descarga empieza ahora.';
                        window.location = data.download_url;
                        return;
                    }
                    if (data && data.status === 'failed') {
                        spinner.style.display = 'none';
                        msg.textContent = data.message || 'No se pudo generar el PDF.';
                        return;
                    }
                    setTimeout(poll, 2000);
                })
                .catch(function () { setTimeout(poll, 2000); });
        }
        poll();
    </script>
</body>
</html>
