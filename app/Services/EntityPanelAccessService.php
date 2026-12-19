<?php

namespace App\Services;

use App\Mail\EntityWelcomeMail;
use App\Models\EmailCommunicationLog;
use App\Models\Entity;
use App\Models\Manager;
use App\Models\User;
use App\Support\ContactEmailRegistry;
use Illuminate\Support\Facades\Log;

class EntityPanelAccessService
{
    public function __construct(
        private readonly ProvisionalPasswordService $provisionalPasswords,
    ) {}

    public function createEntityWithPanelAccess($administration, array $entityInformation): Entity
    {
        $panelEmail = trim((string) ($entityInformation['email'] ?? ''));
        if ($panelEmail === '' || ! filter_var($panelEmail, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('La entidad debe tener un email de acceso al panel válido.');
        }

        // INC-011: solo bloquear si ya es acceso de panel / otra entidad o administración.
        if (ContactEmailRegistry::isPanelAuthTaken($panelEmail)) {
            throw new \InvalidArgumentException('Este correo ya está en uso como acceso al panel de otra administración o entidad.');
        }

        $entityData = array_merge($entityInformation, [
            'administration_id' => is_object($administration) ? $administration->id : ($administration['id'] ?? null),
            'status' => null,
        ]);
        unset($entityData['panel_password'], $entityData['remove_image']);

        $allowed = (new Entity)->getFillable();
        $entityData = array_intersect_key($entityData, array_flip($allowed));

        if (($entityData['client_type'] ?? null) === Entity::CLIENT_TYPE_NATURAL_ORGANIZER) {
            $entityData['nif_cif'] = null;
            $entityData['signer_is_primary_manager'] = true;
        }

        $entity = Entity::create($entityData);
        // La cuenta se crea ya, pero el correo de acceso se envía solo cuando el gestor responsable acepte.
        $this->provisionPanelAccess($entity, $entityInformation, sendWelcome: false);

        return $entity;
    }


    /**
     * Actualiza una entidad ya creada en el asistente (mismo id de sesión).
     */
    public function updateWizardEntity(Entity $entity, $administration, array $entityInformation): Entity
    {
        $panelEmail = trim((string) ($entityInformation['email'] ?? ''));
        if ($panelEmail === '' || ! filter_var($panelEmail, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('La entidad debe tener un email de acceso al panel válido.');
        }

        $panelUser = $this->findPanelUser($entity);
        if (ContactEmailRegistry::isPanelAuthTaken(
            $panelEmail,
            $panelUser?->id,
            null,
            $entity->id
        )) {
            throw new \InvalidArgumentException('Este correo ya está en uso como acceso al panel de otra administración o entidad.');
        }

        $entityData = array_merge($entityInformation, [
            'administration_id' => is_object($administration) ? $administration->id : ($administration['id'] ?? null),
        ]);
        unset($entityData['panel_password'], $entityData['remove_image'], $entityData['id'], $entityData['status']);

        $allowed = (new Entity)->getFillable();
        $entityData = array_intersect_key($entityData, array_flip($allowed));

        if (($entityData['client_type'] ?? null) === Entity::CLIENT_TYPE_NATURAL_ORGANIZER) {
            $entityData['nif_cif'] = null;
            $entityData['signer_is_primary_manager'] = true;
        }

        $entity->update($entityData);
        $entity = $entity->fresh();

        if (! $this->findPanelUser($entity)) {
            $this->provisionPanelAccess($entity, $entityInformation, sendWelcome: false);
        } elseif ($panelUser && strcasecmp((string) $panelUser->email, $panelEmail) !== 0) {
            $panelUpdates = [
                'email' => $panelEmail,
                'phone' => $entityInformation['phone'] ?? $panelUser->phone,
                'nif_cif' => $entityInformation['nif_cif'] ?? $panelUser->nif_cif,
            ];
            // No renombrar con el nombre del grupo si es (o será) el gestor persona.
            if (! $this->isPrimaryManagerOf($entity, $panelUser)
                && $this->resolveNaturalOrganizerSignerIdentity($entity, $entityInformation) === null) {
                $panelUpdates['name'] = trim((string) ($entityInformation['name'] ?? '')) ?: $panelUser->name;
            }
            $panelUser->update($panelUpdates);
        }

        if (($entityData['client_type'] ?? $entity->client_type) === Entity::CLIENT_TYPE_NATURAL_ORGANIZER) {
            $this->repairNaturalOrganizerPrimaryFromSigner($entity->fresh());
        }

        return $entity->fresh();
    }

    public function createPanelUser(Entity $entity, array $entityInformation): array
    {
        $email = trim((string) ($entityInformation['email'] ?? ''));
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('La entidad debe tener un email de acceso al panel válido.');
        }

        $existing = User::query()
            ->whereRaw('LOWER(TRIM(email)) = ?', [ContactEmailRegistry::normalize($email)])
            ->first();

        if ($existing) {
            if ($existing->isPanelAccount()) {
                if ($existing->panel_account_type === 'entity'
                    && (int) $existing->panel_account_id === (int) $entity->id) {
                    return [$existing, null];
                }

                throw new \InvalidArgumentException('Este correo ya está en uso como cuenta de acceso al panel.');
            }

            // Email de usuario ordinario: no convertir automáticamente (INC-011).
            Log::info('Panel entidad '.$entity->id.': email ya pertenece al usuario '.$existing->id.'; se aplaza la cuenta panel dedicada.');

            return [null, null];
        }

        $plainPassword = $this->provisionalPasswords->generate();
        $signerIdentity = $this->resolveNaturalOrganizerSignerIdentity($entity, $entityInformation);

        // Organizador natural con el mismo email de acceso: crear persona (firmante), no cuenta panel
        // con el nombre del viaje/grupo. El gestor responsable debe ser Begoña Virto, no "Viaje de Estudios…".
        if ($signerIdentity !== null) {
            $personUser = User::create([
                'name' => $signerIdentity['name'],
                'last_name' => $signerIdentity['last_name'],
                'last_name2' => $signerIdentity['last_name2'],
                'nif_cif' => $signerIdentity['nif_cif'],
                'birthday' => $signerIdentity['birthday'],
                'email' => $email,
                'password' => $plainPassword,
                'must_change_password' => true,
                'role' => User::ROLE_ENTITY,
                'panel_account_type' => null,
                'panel_account_id' => null,
                'status' => true,
                'phone' => $entityInformation['phone'] ?? null,
            ]);

            Manager::firstOrCreate([
                'user_id' => $personUser->id,
                'entity_id' => $entity->id,
            ], [
                'is_primary' => true,
                'permission_sellers' => true,
                'permission_design' => true,
                'permission_statistics' => true,
                'permission_payments' => true,
                'status' => null,
            ]);

            Log::info('Entidad '.$entity->id.': organizador natural — usuario de acceso creado como persona ('.$personUser->id.'), sin cuenta panel de grupo.');

            return [$personUser, $plainPassword];
        }

        $panelUser = User::create([
            'name' => trim((string) ($entityInformation['name'] ?? '')) ?: 'Entidad',
            'email' => $email,
            'password' => $plainPassword,
            'must_change_password' => true,
            'role' => User::ROLE_ENTITY,
            'panel_account_type' => 'entity',
            'panel_account_id' => $entity->id,
            'status' => true,
            'phone' => $entityInformation['phone'] ?? null,
            'nif_cif' => $entityInformation['nif_cif'] ?? null,
        ]);

        Manager::firstOrCreate([
            'user_id' => $panelUser->id,
            'entity_id' => $entity->id,
        ], [
            'is_primary' => false,
            'permission_sellers' => true,
            'permission_design' => true,
            'permission_statistics' => true,
            'permission_payments' => true,
            'status' => 1,
        ]);

        return [$panelUser, $plainPassword];
    }

    /**
     * Si la entidad es organizador natural y el email de acceso coincide con el del firmante
     * (o no hay email de firmante distinto), devolver identidad personal del firmante.
     *
     * @return array{name: string, last_name: ?string, last_name2: ?string, nif_cif: ?string, birthday: mixed}|null
     */
    public function resolveNaturalOrganizerSignerIdentity(Entity $entity, array $entityInformation = []): ?array
    {
        $clientType = $entityInformation['client_type'] ?? $entity->client_type;
        if ($clientType !== Entity::CLIENT_TYPE_NATURAL_ORGANIZER) {
            return null;
        }

        $signerName = trim((string) ($entityInformation['signer_name'] ?? $entity->signer_name ?? ''));
        if ($signerName === '') {
            return null;
        }

        $accessEmail = ContactEmailRegistry::normalize((string) ($entityInformation['email'] ?? $entity->email ?? ''));
        $signerEmail = ContactEmailRegistry::normalize((string) ($entityInformation['signer_email'] ?? $entity->signer_email ?? ''));

        // Si el firmante tiene otro email, la cuenta de acceso del grupo puede seguir siendo panel técnico.
        if ($signerEmail !== '' && $accessEmail !== '' && $signerEmail !== $accessEmail) {
            return null;
        }

        $lastName = trim((string) ($entityInformation['signer_last_name'] ?? $entity->signer_last_name ?? ''));
        $lastName2 = trim((string) ($entityInformation['signer_last_name2'] ?? $entity->signer_last_name2 ?? ''));
        $nif = trim((string) ($entityInformation['signer_nif'] ?? $entity->signer_nif ?? ''));
        $birthday = $entityInformation['signer_birthday'] ?? $entity->signer_birthday ?? null;

        return [
            'name' => $signerName,
            'last_name' => $lastName !== '' ? $lastName : null,
            'last_name2' => $lastName2 !== '' ? $lastName2 : null,
            'nif_cif' => $nif !== '' ? $nif : null,
            'birthday' => $birthday ?: null,
        ];
    }

    /**
     * Corrige un usuario gestor/panel mal nombrado con el nombre del grupo: aplica datos del firmante
     * y, si era cuenta panel siendo responsable, la libera a usuario persona.
     */
    public function repairNaturalOrganizerPrimaryFromSigner(Entity $entity, ?User $user = null): ?User
    {
        if (! $entity->isNaturalOrganizer()) {
            return null;
        }

        $identity = $this->resolveNaturalOrganizerSignerIdentity($entity);
        if ($identity === null) {
            return null;
        }

        $user ??= $this->findPanelUser($entity);
        if (! $user) {
            $primary = Manager::query()
                ->with('user')
                ->where('entity_id', $entity->id)
                ->where('is_primary', true)
                ->notInvitationRejected()
                ->first();
            $user = $primary?->user;
        }
        if (! $user) {
            $email = ContactEmailRegistry::normalize((string) $entity->email);
            if ($email !== '') {
                $user = User::query()
                    ->whereRaw('LOWER(TRIM(email)) = ?', [$email])
                    ->first();
            }
        }
        if (! $user) {
            return null;
        }

        $user->forceFill([
            'name' => $identity['name'],
            'last_name' => $identity['last_name'],
            'last_name2' => $identity['last_name2'],
            'nif_cif' => $identity['nif_cif'] ?: $user->nif_cif,
            'birthday' => $identity['birthday'] ?: $user->birthday,
            'role' => User::ROLE_ENTITY,
        ])->save();

        Manager::query()
            ->where('entity_id', $entity->id)
            ->where('user_id', '!=', $user->id)
            ->where('is_primary', true)
            ->update(['is_primary' => false]);

        Manager::updateOrCreate(
            [
                'user_id' => $user->id,
                'entity_id' => $entity->id,
            ],
            [
                'is_primary' => true,
                'permission_sellers' => true,
                'permission_design' => true,
                'permission_statistics' => true,
                'permission_payments' => true,
            ]
        );

        $this->releasePanelAccountIfPrimaryManager($entity, $user->fresh());

        return $user->fresh();
    }

    /**
     * Si el gestor responsable usa el mismo correo que la entidad, esa cuenta
     * deja de ser panel de solo lectura y opera con permisos completos.
     */
    public function promoteSameEmailResponsibleManager(Entity $entity): ?User
    {
        $entityEmail = ContactEmailRegistry::normalize((string) $entity->email);
        if ($entityEmail === '') {
            return null;
        }

        $user = User::query()
            ->whereRaw('LOWER(TRIM(email)) = ?', [$entityEmail])
            ->first();
        if (! $user) {
            return null;
        }

        if ($user->isPanelAccount()) {
            $isOwnPanel = $user->panel_account_type === 'entity'
                && (int) $user->panel_account_id === (int) $entity->id;
            if (! $isOwnPanel) {
                return null;
            }
        }

        $signerEmail = ContactEmailRegistry::normalize((string) ($entity->signer_email ?? ''));
        $signerIsResponsible = (bool) $entity->signer_is_primary_manager
            && ($signerEmail === '' || $signerEmail === $entityEmail);

        $manager = Manager::query()
            ->where('entity_id', $entity->id)
            ->where('user_id', $user->id)
            ->first();

        if ($manager && $manager->isInvitationRejected()) {
            return null;
        }

        $alreadyPrimary = $manager
            && ($manager->is_primary || $manager->pending_primary)
            && ! $manager->isInvitationRejected();

        if (! $signerIsResponsible && ! $alreadyPrimary) {
            return null;
        }

        // No convertir en el alta: solo cuando el cargo ya está aceptado.
        if (! $manager || ! $manager->hasAcceptedRoleLegal()) {
            return null;
        }

        if ($signerIsResponsible) {
            $identity = $this->resolveSameEmailSignerIdentity($entity);
            if ($identity !== null) {
                $user->forceFill([
                    'name' => $identity['name'],
                    'last_name' => $identity['last_name'],
                    'last_name2' => $identity['last_name2'],
                    'nif_cif' => $identity['nif_cif'] ?: $user->nif_cif,
                    'birthday' => $identity['birthday'] ?: $user->birthday,
                    'role' => User::ROLE_ENTITY,
                ])->save();
            }
        }

        Manager::query()
            ->where('entity_id', $entity->id)
            ->where('user_id', '!=', $user->id)
            ->where('is_primary', true)
            ->update(['is_primary' => false, 'pending_primary' => false]);

        Manager::updateOrCreate(
            [
                'user_id' => $user->id,
                'entity_id' => $entity->id,
            ],
            [
                'is_primary' => true,
                'pending_primary' => false,
                'permission_sellers' => true,
                'permission_design' => true,
                'permission_statistics' => true,
                'permission_payments' => true,
                'status' => Manager::STATUS_ACTIVE,
            ]
        );

        $user = $user->fresh();
        if ($user && $user->isPanelAccount()) {
            $user->forceFill([
                'panel_account_type' => null,
                'panel_account_id' => null,
                'role' => User::ROLE_ENTITY,
            ])->save();

            Log::info('Entidad '.$entity->id.': el correo '.$entityEmail.' es del gestor responsable; pasa a usuario con permisos completos.');
        }

        return $user?->fresh();
    }

    /**
     * Identidad del firmante cuando comparte correo con la entidad.
     *
     * @return array{name: string, last_name: ?string, last_name2: ?string, nif_cif: ?string, birthday: mixed}|null
     */
    public function resolveSameEmailSignerIdentity(Entity $entity, array $entityInformation = []): ?array
    {
        $signerName = trim((string) ($entityInformation['signer_name'] ?? $entity->signer_name ?? ''));
        if ($signerName === '') {
            return null;
        }

        $accessEmail = ContactEmailRegistry::normalize((string) ($entityInformation['email'] ?? $entity->email ?? ''));
        $signerEmail = ContactEmailRegistry::normalize((string) ($entityInformation['signer_email'] ?? $entity->signer_email ?? ''));
        if ($signerEmail !== '' && $accessEmail !== '' && $signerEmail !== $accessEmail) {
            return null;
        }

        $lastName = trim((string) ($entityInformation['signer_last_name'] ?? $entity->signer_last_name ?? ''));
        $lastName2 = trim((string) ($entityInformation['signer_last_name2'] ?? $entity->signer_last_name2 ?? ''));
        $nif = trim((string) ($entityInformation['signer_nif'] ?? $entity->signer_nif ?? ''));
        $birthday = $entityInformation['signer_birthday'] ?? $entity->signer_birthday ?? null;

        return [
            'name' => $signerName,
            'last_name' => $lastName !== '' ? $lastName : null,
            'last_name2' => $lastName2 !== '' ? $lastName2 : null,
            'nif_cif' => $nif !== '' ? $nif : null,
            'birthday' => $birthday ?: null,
        ];
    }

    public function findPanelUser(Entity $entity): ?User
    {
        return User::query()
            ->where('panel_account_type', 'entity')
            ->where('panel_account_id', $entity->id)
            ->first();
    }

    /**
     * Revoca la cuenta de acceso al panel de la entidad (R2-INC-002).
     * Debe llamarse antes de borrar la fila de entidad.
     */
    public function revokePanelAccess(Entity $entity): void
    {
        $panelUser = $this->findPanelUser($entity);
        if (! $panelUser) {
            return;
        }

        Manager::query()
            ->where('user_id', $panelUser->id)
            ->where('entity_id', $entity->id)
            ->delete();

        $stillLinkedElsewhere = Manager::query()
            ->where('user_id', $panelUser->id)
            ->exists();

        $dedicatedToThisEntity = $panelUser->panel_account_type === 'entity'
            && (int) $panelUser->panel_account_id === (int) $entity->id;

        if ($dedicatedToThisEntity && ! $stillLinkedElsewhere) {
            $panelUser->delete();

            return;
        }

        $panelUser->forceFill([
            'panel_account_type' => null,
            'panel_account_id' => null,
        ])->save();
    }


    public function isPrimaryManagerOf(Entity $entity, User $user): bool
    {
        return Manager::query()
            ->where('entity_id', $entity->id)
            ->where('user_id', $user->id)
            ->where(fn ($q) => $q->where('is_primary', true)->orWhere('pending_primary', true))
            ->where(fn ($q) => $q->whereNull('status')
                ->orWhere('status', '!=', Manager::STATUS_INVITATION_REJECTED))
            ->exists();
    }

    /**
     * Si la cuenta panel (solo consulta) de la entidad es también su gestor responsable (mismo email),
     * la convierte en usuario gestor normal: el gestor responsable debe poder operar (aprobar diseños, etc.).
     */
    public function releasePanelAccountIfPrimaryManager(Entity $entity, ?User $panelUser = null): bool
    {
        $this->promoteSameEmailResponsibleManager($entity);

        $panelUser ??= $this->findPanelUser($entity);
        if (! $panelUser
            || $panelUser->panel_account_type !== 'entity'
            || (int) $panelUser->panel_account_id !== (int) $entity->id
            || ! $this->isPrimaryManagerOf($entity, $panelUser)) {
            return false;
        }

        $panelUser->forceFill([
            'panel_account_type' => null,
            'panel_account_id' => null,
            'role' => User::ROLE_ENTITY,
        ])->save();

        Log::info('Entidad '.$entity->id.': la cuenta panel '.$panelUser->id.' es el gestor responsable; pasa a gestor con permisos completos.');

        return true;
    }

    /**
     * Asegura la cuenta panel (solo consulta) de la entidad. Si el email de la entidad es el del
     * gestor responsable no se crea: ese usuario ya accede como gestor con permisos completos.
     */
    public function ensurePanelAccess(Entity $entity): ?User
    {
        $panelUser = $this->findPanelUser($entity);
        if ($panelUser && $this->releasePanelAccountIfPrimaryManager($entity, $panelUser)) {
            return null;
        }
        if ($panelUser) {
            return $panelUser;
        }

        $email = ContactEmailRegistry::normalize((string) $entity->email);
        if ($email === '') {
            return null;
        }

        $existing = User::query()
            ->whereRaw('LOWER(TRIM(email)) = ?', [$email])
            ->first();

        if ($existing) {
            return null;
        }

        [$panelUser] = $this->createPanelUser($entity, [
            'email' => $entity->email,
            'name' => $entity->name,
            'phone' => $entity->phone,
            'nif_cif' => $entity->nif_cif,
        ]);

        return $panelUser;
    }

    public function hasWelcomeBeenSent(Entity $entity): bool
    {
        return EmailCommunicationLog::query()
            ->where('message_type', 'entity_welcome')
            ->where(function ($q) use ($entity) {
                $q->where('context->entity_id', $entity->id)
                    ->orWhere('mail_payload->entity_id', $entity->id);
            })
            ->whereIn('status', [
                EmailCommunicationLog::STATUS_SENT,
                EmailCommunicationLog::STATUS_RE_SENT,
            ])
            ->exists();
    }

    /**
     * Envía (o reenvía) el acceso al panel de la entidad regenerando contraseña provisional.
     *
     * @return bool true si se envió el correo
     */
    public function sendPanelAccessEmail(Entity $entity, bool $force = false): bool
    {
        $panelUser = $this->ensurePanelAccess($entity);
        if (! $panelUser) {
            Log::warning('No hay cuenta panel para entidad '.$entity->id.'; no se envía EntityWelcomeMail.');

            return false;
        }

        if (! $force && $this->hasWelcomeBeenSent($entity)) {
            return false;
        }

        $plainPassword = $this->provisionalPasswords->assignToUser($panelUser);
        $this->sendWelcomeEmail($entity, $panelUser, $plainPassword);

        return true;
    }

    public function sendWelcomeEmail(Entity $entity, User $panelUser, string $plainPassword): void
    {
        try {
            $log = app(CommunicationEmailService::class)->sendAndLog(
                recipientEmail: (string) $panelUser->email,
                recipientRole: 'entidad',
                recipientUser: $panelUser,
                messageType: 'entity_welcome',
                templateKey: null,
                mailClass: EntityWelcomeMail::class,
                mailPayload: [
                    'entity_id' => $entity->id,
                    'user_id' => $panelUser->id,
                    'plain_password' => $plainPassword,
                ],
                context: ['entity_id' => $entity->id],
            );

            if ($log->status !== EmailCommunicationLog::STATUS_SENT
                && $log->status !== EmailCommunicationLog::STATUS_RE_SENT) {
                throw new \RuntimeException($log->error_message ?: 'Fallo SMTP al enviar el acceso al panel.');
            }
        } catch (\Throwable $e) {
            Log::warning('No se pudo enviar acceso panel entidad '.$entity->id.': '.$e->getMessage());
            throw new \RuntimeException('No se pudo enviar el correo de acceso al panel de la entidad: '.$e->getMessage());
        }
    }

    public function provisionPanelAccess(Entity $entity, array $entityInformation, bool $sendWelcome = false): ?User
    {
        [$panelUser, $plainPassword] = $this->createPanelUser($entity, $entityInformation);
        $promoted = $this->promoteSameEmailResponsibleManager($entity->fresh());
        if ($promoted && ! $promoted->isPanelAccount()) {
            return $promoted;
        }
        if ($panelUser && $sendWelcome && $plainPassword) {
            $this->sendWelcomeEmail($entity, $panelUser, $plainPassword);
        }

        return $panelUser;
    }
}
