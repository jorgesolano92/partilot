@if(!empty($lotteryDeadlineAdminDecisionAlerts))
<div class="modal fade" id="lotteryDeadlineAdminDecisionModal" tabindex="-1" aria-labelledby="lotteryDeadlineAdminDecisionModalLabel" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 640px;">
        <div class="modal-content border-0 text-center" style="border-radius: 26px; box-shadow: 0 24px 60px rgba(15, 23, 42, 0.22); padding: 10px 14px;">
            <div class="modal-body px-4 py-4">
                <div class="mb-4 px-3 py-3" style="background-color: #ff0000; color: #ffffff; border-radius: 12px;">
                    <h4 class="fw-bold mb-0 text-white" id="lotteryDeadlineAdminDecisionModalLabel" style="font-size: 21px; line-height: 1.25;">
                        ⚠️ ¡Atención! Liquidación Pendiente en Día del Sorteo
                    </h4>
                </div>

                @foreach($lotteryDeadlineAdminDecisionAlerts as $alert)
                    @php
                        $isEconomic = ($alert['context_type'] ?? 'devolution') === 'economic_payment';
                    @endphp
                    <div class="p-3 mb-3 lottery-deadline-admin-decision-item"
                         style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 16px;"
                         data-entity-id="{{ $alert['entity_id'] }}"
                         data-lottery-id="{{ $alert['lottery_id'] }}"
                         data-context-type="{{ $alert['context_type'] ?? 'devolution' }}">
                        @if($isEconomic)
                            <p class="text-dark mb-3" style="font-size: 14.5px; line-height: 1.55;">
                                La entidad <strong>{{ $alert['entity_name'] }}</strong> tiene pendiente de pago la lotería del sorteo
                                <strong>{{ $alert['lottery_name'] }}</strong>
                                (vencido el {{ $alert['deadline_label'] }}, 2 días antes del sorteo {{ $alert['draw_date_label'] ?? '' }}).
                                <br>Importe pendiente (sin donativo): <strong>{{ number_format((float) ($alert['pending_economic_amount'] ?? 0), 2, ',', '.') }} €</strong>
                                @if(($alert['pending_count'] ?? 0) > 0)
                                    · Participaciones activas: <strong>{{ (int) $alert['pending_count'] }}</strong>
                                @endif
                            </p>
                            <p class="text-dark mb-2" style="font-size: 14px; line-height: 1.5;">
                                <strong>1 Anular por Impago:</strong> Las participaciones se invalidan. El sistema notificará a los compradores que cualquier reclamación debe dirigirse a la entidad por incumplimiento, protegiendo a la Administración.
                            </p>
                            <p class="text-dark mb-2" style="font-size: 14px; line-height: 1.5;">
                                <strong>2 Asumir Deuda:</strong> Las participaciones siguen activas. La Administración se hace responsable de pagar cualquier premio que pueda surgir, asumiendo el riesgo económico.
                            </p>
                            <p class="text-dark mb-4" style="font-size: 13.5px;">
                                <strong>Atención:</strong> Esta decisión no podrá deshacerse una vez realizado el escrutinio del sorteo.
                            </p>
                            <div class="d-flex flex-wrap gap-3 justify-content-center">
                                <button type="button" class="btn fw-bold text-white px-4 py-2 lottery-deadline-admin-annul-btn"
                                        style="background-color: #1e2329; border-color: #1e2329; border-radius: 30px; min-width: 170px; font-size: 14.5px;">
                                    Anular
                                </button>
                                <button type="button" class="btn fw-bold text-dark px-4 py-2 lottery-deadline-admin-assume-btn"
                                        style="background-color: #f59e0b; border-color: #f59e0b; border-radius: 30px; min-width: 170px; font-size: 14.5px;">
                                    Aceptar (Asumir deuda)
                                </button>
                            </div>
                        @else
                            <p class="text-dark mb-3" style="font-size: 14.5px; line-height: 1.55;">
                                Hoy (<strong>{{ $alert['deadline_label'] }}</strong>) vence el plazo de devolución del sorteo
                                <strong>{{ $alert['lottery_name'] }}</strong> para la entidad <strong>{{ $alert['entity_name'] }}</strong>.
                                @if(($alert['pending_count'] ?? 0) > 0)
                                    <br>Participaciones pendientes de devolución: <strong>{{ $alert['pending_count'] }}</strong>
                                @endif
                                @if(($alert['seller_pending_amount'] ?? 0) > 0)
                                    · Deuda vendedores: <strong>{{ number_format($alert['seller_pending_amount'], 2, ',', '.') }} €</strong>
                                @endif
                            </p>
                            <p class="text-dark mb-2" style="font-size: 14px; line-height: 1.5;">
                                <strong>1 Anular por Impago:</strong> Invalida las participaciones pendientes; al escanear mostrarán que no son válidas.
                            </p>
                            <p class="text-dark mb-2" style="font-size: 14px; line-height: 1.5;">
                                <strong>2 Asumir Deuda:</strong> Marca las no devueltas como vendidas y genera la deuda correspondiente.
                            </p>
                            <p class="text-dark mb-4" style="font-size: 13.5px;">
                                <strong>Atención:</strong> Esta decisión no podrá deshacerse una vez realizado el escrutinio del sorteo.
                            </p>
                            <div class="d-flex flex-wrap gap-3 justify-content-center">
                                <button type="button" class="btn fw-bold text-white px-4 py-2 lottery-deadline-admin-annul-btn"
                                        style="background-color: #1e2329; border-color: #1e2329; border-radius: 30px; min-width: 170px; font-size: 14.5px;">
                                    Anular
                                </button>
                                <button type="button" class="btn fw-bold text-dark px-4 py-2 lottery-deadline-admin-assume-btn"
                                        style="background-color: #f59e0b; border-color: #f59e0b; border-radius: 30px; min-width: 170px; font-size: 14.5px;">
                                    Aceptar (Asumir deuda)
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
