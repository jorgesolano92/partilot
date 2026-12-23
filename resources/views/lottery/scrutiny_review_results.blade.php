@extends('layouts.layout')

@section('title', 'Revisar Resultados del Sorteo - Escrutinio')

@section('content')
<div class="container-fluid">

    <div class="row">
        <div class="col-12">
            <div class="page-title-box">
                <div class="page-title-right">
                    <ol class="breadcrumb m-0">
                        <li class="breadcrumb-item"><a href="{{ route('lottery.results') }}">Sorteos</a></li>
                        <li class="breadcrumb-item active">Escrutinio · Paso 1</li>
                    </ol>
                </div>
                <h4 class="page-title">Escrutinio · Revisión de Resultados del Sorteo</h4>
            </div>
        </div>
    </div>

    @if(session('error'))
        <div class="row">
            <div class="col-12 show-alerts">
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="ri-error-warning-line me-2"></i>{{ session('error') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            </div>
        </div>
    @endif

    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-body">

                    <h4 class="header-title">
                        Realizar Escrutinio — {{ $lottery->name }}
                        <span class="badge bg-warning float-end">PASO 1 DE 2 · REVISIÓN</span>
                    </h4>

                    <br>

                    <div class="show-alerts">
                        <div class="alert alert-warning mb-3" style="border-radius: 16px;">
                            <i class="ri-shield-check-line me-1"></i>
                            <strong>Comprobación bajo responsabilidad de la Administración ({{ $administration->name }}):</strong>
                            Estos son los resultados cargados en el sistema (solo se muestran los campos rellenados).
                            Si detectas algún error antes de escrutar, puedes modificarlo aquí mismo; al pulsar <strong>Aceptar</strong> en el resumen final se te mostrará lo modificado y solo tendrás que indicar el motivo.
                        </div>
                    </div>

                    <form action="{{ route('lottery.scrutiny-review-next', $lottery->id) }}" method="POST" id="reviewResultsForm">
                        @csrf

                        <div class="row">
                            <div class="col-md-12">
                                <div class="form-card bs" style="min-height: 520px;">

                                    <h4 class="mb-0 mt-1">Datos del Sorteo y Administración</h4>
                                    <small><i>Verifica que el sorteo y los premios oficiales coinciden antes de continuar</i></small>

                                    <div class="form-group mt-2 mb-3">
                                        <div class="row show-content">
                                            <div class="col-2">
                                                <div style="width: calc(100% - 20px); height: 80px; border-radius: 8px; background-color: silver; float: left; margin-right: 20px; background-image: url({{ $lottery->image ? url('uploads/' . $lottery->image) : '' }}); background-size: cover; background-position: center;">
                                                </div>
                                            </div>

                                            <div class="col-2">
                                                <div class="form-group mt-2 mb-3">
                                                    <label class="label-control">Número de Sorteo</label>
                                                    <div class="input-group input-group-merge group-form">
                                                        <div class="input-group-text" style="border-radius: 30px 0 0 30px;">
                                                            <img src="{{ url('assets/form-groups/admin/16.svg') }}" alt="">
                                                        </div>
                                                        <input class="form-control" value="{{ $lottery->name }}" type="text" readonly style="border-radius: 0 30px 30px 0;">
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="col-4">
                                                <div class="form-group mt-2 mb-3">
                                                    <label class="label-control">Nombre del Sorteo</label>
                                                    <div class="input-group input-group-merge group-form">
                                                        <div class="input-group-text" style="border-radius: 30px 0 0 30px;">
                                                            <img src="{{ url('assets/form-groups/admin/17.svg') }}" alt="">
                                                        </div>
                                                        <input class="form-control" value="{{ $lottery->description }}" type="text" readonly style="border-radius: 0 30px 30px 0;">
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="col-4">
                                                <div class="form-group mt-2 mb-3">
                                                    <label class="label-control">Administración</label>
                                                    <div class="input-group input-group-merge group-form">
                                                        <div class="input-group-text" style="border-radius: 30px 0 0 30px;">
                                                            <img src="{{ url('assets/form-groups/admin/14.svg') }}" alt="">
                                                        </div>
                                                        <input class="form-control" value="{{ $administration->name }}" type="text" readonly style="border-radius: 0 30px 30px 0;">
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="row">
                                            <div class="col-4">
                                                <div class="form-group mt-2 mb-3">
                                                    <label class="label-control">Tipo de Sorteo</label>
                                                    <div class="input-group input-group-merge group-form">
                                                        <div class="input-group-text" style="border-radius: 30px 0 0 30px;">
                                                            <img src="{{ url('assets/form-groups/admin/14.svg') }}" alt="">
                                                        </div>
                                                        <input class="form-control" value="{{ $lottery->lotteryType->name ?? 'N/A' }}" type="text" readonly style="border-radius: 0 30px 30px 0;">
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="col-2">
                                                <div class="form-group mt-2 mb-3">
                                                    <label class="label-control">Precio décimo</label>
                                                    <div class="input-group input-group-merge group-form">
                                                        <div class="input-group-text" style="border-radius: 30px 0 0 30px;">
                                                            <img src="{{ url('assets/form-groups/admin/15.svg') }}" alt="">
                                                        </div>
                                                        <input class="form-control" value="{{ $lottery->ticket_price }}" type="text" readonly style="border-radius: 0 30px 30px 0;">
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="col-2">
                                                <div class="form-group mt-2 mb-3">
                                                    <label class="label-control">Fecha Sorteo</label>
                                                    <div class="input-group input-group-merge group-form">
                                                        <div class="input-group-text" style="border-radius: 30px 0 0 30px;">
                                                            <img src="{{ url('assets/form-groups/admin/12.svg') }}" alt="">
                                                        </div>
                                                        <input class="form-control" value="{{ $lottery->draw_date ? $lottery->draw_date->format('d/m/Y') : '—' }}" type="text" readonly style="border-radius: 0 30px 30px 0;">
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <h4 class="mb-0 mt-2">Resultados del Sorteo</h4>
                                    <small><i>Solo se muestran los campos rellenados para este sorteo. Para extracciones múltiples, separar cada número por un guión (-).</i></small>

                                    <div class="mt-3">

                                        @if(!empty($fields['premio_especial']))
                                            <div class="row">
                                                <div class="col-3">
                                                    <div class="form-group mt-1 mb-2">
                                                        <label class="label-control">Premio Especial</label>
                                                        <div class="input-group input-group-merge group-form">
                                                            <input class="form-control edit-mode-field" type="text" name="premio_especial" value="{{ old('premio_especial', $fields['premio_especial']) }}" style="border-radius: 30px;">
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        @endif

                                        @if(!empty($fields['primer_premio']) || !empty($fields['primer_premio_serie']) || !empty($fields['primer_premio_fraccion']) || !empty($fields['reintegros']))
                                            <div class="row">
                                                @if(!empty($fields['primer_premio']))
                                                    <div class="col-3">
                                                        <div class="form-group mt-1 mb-2">
                                                            <label class="label-control">Primer Premio</label>
                                                            <div class="input-group input-group-merge group-form">
                                                                <input class="form-control fw-bold edit-mode-field" type="text" name="primer_premio" value="{{ old('primer_premio', $fields['primer_premio']) }}" style="border-radius: 30px;">
                                                            </div>
                                                        </div>
                                                    </div>
                                                @endif

                                                @if(!empty($fields['primer_premio_serie']))
                                                    <div class="col-2">
                                                        <div class="form-group mt-1 mb-2">
                                                            <label class="label-control">Serie (1.º Premio)</label>
                                                            <div class="input-group input-group-merge group-form">
                                                                <input class="form-control edit-mode-field" type="text" name="primer_premio_serie" value="{{ old('primer_premio_serie', $fields['primer_premio_serie']) }}" style="border-radius: 30px;">
                                                            </div>
                                                        </div>
                                                    </div>
                                                @endif

                                                @if(!empty($fields['primer_premio_fraccion']))
                                                    <div class="col-2">
                                                        <div class="form-group mt-1 mb-2">
                                                            <label class="label-control">Fracción (1.º Premio)</label>
                                                            <div class="input-group input-group-merge group-form">
                                                                <input class="form-control edit-mode-field" type="text" name="primer_premio_fraccion" value="{{ old('primer_premio_fraccion', $fields['primer_premio_fraccion']) }}" style="border-radius: 30px;">
                                                            </div>
                                                        </div>
                                                    </div>
                                                @endif

                                                @if(!empty($fields['reintegros']))
                                                    <div class="col-3">
                                                        <div class="form-group mt-1 mb-2">
                                                            <label class="label-control">Reintegros <small><i>(separados por -)</i></small></label>
                                                            <div class="input-group input-group-merge group-form">
                                                                <input class="form-control edit-mode-field" type="text" name="reintegros" value="{{ old('reintegros', $fields['reintegros']) }}" style="border-radius: 30px;">
                                                            </div>
                                                        </div>
                                                    </div>
                                                @endif
                                            </div>
                                        @endif

                                        @if(!empty($fields['segundo_premio']) || !empty($fields['terceros_premios']))
                                            <div class="row">
                                                @if(!empty($fields['segundo_premio']))
                                                    <div class="col-3">
                                                        <div class="form-group mt-1 mb-2">
                                                            <label class="label-control">Segundo Premio</label>
                                                            <div class="input-group input-group-merge group-form">
                                                                <input class="form-control fw-bold edit-mode-field" type="text" name="segundo_premio" value="{{ old('segundo_premio', $fields['segundo_premio']) }}" style="border-radius: 30px;">
                                                            </div>
                                                        </div>
                                                    </div>
                                                @endif

                                                @if(!empty($fields['terceros_premios']))
                                                    <div class="col-5">
                                                        <div class="form-group mt-1 mb-2">
                                                            <label class="label-control">Terceros Premios <small><i>(separados por -)</i></small></label>
                                                            <div class="input-group input-group-merge group-form">
                                                                <input class="form-control edit-mode-field" type="text" name="terceros_premios" value="{{ old('terceros_premios', $fields['terceros_premios']) }}" style="border-radius: 30px;">
                                                            </div>
                                                        </div>
                                                    </div>
                                                @endif
                                            </div>
                                        @endif

                                        @if(!empty($fields['cuartos_premios']))
                                            <div class="row">
                                                <div class="col-6">
                                                    <div class="form-group mt-1 mb-2">
                                                        <label class="label-control">Cuartos Premios <small><i>(separados por -)</i></small></label>
                                                        <div class="input-group input-group-merge group-form">
                                                            <input class="form-control edit-mode-field" type="text" name="cuartos_premios" value="{{ old('cuartos_premios', $fields['cuartos_premios']) }}" style="border-radius: 30px;">
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        @endif

                                        @if(!empty($fields['quintos_premios']))
                                            <div class="row">
                                                <div class="col-12">
                                                    <div class="form-group mt-1 mb-2">
                                                        <label class="label-control">Quintos Premios <small><i>(separados por -)</i></small></label>
                                                        <div class="input-group input-group-merge group-form">
                                                            <input class="form-control edit-mode-field" type="text" name="quintos_premios" value="{{ old('quintos_premios', $fields['quintos_premios']) }}" style="border-radius: 30px;">
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        @endif

                                        @if(!empty($fields['extracciones_5_cifras']))
                                            <div class="row">
                                                <div class="col-8">
                                                    <div class="form-group mt-1 mb-2">
                                                        <label class="label-control">Extracciones 5 cifras <small><i>(separadas por -)</i></small></label>
                                                        <div class="input-group input-group-merge group-form">
                                                            <input class="form-control edit-mode-field" type="text" name="extracciones_5_cifras" value="{{ old('extracciones_5_cifras', $fields['extracciones_5_cifras']) }}" style="border-radius: 30px;">
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        @endif

                                        @if(!empty($fields['extracciones_4_cifras']))
                                            <div class="row">
                                                <div class="col-8">
                                                    <div class="form-group mt-1 mb-2">
                                                        <label class="label-control">Extracciones 4 cifras <small><i>(separadas por -)</i></small></label>
                                                        <div class="input-group input-group-merge group-form">
                                                            <input class="form-control edit-mode-field" type="text" name="extracciones_4_cifras" value="{{ old('extracciones_4_cifras', $fields['extracciones_4_cifras']) }}" style="border-radius: 30px;">
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        @endif

                                        @if(!empty($fields['extracciones_3_cifras']))
                                            <div class="row">
                                                <div class="col-8">
                                                    <div class="form-group mt-1 mb-2">
                                                        <label class="label-control">Extracciones 3 cifras <small><i>(separadas por -)</i></small></label>
                                                        <div class="input-group input-group-merge group-form">
                                                            <input class="form-control edit-mode-field" type="text" name="extracciones_3_cifras" value="{{ old('extracciones_3_cifras', $fields['extracciones_3_cifras']) }}" style="border-radius: 30px;">
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        @endif

                                        @if(!empty($fields['extracciones_2_cifras']))
                                            <div class="row">
                                                <div class="col-8">
                                                    <div class="form-group mt-1 mb-2">
                                                        <label class="label-control">Extracciones 2 cifras <small><i>(separadas por -)</i></small></label>
                                                        <div class="input-group input-group-merge group-form">
                                                            <input class="form-control edit-mode-field" type="text" name="extracciones_2_cifras" value="{{ old('extracciones_2_cifras', $fields['extracciones_2_cifras']) }}" style="border-radius: 30px;">
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        @endif

                                        @if(!empty($fields['pedrea']))
                                            <div class="row">
                                                <div class="col-12">
                                                    <div class="form-group mt-1 mb-2">
                                                        <label class="label-control">Pedrea <small><i>({{ $pedreasCount }} números cargados, separados por -)</i></small></label>
                                                        <div class="input-group input-group-merge group-form">
                                                            <textarea class="form-control edit-mode-field font-monospace" name="pedrea" rows="5" style="border-radius: 30px; padding: 14px 18px;">{{ old('pedrea', $fields['pedrea']) }}</textarea>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        @endif

                                    </div>

                                    <div class="row mt-4">
                                        <div class="col-6 text-start">
                                            <a href="{{ route('lottery.results') }}" style="border-radius: 30px; width: 200px; background-color: #333; color: #fff; padding: 8px; font-weight: bolder; position: relative; display: inline-block; text-align: center;" class="btn btn-md btn-dark mt-2">
                                                <i class="ri-close-line me-1"></i> Cancelar
                                            </a>
                                        </div>

                                        <div class="col-6 text-end">
                                            <button type="submit" style="border-radius: 30px; width: 220px; background-color: #e78307; color: #333; padding: 8px; font-weight: bolder; position: relative;" class="btn btn-md btn-warning mt-2">
                                                Siguiente <i class="ri-arrow-right-circle-line ms-1"></i>
                                            </button>
                                        </div>
                                    </div>

                                </div>
                            </div>
                        </div>
                    </form>

                </div>
            </div>
        </div>
    </div>

</div>

<style>
.edit-mode-field {
    border-color: #e78307 !important;
    background-color: #fffdf7 !important;
}
.edit-mode-field:focus {
    box-shadow: 0 0 0 0.2rem rgba(231, 131, 7, 0.2) !important;
}
</style>
@endsection
