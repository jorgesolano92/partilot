@extends('layouts.layout')

@section('title','Entidades')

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
                        <li class="breadcrumb-item"><a href="javascript: void(0);">Entidades</a></li>
                        <li class="breadcrumb-item active">Entidad</li>
                    </ol>
                </div>
                <h4 class="page-title">Entidades</h4>
            </div>
        </div>
    </div>     

    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-body">

            		<div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
            			<h4 class="header-title mb-0">
	                    	Datos Entidad
	                    </h4>
	                    @if(auth()->user()?->isSuperAdmin() && !session('impersonator_user_id'))
	                    	<form method="POST" action="{{ route('impersonate.entity', $entity->id) }}" class="m-0">
	                    		@csrf
	                    		<button type="submit" class="btn btn-dark rounded-pill px-3 btn-sm">
	                    			<i class="ri-user-shared-line me-1"></i> Entrar como esta entidad
	                    		</button>
	                    	</form>
	                    @endif
            		</div>

                    <br>

                    <div class="row entity-detail-row">
                    	
                    	<div class="col-md-3 entity-detail-sidebar">

                    		<ul class="form-card bs mb-3 nav">

                    			<li class="nav-item">
	                    			<div class="form-wizard-element active" data-bs-toggle="tab" data-bs-target="#datos_legales">
	                    				
	                    				<span>
	                    					&nbsp;&nbsp;
	                    				</span>

	                    				<img src="{{url('assets/entidad.svg')}}" alt="">

	                    				<label>
	                    					Datos Entidad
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
	                    					{{ $managerTabLabel ?? 'Datos Gestor' }}
	                    				</label>

	                    			</div>

	                    		</li>

	                    		@if($canManageManagers && empty($hideGestoresTab))
	                    		<li class="nav-item">

	                    			<div class="form-wizard-element" data-bs-toggle="tab" data-bs-target="#gestores" id="tab-gestores-trigger">
	                    				
	                    				<span>
	                    					&nbsp;&nbsp;
	                    				</span>

	                    				<img src="{{url('assets/gestores.svg')}}" alt="">

	                    				<label>
	                    					Gestores
	                    				</label>

	                    			</div>
	                    		</li>
	                    		@endif
                    			
                    		</ul>

                    		<div class="form-card mb-3 bs">
                    			<h4 class="mb-0 mt-1">
                    				Estado Entidad
                    			</h4>
                    			<small><i>Bloquea o desbloquea la entidad</i></small>

                    			@php
                    				$statusValue = $entity->status;
                    				if ($statusValue === null || $statusValue === -1) {
                    					$statusText = 'Pendiente';
                    					$statusPillClass = 'is-pending';
                    				} elseif ($statusValue == 1) {
                    					$statusText = 'Activo';
                    					$statusPillClass = 'is-active';
                    				} else {
                    					$statusText = 'Inactivo';
                    					$statusPillClass = 'is-blocked';
                    				}
                    			@endphp

                    			<div class="pl-entity-status-box">
                    				<div>
                    					<div class="small text-muted mb-1">Estado actual</div>
                    					<span class="pl-status-pill {{ $statusPillClass }}" id="entity-status-pill">{{ $statusText }}</span>
                    				</div>
                    				@if($canToggleEntityStatus ?? false)
                    				<button type="button" class="pl-btn-pill-dark" id="entity-toggle-status" title="Cambiar estado">
                    					Cambiar
                    				</button>
                    				@endif
                    			</div>
                    		</div>

                    		@if(!empty($entityLotteries) && $entityLotteries->isNotEmpty())
                    		<div class="form-card mb-3 bs">
                    			<h4 class="mb-0 mt-1">Sorteos</h4>
                    			<small><i>Décimos vinculados a esta entidad</i></small>
                    			<div class="pl-entity-lotteries-list">
                    				@foreach($entityLotteries as $entityLottery)
                    					<div class="pl-entity-lottery-item">
                    						@include('partials.lottery_image', ['lotteryImageModel' => $entityLottery, 'lotteryImageSize' => 44])
                    						<div class="pl-entity-lottery-name" title="{{ $entityLottery->name }}">{{ $entityLottery->name }}</div>
                    					</div>
                    				@endforeach
                    			</div>
                    		</div>
                    		@endif

                    		<a href="{{url('entities?table=1')}}" style="border-radius: 30px; width: 200px; background-color: #333; color: #fff; padding: 8px; font-weight: bolder;" class="btn btn-md btn-light entity-detail-back">
                    						<i style="top: 6px; left: 32%; font-size: 18px; position: absolute;" class="ri-arrow-left-circle-line"></i> <span style="display: block; margin-left: 16px;">Atrás</span></a>
                    	</div>
                    	<div class="col-md-9">

                    		<div class="tabbable show-content">
                    			
                    			<div class="tab-content p-0">
                    				
                    				<div class="tab-pane fade active show" id="datos_legales">

			                    		<div class="form-card show-content bs">
			                    			<h4 class="mb-0 mt-1">
			                    				Datos legales de la entidad

			                    				@if($canEditEntityData ?? false)
			                    				<a href="{{url('entities/edit',$entity->id)}}" class="btn btn-light float-end" style="border: 1px solid silver; border-radius: 30px;"> 
			                    				<img src="{{url('assets/form-groups/edit.svg')}}" alt="">
			                    				Editar</a>
			                    				@endif
			                    			</h4>
			                    			<small><i>Todos los campos son obligatorios</i></small>

			                    			<div class="form-group mt-2 mb-3">

			                    				<div class="row entity-profile-head align-items-center g-2">
			                    					<div class="col-auto">
			                    						<div class="photo-preview-3 logo-round" @if($entity->image) style="background-image: url('{{ asset('uploads/' . $entity->image) }}');" @endif>
			                    							@if(!$entity->image)
			                    								<i class="ri-account-circle-fill"></i>
			                    							@endif
			                    						</div>
			                    					</div>

			                    					<div class="col min-w-0 text-center text-sm-start mt-2 mt-sm-0">
			                    						<h4 class="mt-0 mb-0">{{ $entity->name ?? 'Sin nombre' }}</h4>
			                    						<small>{{ $entity->province ?? 'Sin provincia' }}</small>
			                    					</div>
			                    				</div>
			                    				
			                    				<div style="clear: both;"></div>
			                    			</div>

			                    			<br>

			                    			<div>
			                    				<div class="row">
			                    					
			                    					<div class="col-6">
			                    						<div class="form-group mt-2 mb-3">
			                    							<label class="label-control">Nombre comercial</label>

							                    			<div class="input-group input-group-merge group-form">

							                                    <div class="input-group-text" style="border-radius: 30px 0 0 30px;">
							                                        <img src="{{url('assets/form-groups/admin/1.svg')}}" alt="">
							                                    </div>

							                                    <input class="form-control" readonly value="{{ $entity->name ?? '' }}" type="text" placeholder="Nombre Entidad" style="border-radius: 0 30px 30px 0;">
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

							                                    <input class="form-control" readonly value="{{ $entity->province ?? '' }}" type="text" placeholder="Provincia" style="border-radius: 0 30px 30px 0;">
							                                </div>
						                    			</div>
			                    					</div>

			                    					<div class="col-3">
			                    						<div class="form-group mt-2 mb-3">
			                    							<label class="label-control">Localidad</label>

							                    			<div class="input-group input-group-merge group-form">

							                                    <div class="input-group-text" style="border-radius: 30px 0 0 30px;">
							                                        <img src="{{url('assets/form-groups/admin/6.svg')}}" alt="">
							                                    </div>

							                                    <input class="form-control" readonly value="{{ $entity->city ?? '' }}" type="text" placeholder="Localidad" style="border-radius: 0 30px 30px 0;">
							                                </div>
						                    			</div>
			                    					</div>

			                    					<div class="col-md-3">
			                    						<div class="form-group mt-2 mb-3">
			                    							<label class="label-control">Código Postal</label>

							                    			<div class="input-group input-group-merge group-form">

							                                    <div class="input-group-text" style="border-radius: 30px 0 0 30px;">
							                                        <img src="{{url('assets/form-groups/admin/7.svg')}}" alt="">
							                                    </div>

							                                    <input class="form-control" readonly value="{{ $entity->postal_code ?? '' }}" type="number" placeholder="C.P." style="border-radius: 0 30px 30px 0;">
							                                </div>
						                    			</div>
			                    					</div>

			                    					<div class="col-md-5">
			                    						<div class="form-group mt-2 mb-3">
			                    							<label class="label-control">Dirección</label>

							                    			<div class="input-group input-group-merge group-form">

							                                    <div class="input-group-text" style="border-radius: 30px 0 0 30px;">
							                                        <img src="{{url('assets/form-groups/admin/8.svg')}}" alt="">
							                                    </div>

							                                    <input class="form-control" readonly value="{{ $entity->address ?? '' }}" type="text" placeholder="Dirección" style="border-radius: 0 30px 30px 0;">
							                                </div>
						                    			</div>
			                    					</div>

			                    					<div class="col-md-4">
			                    						<div class="form-group mt-2 mb-3">
			                    							<label class="label-control">NIF/CIF</label>

							                    			<div class="input-group input-group-merge group-form">

							                                    <div class="input-group-text" style="border-radius: 30px 0 0 30px;">
							                                        <img src="{{url('assets/form-groups/admin/4.svg')}}" alt="">
							                                    </div>

							                                    <input class="form-control" readonly value="{{ $entity->nif_cif ?? '' }}" type="text" placeholder="B26262626" style="border-radius: 0 30px 30px 0;">
							                                </div>
						                    			</div>
			                    					</div>

			                    					<div class="col-md-4">
			                    						<div class="form-group mt-2 mb-3">
			                    							<label class="label-control">Teléfono</label>

							                    			<div class="input-group input-group-merge group-form">

							                                    <div class="input-group-text" style="border-radius: 30px 0 0 30px;">
							                                        <img src="{{url('assets/form-groups/admin/10.svg')}}" alt="">
							                                    </div>

							                                    <input class="form-control" readonly value="{{ $entity->phone ?? '' }}" type="phone" placeholder="940 200 200" style="border-radius: 0 30px 30px 0;">
							                                </div>
						                    			</div>
			                    					</div>

			                    					<div class="col-md-6">
			                    						<div class="form-group mt-2 mb-3">
			                    							<label class="label-control">Email</label>

							                    			<div class="input-group input-group-merge group-form">

							                                    <div class="input-group-text" style="border-radius: 30px 0 0 30px;">
							                                        <img src="{{url('assets/form-groups/admin/9.svg')}}" alt="">
							                                    </div>

							                                    <input class="form-control" readonly value="{{ $entity->email ?? '' }}" type="email" placeholder="ejemplo@cuentaemail.com" style="border-radius: 0 30px 30px 0;">
							                                </div>
						                    			</div>
			                    					</div>

			                    					@php
			                    						$entityIbanClean = strtoupper(preg_replace('/\s+/', '', (string) ($entity->billing_iban ?? '')) ?? '');
			                    						$entityIbanFormatted = $entityIbanClean !== '' ? trim(chunk_split($entityIbanClean, 4, ' ')) : '';
			                    					@endphp
			                    					<div class="col-md-6">
			                    						<div class="form-group mt-2 mb-3">
			                    							<label class="label-control">Cuenta Bancaria de Liquidación (IBAN)</label>
							                    			<div class="input-group input-group-merge group-form">
							                                    <div class="input-group-text" style="border-radius: 30px 0 0 30px;">
							                                        <i class="ri-bank-line"></i>
							                                    </div>
							                                    <input class="form-control font-monospace" readonly value="{{ $entityIbanFormatted ?: 'Sin configurar' }}" type="text" style="border-radius: 0 30px 30px 0;">
							                                </div>
							                                @if($entity->billing_account_holder || $entity->billing_account_nif)
							                                    <small class="text-muted">Titular: {{ $entity->billing_account_holder ?? '—' }}@if($entity->billing_account_nif) · {{ $entity->billing_account_nif }}@endif</small>
							                                @endif
						                    			</div>
			                    					</div>

			                    				</div>
			                    			</div>

			                    			@php
			                    				$entityContractSigned = $entity->hasSignedFrameworkContract();
			                    			@endphp

			                    			<div class="pl-entity-section">
			                    				<div class="pl-entity-section-head">
			                    					<div class="d-flex flex-wrap align-items-center gap-2">
			                    						<h4 class="mb-0 mt-0">Contrato marco y firmante</h4>
			                    						@if($entityContractSigned)
			                    							<span class="pl-status-pill is-active">
			                    								Firmado{{ $entity->contract_signer_name ? ' · '.$entity->contract_signer_name : '' }}
			                    							</span>
			                    						@else
			                    							<span class="pl-status-pill is-pending">
			                    								{{ $entity->contract_status ? $entity->contractStatusLabel() : 'Pendiente de firma' }}
			                    							</span>
			                    						@endif
			                    					</div>

			                    					@if(($canEditEntityData ?? false) && ! $entityContractSigned)
			                    						<div class="pl-entity-actions">
			                    							<a href="{{ route('entities.edit-signer', $entity->id) }}" class="pl-btn-pill-outline">
			                    								<img src="{{url('assets/form-groups/edit.svg')}}" alt="" style="width: 15px; height: 15px;">
			                    								Editar firmante
			                    							</a>
			                    							<form method="POST" action="{{ route('entities.resend-contract', $entity->id) }}" class="m-0" id="entity-resend-contract-form"
			                    								data-partilot-confirm="¿Reenviar el email de firma a {{ $entity->signer_email ?: $entity->email }}?"
			                    								data-partilot-confirm-title="Reenviar contrato"
			                    								data-partilot-confirm-ok="Reenviar">
			                    								@csrf
			                    								<button type="submit" id="entity-resend-contract-submit" class="pl-btn-pill-brand">Reenviar email de firma</button>
			                    							</form>
			                    						</div>
			                    					@endif
			                    				</div>
			                    				<small><i>
			                    					Datos del representante autorizado para el contrato marco (sin cuenta de usuario).
			                    					@if(($canEditEntityData ?? false) && ! $entityContractSigned)
			                    						Puedes corregirlos y, al guardar, elegir si se reenvía el email de firma.
			                    					@endif
			                    				</i></small>

			                    				<div class="row mt-2">
			                    					<div class="col-md-6">
			                    						<div class="form-group mt-2 mb-3">
			                    							<label class="label-control">Tipo de cliente</label>
			                    							<div class="input-group input-group-merge group-form">
			                    								<div class="input-group-text" style="border-radius: 30px 0 0 30px;">
			                    									<img src="{{url('assets/form-groups/admin/1.svg')}}" alt="">
			                    								</div>
			                    								<input class="form-control" readonly value="{{ $entity->clientTypeLabel() }}" type="text" style="border-radius: 0 30px 30px 0;">
			                    							</div>
			                    						</div>
			                    					</div>
			                    					<div class="col-md-6">
			                    						<div class="form-group mt-2 mb-3">
			                    							<label class="label-control">¿Firmante = gestor responsable?</label>
			                    							<div class="input-group input-group-merge group-form">
			                    								<div class="input-group-text" style="border-radius: 30px 0 0 30px;">
			                    									<img src="{{url('assets/form-groups/admin/13.svg')}}" alt="">
			                    								</div>
			                    								<input class="form-control" readonly value="{{ $entity->signer_is_primary_manager ? 'Sí' : 'No' }}" type="text" style="border-radius: 0 30px 30px 0;">
			                    							</div>
			                    						</div>
			                    					</div>
			                    					<div class="col-md-4">
			                    						<div class="form-group mt-2 mb-3">
			                    							<label class="label-control">Nombre firmante</label>
			                    							<div class="input-group input-group-merge group-form">
			                    								<div class="input-group-text" style="border-radius: 30px 0 0 30px;">
			                    									<img src="{{url('assets/form-groups/admin/11.svg')}}" alt="">
			                    								</div>
			                    								<input class="form-control" readonly value="{{ $entity->signer_name ?? '' }}" type="text" style="border-radius: 0 30px 30px 0;">
			                    							</div>
			                    						</div>
			                    					</div>
			                    					<div class="col-md-4">
			                    						<div class="form-group mt-2 mb-3">
			                    							<label class="label-control">Apellidos</label>
			                    							<div class="input-group input-group-merge group-form">
			                    								<div class="input-group-text" style="border-radius: 30px 0 0 30px;">
			                    									<img src="{{url('assets/form-groups/admin/12.svg')}}" alt="">
			                    								</div>
			                    								<input class="form-control" readonly value="{{ trim(($entity->signer_last_name ?? '').' '.($entity->signer_last_name2 ?? '')) }}" type="text" style="border-radius: 0 30px 30px 0;">
			                    							</div>
			                    						</div>
			                    					</div>
			                    					<div class="col-md-4">
			                    						<div class="form-group mt-2 mb-3">
			                    							<label class="label-control">DNI/NIE</label>
			                    							<div class="input-group input-group-merge group-form">
			                    								<div class="input-group-text" style="border-radius: 30px 0 0 30px;">
			                    									<img src="{{url('assets/form-groups/admin/4.svg')}}" alt="">
			                    								</div>
			                    								<input class="form-control" readonly value="{{ $entity->signer_nif ?? '' }}" type="text" style="border-radius: 0 30px 30px 0;">
			                    							</div>
			                    						</div>
			                    					</div>
			                    					<div class="col-md-6">
			                    						<div class="form-group mt-2 mb-3">
			                    							<label class="label-control">Email firmante</label>
			                    							<div class="input-group input-group-merge group-form">
			                    								<div class="input-group-text" style="border-radius: 30px 0 0 30px;">
			                    									<img src="{{url('assets/form-groups/admin/9.svg')}}" alt="">
			                    								</div>
			                    								<input class="form-control" readonly value="{{ $entity->signer_email ?? '' }}" type="email" style="border-radius: 0 30px 30px 0;">
			                    							</div>
			                    						</div>
			                    					</div>
			                    				</div>
			                    			</div>

			                    			@if($canManageBillingSwitches ?? false)
			                    				@include('entities.partials.billing_switches_card', ['entity' => $entity, 'readonly' => true, 'embedded' => true])
			                    			@endif

			                    			@if($canSeeAdminComments ?? false)
			                    			<div class="pl-entity-section">
			                    				<h4 class="mb-0 mt-0">
			                    					Comentarios
			                    				</h4>
			                    				<small><i>Observaciones internas de administración (no visibles para la entidad).</i></small>

			                    				<div class="row">
			                    					<div class="col-12">
			                    						<div class="form-group mt-2 mb-0">
						                    				<label class="label-control">Comentario</label>
						                    				<div class="input-group input-group-merge group-form">
						                    					<textarea readonly="" class="form-control" placeholder="Añade tu comentario" rows="3">{{ $entity->comments ?? '' }}</textarea>
						                    				</div>
					                    				</div>
			                    					</div>
			                    				</div>
			                    			</div>
			                    			@endif

			                    		</div>

			                    	</div>

			                    	<div class="tab-pane fade" id="datos_contacto">
                    					<div class="form-card bs" style="min-height: 658px;">
			                    			
			                    			<h4 class="mb-0 mt-1">
			                    				{{ ($isEntityRole ?? false) ? 'Gestor responsable' : 'Datos de gestor' }}

			                    				@if(($canEditManagerData ?? false) && $entity->manager && $entity->manager->user)
			                    					<a href="{{ route('entities.edit-manager', $entity->id) }}" class="btn btn-light float-end" style="border: 1px solid silver; border-radius: 30px;"> 
			                    					<img src="{{url('assets/form-groups/edit.svg')}}" alt="">
			                    					Editar</a>
			                    				@endif
			                    			</h4>
			                    			<small><i>
			                    				@if($entity->manager && $entity->manager->user)
			                    					Todos los campos son obligatorios
			                    				@elseif(!empty($canManageManagers))
			                    					Esta entidad no tiene gestor principal asignado. Usa <strong>Añadir</strong> en la pestaña Gestores para invitar o registrar al gestor responsable.
			                    				@else
			                    					Esta entidad no tiene gestor principal asignado.
			                    				@endif
			                    			</i></small>
			                    			<div style="clear: both;"></div>
			                    			
			                    				@if(!$entity->manager || !$entity->manager->user)
			                    				<div class="alert alert-warning mt-3">
			                    					@if($primaryPendingInvitation ?? null)
			                    						<strong>Gestor responsable pendiente:</strong> Se ha enviado una invitación a <strong>{{ $primaryPendingInvitation->email }}</strong>. El destinatario debe aceptar y completar el registro desde el correo recibido.
			                    						@if($primaryPendingInvitation->confirmation_sent_at)
			                    							<br><small class="text-muted">Invitación enviada: {{ $primaryPendingInvitation->confirmation_sent_at->format('d/m/Y H:i') }}</small>
			                    						@endif
			                    						@if(!empty($canResendManagerInvitations))
			                    							<form action="{{ route('entities.resend-manager-invitation') }}" method="POST" class="mt-2"
			                    								data-partilot-confirm="¿Reenviar la invitación a {{ $primaryPendingInvitation->email }}?"
			                    								data-partilot-confirm-title="Reenviar invitación"
			                    								data-partilot-confirm-ok="Reenviar">
			                    								@csrf
			                    								<input type="hidden" name="entity_id" value="{{ $entity->id }}">
			                    								<input type="hidden" name="pending_invitation_id" value="{{ $primaryPendingInvitation->id }}">
			                    								<button type="submit" class="btn btn-sm btn-outline-warning">
			                    									<i class="ri-mail-send-line"></i> Reenviar invitación
			                    								</button>
			                    							</form>
			                    						@endif
			                    					@elseif($rejectedPrimaryManager ?? null)
			                    						<strong>Invitación rechazada:</strong>
			                    						{{ $rejectedPrimaryManager->user->name ?? '' }} {{ $rejectedPrimaryManager->user->last_name ?? '' }}
			                    						(<strong>{{ $rejectedPrimaryManager->user->email ?? '—' }}</strong>)
			                    						rechazó el cargo de gestor responsable.
			                    						Los datos se conservan: puede reenviar la misma invitación sin volver a introducirlos.
			                    						@if(!empty($canResendManagerInvitations))
			                    							<form action="{{ route('entities.resend-manager-invitation') }}" method="POST" class="mt-2 d-inline-block me-2"
			                    								data-partilot-confirm="¿Reenviar la invitación a {{ $rejectedPrimaryManager->user->email ?? 'este gestor' }}?"
			                    								data-partilot-confirm-title="Reenviar invitación"
			                    								data-partilot-confirm-ok="Reenviar">
			                    								@csrf
			                    								<input type="hidden" name="entity_id" value="{{ $entity->id }}">
			                    								<input type="hidden" name="manager_id" value="{{ $rejectedPrimaryManager->id }}">
			                    								<button type="submit" class="btn btn-sm btn-outline-warning">
			                    									<i class="ri-mail-send-line"></i> Reenviar invitación
			                    								</button>
			                    							</form>
			                    						@endif
			                    						@if(!empty($canManageManagers))
			                    							<a href="#" class="btn btn-sm btn-outline-danger mt-2 delete-manager" data-manager-id="{{ $rejectedPrimaryManager->id }}" data-invitation-rejected="1">
			                    								<i class="ri-delete-bin-6-line"></i> Eliminar e invitar a otra persona
			                    							</a>
			                    						@endif
			                    					@elseif($latestRejectedPrimaryInvitation ?? null)
			                    						<strong>Invitación rechazada:</strong>
			                    						@if(!empty($latestRejectedPrimaryInvitation['name']))
			                    							{{ $latestRejectedPrimaryInvitation['name'] }}
			                    						@endif
			                    						(<strong>{{ $latestRejectedPrimaryInvitation['email'] }}</strong>)
			                    						rechazó el cargo de {{ strtolower($latestRejectedPrimaryInvitation['role_label']) }}
			                    						@if(!empty($latestRejectedPrimaryInvitation['at']))
			                    							el {{ $latestRejectedPrimaryInvitation['at']->format('d/m/Y H:i') }}
			                    						@endif.
			                    						@if(!empty($canManageManagers))
			                    							Puede volver a invitar a esa persona u otra desde la pestaña <strong>Gestores</strong> → <strong>Añadir</strong>.
			                    						@endif
			                    					@else
			                    						<strong>Sin gestor asignado:</strong> Esta entidad no tiene un gestor principal. @if(!empty($canManageManagers)) Abre la pestaña <strong>Gestores</strong> y pulsa <strong>Añadir</strong> para invitar o registrar al gestor responsable. @endif
			                    					@endif
			                    				</div>
			                    			@endif

			                    			<div class="form-group mt-2 mb-3 admin-box">

			                    				<div class="row">
			                    					<div class="col-1">
			                    						
					                    				<div class="photo-preview-2 logo-round" @if($entity->image) style="background-image: url('{{ asset('uploads/' . $entity->image) }}');" @endif>
					                    					@if(!$entity->image)
					                    						<i class="ri-account-circle-fill"></i>
					                    					@endif
					                    				</div>
					                    				
					                    				<div style="clear: both;"></div>
			                    					</div>

			                    					<div class="col-4 text-center">

			                    						<h4 class="mt-0 mb-0">{{ $entity->name ?? 'Sin gestor' }}</h4>

			                    						<small>{{ ($entity->manager && $entity->manager->user) ? ($entity->manager->user->name . ' ' . $entity->manager->user->last_name) : 'Sin gestor asignado' }}</small> <br>

			                    						@if($entity->manager)
			                    							@if(empty($hideAdministrationDetail))
			                    							<i style="position: relative; top: 3px; font-size: 16px; color: #333" class="ri-computer-line"></i> {{ $entity->administration->receiving ?? '' }}
			                    							@else
			                    							<i style="position: relative; top: 3px; font-size: 16px; color: #333" class="ri-map-pin-line"></i> {{ $entity->province ?? 'Sin provincia' }}
			                    							@endif
			                    						@endif
			                    						
			                    					</div>

			                    					<div class="col-4">

			                    						<div class="mt-2">
			                    							@if($entity->manager)
			                    								Provincia: {{ $entity->province ?? 'No especificada' }} <br>
			                    								Dirección: {{ $entity->address ?? 'No especificada' }}
			                    							@else
			                    								Sin gestor asignado
			                    							@endif
			                    						</div>
			                    						
			                    					</div>

			                    					<div class="col-3">

			                    						<div class="mt-2">
			                    							@if($entity->manager)
			                    								Ciudad: {{ $entity->city ?? 'No especificada' }} <br>
			                    								Tel: {{ $entity->phone ?? 'No especificado' }}
			                    							@else
			                    								Sin gestor asignado
			                    							@endif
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

							                                    <input readonly="" value="{{ ($entity->manager && $entity->manager->user) ? $entity->manager->user->name : '' }}" class="form-control" type="text" placeholder="Nombre" style="border-radius: 0 30px 30px 0;">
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

							                                    <input readonly="" value="{{ $entity->manager && $entity->manager->user ? $entity->manager->user->last_name : '' }}" class="form-control" type="text" placeholder="Primer Apellido" style="border-radius: 0 30px 30px 0;">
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

							                                    <input readonly="" value="{{ ($entity->manager && $entity->manager->user) ? $entity->manager->user->last_name2 : '' }}" class="form-control" type="text" placeholder="Segundo Apellido" style="border-radius: 0 30px 30px 0;">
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

							                                    <input readonly="" value="{{ ($entity->manager && $entity->manager->user) ? $entity->manager->user->nif_cif : '' }}" class="form-control" type="text" placeholder="B26262626" style="border-radius: 0 30px 30px 0;">
							                                </div>
						                    			</div>
			                    					</div>

			                    					<div class="col-3">
			                    						<div class="form-group mt-2 mb-3">
			                    							<label class="label-control">F. Nacimiento</label>

							                    			<div class="input-group input-group-merge group-form">

							                                    <div class="input-group-text" style="border-radius: 30px 0 0 30px;">
							                                        <img src="{{url('assets/form-groups/admin/12.svg')}}" alt="">
							                                    </div>

							                                    <input readonly="" value="{{ ($entity->manager && $entity->manager->user && $entity->manager->user->birthday) ? $entity->manager->user->birthday->format('Y-m-d') : '' }}" class="form-control" type="date" placeholder="01/01/1990" style="border-radius: 0 30px 30px 0;">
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

							                                    <input readonly="" value="{{ $entity->manager && $entity->manager->user ? $entity->manager->user->email : '' }}" class="form-control" type="email" placeholder="ejemplo@cuentaemail.com" style="border-radius: 0 30px 30px 0;">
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

							                                    <input readonly="" value="{{ ($entity->manager && $entity->manager->user) ? $entity->manager->user->phone : '' }}" class="form-control" type="phone" placeholder="940 200 200" style="border-radius: 0 30px 30px 0;">
							                                </div>
						                    			</div>
			                    					</div>

			                    				</div>
			                    				
			                    			</div>

			                    			@if($canSeeAdminComments ?? false)
			                    			<h4 class="mb-0 mt-1">
			                    				Comentarios
			                    			</h4>
			                    			<small><i>Observaciones internas de administración (no visibles para la entidad).</i></small>

			                    			<div class="row">
			                    				<div class="col-8">
			                    					<div class="form-group mt-2">
						                    			<label class="label-control">Comentario</label>
						                    			<div class="input-group input-group-merge group-form" style="border: none">
						                                    <textarea readonly="" class="form-control" placeholder="Añade tu comentario" name="" id="" rows="6">{{ ($entity->manager && $entity->manager->user) ? ($entity->manager->user->comment ?? '') : '' }}</textarea>
						                                </div>
					                    			</div>
			                    				</div>
			                    			</div>
			                    			@endif
			                    			

			                    		</div>
                    				</div>

                    				<div class="tab-pane fade" id="gestores">

                    					<div id="all-managers">
	                    					<div class="form-card bs" style="min-height: 658px;">
				                    			<h4 class="mb-0 mt-1">
				                    				Administración de gestores

				                    				@if(!empty($canManageManagers))
				                    				<button style="border-radius: 30px; width: 150px;" class="btn btn-md btn-dark float-end add-manager"><i style="position: relative; top: 2px;" class="ri-add-line"></i> Añadir</button>
				                    				@endif
				                    			</h4>
				                    			<small><i>Todos los campos son obligatorios</i></small>
				                    			@if(empty($canManageManagers))
				                    			<small class="d-block text-muted mt-1"><i>Solo la administración o el gestor responsable aceptado pueden crear y gestionar gestores secundarios.</i></small>
				                    			@endif
				                    			<div style="clear: both;"></div>

				                    			<table id="example2" class="table table-striped nowrap w-100">
						                            <thead class="filters">
							                            <tr>
							                                <th>Order ID</th>
							                                <th>Gestor</th>
							                                <th>Tipo</th>
							                                <th>Acceso</th>
							                                <th>Status</th>
							                                <th></th>
							                            </tr>
							                        </thead>
							                    
							                    
							                        <tbody>
							                            @foreach($pendingManagerInvitations ?? [] as $pendingInvite)
							                            <tr class="{{ $pendingInvite->isRejected() ? 'table-danger' : 'table-warning' }}">
							                                <td>#IN{{ str_pad($pendingInvite->id, 4, '0', STR_PAD_LEFT) }}</td>
							                                <td>
							                                	{{ $pendingInvite->email }}
							                                	<br><small class="text-muted">Sin cuenta registrada</small>
							                                </td>
							                                <td>
							                                	@if($pendingInvite->is_primary)
							                                		<span class="badge bg-primary">Gestor responsable</span>
							                                	@else
							                                		Gestor
							                                	@endif
							                                	@if($pendingInvite->isRejected())
							                                		<span class="badge bg-danger ms-1">Rechazada</span>
							                                	@else
							                                		<span class="badge bg-warning text-dark ms-1">Invitación enviada</span>
							                                	@endif
							                                </td>
							                                <td>
							                                	@php
							                                		$allPermissions = $pendingInvite->permission_sellers
							                                			&& $pendingInvite->permission_design
							                                			&& $pendingInvite->permission_statistics
							                                			&& $pendingInvite->permission_payments;
							                                	@endphp
							                                	{{ $pendingInvite->is_primary ? 'Total' : ($allPermissions ? 'Total' : 'Parcial') }}
							                                </td>
							                                <td>
							                                	@if($pendingInvite->isRejected())
							                                		<label class="badge bg-danger">Rechazada</label>
							                                		@if($pendingInvite->rejected_at)
							                                			<br><small class="text-muted">{{ $pendingInvite->rejected_at->format('d/m/Y H:i') }}</small>
							                                		@endif
							                                	@else
							                                		<label class="badge bg-secondary">Pendiente registro</label>
							                                	@endif
							                                </td>
							                                <td>
							                                	@if($pendingInvite->isRejected())
							                                		<span class="text-danger fw-semibold">Invitación rechazada</span>
							                                	@else
							                                		<span class="text-warning fw-semibold">Esperando aceptación</span>
							                                		@if($pendingInvite->confirmation_sent_at)
							                                			<br><small class="text-muted">{{ $pendingInvite->confirmation_sent_at->format('d/m/Y H:i') }}</small>
							                                		@endif
							                                	@endif
							                                	@if(!empty($canResendManagerInvitations))
							                                		<form action="{{ route('entities.resend-manager-invitation') }}" method="POST" class="mt-2 d-inline-block"
							                                			data-partilot-confirm="¿Reenviar la invitación a {{ $pendingInvite->email }}?"
							                                			data-partilot-confirm-title="Reenviar invitación"
							                                			data-partilot-confirm-ok="Reenviar">
							                                			@csrf
							                                			<input type="hidden" name="entity_id" value="{{ $entity->id }}">
							                                			<input type="hidden" name="pending_invitation_id" value="{{ $pendingInvite->id }}">
							                                			<button type="submit" class="btn btn-sm btn-outline-warning" title="Reenviar invitación">
							                                				<i class="ri-mail-send-line"></i> Reenviar invitación
							                                			</button>
							                                		</form>
							                                	@endif
							                                	@if(!empty($canManageManagers))
							                                		<form action="{{ route('entities.destroy-pending-manager-invitation') }}" method="POST" class="mt-2 d-inline-block"
							                                			data-partilot-confirm="¿Eliminar la invitación a {{ $pendingInvite->email }}? Podrá invitar a otra persona después."
							                                			data-partilot-confirm-title="Eliminar invitación"
							                                			data-partilot-confirm-ok="Eliminar">
							                                			@csrf
							                                			@method('DELETE')
							                                			<input type="hidden" name="entity_id" value="{{ $entity->id }}">
							                                			<input type="hidden" name="pending_invitation_id" value="{{ $pendingInvite->id }}">
							                                			<button type="submit" class="btn btn-sm btn-outline-danger" title="Eliminar invitación">
							                                				<i class="ri-delete-bin-6-line"></i> Eliminar
							                                			</button>
							                                		</form>
							                                	@endif
							                                </td>
							                            </tr>
							                            @endforeach
							                            @forelse($managersVisible ?? $entity->managers as $manager)
							                            <tr>
							                                <td>#GE{{ str_pad($manager->id, 4, '0', STR_PAD_LEFT) }}</td>
							                                <td>{{ $manager->user->name ?? '' }} {{ $manager->user->last_name ?? '' }}</td>
							                                <td>
							                                	@if($manager->is_primary)
							                                		<span class="badge bg-primary">Gestor responsable</span>
							                                	@elseif($manager->pending_primary)
							                                		Gestor <span class="badge bg-warning ms-1">Principal pendiente</span>
							                                	@else
							                                		Gestor
							                                	@endif
							                                </td>
							                                <td>
							                                	@if($manager->is_primary)
							                                		Total
							                                	@else
							                                		@php
							                                			$allPermissions = $manager->permission_sellers && 
							                                								$manager->permission_design && 
							                                								$manager->permission_statistics && 
							                                								$manager->permission_payments;
							                                		@endphp
							                                		@if($allPermissions)
							                                			Total
							                                		@else
							                                			Parcial
							                                		@endif
							                                	@endif
							                                </td>
							                                <td>
							                                	@php
							                                		$statusText = $manager->statusLabel();
							                                		$statusClass = $manager->statusBadgeClass();
							                                		$managerPending = $manager->isPendingActivation();
							                                		$managerRoleLegalOk = $manager->hasAcceptedRoleLegal();
							                                		if ($managerPending) {
							                                			$newStatus = 1;
							                                			$newStatusText = 'Activar';
							                                			$newStatusIcon = 'ri-check-line';
							                                			$newStatusBtnClass = 'btn-success';
							                                		} elseif ((int) $manager->status === 1) {
							                                			$newStatus = 0;
							                                			$newStatusText = 'Desactivar';
							                                			$newStatusIcon = 'ri-close-line';
							                                			$newStatusBtnClass = 'btn-danger';
							                                		} else {
							                                			$newStatus = 1;
							                                			$newStatusText = 'Activar';
							                                			$newStatusIcon = 'ri-check-line';
							                                			$newStatusBtnClass = 'btn-success';
							                                		}
							                                	@endphp
							                                	<label class="badge {{ $statusClass }}">{{ $statusText }}</label>
							                                	@if($manager->isInvitationRejected())
							                                		<br><small class="text-danger">Puede reenviar la invitación sin volver a introducir los datos</small>
							                                	@elseif($managerPending)
							                                		<br><small class="text-warning">Pendiente de aceptación</small>
							                                	@endif
							                                	@if(! $managerRoleLegalOk && ! $manager->isInvitationRejected())
							                                		<br><small class="text-warning">Marco legal no firmado</small>
							                                	@endif
							                                	@if(!$manager->is_primary && !$manager->pending_primary && ! $manager->isInvitationRejected() && !empty($canManageManagers))
							                                		<button class="btn btn-sm {{ $newStatusBtnClass }} toggle-manager-status ms-2" 
							                                		        data-manager-id="{{ $manager->id }}" 
							                                		        data-new-status="{{ $newStatus }}"
							                                		        title="{{ $newStatusText }}">
							                                			<i class="{{ $newStatusIcon }}"></i>
							                                		</button>
							                                	@endif
							                                </td>
							                                <td>
							                                	@if(($managerPending || $manager->isInvitationRejected()) && !empty($canResendManagerInvitations))
							                                		<form action="{{ route('entities.resend-manager-invitation') }}" method="POST" class="d-inline-block mb-1"
							                                			data-partilot-confirm="¿Reenviar la invitación a {{ $manager->user->email ?? 'este gestor' }}?"
							                                			data-partilot-confirm-title="Reenviar invitación"
							                                			data-partilot-confirm-ok="Reenviar">
							                                			@csrf
							                                			<input type="hidden" name="entity_id" value="{{ $entity->id }}">
							                                			<input type="hidden" name="manager_id" value="{{ $manager->id }}">
							                                			<button type="submit" class="btn btn-sm btn-outline-warning" title="Reenviar invitación">
							                                				<i class="ri-mail-send-line"></i> Reenviar invitación
							                                			</button>
							                                		</form>
							                                	@endif
							                                	@if($manager->isInvitationRejected() && !empty($canManageManagers))
							                                		<a href="#" class="btn btn-sm btn-danger delete-manager mb-1" data-manager-id="{{ $manager->id }}" data-invitation-rejected="1" title="Eliminar invitación rechazada"><i class="ri-delete-bin-6-line"></i> Eliminar</a>
							                                		<span class="text-danger fw-semibold d-block">Invitación rechazada</span>
							                                	@elseif($manager->pending_primary)
							                                		@if(!($managerPending && !empty($canResendManagerInvitations)))
							                                			<span class="text-warning fw-semibold">Pendiente de aceptación</span>
							                                		@endif
							                                	@elseif(!$manager->is_primary && !empty($canManageManagers) && ! $managerPending)
							                                		@php
							                                			$hasPrimary = $entity->managers->where('is_primary', true)->count() > 0;
							                                			$confirmMessage = $hasPrimary 
							                                				? '¿Asignar a este gestor como principal? El actual principal pasará a ser gestor secundario.' 
							                                				: '¿Asignar a este gestor como principal?';
							                                		@endphp
							                                		<form action="{{ route('entities.set-primary-manager') }}" method="POST" class="d-inline"
							                                			data-partilot-confirm="{{ $confirmMessage }}"
							                                			data-partilot-confirm-title="Cambiar gestor principal"
							                                			data-partilot-confirm-ok="Confirmar">
							                                			@csrf
							                                			<input type="hidden" name="entity_id" value="{{ $entity->id }}">
							                                			<input type="hidden" name="new_primary_manager_id" value="{{ $manager->id }}">
							                                			<button type="submit" class="btn btn-sm btn-outline-primary" title="Hacer gestor principal"><i class="ri-user-star-line"></i> Principal</button>
							                                		</form>
							                                		<a href="{{ route('entities.edit-manager-permissions', ['entity_id' => $entity->id, 'manager_id' => $manager->id]) }}" class="btn btn-sm btn-warning" title="Editar permisos"><i class="ri-settings-3-line"></i></a>
							                                		<a href="#" class="btn btn-sm btn-danger delete-manager" data-manager-id="{{ $manager->id }}" title="Eliminar"><i class="ri-delete-bin-6-line"></i></a>
							                                	@elseif(!$manager->is_primary && $managerPending && !empty($canManageManagers))
							                                		<a href="#" class="btn btn-sm btn-danger delete-manager" data-manager-id="{{ $manager->id }}" title="Eliminar"><i class="ri-delete-bin-6-line"></i></a>
							                                	@elseif(!$manager->is_primary)
							                                		@if(!($managerPending && !empty($canResendManagerInvitations)))
							                                			<span class="text-muted">-</span>
							                                		@endif
							                                	@else
	                                		@if($managersVisible->where('is_primary', false)->count() > 0)
	                                			@if(!empty($canManageManagers) && ! $managerPending)
							                                			<form action="{{ route('entities.set-primary-manager') }}" method="POST" class="d-inline-flex align-items-center gap-1" id="change-primary-form-{{ $manager->id }}" onsubmit="return validatePrimaryChange(event, {{ $manager->id }});">
							                                				@csrf
							                                				<input type="hidden" name="entity_id" value="{{ $entity->id }}">
							                                				<select name="new_primary_manager_id" class="form-select form-select-sm primary-manager-select" style="width: auto; max-width: 170px;" required>
							                                					<option value="">Nuevo responsable</option>
	                                					@foreach($managersVisible->where('is_primary', false) as $other)
							                                						<option value="{{ $other->id }}">{{ $other->user->name ?? '' }} {{ $other->user->last_name ?? '' }}</option>
							                                					@endforeach
							                                				</select>
							                                				<button type="submit" class="btn btn-sm btn-primary rounded-circle" id="change-primary-btn-{{ $manager->id }}" style="width: 36px; height: 36px; padding: 0;" title="Cambiar gestor responsable" disabled>
							                                					<i class="ri-user-shared-line"></i>
							                                				</button>
							                                			</form>
	                                			@elseif(!($managerPending && !empty($canResendManagerInvitations)))
	                                				<span class="text-muted">-</span>
	                                			@endif
							                                		@elseif(!($managerPending && !empty($canResendManagerInvitations)))
							                                			<span class="text-muted" title="No hay otros gestores disponibles para asignar como principal">-</span>
							                                		@endif
							                                	@endif
							                                </td>
							                            </tr>
							                            @empty
							                            @if(($pendingManagerInvitations ?? collect())->isEmpty())
							                            <tr>
							                                <td colspan="6" class="text-center">
									@if(!empty($entityPanelUser))
										No hay gestores adicionales. La cuenta de acceso al panel de la entidad no se muestra en esta lista. Use <strong>Añadir</strong> para invitar al gestor responsable (si aún no hay) o a gestores secundarios.
									@else
										No hay gestores asignados
									@endif
								</td>
							                            </tr>
							                            @endif
							                            @endforelse
							                        </tbody>
						                        </table>

						                        @if(($rejectedManagerInvitations ?? collect())->isNotEmpty())
						                        <div class="alert alert-light border mt-3 text-start">
						                        	<h5 class="mb-2"><i class="ri-history-line me-1"></i> Historial de invitaciones rechazadas</h5>
						                        	<ul class="mb-0 ps-3">
						                        		@foreach($rejectedManagerInvitations as $rejection)
						                        		<li class="mb-1">
						                        			<span class="badge bg-danger me-1">Rechazado</span>
						                        			<strong>{{ $rejection['role_label'] }}</strong>
						                        			@if(!empty($rejection['name']))
						                        				{{ $rejection['name'] }} —
						                        			@endif
						                        			{{ $rejection['email'] }}
						                        			@if(!empty($rejection['at']))
						                        				<small class="text-muted">({{ $rejection['at']->format('d/m/Y H:i') }})</small>
						                        			@endif
						                        		</li>
						                        		@endforeach
						                        	</ul>
						                        	@if(!empty($canManageManagers))
						                        	<p class="small text-muted mb-0 mt-2">Si necesita un gestor, use <strong>Añadir</strong> para volver a invitar.</p>
						                        	@endif
						                        </div>
						                        @endif
						                    </div>
                    					</div>

                    					<div id="all-options" class="d-none">

                    						<div class="form-card bs" style="min-height: 658px;">

											<div class="d-flex justify-content-between align-items-center">
												<div>
													<h4 class="mb-0 mt-1">
														Invitación / Registro
													</h4>
													<small><i>Elige la manera en la que agregar al gestor</i></small>
												</div>
												<div class="d-flex align-items-center gap-2">
													<button type="button" class="btn btn-sm btn-outline-secondary return-managers-list" title="Volver a la lista de gestores">
														<i class="ri-list-check me-1"></i> Lista de gestores
													</button>
													<div class="d-none" id="back-to-buttons">
														<button type="button" class="btn btn-sm btn-light return-managers-options" style="border-radius: 50%; width: 40px; height: 40px; padding: 0;" title="Volver a invitar o registrar">
															<i class="ri-arrow-left-line"></i>
														</button>
													</div>
												</div>
											</div>

				                    			<div class="form-group mt-2 mb-3 admin-box">

				                    				<div class="row entity-profile-head align-items-center g-2">
				                    					<div class="col-auto">
				                    						<div class="photo-preview-3 logo-round" @if($entity->image) style="background-image: url('{{ asset('uploads/' . $entity->image) }}');" @endif>
				                    							@if(!$entity->image)
				                    								<i class="ri-account-circle-fill"></i>
				                    							@endif
				                    						</div>
				                    					</div>

				                    					<div class="col min-w-0 text-center text-sm-start mt-2 mt-sm-0">
				                    						<h4 class="mt-0 mb-0">{{ $entity->name ?? 'Sin nombre' }}</h4>
				                    						<small>{{ $entity->province ?? 'Sin provincia' }}</small>
				                    					</div>

				                    					<div class="col-4">

				                    						<div class="mt-3">
				                    							Provincia: {{ $entity->province ?? 'No especificada' }} <br>
				                    							Dirección: {{ $entity->address ?? 'No especificada' }}
				                    						</div>
				                    						
				                    					</div>

				                    					<div class="col-3">

				                    						<div class="mt-3">
				                    							Ciudad: {{ $entity->city ?? 'No especificada' }} <br>
				                    							Tel: {{ $entity->phone ?? 'No especificado' }}
				                    						</div>
				                    						
				                    					</div>
				                    				</div>
				                    			</div>

			                    				<div class="row">
			                    					
			                    					<div class="col-12">
			                    						
			                    						<div class="mt-4 text-center">

			                    							<div class="" id="manager-buttons">

				                    							<button class="btn btn-light btn-xl text-center m-2 bs" id="invite-manager" style="border: 1px solid #f0f0f0; padding: 16px; width: 150px; border-radius: 16px;">
				                    								<img class="mt-2" src="{{url('assets/invite.svg')}}" alt="">
				                    								<h4 class="mb-0">Invitar <br> GESTOR</h4>
				                    							</button>

				                    							@if(empty($hideRegisterManager))
				                    							<button class="btn btn-light btn-xl text-center m-2 bs" id="register-manager" style="border: 1px solid #f0f0f0; padding: 16px; width: 150px; border-radius: 16px;">
				                    								<img class="mt-2" src="{{url('assets/register.svg')}}" alt="">
				                    								<h4 class="mb-0">Registrar <br> GESTOR</h4>
				                    							</button>
				                    							@endif

			                    							</div>

			                    							<form action="{{ route('entities.invite-manager') }}" method="POST" id="invite-form" class="d-none">
			                    								@csrf
			                    								<input type="hidden" name="entity_id" value="{{ $entity->id }}">
			                    								<input type="hidden" name="user_id" id="invite-user-id">
			                    								<input type="hidden" name="pending_invite_email" id="invite-pending-email" value="" disabled>
			                    								<div class="row">
			                    									
			                    									<div class="col-7">
					                    								<div class="card bs" style="border-radius: 16px;">
					                    									<div class="card-body">
					                    										<h4 class="mb-0 mt-1">
												                    				Permisos Gestor
												                    			</h4>
												                    			<small><i>Puedes modificar los permisos en cualquier momento</i></small>

												                    			<br>

												                    			<div style="width: 50%; margin: auto;" class="text-start">

												                    			<div class="form-check form-switch mt-2 mb-2">
																					<input class="form-check-input bg-dark" style="float: right;" type="checkbox" role="switch" id="invite-all" checked>
																					<label class="form-check-label" style="float: right; margin-right: 50px; width: 100%; padding-left: 16px;" for="invite-all"><b>
																						Todos los permisos
																					</b></label>
																				</div>

																				</div>

																				<hr>

																				<div style="width: 50%; margin: auto;" class="text-start">

																				<div class="form-check form-switch mt-2 mb-2">
																					<input class="form-check-input bg-dark" style="float: right;" type="checkbox" role="switch" name="permission_sellers" id="invite-sellers" value="1" checked>
																					<label class="form-check-label" style="float: right; margin-right: 50px; width: 100%; padding-left: 16px;" for="invite-sellers"><b>
																						Administrar Vendedores
																					</b></label>
																				</div>

																				<div class="form-check form-switch mt-2 mb-2">
																					<input class="form-check-input bg-dark" style="float: right;" type="checkbox" role="switch" name="permission_design" id="invite-design" value="1" checked>
																					<label class="form-check-label" style="float: right; margin-right: 50px; width: 100%; padding-left: 16px;" for="invite-design"><b>
																						Diseñar Participaciones
																					</b></label>
																				</div>

																				<div class="form-check form-switch mt-2 mb-2">
																					<input class="form-check-input bg-dark" style="float: right;" type="checkbox" role="switch" name="permission_statistics" id="invite-total" value="1" checked>
																					<label class="form-check-label" style="float: right; margin-right: 50px; width: 100%; padding-left: 16px;" for="invite-total"><b>
																						Estadísticas Totales
																					</b></label>
																				</div>

																				<div class="form-check form-switch mt-2 mb-2">
																					<input class="form-check-input bg-dark" style="float: right;" type="checkbox" role="switch" name="permission_payments" id="invite-pay" value="1" checked>
																					<label class="form-check-label" style="float: right; margin-right: 50px; width: 100%; padding-left: 16px;" for="invite-pay"><b>
																						Pagar Participaciones
																					</b></label>
																				</div>

																				</div>

					                    									</div>
					                    								</div>
			                    									</div>
			                    									<div class="col-5">
					                    								<div class="card bs" style="border-radius: 16px;">
					                    									
					                    									<div class="card-body">

					                    										<h4 class="mt-0"><b>¡Invitar Usuario!</b></h4>

					                    										<br>

					                    										<div class="input-group input-group-merge group-form" style="border: none;">

												                                    <div class="input-group-text" style="border-radius: 30px 0 0 30px;">
												                                        <img src="{{url('assets/form-groups/admin/9.svg')}}" alt="">
												                                    </div>

												                                    <input class="form-control invite-email" type="email" name="invite_email" placeholder="ejemplo@cuentaemail.com" style="border-radius: 0 30px 30px 0;">
												                                </div>
												                                <small id="invite-email-error" class="text-danger d-none d-block mt-2">Ese email corresponde a una cuenta de acceso al panel (administración o entidad) y no puede invitarse como gestor.</small>

												                                <button type="button" disabled style="border-radius: 30px; width: 100%; background-color: #e78307; color: #333; padding: 8px; font-weight: bolder; position: relative;" class="btn btn-md btn-light mt-3" id="invite-button">Invitar</button>
					                    										
					                    									</div>

					                    								</div>
			                    									</div>
			                    								</div>
			                    							</form>



			                    							</div>

			                    							<div class="d-none" id="accept-invite">

			                    								<div style="width: 400px; margin: auto;">

			                    									<div class="d-none" id="no-coincidence">
					                    								<h2>¡Hay 0 coincidencias!</h2>

					                    								<p>
					                    									No hemos encontrado un <b>usuario registrado con el email “<span id="no-coincidence-email"></span>”</b>. Si haces clic en <b>Aceptar</b>, se guardará la invitación: al <b>registrarse con ese mismo email</b> (web o app) recibirá el correo para aceptar y definir su contraseña de acceso al panel.
					                    								</p>
			                    									</div>

			                    									<div class="d-none" id="coincidence">
					                    								<h2>¡Hay 1 coincidencia!</h2>

					                    								<p>
					                    									Hemos encontrado un <b>usuario registrado con el email “<span id="coincidence-email"></span>”</b>. Si haces clic en <b>Aceptar</b>, se le enviará una invitación para <b>unirse a tu entidad</b> y <b>definir su contraseña</b> al aceptar.
					                    								</p>
					                    								<p class="d-none small text-muted" id="coincidence-admin-contact"></p>
			                    									</div>

				                    								<div class="row">
				                    									<div class="col-6">
				                    										<button style="border-radius: 30px; width: 100%; background-color: #333; color: #fff; padding: 8px; font-weight: bolder; position: relative;" class="btn btn-md btn-light mt-3" id="cancel-invite">Cancelar</button>
				                    									</div>

				                    									<div class="col-6">
				                    										<button type="button" style="border-radius: 30px; width: 100%; background-color: #e78307; color: #333; padding: 8px; font-weight: bolder; position: relative;" class="btn btn-md btn-light mt-3" id="accept-invite-btn">Aceptar</button>
				                    									</div>
				                    								</div>
			                    								</div>
			                    							</div>
			                    							
			                    						</div>


			                    					</div>

			                    				</div>

			                    			</div>
		                    			</div>

                    					<div id="register-manager-form" class="d-none">

                    						<form action="{{ route('entities.register-manager', $entity->id) }}" method="POST" enctype="multipart/form-data">
                    							@csrf
                    						<div class="form-card bs" style="min-height: 658px;">

												<div class="d-flex justify-content-between align-items-center">
													<div>
														<h4 class="mb-0 mt-1">
															Email de Invitación
														</h4>
														<small><i>Asegúrese de que el email sea el correcto</i></small>
													</div>
													<div class="d-flex align-items-center gap-2">
														<button type="button" class="btn btn-sm btn-outline-secondary return-managers-list" title="Volver a la lista de gestores">
															<i class="ri-list-check me-1"></i> Lista de gestores
														</button>
														<div class="d-none" id="back-to-buttons-2">
															<button type="button" class="btn btn-sm btn-light return-managers-options" style="border-radius: 50%; width: 40px; height: 40px; padding: 0;" title="Volver a invitar o registrar">
																<i class="ri-arrow-left-line"></i>
															</button>
														</div>
													</div>
												</div>

				                    			<div class="form-group mt-2 mb-3 admin-box">

				                    				<div class="row entity-profile-head align-items-center g-2">
				                    					<div class="col-auto">
				                    						<div class="photo-preview-3 logo-round" @if($entity->image) style="background-image: url('{{ asset('uploads/' . $entity->image) }}');" @endif>
				                    							@if(!$entity->image)
				                    								<i class="ri-account-circle-fill"></i>
				                    							@endif
				                    						</div>
				                    					</div>

				                    					<div class="col min-w-0 text-center text-sm-start mt-2 mt-sm-0">
				                    						<h4 class="mt-0 mb-0">{{ $entity->name ?? 'Sin nombre' }}</h4>
				                    						<small>{{ $entity->province ?? 'Sin provincia' }}</small>
				                    					</div>

				                    					<div class="col-4">

				                    						<div class="mt-3">
				                    							Provincia: {{ $entity->province ?? 'No especificada' }} <br>
				                    							Dirección: {{ $entity->address ?? 'No especificada' }}
				                    						</div>
				                    						
				                    					</div>

				                    					<div class="col-3">

				                    						<div class="mt-3">
				                    							Ciudad: {{ $entity->city ?? 'No especificada' }} <br>
				                    							Tel: {{ $entity->phone ?? 'No especificado' }}
				                    						</div>
				                    						
				                    					</div>
				                    				</div>
				                    			</div>

			                    				<div class="row">
			                    					
			                    					<div class="col-4">
			                    						<div class="form-group mt-2 mb-3">
			                    							<label class="label-control">Nombre</label>

							                    			<div class="input-group input-group-merge group-form">

							                                    <div class="input-group-text" style="border-radius: 30px 0 0 30px;">
							                                        <img src="{{url('assets/form-groups/admin/11.svg')}}" alt="">
							                                    </div>

							                                    <input class="form-control" type="text" name="manager_name" placeholder="Nombre" required style="border-radius: 0 30px 30px 0;">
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

							                                    <input class="form-control" type="text" name="manager_last_name" placeholder="Primer Apellido" required style="border-radius: 0 30px 30px 0;">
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

							                                    <input class="form-control" type="text" name="manager_last_name2" placeholder="Segundo Apellido" style="border-radius: 0 30px 30px 0;">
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

							                                    <input class="form-control" type="text" name="manager_nif_cif" id="entity-register-manager-nif-cif" placeholder="B26262626" style="border-radius: 0 30px 30px 0;">
							                                </div>
						                    			</div>
			                    					</div>

			                    					<div class="col-3">
			                    						<div class="form-group mt-2 mb-3">
			                    							<label class="label-control">F. Nacimiento</label>

							                    			<div class="input-group input-group-merge group-form">

							                                    <div class="input-group-text" style="border-radius: 30px 0 0 30px;">
							                                        <img src="{{url('assets/form-groups/admin/12.svg')}}" alt="">
							                                    </div>

							                                    <input class="form-control" type="date" name="manager_birthday" placeholder="01/01/1990" required style="border-radius: 0 30px 30px 0;">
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

							                                    <input class="form-control" type="email" name="manager_email" placeholder="ejemplo@cuentaemail.com" required style="border-radius: 0 30px 30px 0;">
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

							                                    <input class="form-control" type="text" name="manager_phone" placeholder="940 200 200" style="border-radius: 0 30px 30px 0;">
							                                </div>
						                    			</div>
			                    					</div>

			                    				</div>

			                    				<div class="row">

			                    					<div class="col-8">
			            								<div class="card bs m-0" style="border-radius: 16px;">
			            									<div class="card-body">
			            										<h4 class="mb-0 mt-1">
								                    				Permisos Gestor
								                    			</h4>
								                    			<small><i>Puedes modificar los permisos en cualquier momento</i></small>

								                    			<br>

								                    			<div class="row">
								                    				
									                    			<div class="text-start col-6">

										                    			<div class="form-check form-switch mt-2 mb-2">
																			<input class="form-check-input bg-dark" style="float: right;" type="checkbox" role="switch" id="all" checked>
																			<label class="form-check-label" style="float: right; margin-right: 50px; width: 100%; padding-left: 16px;" for="all"><b>
																				Todos los permisos
																			</b></label>
																		</div>

																	</div>
								                    			</div>

																<hr>

																<div class="row">
																	
																	<div class="text-start col-6">

																		<div class="form-check form-switch mt-2 mb-2">
																			<input class="form-check-input bg-dark" style="float: right;" type="checkbox" role="switch" name="permission_sellers" id="register-sellers" value="1" checked>
																			<label class="form-check-label" style="float: right; margin-right: 50px; width: 100%; padding-left: 16px;" for="register-sellers"><b>
																				Administrar Vendedores
																			</b></label>
																		</div>

																		<div class="form-check form-switch mt-2 mb-2">
																			<input class="form-check-input bg-dark" style="float: right;" type="checkbox" role="switch" name="permission_design" id="register-design" value="1" checked>
																			<label class="form-check-label" style="float: right; margin-right: 50px; width: 100%; padding-left: 16px;" for="register-design"><b>
																				Diseñar Participaciones
																			</b></label>
																		</div>

																	</div>

																	<div class="text-start col-6">

																		<div class="form-check form-switch mt-2 mb-2">
																			<input class="form-check-input bg-dark" style="float: right;" type="checkbox" role="switch" name="permission_statistics" id="register-total" value="1" checked>
																			<label class="form-check-label" style="float: right; margin-right: 50px; width: 100%; padding-left: 16px;" for="register-total"><b>
																				Estadísticas Totales
																			</b></label>
																		</div>

																		<div class="form-check form-switch mt-2 mb-2">
																			<input class="form-check-input bg-dark" style="float: right;" type="checkbox" role="switch" name="permission_payments" id="register-pay" value="1" checked>
																			<label class="form-check-label" style="float: right; margin-right: 50px; width: 100%; padding-left: 16px;" for="register-pay"><b>
																				Pagar Participaciones
																			</b></label>
																		</div>
																	</div>

																</div>

			            									</div>
			            								</div>
			    									</div>

				                    				<div class="col-4 text-end">
				                    					<button type="submit" style="border-radius: 30px; width: 200px; background-color: #e78307; color: #333; padding: 8px; font-weight: bolder; position: relative; top: calc(100% - 51px);" class="btn btn-md btn-light mt-2">Guardar
				                    						<i style="top: 6px; margin-left: 6px; font-size: 18px; position: absolute;" class="ri-save-line"></i></button>
				                    				</div>

				                    			</div>

				                    		</div>
		                    				
		                    			</div>
					                </div>
					                </form>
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
	
	$('.add-manager').click(function (e) {
		e.preventDefault();

		$('#all-managers').addClass('d-none');
		$('#all-options').removeClass('d-none');
	});

	$('.save-manager').click(function (e) {
		e.preventDefault();

		$('#all-managers').removeClass('d-none');
		$('#register-manager-form').addClass('d-none');
	});

	/**/

