@extends('layouts.layout')

@php
    $isSuperAdminComm = (bool) auth()->user()?->isSuperAdmin();
    $commSectionTitle = $isSuperAdminComm ? 'Comunicaciones' : 'Notificaciones';
@endphp

@section('title', $commSectionTitle)

@section('content')

<!-- Start Content-->
<div class="container-fluid pl-list-page">
    
    <div class="row">
        <div class="col-12">
            <div class="page-title-box">
                <div class="page-title-right">
                    <ol class="breadcrumb m-0">
                        <li class="breadcrumb-item active">{{ $commSectionTitle }}</li>
                    </ol>
                </div>
                <h4 class="page-title">{{ $isSuperAdminComm ? 'Comunicaciones (Emails)' : 'Notificaciones del sistema' }}</h4>
            </div>
        </div>
    </div>

    <div class="row pl-list-row">
        <div class="col-12">
            <div class="card pl-list-card">
                <div class="card-body">

                    <div class="pl-list-body {{ count($logs) ? '' : 'd-none' }}">
                        <div class="pl-list-toolbar">
                            <div class="pl-list-filters">
                                <select class="form-select pl-filter-select" data-pl-filter-col="2" data-placeholder="Tipo" aria-label="Filtrar por tipo">
                                    <option value="">Tipo</option>
                                </select>
                                <select class="form-select pl-filter-select" data-pl-filter-col="5" data-placeholder="Rol" aria-label="Filtrar por rol">
                                    <option value="">Rol</option>
                                </select>
                                <select class="form-select pl-filter-select" data-pl-filter-col="6" data-placeholder="Status" aria-label="Filtrar por status">
                                    <option value="">Status</option>
                                </select>
                                <div class="pl-list-search-wrap">
                                    <i class="ri-search-line"></i>
                                    <input type="search" class="form-control pl-list-search" data-pl-search placeholder="Búsqueda" aria-label="Buscar comunicaciones">
                                </div>
                            </div>
                        </div>

                        <div class="pl-table-wrap">
                            <table id="example2" class="table pl-table nowrap w-100">
                                <thead>
                                    <tr>
                                        <th class="pl-col-check no-sort"><input type="checkbox" class="form-check-input pl-check-all" aria-label="Seleccionar todas"></th>
                                        <th>Id</th>
                                        <th>Tipo</th>
                                        <th>Enviado por</th>
                                        <th>Email</th>
                                        <th>Rol</th>
                                        <th>Status</th>
                                        <th>Fecha</th>
                                        <th class="no-sort text-end"></th>
                                    </tr>
                                </thead>

                                <tbody>
                                    @foreach($logs as $log)
                                        @php
                                            $effectiveDate = $log->displayEffectiveDate();
                                            $dateText = $effectiveDate ? $effectiveDate->format('d/m/Y H:i') : 'N/A';
                                        @endphp
                                        <tr id="email-log-{{ $log->id }}">
                                            <td class="pl-col-check no-click" onclick="event.stopPropagation();"><input type="checkbox" class="form-check-input pl-row-check" value="{{ $log->id }}" aria-label="Seleccionar comunicación"></td>
                                            <td><a href="#" class="view-email-log pl-id-link" data-log-id="{{ $log->id }}">#NO{{ str_pad($log->id, 5, '0', STR_PAD_LEFT) }}</a></td>
                                            <td>
                                                <span @if($log->messageTypeKey()) title="Key: {{ $log->messageTypeKey() }}" @endif>{{ $log->displayMessageType() }}</span>
                                                @if($log->messageTypeKey())
                                                    <span class="visually-hidden">{{ $log->messageTypeKey() }}</span>
                                                @endif
                                            </td>
                                            <td>{{ $log->senderTypeLabel() }}</td>
                                            <td>
                                                @if($log->mail_class)
                                                    <a href="#" class="view-email-log text-dark text-decoration-underline" data-log-id="{{ $log->id }}">{{ $log->recipient_email }}</a>
                                                @else
                                                    {{ $log->recipient_email }}
                                                @endif
                                            </td>
                                            <td>{{ $log->recipientRoleLabel() }}</td>
                                            <td><span class="badge {{ $log->displayStatusBadgeClass() }}">{{ $log->displayStatus() }}</span></td>
                                            <td>{{ $dateText }}</td>
                                            <td class="no-click text-end" style="cursor: default; white-space: nowrap;">
                                                <div class="pl-row-actions">
                                                    @if($log->mail_class)
                                                        <button type="button" class="pl-row-action-btn view-email-log" data-log-id="{{ $log->id }}" title="Ver contenido">
                                                            <img src="{{ url('assets/form-groups/eye.svg') }}" alt="">
                                                        </button>
                                                    @endif
                                                    @if($isSuperAdminComm)
                                                        <form method="POST" action="{{ route('communications.resend', $log->id) }}" class="d-inline resend-email-form" data-recipient="{{ $log->recipient_email }}" data-type="{{ $log->displayMessageType() }}">
                                                            @csrf
                                                            <button type="button" class="pl-row-action-btn resend-email-log" {{ empty($log->mail_class) ? 'disabled' : '' }} title="Reenviar email">
                                                                <i class="ri-refresh-line"></i>
                                                            </button>
                                                        </form>
                                                        <button type="button" class="pl-row-delete-btn" onclick="deleteEmailLog({{ $log->id }})" title="Eliminar">
                                                            <i class="ri-delete-bin-6-line"></i>
                                                        </button>
                                                    @endif
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        <div class="pl-table-footer">
                            <span>Page</span>
                            <div class="pl-page-nav"></div>
                            <select class="pl-page-size" aria-label="Registros por página">
                                <option value="10">10</option>
                                <option value="20">20</option>
                                <option value="30" selected>30</option>
                                <option value="50">50</option>
                                <option value="100">100</option>
                            </select>
                        </div>

                    </div>

                    <div class="{{ count($logs) ? 'd-none' : '' }}">

                        <div class="d-flex align-items-center gap-1">

                            <div class="empty-tables">

                                <div>
                                    <img src="{{ url('icons_/comunicados.svg') }}" alt="" width="80px">
                                </div>

                                <h3 class="mb-0">No hay emails registrados</h3>

                                <small>A medida que se envíen comunicaciones, aparecerán aquí.</small>

                            </div>

                        </div>
                    </div>
                    
                </div> <!-- end card body-->
            </div> <!-- end card -->
        </div><!-- end col-->
    </div>
    <!-- end row-->

