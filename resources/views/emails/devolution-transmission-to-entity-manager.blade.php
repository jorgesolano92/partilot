@php
    $managerName = trim(($entityManagerUser?->name ?? '') . ' ' . ($entityManagerUser?->last_name ?? ''));
    $managerName = $managerName !== '' ? $managerName : ($entityManagerUser?->email ?? 'Gestor');
@endphp
@include('emails.partials.devolution-official', [
    'audience' => 'entity',
    'recipientName' => $managerName,
])
