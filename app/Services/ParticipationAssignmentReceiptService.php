<?php

namespace App\Services;

use App\Mail\ParticipationAssignmentAcceptedEntityMail;
use App\Mail\ParticipationAssignmentMail;
use App\Mail\ParticipationAssignmentProposalMail;
use App\Mail\ParticipationAssignmentRejectedEntityMail;
use App\Models\EmailCommunicationLog;
use App\Models\Entity;
use App\Models\LegalAcceptance;
use App\Models\Participation;
use App\Models\ParticipationAssignmentProposal;
use App\Models\Seller;
use App\Models\Set;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ParticipationAssignmentReceiptService
{
    public const TOKEN_TTL_DAYS = 7;

    public function __construct(
        private readonly CommunicationEmailService $communicationEmailService,
        private readonly LegalAcceptanceService $legalAcceptance,
    ) {}

    public function setRequiresReceipt(Set $set): bool
    {
        $digital = (int) ($set->digital_participations ?? 0);
        $physical = (int) ($set->physical_participations ?? 0);

        if ($digital > 0 && $physical === 0) {
            return false;
        }

        return true;
    }

    public function participationRequiresReceipt(Participation $participation): bool
    {
        return $participation->requiresAssignmentReceipt();
    }

    /**
     * @param  array<int, array<string, mixed>>  $participationPayloads
     */
    public function splitPayloadsByReceiptRequirement(array $participationPayloads): array
    {
        $ids = array_values(array_unique(array_filter(array_map(
            fn ($p) => (int) ($p['id'] ?? 0),
            $participationPayloads
        ))));

        $participations = $ids === []
            ? collect()
            : Participation::with('set')->whereIn('id', $ids)->get()->keyBy('id');

        $physical = [];
        $digital = [];

        foreach ($participationPayloads as $payload) {
            $id = (int) ($payload['id'] ?? 0);
            $participation = $participations->get($id);
            if ($participation instanceof Participation && $this->participationRequiresReceipt($participation)) {
                $physical[] = $payload;
            } else {
                $digital[] = $payload;
            }
        }

        return ['physical' => $physical, 'digital' => $digital];
    }

    /**
     * @param  array<int, array<string, mixed>>  $participationPayloads
     */
    public function requiresReceiptFlow(array $participationPayloads): bool
    {
        $split = $this->splitPayloadsByReceiptRequirement($participationPayloads);

        return $split['physical'] !== [];
    }

    /**
     * @param  array<int, array<string, mixed>>  $participationPayloads
     * @return array{
     *   proposal: ?ParticipationAssignmentProposal,
     *   proposal_count: int,
     *   assigned_count: int,
     *   assigned_participation_ids: array<int, int>
     * }
     */
    public function processAssignmentBatch(Seller $seller, array $participationPayloads, ?User $createdBy = null): array
    {
        $split = $this->splitPayloadsByReceiptRequirement($participationPayloads);

        $result = [
            'proposal' => null,
            'proposal_count' => 0,
            'assigned_count' => 0,
            'assigned_participation_ids' => [],
        ];

        if ($split['physical'] !== []) {
            // AUD-025: vendedor externo sin email → asignación directa confirmada por el gestor (sin propuesta por correo).
            $seller->loadMissing('user');
            $sellerEmail = trim((string) ($seller->display_email ?? $seller->email ?? ''));
            if ($sellerEmail === '') {
                $immediate = $this->assignImmediately($seller, $split['physical']);
                $result['assigned_count'] = (int) $immediate['assigned_count'];
                $result['assigned_participation_ids'] = $immediate['assigned_participation_ids'];
            } else {
                $proposal = $this->createProposal($seller, $split['physical'], $createdBy);
                $result['proposal'] = $proposal;
                $result['proposal_count'] = (int) $proposal->participation_count;
            }
        }

        if ($split['digital'] !== []) {
            $immediate = $this->assignImmediately($seller, $split['digital']);
            $result['assigned_count'] += (int) $immediate['assigned_count'];
            $result['assigned_participation_ids'] = array_values(array_unique(array_merge(
                $result['assigned_participation_ids'],
                $immediate['assigned_participation_ids']
            )));

            if ((int) $immediate['assigned_count'] > 0) {
                $this->sendAssignmentConfirmationEmail($seller, $immediate['assigned_participation_ids']);

                try {
                    app(AppInboxNotificationService::class)->notifyParticipationAssigned(
                        $seller,
                        (int) $immediate['assigned_count']
                    );
                } catch (\Throwable $e) {
                    Log::warning('Inbox notify digital assignment: '.$e->getMessage());
                }
            }
        }

        return $result;
    }

    /**
     * @param  array<int, array<string, mixed>>  $participationPayloads
     */
    public function createProposal(Seller $seller, array $participationPayloads, ?User $createdBy = null): ParticipationAssignmentProposal
    {
        $seller->loadMissing(['entities', 'user']);

        $ids = array_values(array_unique(array_filter(array_map(
            fn ($p) => (int) ($p['id'] ?? 0),
            $participationPayloads
        ))));

        if ($ids === []) {
            throw new \InvalidArgumentException('No hay participaciones válidas para proponer.');
        }

        $participations = Participation::with(['set.reserve.lottery', 'set.entity'])
            ->whereIn('id', $ids)
            ->get();

        if ($participations->isEmpty()) {
            throw new \InvalidArgumentException('No se encontraron las participaciones indicadas.');
        }

        foreach ($participations as $participation) {
            if (! $this->participationRequiresReceipt($participation)) {
                continue;
            }

            if ($participation->status !== 'disponible' || $participation->seller_id !== null) {
                throw new \InvalidArgumentException(
                    'Una o más participaciones ya no están disponibles para asignar.'
                );
            }
        }

        $physicalIds = $participations
            ->filter(fn (Participation $p) => $this->participationRequiresReceipt($p))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        if ($physicalIds === []) {
            throw new \InvalidArgumentException('No hay participaciones físicas en la propuesta.');
        }

        // AUD-026: no ofrecer las mismas papeletas en dos propuestas pendientes a la vez.
        $overlap = ParticipationAssignmentProposal::query()
            ->where('status', ParticipationAssignmentProposal::STATUS_PENDING)
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->get()
            ->contains(function (ParticipationAssignmentProposal $existing) use ($physicalIds) {
                $existingIds = array_map('intval', (array) $existing->participation_ids);

                return count(array_intersect($existingIds, $physicalIds)) > 0;
            });
        if ($overlap) {
            throw new \InvalidArgumentException(
                'Una o más participaciones ya están en una propuesta de asignación pendiente. Espera a que se acepte o se rechace, o cancélala antes.'
            );
        }

        $entity = $seller->entities->first();
        $firstParticipation = $participations->first();
        $lottery = $firstParticipation?->set?->reserve?->lottery;

        $proposal = ParticipationAssignmentProposal::create([
            'seller_id' => $seller->id,
            'entity_id' => $entity?->id,
            'lottery_id' => $lottery?->id,
            'created_by' => $createdBy?->id,
            'participation_ids' => $physicalIds,
            'participation_count' => count($physicalIds),
            'token' => Str::random(64),
            'status' => ParticipationAssignmentProposal::STATUS_PENDING,
            'expires_at' => now()->addDays(self::TOKEN_TTL_DAYS),
        ]);

        $proposal->load(['seller.entities', 'entity', 'lottery']);
        Participation::clearPendingProposalCache();

        $this->sendProposalEmail($proposal);

        try {
            app(AppInboxNotificationService::class)->notifyParticipationAssignmentProposal($proposal);
        } catch (\Throwable $e) {
            Log::warning('Inbox notify assignment proposal: '.$e->getMessage());
        }

        return $proposal;
    }

    /**
     * @return array{type: string, title: string, message: string, proposal?: ParticipationAssignmentProposal}
     */
    public function acceptByToken(string $token, Request $request): array
    {
        $proposal = ParticipationAssignmentProposal::query()
            ->with(['seller.user', 'seller.entities', 'entity', 'lottery'])
            ->where('token', $token)
            ->first();

        if (! $proposal) {
            return [
                'type' => 'error',
                'title' => 'Enlace no válido',
                'message' => 'El enlace no es válido o ya ha sido utilizado.',
            ];
        }

        if ($proposal->status === ParticipationAssignmentProposal::STATUS_ACCEPTED) {
            return [
                'type' => 'success',
                'title' => 'Recibo ya aceptado',
                'message' => 'Esta propuesta de asignación ya fue aceptada anteriormente.',
                'proposal' => $proposal,
            ];
        }

        if ($proposal->status === ParticipationAssignmentProposal::STATUS_REJECTED) {
            return [
                'type' => 'error',
                'title' => 'Propuesta rechazada',
                'message' => 'Esta propuesta de asignación fue rechazada y ya no está disponible.',
            ];
        }

        if ($proposal->isExpired()) {
            if ($proposal->isPending()) {
                $proposal->update([
                    'status' => ParticipationAssignmentProposal::STATUS_EXPIRED,
                    'responded_at' => now(),
                ]);
            }

            return [
                'type' => 'error',
                'title' => 'Enlace caducado',
                'message' => 'El enlace ha caducado. Contacta con tu entidad para solicitar una nueva asignación.',
            ];
        }

        if (! $proposal->isPending()) {
            return [
                'type' => 'error',
                'title' => 'Enlace no disponible',
                'message' => 'Esta propuesta ya no está pendiente de aceptación.',
            ];
        }

        $seller = $proposal->seller;
        if (! $seller || (int) $seller->status !== Seller::STATUS_ACTIVE) {
            return [
                'type' => 'error',
                'title' => 'Vendedor no activo',
                'message' => 'No se puede completar la asignación porque el vendedor no está activo.',
            ];
        }

        $participationIds = array_map('intval', (array) $proposal->participation_ids);

        try {
            $assignedIds = DB::transaction(function () use ($proposal, $seller, $participationIds, $request) {
                $locked = Participation::query()
                    ->whereIn('id', $participationIds)
                    ->lockForUpdate()
                    ->get();

                if ($locked->count() !== count($participationIds)) {
                    throw new \RuntimeException('unavailable');
                }

                foreach ($locked as $participation) {
                    if ($participation->status !== 'disponible' || $participation->seller_id !== null) {
                        throw new \RuntimeException('unavailable');
                    }
                }

                $now = now();
                foreach ($locked as $participation) {
                    $participation->update([
                        'seller_id' => $seller->id,
                        'sale_date' => $now->toDateString(),
                        'sale_time' => $now->toTimeString(),
                        'status' => 'asignada',
                    ]);
                }

                $proposal->update([
                    'status' => ParticipationAssignmentProposal::STATUS_ACCEPTED,
                    'responded_at' => $now,
                ]);

                $user = $seller->user;
                $role = config('legal_roles.recibo_participaciones', []);
                $this->legalAcceptance->recordFromRequest(
                    action: LegalAcceptance::ACTION_ACEPTACION_RECIBO_PARTICIPACIONES,
                    request: $request,
                    user: $user,
                    version: (string) ($role['version'] ?? '1'),
                    textHash: (string) ($role['hash'] ?? 'recibo_participaciones_v1'),
                    entityId: $proposal->entity_id ? (int) $proposal->entity_id : null,
                    lotteryId: $proposal->lottery_id ? (int) $proposal->lottery_id : null,
                    administrationId: $proposal->entity?->administration_id ? (int) $proposal->entity->administration_id : null,
                    context: [
                        'seller_id' => $seller->id,
                        'proposal_id' => $proposal->id,
                        'participation_ids' => $participationIds,
                        'participation_count' => count($participationIds),
                    ],
                );

                return $locked->pluck('id')->map(fn ($id) => (int) $id)->all();
            });
        } catch (\RuntimeException $e) {
            if ($e->getMessage() === 'unavailable') {
                $proposal->update([
                    'status' => ParticipationAssignmentProposal::STATUS_REJECTED,
                    'responded_at' => now(),
                ]);

                try {
                    app(AppInboxNotificationService::class)
                        ->closeParticipationAssignmentProposalNotifications((int) $proposal->id, 'rejected');
                } catch (\Throwable $inboxErr) {
                    Log::warning('Inbox close assignment proposal after unavailable: '.$inboxErr->getMessage());
                }

                return [
                    'type' => 'error',
                    'title' => 'Participaciones no disponibles',
                    'message' => 'Una o más participaciones ya han sido asignadas a otro vendedor. Contacta con tu entidad si necesitas aclaración.',
                ];
            }

            throw $e;
        }

        $this->sendPostAcceptanceEmails($seller, $assignedIds, $proposal);
        Participation::clearPendingProposalCache();

        try {
            $inbox = app(AppInboxNotificationService::class);
            $inbox->closeParticipationAssignmentProposalNotifications((int) $proposal->id, 'accepted');
            $inbox->notifyParticipationAssigned(
                $seller,
                count($assignedIds),
                $proposal->lottery?->name ? 'Sorteo: '.$proposal->lottery->name.'.' : null
            );
        } catch (\Throwable $e) {
            Log::warning('Inbox notify participation assigned after receipt: '.$e->getMessage());
        }

        return [
            'type' => 'success',
            'title' => 'Recibo aceptado',
            'message' => 'Has aceptado el recibo de '.count($assignedIds).' participación(es). Ya puedes gestionarlas desde tu panel de vendedor.',
            'proposal' => $proposal->fresh(),
        ];
    }

    /**
     * @return array{type: string, title: string, message: string}
     */
    public function rejectByToken(string $token): array
    {
        $proposal = ParticipationAssignmentProposal::query()
            ->with(['seller.user', 'seller.entities', 'entity.manager.user', 'lottery'])
            ->where('token', $token)
            ->first();

        if (! $proposal) {
            return [
                'type' => 'error',
                'title' => 'Enlace no válido',
                'message' => 'El enlace no es válido o ya ha sido utilizado.',
            ];
        }

        if ($proposal->isExpired() && $proposal->isPending()) {
            $proposal->update([
                'status' => ParticipationAssignmentProposal::STATUS_EXPIRED,
                'responded_at' => now(),
            ]);

            return [
                'type' => 'error',
                'title' => 'Enlace caducado',
                'message' => 'El enlace ha caducado.',
            ];
        }

        if ($proposal->status === ParticipationAssignmentProposal::STATUS_ACCEPTED) {
            return [
                'type' => 'error',
                'title' => 'No se puede rechazar',
                'message' => 'Esta asignación ya fue aceptada y no puede rechazarse.',
            ];
        }

        if ($proposal->status === ParticipationAssignmentProposal::STATUS_REJECTED) {
            return [
                'type' => 'success',
                'title' => 'Ya rechazada',
                'message' => 'Esta propuesta de asignación ya había sido rechazada.',
            ];
        }

        // AUD-026: conservar el registro (no borrar) para auditoría.
        $proposal->update([
            'status' => ParticipationAssignmentProposal::STATUS_REJECTED,
            'responded_at' => now(),
        ]);
        Participation::clearPendingProposalCache();

        try {
            $inbox = app(AppInboxNotificationService::class);
            $inbox->closeParticipationAssignmentProposalNotifications((int) $proposal->id, 'rejected');
            $inbox->notifyParticipationAssignmentRejectedToEntityManager($proposal);
        } catch (\Throwable $e) {
            Log::warning('Inbox close/notify assignment proposal after reject: '.$e->getMessage());
        }

        $this->sendPostRejectionEmail($proposal);

        return [
            'type' => 'success',
            'title' => 'Asignación rechazada',
            'message' => 'Has rechazado la propuesta de asignación. Las participaciones siguen disponibles para la entidad.',
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $participationPayloads
     * @return array{assigned_count: int, assigned_participation_ids: array<int, int>}
     */
    public function assignImmediately(Seller $seller, array $participationPayloads): array
    {
        $ids = array_column($participationPayloads, 'id');
        $setIds = array_unique(array_column($participationPayloads, 'set_id'));

        $participationsToUpdate = Participation::with(['set.reserve.lottery'])
            ->whereIn('id', $ids)
            ->whereIn('set_id', $setIds)
            ->where(function ($query) use ($seller) {
                $query->where(function ($q) {
                    $q->where('status', 'disponible')->whereNull('seller_id');
                })->orWhere(function ($q) use ($seller) {
                    $q->where('status', 'asignada')->where('seller_id', $seller->id);
                });
            })
            ->get()
            ->keyBy('id');

        $assignedCount = 0;
        $assignedParticipationIds = [];

        foreach ($participationPayloads as $participationData) {
            $participation = $participationsToUpdate->get($participationData['id'] ?? null);
            if (! $participation || (int) $participation->set_id !== (int) ($participationData['set_id'] ?? 0)) {
                continue;
            }

            $participation->update([
                'seller_id' => $seller->id,
                'sale_date' => now()->toDateString(),
                'sale_time' => now()->toTimeString(),
                'status' => 'asignada',
            ]);
            $assignedCount++;
            $assignedParticipationIds[] = (int) $participation->id;
        }

        return [
            'assigned_count' => $assignedCount,
            'assigned_participation_ids' => $assignedParticipationIds,
        ];
    }

    /**
     * @param  array<int, int>  $assignedParticipationIds
     */
    public function sendAssignmentConfirmationEmail(Seller $seller, array $assignedParticipationIds): void
    {
        if ($assignedParticipationIds === [] || empty($seller->email)) {
            return;
        }

        $assignedParticipations = Participation::with(['set.reserve.lottery'])
            ->whereIn('id', $assignedParticipationIds)
            ->get();

        $assignmentsBySet = [];
        foreach ($assignedParticipations as $participation) {
            $setId = (int) $participation->set_id;
            if (! isset($assignmentsBySet[$setId])) {
                $set = $participation->set;
                $assignmentsBySet[$setId] = [
                    'set' => $set,
                    'lottery' => $set->reserve->lottery ?? null,
                    'count' => 0,
                ];
            }
            $assignmentsBySet[$setId]['count']++;
        }

        $assignmentsList = [];
        foreach ($assignmentsBySet as $setId => $data) {
            $assignmentsList[] = [
                'set_id' => (int) $setId,
                'count' => (int) ($data['count'] ?? 0),
            ];
        }

        $log = $this->communicationEmailService->sendAndLog(
            recipientEmail: (string) $seller->email,
            recipientRole: 'vendedor',
            recipientUser: $seller->user,
            messageType: 'participation_assignment',
            templateKey: null,
            mailClass: ParticipationAssignmentMail::class,
            mailPayload: [
                'seller_id' => $seller->id,
                'assignments' => $assignmentsList,
            ],
            context: [
                'seller_id' => $seller->id,
                'assigned_count' => count($assignedParticipationIds),
            ],
        );

        if ($log->status === EmailCommunicationLog::STATUS_CANCELLED) {
            Log::error('Error enviando email de asignación de participaciones: '.($log->error_message ?? 'unknown'));
        }
    }

    private function sendProposalEmail(ParticipationAssignmentProposal $proposal): void
    {
        $seller = $proposal->seller;
        $seller?->loadMissing('user');
        $sellerEmail = trim((string) ($seller?->display_email ?? $seller?->email ?? ''));
        if (! $seller || $sellerEmail === '') {
            throw new \RuntimeException('El vendedor no tiene email para enviar la propuesta de asignación.');
        }

        $log = $this->communicationEmailService->sendAndLog(
            recipientEmail: $sellerEmail,
            recipientRole: 'vendedor',
            recipientUser: $seller->user,
            messageType: 'participation_assignment_proposal',
            templateKey: null,
            mailClass: ParticipationAssignmentProposalMail::class,
            mailPayload: ['proposal_id' => $proposal->id],
            context: [
                'seller_id' => $seller->id,
                'proposal_id' => $proposal->id,
                'participation_count' => $proposal->participation_count,
            ],
        );

        if ($log->status === EmailCommunicationLog::STATUS_CANCELLED) {
            throw new \RuntimeException('No se pudo enviar el email de aceptación del recibo: '.($log->error_message ?? 'unknown'));
        }
    }

    /**
     * @param  array<int, int>  $assignedParticipationIds
     */
    private function sendPostAcceptanceEmails(Seller $seller, array $assignedParticipationIds, ParticipationAssignmentProposal $proposal): void
    {
        $this->sendAssignmentConfirmationEmail($seller, $assignedParticipationIds);

        $entity = $proposal->entity ?? $seller->entities->first();
        if (! $entity instanceof Entity) {
            return;
        }

        $entity->loadMissing('manager.user');
        $managerUser = $entity->manager?->user;
        if (! $managerUser || empty($managerUser->email)) {
            return;
        }

        try {
            $this->communicationEmailService->sendAndLog(
                recipientEmail: (string) $managerUser->email,
                recipientRole: 'gestor_entidad',
                recipientUser: $managerUser,
                messageType: 'participation_assignment_accepted_entity',
                templateKey: null,
                mailClass: ParticipationAssignmentAcceptedEntityMail::class,
                mailPayload: [
                    'proposal_id' => $proposal->id,
                    'seller_id' => $seller->id,
                    'assigned_count' => count($assignedParticipationIds),
                ],
                context: [
                    'entity_id' => $entity->id,
                    'seller_id' => $seller->id,
                    'proposal_id' => $proposal->id,
                ],
            );
        } catch (\Throwable $e) {
            Log::warning('Fallo enviando aviso a entidad por recibo aceptado: '.$e->getMessage());
        }
    }

    private function sendPostRejectionEmail(ParticipationAssignmentProposal $proposal): void
    {
        $seller = $proposal->seller;
        $entity = $proposal->entity ?? $seller?->entities?->first();
        if (! $seller instanceof Seller || ! $entity instanceof Entity) {
            return;
        }

        $entity->loadMissing('manager.user');
        $managerUser = $entity->manager?->user;
        if (! $managerUser || empty($managerUser->email)) {
            return;
        }

        try {
            $this->communicationEmailService->sendAndLog(
                recipientEmail: (string) $managerUser->email,
                recipientRole: 'gestor_entidad',
                recipientUser: $managerUser,
                messageType: 'participation_assignment_rejected_entity',
                templateKey: null,
                mailClass: ParticipationAssignmentRejectedEntityMail::class,
                mailPayload: [
                    'proposal_id' => $proposal->id,
                    'seller_id' => $seller->id,
                ],
                context: [
                    'entity_id' => $entity->id,
                    'seller_id' => $seller->id,
                    'proposal_id' => $proposal->id,
                ],
            );
        } catch (\Throwable $e) {
            Log::warning('Fallo enviando aviso a entidad por asignación rechazada: '.$e->getMessage());
        }
    }
}
