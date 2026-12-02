<div class="form-card bs">
    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    <h4 class="mb-1 mt-1">Gestión de Códigos Huérfanos</h4>
    <p class="text-muted small mb-3">
        Cuando la administración de lotería vinculada a una participación no tiene configurada la generación de códigos, Partilot deriva la orden según el modo seleccionado abajo. Si la administración sí tiene códigos configurados, siempre se generan en su propia administración.
    </p>

    <form method="POST" action="{{ route('configuration.codigos-huerfanos.settings') }}" class="card border mb-4">
        @csrf
        <div class="card-body">
            <h5 class="card-title mb-3">Modo de derivación</h5>

            @php
                $currentMode = $partilotBillingSettings->orphan_code_routing_mode ?: 'buho_lotero';
            @endphp

            <div class="row g-3">
                <div class="col-md-4">
                    <label class="border rounded p-3 d-block h-100" style="cursor: pointer;">
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="orphan_code_routing_mode" value="buho_lotero" {{ $currentMode === 'buho_lotero' ? 'checked' : '' }}>
                            <span class="form-check-label fw-semibold">Todos al Búho Lotero</span>
                        </div>
                        <small class="text-muted d-block mt-1">
                            Todos los códigos huérfanos se generan automáticamente en la administración seleccionada para El Búho Lotero.
                        </small>
                    </label>
                </div>

                <div class="col-md-4">
                    <label class="border rounded p-3 d-block h-100" style="cursor: pointer;">
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="orphan_code_routing_mode" value="manual" {{ $currentMode === 'manual' ? 'checked' : '' }}>
                            <span class="form-check-label fw-semibold">A elegir (manual)</span>
                        </div>
                        <small class="text-muted d-block mt-1">
                            Las órdenes huérfanas quedan pendientes abajo para que selecciones manualmente la administración de destino orden por orden.
                        </small>
                    </label>
                </div>

                <div class="col-md-4">
                    <label class="border rounded p-3 d-block h-100" style="cursor: pointer;">
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="orphan_code_routing_mode" value="automatico_discriminativo" {{ $currentMode === 'automatico_discriminativo' ? 'checked' : '' }}>
                            <span class="form-check-label fw-semibold">Automático discriminativo</span>
                        </div>
                        <small class="text-muted d-block mt-1">
                            Elige aleatoriamente una administración con códigos activos y la retira de la lista hasta repartir una a todas; al vaciarse la lista las vuelve a incluir.
                        </small>
                    </label>
                </div>
            </div>

            <div class="row mt-3 align-items-end g-3">
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Administración por defecto (El Búho Lotero)</label>
                    <select name="orphan_code_buho_lotero_administration_id" class="form-select">
                        <option value="">-- Detección automática (Búho Lotero / primera disponible) --</option>
                        @foreach($orphanEligibleAdministrations as $adm)
                            <option value="{{ $adm->id }}" {{ (int) ($partilotBillingSettings->orphan_code_buho_lotero_administration_id ?? 0) === (int) $adm->id ? 'selected' : '' }}>
                                {{ $adm->name }} ({{ $adm->province ?? '—' }})
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-6 text-md-end">
                    @if($currentMode === 'automatico_discriminativo')
                        <div class="form-check form-check-inline me-3">
                            <input class="form-check-input" type="checkbox" name="reset_pool" value="1" id="resetPoolCheck">
                            <label class="form-check-label small" for="resetPoolCheck">Reiniciar lista de turno</label>
                        </div>
                    @endif
                    <button type="submit" class="btn btn-primary" style="border-radius: 30px; padding: 8px 24px;">
                        Guardar configuración
                    </button>
                </div>
            </div>

            @if($currentMode === 'automatico_discriminativo')
                <div class="alert alert-light border mt-3 mb-0 small">
                    <strong>Estado de la lista de turno ({{ $orphanEligibleAdministrations->count() }} administraciones elegibles):</strong>
                    @if($orphanPoolAdministrations->isEmpty())
                        Lista vacía — en la próxima orden huérfana volverán a entrar todas las administraciones elegibles.
                    @else
                        Pendientes en el turno actual:
                        @foreach($orphanPoolAdministrations as $pAdm)
                            <span class="badge bg-secondary me-1">{{ $pAdm->name }}</span>
                        @endforeach
                    @endif
                </div>
            @endif
        </div>
    </form>

    <h5 class="mb-2">Órdenes huérfanas pendientes de asignación ({{ $orphanPendingDonations->count() }})</h5>
    <div class="table-responsive mb-4">
        <table class="table table-striped table-centered nowrap w-100">
            <thead class="table-light">
                <tr>
                    <th>Orden</th>
                    <th>Fecha</th>
                    <th>Usuario</th>
                    <th>Entidad / Adm. origen</th>
                    <th>Importe código</th>
                    <th>Asignar administración destino</th>
                </tr>
            </thead>
            <tbody>
                @forelse($orphanPendingDonations as $pending)
                    <tr>
                        <td>#DON{{ str_pad($pending->id, 5, '0', STR_PAD_LEFT) }}</td>
                        <td>{{ $pending->donated_at ? $pending->donated_at->format('d/m/Y H:i') : $pending->created_at?->format('d/m/Y H:i') }}</td>
                        <td>{{ $pending->user?->email ?? '—' }}</td>
                        <td>
                            {{ $pending->entity?->name ?? '—' }}
                            <br><small class="text-muted">{{ $pending->entity?->administration?->name ?? 'Sin administración' }}</small>
                        </td>
                        <td><strong>{{ number_format((float) $pending->importe_codigo, 2, ',', '.') }} €</strong></td>
                        <td>
                            @if($orphanEligibleAdministrations->isEmpty())
                                <span class="text-danger small">No hay administraciones con API de códigos activa.</span>
                            @else
                                <form method="POST" action="{{ route('configuration.codigos-huerfanos.assign', $pending->id) }}" class="d-flex gap-2 align-items-center">
                                    @csrf
                                    <select name="target_administration_id" class="form-select form-select-sm" style="min-width: 220px;" required>
                                        <option value="">Seleccionar administración...</option>
                                        @foreach($orphanEligibleAdministrations as $adm)
                                            <option value="{{ $adm->id }}">{{ $adm->name }}</option>
                                        @endforeach
                                    </select>
                                    <button type="submit" class="btn btn-sm btn-warning fw-semibold" style="border-radius: 20px; white-space: nowrap;">
                                        Asignar y generar
                                    </button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="text-center text-muted">No hay órdenes huérfanas pendientes de asignación manual.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <h5 class="mb-2">Últimos códigos huérfanos derivados</h5>
    <div class="table-responsive">
        <table class="table table-sm table-striped table-centered nowrap w-100">
            <thead class="table-light">
                <tr>
                    <th>Orden</th>
                    <th>Fecha derivación</th>
                    <th>Usuario</th>
                    <th>Adm. origen (sin códigos)</th>
                    <th>Adm. destino</th>
                    <th>Importe</th>
                    <th>Código generado</th>
                </tr>
            </thead>
            <tbody>
                @forelse($orphanAssignedDonations as $assigned)
                    <tr>
                        <td>#DON{{ str_pad($assigned->id, 5, '0', STR_PAD_LEFT) }}</td>
                        <td>{{ $assigned->orphan_assigned_at ? $assigned->orphan_assigned_at->format('d/m/Y H:i') : '—' }}</td>
                        <td>{{ $assigned->user?->email ?? '—' }}</td>
                        <td>{{ $assigned->entity?->administration?->name ?? '—' }}</td>
                        <td><strong>{{ $assigned->targetAdministration?->name ?? 'Partilot' }}</strong></td>
                        <td>{{ number_format((float) $assigned->importe_codigo, 2, ',', '.') }} €</td>
                        <td><code>{{ $assigned->codigo_recarga ?? '—' }}</code></td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="text-center text-muted">Todavía no se ha derivado ningún código huérfano.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
