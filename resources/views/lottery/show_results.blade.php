@extends('layouts.layout')

@section('title', 'Resultados del Sorteo')

@section('content')
<style>
    .res-panel-card {
        border: 1px solid #eef2f6;
        border-radius: 18px;
        box-shadow: 0 4px 18px rgba(15, 23, 42, 0.04);
        background: #ffffff;
    }
    .res-meta-chip {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 30px;
        padding: 5px 13px;
        font-size: 12.5px;
        color: #475569;
    }
    .res-main-prize-card {
        border: 1px solid #e9eef5;
        border-radius: 16px;
        padding: 16px 18px;
        background: #f8fafc;
        height: 100%;
    }
    .res-main-prize-card.is-first {
        background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%);
        border-color: #fde68a;
    }
    .res-main-prize-card.is-special {
        background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%);
        border-color: #bfdbfe;
    }
    .res-prize-label {
        font-size: 11.5px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #64748b;
        margin-bottom: 6px;
    }
    .res-prize-number {
        font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        font-size: 26px;
        font-weight: 800;
        color: #0f172a;
        letter-spacing: 0.06em;
        line-height: 1.1;
    }
    .res-prize-amount {
        font-size: 14px;
        font-weight: 700;
        color: #334155;
        margin-top: 6px;
    }
    .res-group-card {
        border: 1px solid #eef2f6;
        border-radius: 14px;
        padding: 14px 16px;
        background: #ffffff;
    }
    .res-num-pill {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        font-weight: 700;
        font-size: 13.5px;
        padding: 5px 12px;
        border-radius: 10px;
        background: #f1f5f9;
        color: #0f172a;
        border: 1px solid #e2e8f0;
    }
    .res-reintegro-pill {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 34px;
        height: 34px;
        border-radius: 50%;
        background: #e0f2fe;
        color: #0369a1;
        border: 1px solid #bae6fd;
        font-weight: 800;
        font-size: 14px;
    }
</style>

