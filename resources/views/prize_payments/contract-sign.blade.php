<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Acuerdo Específico de Mandato de Pago de Premios | PARTILOT</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Arial, sans-serif; background: #f1f5f9; margin: 0; padding: 28px 16px; color: #1e293b; }
        .card { max-width: 880px; margin: 0 auto; background: #fff; border-radius: 16px; padding: 30px; box-shadow: 0 4px 20px rgba(15,23,42,.08); border: 1px solid #e2e8f0; }
        .top-bar { display: flex; justify-content: space-between; align-items: center; gap: 16px; padding-bottom: 16px; margin-bottom: 20px; border-bottom: 1px solid #e2e8f0; }
        .brand { font-size: 16px; font-weight: 800; letter-spacing: 1px; color: #0f172a; }
        .brand span { color: #eab308; }
        .pill { background: #fffbeb; border: 1px solid #fde68a; color: #92400e; font-size: 12px; font-weight: 700; padding: 6px 12px; border-radius: 999px; }
        .contract-scroll { max-height: 540px; overflow-y: auto; border: 1px solid #cbd5e1; border-radius: 12px; padding: 22px 24px; background: #ffffff; margin-bottom: 22px; font-size: 13.5px; line-height: 1.58; }
        .mandate-header { text-align: center; border-bottom: 2px solid #0f172a; padding-bottom: 12px; margin-bottom: 16px; }
        .mandate-title { font-size: 17px; font-weight: 800; color: #0f172a; }
        .mandate-subtitle { font-size: 13px; font-weight: 700; color: #475569; margin-top: 4px; }
        .mandate-tag { font-size: 12px; color: #64748b; margin-top: 4px; font-style: italic; }
        .mandate-section-title { font-size: 14px; font-weight: 700; color: #0f172a; margin: 18px 0 8px 0; border-bottom: 1px solid #e2e8f0; padding-bottom: 4px; }
        .contract-scroll h4 { font-size: 13.5px; font-weight: 700; color: #0f172a; margin: 14px 0 6px 0; }
        .contract-scroll p, .contract-scroll li { margin: 0 0 8px 0; }
        .contract-scroll ul { padding-left: 20px; margin: 4px 0 10px 0; }
        .mandate-table { width: 100%; border-collapse: collapse; margin: 10px 0 14px 0; font-size: 13px; }
        .mandate-table th, .mandate-table td { border: 1px solid #cbd5e1; padding: 7px 10px; text-align: left; vertical-align: top; }
        .mandate-table th { width: 34%; background: #f8fafc; font-weight: 700; color: #334155; }
        .mandate-notice { background: #fffbeb; border: 1px solid #fde68a; padding: 11px 14px; border-radius: 8px; font-size: 13px; color: #78350f; margin: 12px 0 16px 0; }
        .sign-box { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 20px 22px; }
        .form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 14px; margin-bottom: 14px; }
        label { display: block; font-weight: 600; font-size: 13px; margin-bottom: 5px; color: #0f172a; }
        input[type="text"] { width: 100%; padding: 10px 14px; border: 1px solid #cbd5e1; border-radius: 10px; box-sizing: border-box; font-size: 14px; background: #fff; }
        .check { display: flex; gap: 10px; align-items: flex-start; margin: 12px 0 18px; font-size: 13.5px; color: #1e293b; }
        .check input { margin-top: 3px; }
        .btn { background: #e78307; color: #111827; border: 0; border-radius: 999px; padding: 13px 28px; font-size: 15px; cursor: pointer; font-weight: 700; }
        .btn:hover { background: #d47605; }
        .error { background: #f8d7da; color: #842029; padding: 10px 14px; border-radius: 8px; margin-bottom: 14px; font-size: 13.5px; }
    </style>
</head>
<body>
    <div class="card">
        <div class="top-bar">
            <div class="brand">PARTI<span>LOT</span> · Mandato de Pago de Premios</div>
            <div class="pill">{{ $contractData['agreement_reference'] }} · Versión 2.0</div>
        </div>

        <div class="contract-scroll">
            @include('prize_payments.partials.mandate_contract_body', ['contractData' => $contractData])
        </div>

        @if($errors->any())
            <div class="error">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ route('prize-contract.sign.submit', $token) }}" class="sign-box">
            @csrf
            @if(!empty($contractData['has_complete_signer_data']))
                <div style="background:#fff; border:1px solid #cbd5e1; border-radius:10px; padding:12px 16px; margin-bottom:14px; font-size:13.5px;">
                    <div style="font-size:11.5px; text-transform:uppercase; letter-spacing:0.5px; color:#64748b; font-weight:700; margin-bottom:6px;">
                        Datos del firmante registrados en la Entidad
                    </div>
                    <div><strong>Nombre y apellidos:</strong> {{ $contractData['signer_name_prefill'] }}</div>
                    <div><strong>DNI / NIE:</strong> {{ $contractData['signer_nif_prefill'] }}</div>
                    <div><strong>Cargo / representación:</strong> {{ $contractData['signer_role_prefill'] }}</div>
                </div>
            @else
                <div class="form-grid">
                    <div>
                        <label for="signer_name">Nombre y apellidos del firmante</label>
                        <input id="signer_name" name="signer_name" type="text" required value="{{ old('signer_name', $contractData['signer_name_prefill']) }}" placeholder="Nombre completo">
                    </div>
                    <div>
                        <label for="signer_nif">DNI / NIE del firmante</label>
                        <input id="signer_nif" name="signer_nif" type="text" required value="{{ old('signer_nif', $contractData['signer_nif_prefill']) }}" placeholder="Ej. 12345678A">
                    </div>
                    <div>
                        <label for="signer_role">Cargo / representación</label>
                        <input id="signer_role" name="signer_role" type="text" required value="{{ old('signer_role', $contractData['signer_role_prefill']) }}" placeholder="Ej. Presidente / Firmante Autorizado">
                    </div>
                </div>
            @endif

            <label class="check">
                <input type="checkbox" name="accept_terms" value="1" required @checked(old('accept_terms'))>
                <span>He leído íntegramente y acepto el <strong>Acuerdo Específico de Mandato de Pago de Premios</strong> ({{ $contractData['agreement_reference'] }}) para este sorteo en todos sus términos, declarando tener capacidad de representación de la Entidad.</span>
            </label>

            <button type="submit" class="btn">Firmar Acuerdo de Mandato</button>
        </form>
    </div>
</body>
</html>