$('#invite-manager').click(function (e) {
	e.preventDefault();

	$('#manager-buttons').addClass('d-none');
	$('#back-to-buttons').removeClass('d-none');
	$('#back-to-buttons-2').removeClass('d-none');

	$('#invite-form').removeClass('d-none');
});

$('.invite-email').on('keyup change', function() {
	var email = $(this).val();
	if (email) {
		$('#invite-button').prop('disabled', false);
	} else {
		$('#invite-button').prop('disabled', true);
		$('#invite-email-error').addClass('d-none');
	}
});

$('#invite-button').click(function (e) {
	e.preventDefault();
	var email = $('.invite-email').val();
	if (!email) {
		alert('Por favor, ingrese un email válido');
		return;
	}
	$('#invite-button').prop('disabled', true).text('Verificando...');
	$.ajax({
		url: '{{ route("entities.check-manager-email") }}',
		method: 'POST',
		data: { _token: '{{ csrf_token() }}', email: email },
		success: function(response) {
			if (response.is_panel_account) {
				$('#invite-user-id').val('');
				$('#invite-pending-email').val('');
				$('#invite-email-error').text(response.message || 'Ese email corresponde a una cuenta de acceso al panel (administración o entidad) y no puede invitarse como gestor.').removeClass('d-none');
				return;
			}
			$('#invite-email-error').addClass('d-none');
			$('#invite-form').addClass('d-none');
			$('#accept-invite').removeClass('d-none');
			if (response.exists && response.user_id) {
				$('#coincidence').removeClass('d-none');
				$('#no-coincidence').addClass('d-none');
				$('#coincidence-email').text(email);
				$('#coincidence-admin-contact').toggleClass('d-none', !response.is_administration_contact).text(response.is_administration_contact ? (response.message || '') : '');
				$('#invite-user-id').val(response.user_id);
				$('#invite-pending-email').val('');
			} else {
				$('#coincidence').addClass('d-none');
				$('#no-coincidence').removeClass('d-none');
				$('#no-coincidence-email').text(email);
				$('#invite-user-id').val('');
				$('#invite-pending-email').val(email);
			}
		},
		error: function() {
			alert('Error al verificar el email. Intente de nuevo.');
		},
		complete: function() {
			$('#invite-button').prop('disabled', false).text('Invitar');
		}
	});
});

