@if(!empty($lotteryDeadlineAdminDecisionAlerts))
<div class="modal fade" id="lotteryDeadlineAdminDecisionModal" tabindex="-1" aria-labelledby="lotteryDeadlineAdminDecisionModalLabel" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold" id="lotteryDeadlineAdminDecisionModalLabel">
                    <i class="mdi mdi-gavel text-danger me-1"></i>
                    Decisión requerida — último día de devolución
                </h5>
            </div>
            <div class="modal-body pt-2">
                @foreach($lotteryDeadlineAdminDecisionAlerts as $alert)
                    @php
                        $isEconomic = ($alert['context_type'] ?? 'devolution') === 'economic_payment';
                    @endphp
                    <div class="alert alert-danger mb-3 lottery-deadline-admin-decision-item"
                         data-entity-id="{{ $alert['entity_id'] }}"
                         data-lottery-id="{{ $alert['lottery_id'] }}"
                         data-context-type="{{ $alert['context_type'] ?? 'devolution' }}">
                        @if($isEconomic)
                            <p class="mb-2">
                                <strong>Liquidación económica vencida ({{ $alert['deadline_label'] }}, 2 días antes del sorteo {{ $alert['draw_date_label'] ?? '' }}):</strong>
                                la entidad <strong>{{ $alert['entity_name'] }}</strong> aún tiene pendiente de pago la lotería del sorteo
                                <strong>{{ $alert['lottery_name'] }}</strong>.
                            </p>
                            <ul class="mb-2 small">
                                <li>Importe pendiente de lotería (sin donativo): <strong>{{ number_format((float) ($alert['pending_economic_amount'] ?? 0), 2, ',', '.') }} €</strong></li>
                                @if(($alert['pending_count'] ?? 0) > 0)
                                    <li>Participaciones activas afectadas: {{ (int) $alert['pending_count'] }}</li>
                                @endif
                            </ul>
                            <p class="mb-2 small text-muted">
                                <strong>«Anular todas por impago (SELAE)»</strong> anula todas las participaciones (incluidas las vendidas) y envía aviso por push y email a los compradores para la devolución.
                                <strong>«Asumir riesgo»</strong> mantiene todas las participaciones válidas para acordar el pago con la entidad sin devolver la lotería a SELAE.
                            </p>
                            <div class="d-flex flex-wrap gap-2 justify-content-end">
                                <button type="button" class="btn btn-outline-danger btn-sm rounded-pill px-3 lottery-deadline-admin-annul-btn">
                                    Anular todas por impago (SELAE)
                                </button>
                                <button type="button" class="btn btn-dark btn-sm rounded-pill px-3 lottery-deadline-admin-assume-btn">
                                    Asumir riesgo (mantener activas)
                                </button>
                            </div>
                        @else
                            <p class="mb-2">
                                Hoy ({{ $alert['deadline_label'] }}) vence el plazo de devolución del sorteo
                                <strong>{{ $alert['lottery_name'] }}</strong> para la entidad
                                <strong>{{ $alert['entity_name'] }}</strong>.
                            </p>
                            <ul class="mb-2 small">
                                @if(($alert['pending_count'] ?? 0) > 0)
                                    <li>{{ $alert['pending_count'] }} participaciones pendientes de devolución</li>
                                @endif
                                @if(($alert['seller_pending_amount'] ?? 0) > 0)
                                    <li>Deuda de liquidación de vendedores: {{ number_format($alert['seller_pending_amount'], 2, ',', '.') }} €</li>
                                @endif
                            </ul>
                            <p class="mb-2 small text-muted">
                                Debes liquidar/cerrar esta entidad ahora.
                                «Asumir deuda» marca las no devueltas como vendidas y genera la deuda.
                                «Anular por impago» invalida las pendientes; al escanear mostrarán que no son válidas.
                            </p>
                            <div class="d-flex flex-wrap gap-2 justify-content-end">
                                <button type="button" class="btn btn-outline-danger btn-sm rounded-pill px-3 lottery-deadline-admin-annul-btn">
                                    Anular por impago
                                </button>
                                <button type="button" class="btn btn-dark btn-sm rounded-pill px-3 lottery-deadline-admin-assume-btn">
                                    Liquidar · Asumir deuda
                                </button>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</div>
@endif