<div class="container-fluid">
    <div class="row">
        <div class="col-12">
            <div class="page-title-box">
                <div class="page-title-right">
                    <ol class="breadcrumb m-0">
                        <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Dashboard</a></li>
                        <li class="breadcrumb-item"><a href="{{ route('lotteries.index') }}">Sorteos</a></li>
                        <li class="breadcrumb-item active">Resultados</li>
                    </ol>
                </div>
                <h4 class="page-title">Resultados del Sorteo: {{ $lottery->name }}</h4>
            </div>
        </div>
    </div>

    <!-- Cabecera del Sorteo -->
    <div class="row mb-3">
        <div class="col-12">
            <div class="card res-panel-card">
                <div class="card-body p-4">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
                        <div class="d-flex align-items-center gap-3">
                            <div style="width: 130px; height: 84px; flex-shrink: 0; border-radius: 12px; overflow: hidden; border: 1px solid #e2e8f0; background: #f8fafc;" class="d-flex align-items-center justify-content-center">
                                @if($lottery->image)
                                    <img src="{{ url('uploads/' . $lottery->image) }}" alt="{{ $lottery->name }}" style="width: 100%; height: 100%; object-fit: cover;">
                                @else
                                    <i class="ri-ticket-2-line text-muted" style="font-size: 28px;"></i>
                                @endif
                            </div>
                            <div>
                                <div class="d-flex align-items-center gap-2 mb-1">
                                    <h3 class="mb-0 fw-bold text-dark">{{ $lottery->name }}</h3>
                                    @if($lottery->status)
                                        <span class="badge rounded-pill bg-success-subtle text-success border border-success-subtle px-3 py-1">Activo</span>
                                    @else
                                        <span class="badge rounded-pill bg-danger-subtle text-danger border border-danger-subtle px-3 py-1">Inactivo</span>
                                    @endif
                                    @if($lottery->result && $lottery->result->results_date)
                                        <span class="badge rounded-pill bg-info-subtle text-info border border-info-subtle px-3 py-1">
                                            Publicado: {{ $lottery->result->results_date->format('d/m/Y H:i') }}
                                        </span>
                                    @endif
                                </div>
                                @if($lottery->description)
                                    <p class="text-muted text-uppercase fw-semibold mb-3" style="font-size: 12.5px;">{{ $lottery->description }}</p>
                                @endif

                                <div class="d-flex flex-wrap gap-2">
                                    <span class="res-meta-chip">
                                        <i class="ri-price-tag-3-line text-muted"></i>
                                        {{ $lottery->lotteryType->name ?? 'N/A' }}
                                    </span>
                                    <span class="res-meta-chip">
                                        <i class="ri-calendar-event-line text-muted"></i>
                                        {{ $lottery->draw_date ? $lottery->draw_date->format('d/m/Y') : 'N/A' }}
                                        @if($lottery->draw_time) · {{ $lottery->draw_time->format('H:i') }} @endif
                                    </span>
                                    <span class="res-meta-chip">
                                        <i class="ri-ticket-2-line text-muted"></i>
                                        Décimo: <strong>{{ $lottery->ticket_price ? number_format($lottery->ticket_price, 2, ',', '.') . ' €' : 'N/A' }}</strong>
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div class="d-flex flex-wrap gap-2">
                            <a href="{{ route('lotteries.index') }}" class="btn btn-light rounded-pill px-3 border">
                                <i class="ri-arrow-left-line me-1"></i> Volver
                            </a>
                            <a href="{{ route('lottery.edit-results', $lottery->id) }}" class="btn btn-outline-dark rounded-pill px-3">
                                <i class="ri-edit-box-line me-1"></i> Editar manualmente
                            </a>
                            @if($lottery->result)
                                <a href="{{ route('lottery.official-list-pdf', $lottery->id) }}" target="_blank" rel="noopener" class="btn btn-outline-primary rounded-pill px-3">
                                    <i class="ri-file-pdf-line me-1"></i>
                                    {{ $lottery->result->official_list_pdf_path ? 'Ver Lista Oficial PDF' : 'Lista Oficial PDF' }}
                                </a>
                                <form action="{{ route('lottery.generate-draft-scrutinies', $lottery->id) }}" method="POST" class="d-inline">
                                    @csrf
                                    <button type="submit" class="btn btn-outline-warning rounded-pill px-3" title="Forzar regeneración de borradores de escrutinio (sin tocar los confirmados)">
                                        <i class="ri-refresh-line me-1"></i> Regenerar borradores
                                    </button>
                                </form>
                                <a href="{{ route('scrutiny.index') }}" class="btn btn-dark rounded-pill px-3">
                                    <i class="ri-calculator-line me-1"></i> Ir a Escrutinio
                                </a>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @if($lottery->result)
        @php
            $r = $lottery->result;
            $hasSpecial = is_array($r->premio_especial) && (!empty($r->premio_especial['decimo']) || !empty($r->premio_especial['prize']));
        @endphp

        <div class="row mb-3">
            <div class="col-12">
                <div class="card res-panel-card">
                    <div class="card-body p-4">
                        <h5 class="fw-bold text-dark mb-3">Premios Principales</h5>
                        <div class="row g-3 mb-4">
                            @if($hasSpecial)
                                <div class="col-md-4">
                                    <div class="res-main-prize-card is-special">
                                        <div class="res-prize-label text-primary">Premio Especial</div>
                                        <div class="res-prize-number">{{ $r->premio_especial['decimo'] ?? '—' }}</div>
                                        <div class="res-prize-amount">
                                            {{ isset($r->premio_especial['prize']) ? number_format($r->premio_especial['prize'] / 100, 2, ',', '.') . ' €' : '—' }}
                                        </div>
                                        @if(!empty($r->premio_especial['fraccion']) || !empty($r->premio_especial['serie']))
                                            <div class="text-muted small mt-1">
                                                Fracción {{ $r->premio_especial['fraccion'] ?? '—' }} · Serie {{ $r->premio_especial['serie'] ?? '—' }}
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            @endif

                            @if($r->primer_premio)
                                <div class="col-md-4">
                                    <div class="res-main-prize-card is-first">
                                        <div class="res-prize-label" style="color: #b45309;">1º Premio</div>
                                        <div class="res-prize-number">{{ $r->primer_premio['decimo'] ?? '—' }}</div>
                                        <div class="res-prize-amount" style="color: #92400e;">
                                            {{ isset($r->primer_premio['prize']) ? number_format($r->primer_premio['prize'] / 100, 2, ',', '.') . ' € / décimo' : '—' }}
                                        </div>
                                    </div>
                                </div>
                            @endif

                            @if($r->segundo_premio)
                                <div class="col-md-4">
                                    <div class="res-main-prize-card">
                                        <div class="res-prize-label">2º Premio</div>
                                        <div class="res-prize-number">{{ $r->segundo_premio['decimo'] ?? '—' }}</div>
                                        <div class="res-prize-amount">
                                            {{ isset($r->segundo_premio['prize']) ? number_format($r->segundo_premio['prize'] / 100, 2, ',', '.') . ' € / décimo' : '—' }}
                                        </div>
                                    </div>
                                </div>
                            @endif
                        </div>

                        @foreach([
                            ['title' => 'Terceros Premios', 'items' => $r->terceros_premios ?? []],
                            ['title' => 'Cuartos Premios', 'items' => $r->cuartos_premios ?? []],
                            ['title' => 'Quintos Premios', 'items' => $r->quintos_premios ?? []],
                        ] as $tier)
                            @if(!empty($tier['items']) && count($tier['items']) > 0)
                                <div class="res-group-card mb-3">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <span class="fw-bold text-dark" style="font-size: 13.5px;">{{ $tier['title'] }}</span>
                                        @if(isset($tier['items'][0]['prize']))
                                            <span class="badge rounded-pill bg-light text-dark border">
                                                {{ number_format($tier['items'][0]['prize'] / 100, 2, ',', '.') }} € / décimo
                                            </span>
                                        @endif
                                    </div>
                                    <div class="d-flex flex-wrap gap-2">
                                        @foreach($tier['items'] as $premio)
                                            <span class="res-num-pill">{{ $premio['decimo'] ?? '—' }}</span>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        @endforeach

                        <div class="row g-3 mt-1">
                            @foreach([
                                ['title' => 'Extracciones de 5 Cifras', 'items' => $r->extracciones_cinco_cifras ?? []],
                                ['title' => 'Extracciones de 4 Cifras', 'items' => $r->extracciones_cuatro_cifras ?? []],
                                ['title' => 'Extracciones de 3 Cifras', 'items' => $r->extracciones_tres_cifras ?? []],
                                ['title' => 'Extracciones de 2 Cifras', 'items' => $r->extracciones_dos_cifras ?? []],
                            ] as $ext)
                                @if(!empty($ext['items']) && count($ext['items']) > 0)
                                    <div class="col-md-6">
                                        <div class="res-group-card h-100">
                                            <div class="d-flex justify-content-between align-items-center mb-2">
                                                <span class="fw-bold text-dark" style="font-size: 13.5px;">{{ $ext['title'] }}</span>
                                                @if(isset($ext['items'][0]['prize']))
                                                    <span class="badge rounded-pill bg-light text-dark border">
                                                        {{ number_format($ext['items'][0]['prize'] / 100, 2, ',', '.') }} € / décimo
                                                    </span>
                                                @endif
                                            </div>
                                            <div class="d-flex flex-wrap gap-2">
                                                @foreach($ext['items'] as $extraccion)
                                                    <span class="res-num-pill">{{ $extraccion['decimo'] ?? '—' }}</span>
                                                @endforeach
                                            </div>
                                        </div>
                                    </div>
                                @endif
                            @endforeach

                            @if($r->reintegros && count($r->reintegros) > 0)
                                <div class="col-md-6">
                                    <div class="res-group-card h-100">
                                        <div class="d-flex justify-content-between align-items-center mb-2">
                                            <span class="fw-bold text-dark" style="font-size: 13.5px;">Reintegros</span>
                                            @if(isset($r->reintegros[0]['prize']))
                                                <span class="badge rounded-pill bg-light text-dark border">
                                                    {{ number_format($r->reintegros[0]['prize'] / 100, 2, ',', '.') }} € / décimo
                                                </span>
                                            @endif
                                        </div>
                                        <div class="d-flex flex-wrap gap-2">
                                            @foreach($r->reintegros as $reintegro)
                                                <span class="res-reintegro-pill">{{ $reintegro['decimo'] ?? '—' }}</span>
                                            @endforeach
                                        </div>
                                    </div>
                                </div>
                            @endif
                        </div>

                        @if(is_array($r->pedreas) && count($r->pedreas) > 0)
                            <div class="alert alert-light border mt-3 mb-0 d-flex justify-content-between align-items-center" style="border-radius: 12px;">
                                <span><i class="ri-list-check me-1"></i> <strong>Pedreas cargadas:</strong> {{ count($r->pedreas) }} números</span>
                                <a href="{{ route('lottery.edit-results', $lottery->id) }}" class="btn btn-sm btn-outline-dark rounded-pill px-3">Ver / editar pedreas</a>
                            </div>
                        @endif

                        @php
                            $officialPdfUrl = $r->official_list_pdf_url ?: app(\App\Services\LotteryResultSyncService::class)->buildOfficialListPdfUrl($lottery);
                        @endphp
                        <div class="res-group-card mt-3 d-flex flex-wrap align-items-center justify-content-between gap-2" style="background: #f8fafc;">
                            <div>
                                <div class="fw-bold text-dark" style="font-size: 13.5px;">
                                    <i class="ri-file-pdf-line text-danger me-1"></i> Lista Oficial de Premios (PDF SELAE)
                                </div>
                                <div class="text-muted small">
                                    @if($r->official_list_pdf_path)
                                        Almacenada en el sistema
                                        @if($r->official_list_pdf_downloaded_at)
                                            · {{ $r->official_list_pdf_downloaded_at->format('d/m/Y H:i') }}
                                        @endif
                                    @else
                                        Aún no almacenada localmente.
                                        @if($officialPdfUrl)
                                            <a href="{{ $officialPdfUrl }}" target="_blank" rel="noopener">Abrir PDF oficial en SELAE</a>
                                        @endif
                                    @endif
                                </div>
                            </div>
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <form action="{{ route('lottery.official-list-pdf.sync', $lottery->id) }}" method="POST" class="d-inline">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-outline-dark rounded-pill px-3">
                                        <i class="ri-refresh-line me-1"></i> Descargar de SELAE
                                    </button>
                                </form>
                                <form action="{{ route('lottery.official-list-pdf.sync', $lottery->id) }}" method="POST" enctype="multipart/form-data" class="d-inline-flex align-items-center gap-1">
                                    @csrf
                                    <input type="file" name="official_list_pdf_file" accept="application/pdf" class="form-control form-control-sm" style="max-width: 210px;" required>
                                    <button type="submit" class="btn btn-sm btn-dark rounded-pill px-3">
                                        Subir PDF
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @else
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-body text-center">
                        <div class="alert alert-warning" role="alert">
                            <i class="ri-alert-line me-2"></i>
                            <strong>No hay resultados disponibles</strong><br>
                            Los resultados de este sorteo aún no han sido publicados o no se han obtenido desde la API.
                        </div>
                        
                        <!-- Formulario para obtener resultados desde SELAE (automático o URL opcional) -->
                        <div class="mt-3">
                            <h6>Obtener Resultados desde SELAE</h6>
                            <p class="text-muted small mb-3">
                                El sistema consulta automáticamente la API oficial de SELAE para la fecha del sorteo ({{ $lottery->draw_date ? $lottery->draw_date->format('d/m/Y') : '—' }}). También puedes indicar una URL alternativa si fuera necesario.
                            </p>
                            <div id="fetchResultsFeedback" class="mt-3 d-none"></div>
                            <form id="fetchResultsForm" class="row g-3 justify-content-center">
                                @csrf
                                <input type="hidden" name="lottery_id" value="{{ $lottery->id }}">
                                <div class="col-md-7">
                                    <input type="url" class="form-control" name="api_url"
                                           placeholder="Opcional: URL personalizada (dejar vacío para usar SELAE automáticamente)">
                                </div>
                                <div class="col-md-4">
                                    <button type="submit" class="btn btn-primary w-100">
                                        <i class="ri-download-line me-1"></i>
                                        Obtener Resultados SELAE
                                    </button>
                                </div>
                            </form>

                            @if($lottery->draw_date)
                                @php
                                    $selaeDirectUrl = app(\App\Services\LotteryResultSyncService::class)->buildSelaeUrlForDate($lottery->draw_date);
                                @endphp
                                <hr class="my-4">
                                <div class="text-start">
                                    <h6 class="mb-1">Importar JSON desde tu navegador (respaldo si SELAE bloquea al servidor)</h6>
                                    <p class="text-muted small mb-2">
                                        1. Abre la URL oficial de SELAE en tu navegador, copia todo el texto JSON y pégalo abajo.
                                    </p>
                                    <div class="mb-3">
                                        <a href="{{ $selaeDirectUrl }}" target="_blank" rel="noopener" class="btn btn-outline-dark btn-sm rounded-pill px-3">
                                            <i class="ri-external-link-line me-1"></i> 1. Abrir JSON SELAE ({{ $lottery->draw_date->format('d/m/Y') }})
                                        </a>
                                    </div>
                                    <div id="importJsonFeedback" class="d-none"></div>
                                    <form id="importResultsJsonForm">
                                        @csrf
                                        <input type="hidden" name="lottery_id" value="{{ $lottery->id }}">
                                        <div class="mb-2">
                                            <textarea class="form-control" name="raw_json" rows="4" placeholder="2. Pega aquí el JSON devuelto por SELAE..." required></textarea>
                                        </div>
                                        <button type="submit" class="btn btn-dark rounded-pill px-4">
                                            <i class="ri-upload-2-line me-1"></i> 3. Importar y guardar resultados
                                        </button>
                                    </form>
                                </div>
                            @endif

                            <hr class="my-4">
                            <div class="text-start d-flex flex-wrap align-items-center justify-content-between gap-2">
                                <div>
                                    <h6 class="mb-1 text-danger"><i class="ri-tools-line me-1"></i> Modo emergencia (carga manual)</h6>
                                    <p class="text-muted small mb-0">
                                        Si SELAE no responde y necesitas cargar los premios manualmente al instante, usa el editor manual completo.
                                    </p>
                                </div>
                                <a href="{{ route('lottery.edit-results', $lottery->id) }}" class="btn btn-outline-danger rounded-pill px-4">
                                    <i class="ri-edit-box-line me-1"></i> Introducir resultados a mano
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>

