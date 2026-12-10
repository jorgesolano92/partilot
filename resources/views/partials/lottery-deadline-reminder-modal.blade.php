@if(!empty($lotteryDeadlineModalAlerts))
<div class="modal fade" id="lotteryDeadlineReminderModal" tabindex="-1" aria-labelledby="lotteryDeadlineReminderModalLabel" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 600px;">
        <div class="modal-content border-0 text-center" style="border-radius: 26px; box-shadow: 0 24px 60px rgba(15, 23, 42, 0.22); padding: 10px 14px;">
            <div class="modal-body px-4 py-4">
                <div class="mb-4 px-3 py-3" style="background-color: #ff0000; color: #ffffff; border-radius: 12px;">
                    <h4 class="fw-bold mb-0 text-white" id="lotteryDeadlineReminderModalLabel" style="font-size: 21px; line-height: 1.25;">
                        ⚠️ ¡Atención! Fecha Límite de Devolución
                    </h4>
                </div>

                @foreach($lotteryDeadlineModalAlerts as $alert)
                    <div class="p-3 mb-3 lottery-deadline-alert-item"
                         style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 16px;"
                         data-alert-key="{{ $alert['key'] }}">
                        <p class="text-dark mb-2" style="font-size: 14.5px; line-height: 1.55;">{{ $alert['message'] }}</p>
                        <p class="mb-0 small text-muted">
                            <strong>Sorteo:</strong> {{ $alert['lottery_name'] }}
                            @if(auth()->user()?->isAdministration() || auth()->user()?->isSuperAdmin())
                                · <strong>Entidad:</strong> {{ $alert['entity_name'] }}
                            @endif
                        </p>
                    </div>
                @endforeach

                <p class="mb-4">
                    <a href="{{ route('devolutions.index') }}" class="fw-semibold text-dark text-decoration-underline">
                        Ir al módulo de Devoluciones
                    </a>
                </p>

                <button type="button" class="btn fw-bold text-dark px-5 py-2" id="lotteryDeadlineReminderDismiss"
                        style="background-color: #f59e0b; border-color: #f59e0b; border-radius: 30px; min-width: 200px; font-size: 15px;">
                    Aceptar
                </button>
            </div>
        </div>
    </div>
</div>
@endif
