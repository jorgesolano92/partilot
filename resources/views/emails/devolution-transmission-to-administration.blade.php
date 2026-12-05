@php
    $managerName = trim(($adminManagerUser?->name ?? '') . ' ' . ($adminManagerUser?->last_name ?? ''));
    $managerName = $managerName !== '' ? $managerName : ($adminManagerUser?->email ?? 'Gestor');
@endphp
@include('emails.partials.devolution-official', [
    'audience' => 'admin',
    'recipientName' => $managerName,
])
