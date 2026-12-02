@php
    $contractPillClass = $administration->hasSignedSaasContract()
        ? 'is-active'
        : (($administration->contract_status_class ?? '') === 'danger' ? 'is-blocked' : 'is-pending');
@endphp
<div class="pl-entity-section">
    <div class="pl-entity-section-head">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <h4 class="mb-0 mt-0">Contrato SaaS PARTILOT</h4>
            <span class="pl-status-pill {{ $contractPillClass }}">{{ $administration->contract_status_text }}</span>
        </div>

        <div class="pl-entity-actions">
            <a href="{{ route('administrations.contract-preview', $administration) }}" target="_blank" class="pl-btn-pill-outline">
                <i class="ri-file-pdf-line"></i> Vista previa PDF
            </a>
            @if($administration->hasSignedSaasContract() && $administration->contract_pdf_path)
                <a href="{{ route('administrations.contract-download', $administration) }}" class="pl-btn-pill-outline">
                    <i class="ri-download-line"></i> Descargar firmado
                </a>
            @endif
            @if(!$administration->hasSignedSaasContract())
                <form method="post" action="{{ route('administrations.send-contract', $administration) }}" class="m-0"
                    data-partilot-confirm="¿Enviar o reenviar el correo con el enlace de firma del contrato SaaS?"
                    data-partilot-confirm-title="Confirmar envío del contrato"
                    data-partilot-confirm-ok="Enviar">
                    @csrf
                    <button type="submit" class="pl-btn-pill-brand">
                        <i class="ri-mail-send-line"></i> {{ $administration->contract_sent_at ? 'Reenviar contrato' : 'Enviar contrato' }}
                    </button>
                </form>
            @endif
        </div>
    </div>
    <small><i>Contrato de prestación de servicios entre la administración titular y PARTILOT. El enlace de firma se envía al correo de acceso al panel de la administración (no al gestor de contacto).</i></small>

    <div class="row mt-2">
        <div class="col-md-6">
            <div class="form-group mt-2 mb-3">
                <label class="label-control">Referencia</label>
                <div class="input-group input-group-merge group-form">
                    <div class="input-group-text" style="border-radius: 30px 0 0 30px;">
                        <i class="ri-hashtag"></i>
                    </div>
                    <input readonly class="form-control" value="{{ $administration->contract_reference ?? '—' }}" style="border-radius: 0 30px 30px 0;">
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="form-group mt-2 mb-3">
                <label class="label-control">Enviado / Firmado</label>
                <div class="input-group input-group-merge group-form">
                    <div class="input-group-text" style="border-radius: 30px 0 0 30px;">
                        <i class="ri-calendar-check-line"></i>
                    </div>
                    <input readonly class="form-control" value="{{ $administration->contract_sent_at ? $administration->contract_sent_at->format('d/m/Y H:i') : '—' }} / {{ $administration->contract_signed_at ? $administration->contract_signed_at->format('d/m/Y H:i') : '—' }}" style="border-radius: 0 30px 30px 0;">
                </div>
            </div>
        </div>
        @if($administration->contract_signer_name)
        <div class="col-md-6">
            <div class="form-group mt-2 mb-0">
                <label class="label-control">Firmante</label>
                <div class="input-group input-group-merge group-form">
                    <div class="input-group-text" style="border-radius: 30px 0 0 30px;">
                        <img src="{{url('assets/form-groups/admin/11.svg')}}" alt="">
                    </div>
                    <input readonly class="form-control" value="{{ $administration->contract_signer_name }} ({{ $administration->contract_signer_nif }})" style="border-radius: 0 30px 30px 0;">
                </div>
            </div>
        </div>
        @endif
    </div>
</div>