$('#cancel-invite').click(function (e) {
	e.preventDefault();
	$('#accept-invite').addClass('d-none');
	$('#coincidence').addClass('d-none');
	$('#no-coincidence').addClass('d-none');
	$('#invite-form').removeClass('d-none');
});

$('#accept-invite-btn').click(function (e) {
	e.preventDefault();
	if ($('#coincidence').is(':visible')) {
		$('#invite-pending-email').val('').prop('disabled', true);
		$('#invite-user-id').prop('disabled', false);
	} else {
		$('#invite-user-id').prop('disabled', true);
		$('#invite-pending-email').prop('disabled', false);
	}
	$('#invite-form').submit();
});

$('#register-manager').click(function (e) {
	e.preventDefault();

	$('#all-options').addClass('d-none');
	$('#back-to-buttons').removeClass('d-none');
	$('#back-to-buttons-2').removeClass('d-none');

	$('#register-manager-form').removeClass('d-none');

});

function returnToManagersList() {
	$('#invite-form').addClass('d-none');
	$('#accept-invite').addClass('d-none');
	$('#register-manager-form').addClass('d-none');
	$('#back-to-buttons').addClass('d-none');
	$('#back-to-buttons-2').addClass('d-none');
	$('#all-options').addClass('d-none');
	$('#all-managers').removeClass('d-none');
	$('#manager-buttons').removeClass('d-none');
}

