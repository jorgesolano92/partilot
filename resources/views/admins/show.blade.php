@extends('layouts.layout')

@section('title','Administraciones')

@section('content')

<style>
	
	.form-wizard-element, .form-wizard-element label {
		cursor: pointer;
	}
	.form-check-input:checked {
		border-color: #333;
	}
</style>

<!-- Start Content-->
<div class="container-fluid">
    
    <div class="row">
        <div class="col-12">
            <div class="page-title-box">
            	<div class="page-title-right">
                    <ol class="breadcrumb m-0">
                        <li class="breadcrumb-item"><a href="javascript: void(0);">Administraciones</a></li>
                        <li class="breadcrumb-item active">Administración</li>
                    </ol>
                </div>
                <h4 class="page-title">Administraciones</h4>
            </div>
        </div>
    </div>     

    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-body">

                    @if(session('success'))
                        <div class="alert alert-success">{{ session('success') }}</div>
                    @endif
                    @if(session('error'))
                        <div class="alert alert-danger">{{ session('error') }}</div>
                    @endif
                    @if(session('warning'))
                        <div class="alert alert-warning">{{ session('warning') }}</div>
                    @endif

            		<div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
            			<h4 class="header-title mb-0">
	                    	Datos Administración
	                    </h4>
	                    @if(auth()->user()?->isSuperAdmin() && !session('impersonator_user_id'))
	                    	<form method="POST" action="{{ route('impersonate.administration', $administration->id) }}" class="m-0">
	                    		@csrf
	                    		<button type="submit" class="btn btn-dark rounded-pill px-3 btn-sm">
	                    			<i class="ri-user-shared-line me-1"></i> Entrar como esta administración
	                    		</button>
	                    	</form>
	                    @endif
            		</div>

                    <br>

                    <div class="row pl-detail-row">
                    	
                    	<div class="col-md-3 pl-detail-sidebar">

                    		<ul class="form-card bs mb-3 nav">

                    			<li class="nav-item">
	                    			<div class="form-wizard-element active" data-bs-toggle="tab" data-bs-target="#datos_legales">
	                    				
	                    				<span>
	                    					&nbsp;&nbsp;
	                    				</span>

	                    				<img src="{{url('assets/admin.svg')}}" alt="">

	                    				<label>
	                    					Datos administración
	                    				</label>

	                    			</div>
                    			</li>

	                    		<li class="nav-item">
	                    			<div class="form-wizard-element" data-bs-toggle="tab" data-bs-target="#datos_contacto">
	                    				
	                    				<span>
	                    					&nbsp;&nbsp;
	                    				</span>

	                    				<img src="{{url('assets/gestor.svg')}}" alt="">

	                    				<label>
	                    					Datos Gestor
	                    				</label>

	                    			</div>

	                    		</li>

	                    		<li class="nav-item">

	                    			<div class="form-wizard-element" data-bs-toggle="tab" data-bs-target="#configuracion_api">
	                    				
	                    				<span>
	                    					&nbsp;&nbsp;
	                    				</span>

	                    				<img src="{{url('assets/api.svg')}}" alt="">

	                    				<label>
	                    					Configuración API
	                    				</label>

	                    			</div>
	                    		</li>
                    			
                    		</ul>

                    		<div class="form-card show-content bs mb-3">
                    			<h4 class="mb-0 mt-1">
                    				Página web
                    			</h4>
                    			<small><i>Este campo no es obligatorio</i></small>

                    			<div class="form-group mt-2">
	                    			<label class="label-control">Web</label>

	                    			<div class="input-group input-group-merge group-form" style="border: none">

	                                    <div class="input-group-text" style="border-radius: 30px 0 0 30px;">
	                                        <img src="{{url('assets/form-groups/admin/0.svg')}}" alt="">
	                                    </div>

	                                    <input readonly="" value="{{$administration->web ?? ''}}" class="form-control" type="text" placeholder="www.administracion.es" style="border-radius: 0 30px 30px 0;">
	                                </div>
                    			</div>
                    		</div>

                    		<div class="form-card bs mb-3">
                    			<h4 class="mb-0 mt-1">
                    				Estado Administración
                    			</h4>
                    			<small><i>Bloquea o desbloquea la administración</i></small>

                    			@php
                    				$statusValue = $administration->status;
                    				if ($statusValue === null || $statusValue === -1) {
                    					$statusText = 'Pendiente';
                    					$statusPillClass = 'is-pending';
                    				} elseif ((int) $statusValue === 1) {
                    					$statusText = 'Activo';
                    					$statusPillClass = 'is-active';
                    				} elseif ((int) $statusValue === 3) {
                    					$statusText = 'Bloqueado';
                    					$statusPillClass = 'is-blocked';
                    				} else {
                    					$statusText = 'Inactivo';
                    					$statusPillClass = 'is-inactive';
                    				}
                    			@endphp

                    			<div class="pl-entity-status-box">
                    				<div>
                    					<div class="small text-muted mb-1">Estado actual</div>
                    					<span class="pl-status-pill {{ $statusPillClass }}" id="admin-status-pill">{{ $statusText }}</span>
                    				</div>
                    				<button type="button" class="pl-btn-pill-dark" id="admin-toggle-status" title="Cambiar estado">
                    					Cambiar
                    				</button>
                    			</div>
                    		</div>

                    		<a href="{{url('administrations')}}" style="border-radius: 30px; width: 200px; background-color: #333; color: #fff; padding: 8px; font-weight: bolder;" class="btn btn-md btn-light pl-detail-back">
                    						<i style="top: 6px; left: 32%; font-size: 18px; position: absolute;" class="ri-arrow-left-circle-line"></i> <span style="display: block; margin-left: 16px;">Atrás</span></a>
                    	</div>
                    	<div class="col-md-9">

                    		<div class="tabbable show-content">
                    			
                    			<div class="tab-content p-0">
                    				
                    				<div class="tab-pane fade active show" id="datos_legales">
                    					<div class="form-card bs">
			                    			<h4 class="mb-0 mt-1">
			                    				Datos legales de la administración

			                    				<a href="{{url('administrations/edit/'.$administration->id)}}" class="btn btn-light float-end" style="border: 1px solid silver; border-radius: 30px;"> 
			                    				<img src="{{url('assets/form-groups/edit.svg')}}" alt="">
			                    				Editar</a>
			                    			</h4>
			                    			<small><i>Todos los campos son obligatorios</i></small>
			                    			<div style="clear: both;"></div>

			                    			<div class="form-group mt-2 mb-3">

			                    				<div class="row entity-profile-head align-items-center g-2">
			                    					<div class="col-auto">
				                    						@php $adminLogoUrl = $administration->logoPublicUrl(); @endphp
					                    				<div class="photo-preview-3 logo-round"@if($adminLogoUrl) style="background-image: url('{{ $adminLogoUrl }}'); background-size: cover; background-position: center;"@endif>
					                    					@unless($adminLogoUrl)
					                    						<i class="ri-account-circle-fill"></i>
					                    					@endunless
					                    				</div>
			                    					</div>

			                    					<div class="col min-w-0 text-center text-sm-start mt-2 mt-sm-0">
			                    						<h4 class="mt-0 mb-0">{{$administration->name ?? 'Sin nombre'}}</h4>
			                    						<small>@if($administration->manager?->hasContactData()){{ $administration->manager->resolvedContactFullName() }}@else Sin gestor principal @endif</small>
			                    					</div>
			                    				</div>

			                    				<div style="clear: both;"></div>
			                    			</div>

			                    			
			                    			<br>

			                    			<div>
			                    				<div class="row">
			                    					
			                    					<div class="col-3">
			                    						<div class="form-group mt-2 mb-3">
			                    							<label class="label-control">Nombre comercial</label>

							                    			<div class="input-group input-group-merge group-form">

							                                    <div class="input-group-text" style="border-radius: 30px 0 0 30px;">
							                                        <img src="{{url('assets/form-groups/admin/1.svg')}}" alt="">
							                                    </div>

							                                    <input readonly="" value="{{$administration->name ?? ''}}" class="form-control" type="text" placeholder="Nombre Administración" style="border-radius: 0 30px 30px 0;">
							                                </div>
						                    			</div>
			                    					</div>
			                    					<div class="col-2">
			                    						<div class="form-group mt-2 mb-3">
			                    							<label class="label-control">Nº Receptor</label>

							                    			<div class="input-group input-group-merge group-form">

							                                    <div class="input-group-text" style="border-radius: 30px 0 0 30px;">
							                                        <img src="{{url('assets/form-groups/admin/2.svg')}}" alt="">
							                                    </div>

							                                    <input readonly="" value="{{$administration->receiving ?? ''}}" class="form-control" type="text" placeholder="00000" style="border-radius: 0 30px 30px 0;">
							                                </div>
						                    			</div>
						                    		</div>
			                    					<div class="col-2">
			                    						<div class="form-group mt-2 mb-3">
			                    							<label class="label-control">Nº Administración</label>

							                    			<div class="input-group input-group-merge group-form">

							                                    <div class="input-group-text" style="border-radius: 30px 0 0 30px;">
							                                        <img src="{{url('assets/form-groups/admin/2.svg')}}" alt="">
							                                    </div>

							                                    <input readonly="" value="{{$administration->admin_number ?? ''}}" class="form-control" type="text" placeholder="—" style="border-radius: 0 30px 30px 0;">
							                                </div>
						                    			</div>
						                    		</div>
			                    					<div class="col-5">
			                    						<div class="form-group mt-2 mb-3">
			                    							<label class="label-control">Nombre Autónomo / Sociedad</label>

							                    			<div class="input-group input-group-merge group-form">

							                                    <div class="input-group-text" style="border-radius: 30px 0 0 30px;">
							                                        <img src="{{url('assets/form-groups/admin/3.svg')}}" alt="">
							                                    </div>

							                                    <input readonly="" value="{{$administration->society ?? ''}}" class="form-control" type="text" placeholder="José Andrés / Administración S.L.U." style="border-radius: 0 30px 30px 0;">
							                                </div>
						                    			</div>
			                    					</div>

			                    					<div class="col-3">
			                    						<div class="form-group mt-2 mb-3">
			                    							<label class="label-control">NIF/CIF</label>

							                    			<div class="input-group input-group-merge group-form">

							                                    <div class="input-group-text" style="border-radius: 30px 0 0 30px;">
							                                        <img src="{{url('assets/form-groups/admin/4.svg')}}" alt="">
							                                    </div>

							                                    <input readonly="" value="{{$administration->nif_cif ?? ''}}" class="form-control" type="text" placeholder="B26262626" style="border-radius: 0 30px 30px 0;">
							                                </div>
						                    			</div>
			                    					</div>

			                    					<div class="col-3">
			                    						<div class="form-group mt-2 mb-3">
			                    							<label class="label-control">Provincia</label>

							                    			<div class="input-group input-group-merge group-form">

							                                    <div class="input-group-text" style="border-radius: 30px 0 0 30px;">
							                                        <img src="{{url('assets/form-groups/admin/5.svg')}}" alt="">
							                                    </div>

							                                    <input readonly="" value="{{$administration->province ?? ''}}" class="form-control" type="text" placeholder="Provincia" style="border-radius: 0 30px 30px 0;">
							                                </div>
						                    			</div>
			                    					</div>

			                    					<div class="col-4">
			                    						<div class="form-group mt-2 mb-3">
			                    							<label class="label-control">Localidad</label>

							                    			<div class="input-group input-group-merge group-form">

							                                    <div class="input-group-text" style="border-radius: 30px 0 0 30px;">
							                                        <img src="{{url('assets/form-groups/admin/6.svg')}}" alt="">
							                                    </div>

							                                    <input readonly="" value="{{$administration->city ?? ''}}" class="form-control" type="text" placeholder="Localidad" style="border-radius: 0 30px 30px 0;">
							                                </div>
						                    			</div>
			                    					</div>

			                    					<div class="col-2">
			                    						<div class="form-group mt-2 mb-3">
			                    							<label class="label-control">Código Postal</label>

							                    			<div class="input-group input-group-merge group-form">

							                                    <div class="input-group-text" style="border-radius: 30px 0 0 30px;">
							                                        <img src="{{url('assets/form-groups/admin/7.svg')}}" alt="">
							                                    </div>

							                                    <input readonly="" value="{{$administration->postal_code ?? ''}}" class="form-control" type="text" placeholder="C.P." style="border-radius: 0 30px 30px 0;">
							                                </div>
						                    			</div>
			                    					</div>

			                    					<div class="col-5">
			                    						<div class="form-group mt-2 mb-3">
			                    							<label class="label-control">Dirección</label>

							                    			<div class="input-group input-group-merge group-form">

							                                    <div class="input-group-text" style="border-radius: 30px 0 0 30px;">
							                                        <img src="{{url('assets/form-groups/admin/8.svg')}}" alt="">
							                                    </div>

							                                    <input readonly="" value="{{$administration->address ?? ''}}" class="form-control" type="text" placeholder="Dirección" style="border-radius: 0 30px 30px 0;">
							                                </div>
						                    			</div>
			                    					</div>

			                    					<div class="col-4">
			                    						<div class="form-group mt-2 mb-3">
			                    							<label class="label-control">Email</label>

							                    			<div class="input-group input-group-merge group-form">

							                                    <div class="input-group-text" style="border-radius: 30px 0 0 30px;">
							                                        <img src="{{url('assets/form-groups/admin/9.svg')}}" alt="">
							                                    </div>

							                                    <input readonly="" value="{{$administration->email ?? ''}}" class="form-control" type="email" placeholder="ejemplo@cuentaemail.com" style="border-radius: 0 30px 30px 0;">
							                                </div>
						                    			</div>
			                    					</div>

			                    					<div class="col-3">
			                    						<div class="form-group mt-2 mb-3">
			                    							<label class="label-control">Teléfono</label>

							                    			<div class="input-group input-group-merge group-form">

							                                    <div class="input-group-text" style="border-radius: 30px 0 0 30px;">
							                                        <img src="{{url('assets/form-groups/admin/10.svg')}}" alt="">
							                                    </div>

							                                    <input readonly="" value="{{$administration->phone ?? ''}}" class="form-control" type="phone" placeholder="940 200 200" style="border-radius: 0 30px 30px 0;">
							                                </div>
						                    			</div>
			                    					</div>

			                    				</div>

			                    				@if(isset($panelUser) && $panelUser)
			                    				<div class="pl-entity-section">
			                    					<div class="pl-entity-section-head">
			                    						<div>
			                    							<h4 class="mb-0 mt-0">Acceso al panel web</h4>
			                    							<small class="text-muted">Formato: Nº Receptor + 3 últimos del Nº Administración (si no hay nº administración, solo el receptor). El correo con el enlace se envía al email de contacto de la administración.</small>
			                    						</div>
			                    					</div>
			                    					<div class="row align-items-end mt-2 g-3">
			                    						<div class="col-md-4">
			                    							<label class="label-control">Usuario de acceso</label>
			                    							<div class="input-group input-group-merge group-form">
			                    								<div class="input-group-text" style="border-radius: 30px 0 0 30px;">
			                    									<i class="ri-user-line"></i>
			                    								</div>
			                    								<input readonly class="form-control" value="{{ $panelUser->panel_login_username ?? '—' }}" style="border-radius: 0 30px 30px 0;">
			                    							</div>
			                    						</div>
			                    						<div class="col-md-8">
			                    							@php
			                    								$panelAccessEmail = trim((string) ($administration->email ?? ''));
			                    								$panelAccessEmailValid = $panelAccessEmail !== '' && filter_var($panelAccessEmail, FILTER_VALIDATE_EMAIL);
			                    							@endphp
			                    							<div class="pl-entity-actions">
			                    								<button type="button"
			                    									class="pl-btn-pill-dark"
			                    									@if(! $panelAccessEmailValid) disabled title="La administración no tiene un email válido" @endif
			                    									data-bs-toggle="modal"
			                    									data-bs-target="#partilot-send-access-modal">
			                    									<i class="ri-mail-send-line"></i> {{ $administration->hasSignedContract() ? 'Reenviar credenciales de acceso' : 'Enviar correo de acceso al panel' }}
			                    								</button>
			                    								<a href="{{ route('administrations.edit', $administration->id) }}" class="pl-btn-pill-outline">Cambiar contraseña del panel</a>
			                    							</div>
			                    							@unless($panelAccessEmailValid)
			                    								<small class="text-danger d-block mt-1">No se puede enviar: el email de la administración está vacío o no es válido.</small>
			                    							@endunless
			                    							<form method="post" action="{{ route('administrations.send-panel-access', $administration) }}" class="d-none" id="send-panel-access-form">
			                    								@csrf
			                    							</form>
			                    							<div class="modal fade" id="partilot-send-access-modal" tabindex="-1" aria-hidden="true">
			                    								<div class="modal-dialog modal-dialog-centered">
			                    									<div class="modal-content" style="border-radius: 16px;">
			                    										<div class="modal-header border-0">
			                    											<h5 class="modal-title">Confirmar envío de acceso</h5>
			                    											<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
			                    										</div>
			                    										<div class="modal-body">
			                    											<p class="mb-2">Se enviará el correo de acceso al panel a:</p>
			                    											<p class="fw-bold mb-0">{{ $panelAccessEmail ?: '—' }}</p>
			                    										</div>
			                    										<div class="modal-footer border-0">
			                    											<button type="button" class="btn btn-light" data-bs-dismiss="modal" style="border-radius: 30px;">Cancelar</button>
			                    											<button type="button" class="btn btn-dark" id="btn-confirm-send-panel-access" style="border-radius: 30px;">Confirmar envío</button>
			                    										</div>
			                    									</div>
			                    								</div>
			                    							</div>
			                    							<script>
			                    							document.getElementById('btn-confirm-send-panel-access')?.addEventListener('click', function () {
			                    								document.getElementById('send-panel-access-form')?.submit();
			                    							});
			                    							</script>
			                    						</div>
			                    					</div>
			                    				</div>
			                    				@endif

			                    			</div>

			                    			<h4 class="mb-0 mt-1">
			                    				Datos Pago
			                    			</h4>
			                    			<small><i>Introduzca los detalles de su cuenta bancaria para procesar los pagos. Asegúrese de que la <br> información es correcta y está actualizada</i></small>

			                    			<div class="row">
			                    				
			                    				<div class="col-8">

			                    					@php
			                    						$accountValue = $administration->account ?? '';
			                    						// Si empieza con ES, quitarlo para mostrar solo los dígitos
			                    						if (str_starts_with($accountValue, 'ES')) {
			                    							$accountValue = substr($accountValue, 2);
			                    						} else {
			                    							// Si es formato antiguo (con espacios), intentar convertir
			                    							$accountParts = explode(' ', $accountValue);
			                    							if (count($accountParts) >= 5) {
			                    								// Formato antiguo: 4-4-4-2-10
			                    								$accountValue = str_pad($accountParts[0] ?? '', 4, '0', STR_PAD_LEFT) .
			                    															str_pad($accountParts[1] ?? '', 4, '0', STR_PAD_LEFT) .
			                    															str_pad($accountParts[2] ?? '', 4, '0', STR_PAD_LEFT) .
			                    															str_pad($accountParts[3] ?? '', 2, '0', STR_PAD_LEFT) .
			                    															str_pad($accountParts[4] ?? '', 10, '0', STR_PAD_LEFT);
			                    							} else {
			                    								$accountValue = str_replace(' ', '', $accountValue);
			                    							}
			                    						}
			                    						// Formatear con máscara: 12 1234 1234 12 123456789
			                    						if ($accountValue) {
			                    							$numbers = str_replace(' ', '', $accountValue);
			                    							if (strlen($numbers) >= 2) {
			                    								$formatted = substr($numbers, 0, 2);
			                    								if (strlen($numbers) > 2) {
			                    									$formatted .= ' ' . substr($numbers, 2, 4);
			                    									if (strlen($numbers) > 6) {
			                    										$formatted .= ' ' . substr($numbers, 6, 4);
			                    										if (strlen($numbers) > 10) {
			                    											$formatted .= ' ' . substr($numbers, 10, 2);
			                    											if (strlen($numbers) > 12) {
			                    												$formatted .= ' ' . substr($numbers, 12, 10);
			                    											}
			                    										}
			                    									}
			                    								}
			                    								$accountValue = $formatted;
			                    							}
			                    						}
			                    					@endphp
			                    					
			                    					<div class="form-group mt-2">
						                    			<div class="input-group input-group-merge group-form">
						                                    <div class="input-group-text" style="border-radius: 30px 0 0 30px;">
						                                        <span style="font-weight: bold;">ES</span>
						                                    </div>
						                                    <input readonly="" class="form-control" type="text" value="{{ $accountValue }}" placeholder="12 1234 1234 12 123456789" style="border-radius: 0 30px 30px 0;">
						                                </div>
					                    			</div>
					                    		</div>

			                    				<div class="col-4 text-end">
			                    					
			                    				</div>

			                    			</div>

			                    			@include('admins.partials.billing_payment_card')

			                    			@if(auth()->user()?->isSuperAdmin())
			                    				@include('admins.partials.contract_card')
			                    			@endif

			                    		</div>
                    				</div>

                    				<div class="tab-pane fade" id="datos_contacto">
                    					<div class="form-card bs">
			                    			@php $adminPrimaryManager = $administration->manager; @endphp

			                    			@if(!$adminPrimaryManager || !$adminPrimaryManager?->hasContactData())
			                    				<div class="alert alert-warning mb-3">No hay gestor principal asignado o el usuario fue eliminado. Use <strong>Editar</strong> arriba para registrar un gestor.</div>
			                    			@endif

			                    			<h4 class="mb-0 mt-1">
			                    				Datos de contacto

			                    				<a href="{{ route('administrations.edit-manager', $administration->id) }}" class="btn btn-light float-end" style="border: 1px solid silver; border-radius: 30px;"> 
			                    				<img src="{{url('assets/form-groups/edit.svg')}}" alt="">
			                    				Editar</a>
			                    			</h4>
			                    			<small><i>Persona de contacto operativo de la plataforma. El contrato SaaS se firma en nombre de la administración titular (pestaña Datos administración).</i></small>
			                    			<div style="clear: both;"></div>

			                    			<div class="form-group mt-2 mb-3 admin-box">

			                    				<div class="row align-items-center g-3">
			                    					<div class="col-auto">
			                    						
					                    				<div class="photo-preview-2">
					                    					
					                    					@if($adminPrimaryManager?->resolvedContactImage())
					                    						<img src="{{ url('manager/'.$adminPrimaryManager?->resolvedContactImage()) }}" alt="Foto" style="width: 100%; height: 100%; object-fit: cover;">
					                    					@else
					                    						<i class="ri-account-circle-fill"></i>
					                    					@endif

					                    				</div>
			                    					</div>

			                    					<div class="col-md-4">

			                    						<h4 class="mt-0 mb-0">{{$administration->name ?? 'Sin nombre'}}</h4>

			                    						<small>{{ $adminPrimaryManager?->resolvedContactFullName() }}</small> <br>

			                    						<i style="position: relative; top: 3px; font-size: 16px; color: #333" class="ri-computer-line"></i> {{$administration->receiving ?? ''}}
			                    						
			                    					</div>

			                    					<div class="col-md-4">

			                    						<div>
			                    							Provincia: {{$administration->province ?? ''}} <br>
			                    							Dirección: {{$administration->address ?? ''}}
			                    						</div>
			                    						
			                    					</div>

			                    					<div class="col">

			                    						<div>
			                    							Ciudad: {{$administration->city ?? ''}} <br>
			                    							Tel: {{$administration->phone ?? ''}}
			                    						</div>
			                    						
			                    					</div>
			                    				</div>
			                    			</div>

			                    			
			                    			<br>

			                    			<div>

			                    				<div class="row">
			                    					
			                    					<div class="col-4">
			                    						<div class="form-group mt-2 mb-3">
			                    							<label class="label-control">Nombre</label>

							                    			<div class="input-group input-group-merge group-form">

							                                    <div class="input-group-text" style="border-radius: 30px 0 0 30px;">
							                                      	<img src="{{url('assets/form-groups/admin/11.svg')}}" alt="">
							                                    </div>

							                                    <input readonly="" value="{{ $adminPrimaryManager?->contactField('name') ?? '' }}" class="form-control" type="text" placeholder="Nombre" style="border-radius: 0 30px 30px 0;">
							                                </div>
						                    			</div>
			                    					</div>
			                    					<div class="col-4">
			                    						<div class="form-group mt-2 mb-3">
			                    							<label class="label-control">Primer Apellido</label>

							                    			<div class="input-group input-group-merge group-form">

							                                    <div class="input-group-text" style="border-radius: 30px 0 0 30px;">
							                                        <img src="{{url('assets/form-groups/admin/11.svg')}}" alt="">
							                                    </div>

							                                    <input readonly="" value="{{ $adminPrimaryManager?->contactField('last_name') ?? '' }}" class="form-control" type="text" placeholder="Primer Apellido" style="border-radius: 0 30px 30px 0;">
							                                </div>
						                    			</div>
			                    					</div>

			                    					<div class="col-4">
			                    						<div class="form-group mt-2 mb-3">
			                    							<label class="label-control">Segundo Apellido</label>

							                    			<div class="input-group input-group-merge group-form">

							                                    <div class="input-group-text" style="border-radius: 30px 0 0 30px;">
							                                        <img src="{{url('assets/form-groups/admin/11.svg')}}" alt="">
							                                    </div>

							                                    <input readonly="" value="{{ $adminPrimaryManager?->contactField('last_name2') ?? '' }}" class="form-control" type="text" placeholder="Segundo Apellido" style="border-radius: 0 30px 30px 0;">
							                                </div>
						                    			</div>
			                    					</div>
			                    					
			                    					<div class="col-2">
			                    						<div class="form-group mt-2 mb-3">
			                    							<label class="label-control">NIF/CIF</label>

							                    			<div class="input-group input-group-merge group-form">

							                                    <div class="input-group-text" style="border-radius: 30px 0 0 30px;">
							                                        <img src="{{url('assets/form-groups/admin/4.svg')}}" alt="">
							                                    </div>

							                                    <input readonly="" value="{{ $adminPrimaryManager?->contactField('nif_cif') ?? '' }}" class="form-control" type="text" placeholder="12345678A" style="border-radius: 0 30px 30px 0;">
							                                </div>
						                    			</div>
			                    					</div>

			                    					<div class="col-3">
			                    						<div class="form-group mt-2 mb-3">
			                    							<label class="label-control">Fecha de Nacimiento</label>

							                    			<div class="input-group input-group-merge group-form">

							                                    <div class="input-group-text" style="border-radius: 30px 0 0 30px;">
							                                        <img src="{{url('assets/form-groups/admin/11.svg')}}" alt="">
							                                    </div>

							                                    <input readonly="" value="{{ $adminPrimaryManager?->resolvedContactBirthdayInput() }}" class="form-control" type="text" placeholder="1985-03-15" style="border-radius: 0 30px 30px 0;">
							                                </div>
						                    			</div>
			                    					</div>

			                    					<div class="col-4">
			                    						<div class="form-group mt-2 mb-3">
			                    							<label class="label-control">Email</label>

							                    			<div class="input-group input-group-merge group-form">

							                                    <div class="input-group-text" style="border-radius: 30px 0 0 30px;">
							                                        <img src="{{url('assets/form-groups/admin/9.svg')}}" alt="">
							                                    </div>

							                                    <input readonly="" value="{{ $adminPrimaryManager?->resolvedContactEmail() }}" class="form-control" type="email" placeholder="ejemplo@cuentaemail.com" style="border-radius: 0 30px 30px 0;">
							                                </div>
						                    			</div>
			                    					</div>

			                    					<div class="col-3">
			                    						<div class="form-group mt-2 mb-3">
			                    							<label class="label-control">Teléfono</label>

							                    			<div class="input-group input-group-merge group-form">

							                                    <div class="input-group-text" style="border-radius: 30px 0 0 30px;">
							                                        <img src="{{url('assets/form-groups/admin/10.svg')}}" alt="">
							                                    </div>

							                                    <input readonly="" value="{{ $adminPrimaryManager?->contactField('phone') ?? '' }}" class="form-control" type="phone" placeholder="940 200 200" style="border-radius: 0 30px 30px 0;">
							                                </div>
						                    			</div>
			                    					</div>

			                    				</div>
			                    				
			                    			</div>

			                    			<div class="pl-entity-section">
			                    				<h4 class="mb-0 mt-0">
			                    					Comentarios
			                    				</h4>
			                    				<small><i>Puedes añadir un comentario si necesitas añadir información adicional sobre la entidad. Puedes añadir comentarios más tarde.</i></small>

			                    				<div class="row">
			                    					<div class="col-12">
			                    						<div class="form-group mt-2 mb-0">
						                    				<label class="label-control">Comentario</label>
						                    				<div class="input-group input-group-merge group-form" style="border: none">
						                    					<textarea readonly="" class="form-control" placeholder="Añade tu comentario" rows="4">{{ $adminPrimaryManager?->contactField('comment') ?? '' }}</textarea>
						                    				</div>
					                    				</div>
			                    					</div>
			                    				</div>
			                    			</div>

			                    		</div>
                    				</div>

                    				<div class="tab-pane fade" id="configuracion_api">
                    					@php
                    						$prepagoService = app(\App\Services\PrepagoCodigosService::class);
                    						$canGenerateCodes = $prepagoService->canGenerateCodes($administration);
                    						$usesPartilot = $administration->prepago_use_partilot_default;
                    						$hasOwnConfig = $prepagoService->hasOwnConfig($administration);
                    						$resolvedSource = $canGenerateCodes
                    						    ? ($hasOwnConfig ? 'administration' : 'partilot')
                    						    : null;
                    					@endphp
                    					<div class="form-card bs">
			                    			<h4 class="mb-0 mt-1">
			                    				Datos generales API
			                    				<a href="{{ route('administrations.edit-api', $administration->id) }}" class="btn btn-light float-end" style="border: 1px solid silver; border-radius: 30px;">
			                    				<img src="{{ url('assets/form-groups/edit.svg') }}" alt="">
			                    				Editar</a>
			                    			</h4>
			                    			<small><i>Todos los campos son obligatorios</i></small>
			                    			<div style="clear: both;"></div>

			                    			<div class="row">
		                    					<div class="col-7">
		                    						<div class="form-group mt-2 mb-3">
		                    							<label class="label-control">Nombre de la integración</label>
		                    							<div class="input-group input-group-merge group-form">
		                    								<div class="input-group-text" style="border-radius: 30px 0 0 30px;">
		                    									<img src="{{ url('assets/form-groups/admin/1.svg') }}" alt="">
		                    								</div>
		                    								<input class="form-control" type="text" readonly value="{{ $administration->prepago_integration_name ?: '—' }}" placeholder="Nombre Integración" style="border-radius: 0 30px 30px 0;">
		                    							</div>
		                    							<small><i>Ayuda: Un nombre fácil de recordar para identificar esta configuración</i></small>
		                    						</div>
		                    					</div>
		                    					<div class="col-5">
		                    						<div class="form-group mb-3">
		                    							<div class="form-check form-switch mt-4" style="margin-top: 3rem !important;">
		                    								<input disabled style="float: right;" class="form-check-input bg-dark" type="checkbox" role="switch" id="api_status_view" {{ $administration->prepago_integration_enabled ? 'checked' : '' }}>
		                    								<label style="float: right; margin-right: 50px;" class="form-check-label" for="api_status_view"><b>Estado de la integración</b></label>
		                    							</div>
		                    						</div>
		                    					</div>
		                    				</div>

		                    				<h4 class="mb-0 mt-1">Datos generales API</h4>
		                    				<small><i>Todos los campos son obligatorios</i></small>

		                    				<div class="row">
		                    					<div class="col-7">
		                    						<div class="form-group mt-2 mb-3">
		                    							<label class="label-control">URL Base de la API (Endpoint)</label>
		                    							<div class="input-group input-group-merge group-form">
		                    								<div class="input-group-text" style="border-radius: 30px 0 0 30px;">
		                    									<img src="{{ url('assets/form-groups/admin/4.svg') }}" alt="">
		                    								</div>
		                    								<input class="form-control" type="text" readonly value="{{ $administration->prepago_api_url ?: '—' }}" placeholder="URL Base de la API" style="border-radius: 0 30px 30px 0;">
		                    							</div>
		                    						</div>
		                    					</div>
		                    					<div class="col-5">
		                    						<div class="form-group mt-2 mb-3">
		                    							<label class="label-control">Método de Autenticación</label>
		                    							<div class="input-group input-group-merge group-form">
		                    								<div class="input-group-text" style="border-radius: 30px 0 0 30px;">
		                    									<img src="{{ url('assets/form-groups/admin/13.svg') }}" alt="">
		                    								</div>
		                    								<select class="form-control" disabled style="border-radius: 0 30px 30px 0;">
		                    									<option value="apikey" selected>Clave API (API Key)</option>
		                    								</select>
		                    							</div>
		                    						</div>
		                    					</div>
		                    				</div>

		                    				<div class="mt-3">
		                    					<h4 class="mb-0 mt-1">Clave API (API Key)</h4>
		                    					<div class="row">
		                    						<div class="col-4">
		                    							<div class="form-group mt-2 mb-3">
		                    								<label class="label-control">Prefijo del código</label>
		                    								<div class="input-group input-group-merge group-form">
		                    									<div class="input-group-text" style="border-radius: 30px 0 0 30px;">
		                    										<img src="{{ url('assets/form-groups/admin/4.svg') }}" alt="">
		                    									</div>
		                    									<input class="form-control" type="text" readonly value="{{ $administration->prepago_api_prefix ?: '—' }}" style="border-radius: 0 30px 30px 0;">
		                    								</div>
		                    							</div>
		                    						</div>
		                    						<div class="col-8">
		                    							<div class="form-group mt-2 mb-3">
		                    								<label class="label-control">API Key</label>
		                    								<input class="form-control" type="text" readonly value="{{ $hasOwnConfig ? 'Configurada' : '—' }}" placeholder="API Key" style="border-radius: 30px;">
		                    							</div>
		                    						</div>
		                    					</div>
		                    				</div>

		                    				<hr class="my-3">

		                    				<div class="form-check mb-2">
		                    					<input class="form-check-input" type="checkbox" disabled {{ $usesPartilot ? 'checked' : '' }}>
		                    					<label class="form-check-label">Usar integración por defecto de PARTILOT (.env) si no hay configuración propia completa</label>
		                    				</div>
		                    				@if($canGenerateCodes)
		                    					<small class="text-muted d-block">Generación de códigos activa — origen actual: <strong>{{ $resolvedSource === 'administration' ? 'integración propia' : 'PARTILOT (.env)' }}</strong>.</small>
		                    				@else
		                    					<small class="text-muted d-block">Sin integración operativa: las donaciones desde la app serán solo a entidad (100% del premio, sin código de recarga).</small>
		                    				@endif
			                    		</div>
                    				</div>

                    			</div>

                    		</div>

                    	</div>

                    </div>

                    
                </div> <!-- end card body-->
            </div> <!-- end card -->
        </div><!-- end col-->
    </div>
    <!-- end row-->