</div> <!-- container -->

<div class="modal fade" id="emailPreviewModal" tabindex="-1" aria-labelledby="emailPreviewModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title" id="emailPreviewModalLabel">Contenido del email</h5>
                    <small class="text-muted" id="emailPreviewMeta"></small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body p-0">
                <div id="emailPreviewLoading" class="p-4 text-center text-muted">Cargando contenido...</div>
                <div id="emailPreviewError" class="p-4 text-danger d-none"></div>
                <iframe id="emailPreviewFrame" title="Vista previa del email" class="d-none" style="width:100%; min-height:520px; border:0; background:#fff;"></iframe>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="emailResendModal" tabindex="-1" aria-labelledby="emailResendModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="emailResendModalLabel">Confirmar reenvío</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2">¿Deseas reenviar este email?</p>
                <p class="mb-1"><strong>Tipo:</strong> <span id="emailResendType"></span></p>
                <p class="mb-0"><strong>Destinatario:</strong> <span id="emailResendRecipient"></span></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-dark" id="emailResendConfirmBtn">Reenviar</button>
            </div>
        </div>
    </div>
</div>

@endsection

@section('scripts')

<script>

  initPartilotTable({
    table: '#example2',
    pageLength: 30
  });

  function deleteEmailLog(id) {
    var run = function () {
      fetch('{{ url('/') }}/communications/' + id, {
          method: 'DELETE',
          headers: {
              'X-CSRF-TOKEN': '{{ csrf_token() }}',
              'X-Requested-With': 'XMLHttpRequest'
          }
      }).then(r => {
          if (!r.ok) {
              throw new Error('HTTP ' + r.status);
          }
          window.location.reload();
      }).catch(e => {
          if (typeof window.partilotNotify === 'function') {
              window.partilotNotify('error', 'No se pudo eliminar: ' + e.message);
          }
      });
    };

    if (typeof window.partilotConfirm === 'function') {
      window.partilotConfirm({
        title: 'Eliminar comunicación',
        message: '¿Eliminar de forma permanente este registro de comunicación?',
        confirmText: 'Eliminar'
      }).then(function (ok) { if (ok) run(); });
      return;
    }
    run();
  }

  const emailPreviewModal = document.getElementById('emailPreviewModal');
  const emailPreviewFrame = document.getElementById('emailPreviewFrame');
  const emailPreviewLoading = document.getElementById('emailPreviewLoading');
  const emailPreviewError = document.getElementById('emailPreviewError');
  const emailPreviewMeta = document.getElementById('emailPreviewMeta');

  function openEmailPreview(logId) {
    emailPreviewLoading.classList.remove('d-none');
    emailPreviewError.classList.add('d-none');
    emailPreviewFrame.classList.add('d-none');
    emailPreviewMeta.textContent = '';
    emailPreviewFrame.srcdoc = '';

    const modal = bootstrap.Modal.getOrCreateInstance(emailPreviewModal);
    modal.show();

    fetch('{{ url('/') }}/communications/' + logId + '/preview', {
        headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'Accept': 'application/json'
        }
    }).then(async (response) => {
        const data = await response.json();
        if (!response.ok || !data.success) {
            throw new Error(data.message || 'No se pudo cargar el contenido.');
        }

        document.getElementById('emailPreviewModalLabel').textContent = data.subject || 'Contenido del email';
        emailPreviewMeta.textContent = [
            data.message_type || '',
            data.recipient_email || '',
            data.date || ''
        ].filter(Boolean).join(' · ');

        emailPreviewFrame.srcdoc = data.html || '';
        emailPreviewLoading.classList.add('d-none');
        emailPreviewFrame.classList.remove('d-none');
    }).catch((error) => {
        emailPreviewLoading.classList.add('d-none');
        emailPreviewError.textContent = error.message;
        emailPreviewError.classList.remove('d-none');
    });
  }

  $(document).on('click', '.view-email-log', function(event) {
    event.preventDefault();
    const logId = $(this).data('log-id');
    if (logId) {
        openEmailPreview(logId);
    }
  });

  const emailResendModal = document.getElementById('emailResendModal');
  const emailResendConfirmBtn = document.getElementById('emailResendConfirmBtn');
  let pendingResendForm = null;

  $(document).on('click', '.resend-email-log', function() {
    pendingResendForm = $(this).closest('.resend-email-form').get(0);
    if (!pendingResendForm) {
        return;
    }

    document.getElementById('emailResendType').textContent = pendingResendForm.dataset.type || '—';
    document.getElementById('emailResendRecipient').textContent = pendingResendForm.dataset.recipient || '—';

    bootstrap.Modal.getOrCreateInstance(emailResendModal).show();
  });

  emailResendConfirmBtn.addEventListener('click', function() {
    if (!pendingResendForm) {
        return;
    }

    emailResendConfirmBtn.disabled = true;
    pendingResendForm.submit();
  });

  emailResendModal.addEventListener('hidden.bs.modal', function() {
    pendingResendForm = null;
    emailResendConfirmBtn.disabled = false;
  });

</script>

@endsection