$('.return-managers-list').click(function (e) {
	e.preventDefault();
	returnToManagersList();
});

$('.return-managers-options').click(function (e) {
	e.preventDefault();

	if (!$('#register-manager-form').hasClass('d-none')) {
		$('#register-manager-form').addClass('d-none');
		$('#back-to-buttons-2').addClass('d-none');
		$('#all-options').removeClass('d-none');
		$('#manager-buttons').removeClass('d-none');
		return;
	}

	$('#invite-form').addClass('d-none');
	$('#accept-invite').addClass('d-none');
	$('#coincidence').addClass('d-none');
	$('#no-coincidence').addClass('d-none');
	$('#back-to-buttons').addClass('d-none');
	$('#manager-buttons').removeClass('d-none');
});


// Cambiar status del manager
$(document).on('click', '.toggle-manager-status', function (e) {
	e.preventDefault();
	var managerId = $(this).data('manager-id');
	var newStatus = $(this).data('new-status');
	var button = $(this);
	
	$.ajax({
		url: '{{ url("entities/toggle-manager-status") }}',
		type: 'POST',
		data: {
			manager_id: managerId,
			status: newStatus,
			_token: '{{ csrf_token() }}'
		},
		success: function(response) {
			if (response.success) {
				// Recargar la página para actualizar el estado
				location.reload();
			} else {
				alert('Error al cambiar el status del gestor');
			}
		},
		error: function(xhr) {
			alert('Error al cambiar el status del gestor');
		}
	});
});

