<?php

namespace App\Console\Commands;

use App\Models\Entity;
use App\Models\Manager;
use App\Services\EntityPanelAccessService;
use Illuminate\Console\Command;

class SipartFixNaturalOrganizerManagers extends Command
{
    protected $signature = 'sipart:fix-natural-organizer-managers
                            {--apply : Guardar los cambios (sin esta opción solo lista)}';

    protected $description = 'Corrige gestores de organizadores naturales (viaje de estudios, peñas…): nombre del firmante en lugar del nombre del grupo, y libera la cuenta panel si era el responsable';

    public function handle(EntityPanelAccessService $panelAccess): int
    {
        $apply = (bool) $this->option('apply');
        if (! $apply) {
            $this->warn('Simulación: no se guardará nada. Usa --apply para aplicar los cambios.');
        }

        $entities = Entity::query()
            ->where('client_type', Entity::CLIENT_TYPE_NATURAL_ORGANIZER)
            ->orderBy('id')
            ->get();

        if ($entities->isEmpty()) {
            $this->info('No hay entidades de tipo organizador natural.');

            return self::SUCCESS;
        }

        $rows = [];

        foreach ($entities as $entity) {
            $identity = $panelAccess->resolveNaturalOrganizerSignerIdentity($entity);
            if ($identity === null) {
                $rows[] = [
                    $entity->id,
                    $entity->name,
                    '—',
                    'sin firmante',
                    'omitida',
                ];

                continue;
            }

            $primary = Manager::query()
                ->with('user')
                ->where('entity_id', $entity->id)
                ->where('is_primary', true)
                ->notInvitationRejected()
                ->first();
            $user = $primary?->user
                ?? $panelAccess->findPanelUser($entity);

            $before = $user
                ? trim(implode(' ', array_filter([
                    (string) $user->name,
                    (string) $user->last_name,
                    (string) $user->last_name2,
                ])))
                : '(sin usuario)';

            $after = trim(implode(' ', array_filter([
                $identity['name'],
                $identity['last_name'] ?? '',
                $identity['last_name2'] ?? '',
            ])));

            $wasPanel = $user
                && $user->panel_account_type === 'entity'
                && (int) $user->panel_account_id === (int) $entity->id;

            if ($apply) {
                $panelAccess->repairNaturalOrganizerPrimaryFromSigner($entity, $user);
            }

            $rows[] = [
                $entity->id,
                $entity->name,
                $before,
                $after,
                $wasPanel ? 'panel→persona' : 'nombre',
            ];
        }

        $this->table(
            ['ID', 'Entidad (grupo)', 'Gestor antes', 'Gestor después (firmante)', 'Acción'],
            $rows
        );
        $this->info(($apply ? 'Aplicadas: ' : 'Se corregirían: ').count($rows).' entidades.');

        return self::SUCCESS;
    }
}