</div> <!-- container -->

@endsection

@section('scripts')

<script>
document.addEventListener('DOMContentLoaded', function () {
    const hash = window.location.hash;
    if (hash === '#configuracion_api' || hash === '#datos_contacto') {
        var tabEl = document.querySelector('[data-bs-target="' + hash + '"]');
        if (tabEl) {
            bootstrap.Tab.getOrCreateInstance(tabEl).show();
        }
    }
});
</script>

<script>

	$('.form-wizard-element').click(function(event) {
		event.preventDefault();

		let target = $(this).data('target');

	    let tab = new bootstrap.Tab(document.querySelector(target));
	    console.log(tab);
	    tab.show();

	});

	$('#method').change(function (e) {
		e.preventDefault();

		let value = $(this).val();

		console.log(value);

		$('.method').addClass('d-none');

		$('#'+value).removeClass('d-none');
	});

// Toggle estado administración (AJAX)
document.getElementById('admin-toggle-status') && document.getElementById('admin-toggle-status').addEventListener('click', function() {
	var btn = this;
	var adminId = {{ $administration->id }};
	btn.disabled = true;
	fetch('{{ route("administrations.toggle-status", $administration->id) }}', {
		method: 'POST',
		headers: {
			'Content-Type': 'application/json',
			'X-CSRF-TOKEN': '{{ csrf_token() }}',
			'Accept': 'application/json'
		},
		body: JSON.stringify({})
	})
	.then(function(r) { return r.json(); })
	.then(function(data) {
		if (data.success) {
			var pill = document.getElementById('admin-status-pill');
			if (pill) {
				pill.textContent = data.status_text;
				var pillClass = 'is-pending';
				if (data.status_class === 'success') pillClass = 'is-active';
				else if (data.status_class === 'warning' || data.status_class === 'danger') pillClass = 'is-blocked';
				else if (data.status_class === 'secondary') pillClass = 'is-inactive';
				pill.className = 'pl-status-pill ' + pillClass;
			}
		} else {
			if (typeof window.partilotNotify === 'function') {
				window.partilotNotify('error', 'No se pudo cambiar el estado', 'Error');
			} else if (typeof PNotify !== 'undefined') {
				new PNotify({ title: 'Error', text: 'No se pudo cambiar el estado', type: 'error', addclass: 'partilot-notify' });
			}
		}
	})
	.catch(function() {
		if (typeof window.partilotNotify === 'function') {
			window.partilotNotify('error', 'No se pudo cambiar el estado', 'Error');
		} else if (typeof PNotify !== 'undefined') {
			new PNotify({ title: 'Error', text: 'No se pudo cambiar el estado', type: 'error', addclass: 'partilot-notify' });
		}
	})
	.finally(function() { btn.disabled = false; });
});

</script>

@endsection