// Toggle estado entidad (AJAX)
document.getElementById('entity-toggle-status') && document.getElementById('entity-toggle-status').addEventListener('click', function() {
	var btn = this;
	var entityId = {{ $entity->id }};
	btn.disabled = true;
	fetch('{{ route("entities.toggle-status", $entity->id) }}', {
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
			var pill = document.getElementById('entity-status-pill');
			if (pill) {
				pill.textContent = data.status_text;
				var pillClass = 'is-pending';
				if (data.status_class === 'success') pillClass = 'is-active';
				else if (data.status_class === 'danger') pillClass = 'is-blocked';
				pill.className = 'pl-status-pill ' + pillClass;
			}
		} else {
			alert('Error al cambiar el estado');
		}
	})
	.catch(function() { alert('Error al cambiar el estado'); })
	.finally(function() { btn.disabled = false; });
});

// Validación NIF/CIF en formulario Registrar gestor
if (typeof initSpanishDocumentValidation === 'function') {
    initSpanishDocumentValidation('entity-register-manager-nif-cif', { showMessage: true });
}

// Validar cambio de gestor principal
function validatePrimaryChange(event, managerId) {
    const form = document.getElementById('change-primary-form-' + managerId);
    const select = form.querySelector('.primary-manager-select');
    const selectedValue = select.value;

    if (!selectedValue || selectedValue === '') {
        event.preventDefault();
        if (typeof window.partilotNotify === 'function') {
            window.partilotNotify('warning', 'Debe seleccionar un gestor para asignar como principal. No puede quedar la entidad sin gestor principal.');
        }
        return false;
    }

    if (form.getAttribute('data-partilot-confirmed') === '1') {
        form.removeAttribute('data-partilot-confirmed');
        return true;
    }

    event.preventDefault();
    const selectedText = select.options[select.selectedIndex].text;
    const confirmMessage = '¿Está seguro de cambiar el gestor principal?<br><br>' +
                          'El gestor actual pasará a ser gestor secundario y podrá tener permisos restringidos.<br>' +
                          'El nuevo gestor principal será: <strong>' + selectedText + '</strong><br><br>' +
                          'Esta acción no se puede deshacer automáticamente.';

    if (typeof window.partilotConfirm === 'function') {
        window.partilotConfirm({
            title: 'Cambiar gestor principal',
            message: confirmMessage,
            confirmText: 'Confirmar'
        }).then(function (ok) {
            if (!ok) return;
            form.setAttribute('data-partilot-confirmed', '1');
            if (typeof form.requestSubmit === 'function') form.requestSubmit();
            else form.submit();
        });
    }
    return false;
}

