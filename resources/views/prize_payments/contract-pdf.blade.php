<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Acuerdo Específico de Mandato de Pago de Premios - {{ $contractData['agreement_reference'] }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10.5px; color: #1e293b; line-height: 1.48; margin: 26px 28px; }
        .mandate-header { text-align: center; border-bottom: 2px solid #0f172a; padding-bottom: 12px; margin-bottom: 16px; }
        .mandate-title { font-size: 14px; font-weight: bold; color: #0f172a; }
        .mandate-subtitle { font-size: 11px; font-weight: bold; color: #475569; margin-top: 3px; }
        .mandate-tag { font-size: 9.5px; color: #64748b; margin-top: 4px; font-style: italic; }
        .mandate-section-title { font-size: 11.5px; font-weight: bold; color: #0f172a; margin: 14px 0 8px 0; border-bottom: 1px solid #cbd5e1; padding-bottom: 3px; }
        h4 { font-size: 10.5px; font-weight: bold; color: #0f172a; margin: 11px 0 4px 0; }
        p, li { margin: 0 0 6px 0; text-align: justify; }
        ul { padding-left: 16px; margin: 4px 0 8px 0; }
        .mandate-table { width: 100%; border-collapse: collapse; margin: 8px 0 12px 0; font-size: 9.8px; }
        .mandate-table th, .mandate-table td { border: 1px solid #cbd5e1; padding: 5px 8px; text-align: left; vertical-align: top; }
        .mandate-table th { width: 34%; background: #f8fafc; font-weight: bold; color: #334155; }
        .mandate-notice { background: #fffbeb; border: 1px solid #fde68a; padding: 8px 10px; border-radius: 6px; font-size: 9.8px; color: #78350f; margin: 10px 0 14px 0; }
        .signature-box { margin-top: 18px; border: 1px solid #0f172a; border-radius: 6px; padding: 10px 12px; background: #f8fafc; font-size: 9.8px; }
    </style>
</head>
<body>
    @include('prize_payments.partials.mandate_contract_body', ['contractData' => $contractData])

    @if($setting->contract_signed_at)
        <div class="signature-box">
            <strong>CERTIFICADO DE FIRMA ELECTRÓNICA</strong><br>
            Firmante: <strong>{{ $setting->contract_signer_name }}</strong>
            @if($setting->contract_signer_nif) · DNI/NIE: <strong>{{ $setting->contract_signer_nif }}</strong>@endif
            @if($setting->contract_signer_role) · Cargo: <strong>{{ $setting->contract_signer_role }}</strong>@endif
            <br>
            Fecha y hora de firma: <strong>{{ $setting->contract_signed_at->format('d/m/Y H:i:s') }}</strong><br>
            Referencia del acuerdo: <strong>{{ $contractData['agreement_reference'] }}</strong><br>
            @if($setting->contract_document_hash)
                Hash SHA-256: <span style="font-family: monospace;">{{ $setting->contract_document_hash }}</span>
            @endif
        </div>
    @endif
</body>
</html>
