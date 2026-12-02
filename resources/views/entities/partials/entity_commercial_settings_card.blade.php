{{-- Configuración comercial de entidad (creación / edición / ficha). --}}
@php
    $readonly = $readonly ?? true;
    $formId = $formId ?? null;
    $embedded = $embedded ?? false;

    $isNonProfit = (bool) ($entity->is_non_profit ?? $defaults['is_non_profit'] ?? true);
    $paysManagement = (bool) ($entity->entity_pays_management_fee ?? $defaults['entity_pays_management_fee'] ?? false);
    $paysPrint = (bool) ($entity->entity_pays_print_fee ?? $defaults['entity_pays_print_fee'] ?? false);

    $switches = [
        [
            'id' => 'is_non_profit',
            'name' => 'is_non_profit',
            'checked' => $isNonProfit,
            'title' => 'Puede emitir certificado de donación',
            'hint_id' => 'is_non_profit_hint',
            'hint_on' => 'ON — La entidad <strong>puede emitir certificado de donación</strong>.',
            'hint_off' => 'OFF — La entidad <strong>no puede emitir certificado de donación</strong>.',
        ],
        [
            'id' => 'entity_pays_management_fee',
            'name' => 'entity_pays_management_fee',
            'checked' => $paysManagement,
            'title' => 'Cuota de gestión PARTILOT',
            'hint_id' => 'entity_pays_management_fee_hint',
            'hint_on' => 'ON — La <strong>Entidad</strong> paga la cuota de gestión.',
            'hint_off' => 'OFF — La <strong>Administración</strong> paga la cuota de gestión.',
        ],
        [
            'id' => 'entity_pays_print_fee',
            'name' => 'entity_pays_print_fee',
            'checked' => $paysPrint,
            'title' => 'Quién diseña e imprime',
            'hint_id' => 'entity_pays_print_fee_hint',
            'hint_on' => 'ON — La <strong>Entidad</strong> diseña (y paga impresión en imprenta PARTILOT si aplica).',
            'hint_off' => 'OFF — La <strong>Administración</strong> diseña; la entidad solo aprueba el diseño.',
        ],
    ];
@endphp

<div class="{{ $embedded ? 'pl-entity-section entity-commercial-settings-card' : 'form-card mb-3 bs entity-commercial-settings-card' }}">
    <h4 class="mb-0 mt-1">Configuración comercial</h4>
    <small><i>Define el tipo de entidad y quién asume los costes de gestión e impresión.</i></small>

    <div class="pl-commercial-list">
        @foreach($switches as $sw)
            <div class="pl-commercial-row">
                <div class="pl-commercial-row-text">
                    <div class="pl-commercial-row-title">{{ $sw['title'] }}</div>
                    <span class="pl-commercial-row-hint" id="{{ $sw['hint_id'] }}">
                        {!! $sw['checked'] ? $sw['hint_on'] : $sw['hint_off'] !!}
                    </span>
                </div>
                <label class="pl-switch" for="{{ $sw['id'] }}">
                    <input type="hidden" name="{{ $sw['name'] }}" value="0" @if($formId) form="{{ $formId }}" @endif>
                    <input class="pl-switch-input entity-commercial-switch"
                           type="checkbox"
                           role="switch"
                           id="{{ $sw['id'] }}"
                           name="{{ $sw['name'] }}"
                           value="1"
                           data-hint-target="{{ $sw['hint_id'] }}"
                           data-hint-on="{{ $sw['hint_on'] }}"
                           data-hint-off="{{ $sw['hint_off'] }}"
                           @checked($sw['checked'])
                           @if($readonly) disabled @endif
                           @if($formId) form="{{ $formId }}" @endif>
                    <span class="pl-switch-track">
                        <span class="pl-switch-knob"></span>
                    </span>
                </label>
            </div>
        @endforeach
    </div>
</div>