// Habilitar/deshabilitar botón de cambiar según selección
document.querySelectorAll('.primary-manager-select').forEach(function(select) {
    const managerId = select.closest('form').id.replace('change-primary-form-', '');
    const btn = document.getElementById('change-primary-btn-' + managerId);
    
    select.addEventListener('change', function() {
        if (this.value && this.value !== '') {
            btn.disabled = false;
        } else {
            btn.disabled = true;
        }
    });
});

// Eliminar gestor
$(document).on('click', '.delete-manager', function(e) {
    e.preventDefault();
    
    const managerId = $(this).data('manager-id');
    const entityId = {{ $entity->id }};
    const managerRow = $(this).closest('tr');
    const managerName = managerRow.find('td').eq(1).text().trim() || 'Gestor';
    const isPrimary = managerRow.find('.badge').text().includes('Principal') || managerRow.find('.badge').text().includes('responsable');
    const isRejected = String($(this).data('invitation-rejected') || '') === '1';
    
    let confirmMessage = '¿Está seguro de eliminar este gestor?<br><br>';
    confirmMessage += 'Gestor: <strong>' + managerName + '</strong><br><br>';
    
    if (isRejected) {
        confirmMessage += 'Se eliminará la invitación rechazada de la lista. Después podrá invitar a otra persona.<br><br>';
        confirmMessage += 'Si el usuario se creó solo para esta invitación, también se eliminará esa cuenta temporal.';
    } else {
        if (isPrimary) {
            confirmMessage += '<strong>ADVERTENCIA:</strong> Este gestor es el principal.<br>';
            confirmMessage += 'Si es el único gestor disponible, no se podrá eliminar.<br><br>';
        }
        confirmMessage += 'Esta acción eliminará la relación del gestor con la entidad, pero NO eliminará el usuario asociado (salvo cuentas creadas solo para la invitación).';
    }

    function doDelete() {
        const deleteUrl = '{{ url("entities/destroy/manager") }}/' + entityId + '/' + managerId;
        const form = $('<form>', { 'method': 'POST', 'action': deleteUrl });
        form.append($('<input>', { 'type': 'hidden', 'name': '_token', 'value': '{{ csrf_token() }}' }));
        form.append($('<input>', { 'type': 'hidden', 'name': '_method', 'value': 'DELETE' }));
        $('body').append(form);
        form.submit();
    }

    if (typeof window.partilotConfirm === 'function') {
        window.partilotConfirm({
            title: isRejected ? 'Eliminar invitación rechazada' : 'Eliminar gestor',
            message: confirmMessage,
            confirmText: 'Eliminar'
        }).then(function (ok) {
            if (ok) doDelete();
        });
    } else {
        doDelete();
    }
});


document.getElementById('entity-resend-contract-form')?.addEventListener('submit', function () {
    var btn = document.getElementById('entity-resend-contract-submit');
    if (btn) {
        btn.disabled = true;
        btn.textContent = 'Reenviando…';
    }
});

</script>

@endsection