@endsection

@section('scripts')
<script>
$(document).ready(function() {
    // Manejar envío del formulario para obtener resultados
    $('#fetchResultsForm').on('submit', function(e) {
        e.preventDefault();
        
        const form = $(this);
        const submitBtn = form.find('button[type="submit"]');
        const originalText = submitBtn.html();
        const feedback = $('#fetchResultsFeedback');

        function showFeedback(isSuccess, msg) {
            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    icon: isSuccess ? 'success' : 'error',
                    title: isSuccess ? '¡Éxito!' : 'Error',
                    text: msg,
                    confirmButtonText: 'OK'
                }).then(() => {
                    if (isSuccess) window.location.reload();
                });
                return;
            }
            feedback
                .removeClass('d-none alert-success alert-danger')
                .addClass('alert ' + (isSuccess ? 'alert-success' : 'alert-danger'))
                .text(msg);
            if (isSuccess) {
                setTimeout(() => window.location.reload(), 800);
            }
        }
        
        feedback.addClass('d-none').text('');
        // Cambiar texto del botón
        submitBtn.html('<i class="ri-loader-4-line me-1"></i> Obteniendo...');
        submitBtn.prop('disabled', true);
        
        $.ajax({
            url: '{{ route("lottery.fetch-results") }}',
            method: 'POST',
            data: form.serialize(),
            success: function(response) {
                if (response.success) {
                    showFeedback(true, response.message);
                } else {
                    showFeedback(false, response.message || 'No se pudieron obtener los resultados.');
                }
            },
            error: function(xhr) {
                let message = 'Error al obtener los resultados';
                if (xhr.responseJSON && xhr.responseJSON.message) {
                    message = xhr.responseJSON.message;
                }
                showFeedback(false, message);
            },
            complete: function() {
                // Restaurar botón
                submitBtn.html(originalText);
                submitBtn.prop('disabled', false);
            }
        });
    });

    $('#importResultsJsonForm').on('submit', function(e) {
        e.preventDefault();
        const form = $(this);
        const submitBtn = form.find('button[type="submit"]');
        const originalText = submitBtn.html();
        const feedback = $('#importJsonFeedback');

        feedback.addClass('d-none').text('');
        submitBtn.html('<i class="ri-loader-4-line me-1"></i> Importando...').prop('disabled', true);

        $.ajax({
            url: '{{ route("lottery.import-results-json") }}',
            method: 'POST',
            data: form.serialize(),
            success: function(response) {
                if (response.success) {
                    feedback.removeClass('d-none alert-danger').addClass('alert alert-success').text(response.message);
                    setTimeout(() => window.location.reload(), 700);
                } else {
                    feedback.removeClass('d-none alert-success').addClass('alert alert-danger').text(response.message || 'No se pudo importar el JSON.');
                }
            },
            error: function(xhr) {
                let message = 'Error al importar el JSON';
                if (xhr.responseJSON && xhr.responseJSON.message) {
                    message = xhr.responseJSON.message;
                }
                feedback.removeClass('d-none alert-success').addClass('alert alert-danger').text(message);
            },
            complete: function() {
                submitBtn.html(originalText).prop('disabled', false);
            }
        });
    });
});
</script>
@endsection 