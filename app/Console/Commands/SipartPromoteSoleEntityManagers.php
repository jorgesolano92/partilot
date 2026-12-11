<?php

namespace App\Console\Commands;

use App\Models\Entity;
use App\Models\Manager;
use Illuminate\Console\Command;

class SipartPromoteSoleEntityManagers extends Command
{
    protected $signature = 'sipart:promote-sole-entity-managers
                            {--apply : Guardar los cambios (sin esta opción solo lista)}';

    protected $description = 'Si una entidad no tiene gestor responsable persona y solo hay un gestor activo no-panel, lo marca como principal';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        if (! $apply) {
            $this->warn('Simulación: no se guardará nada. Usa --apply para aplicar los cambios.');
        }

        $rows = [];

        $entities = Entity::query()->orderBy('id')->get();
        foreach ($entities as $entity) {
            $hasPersonPrimary = Manager::query()
                ->where('entity_id', $entity->id)
                ->where('is_primary', true)
                ->notInvitationRejected()
                ->whereHas('user', fn ($q) => $q->where(fn ($u) => $u
                    ->whereNull('panel_account_type')
                    ->orWhere('panel_account_type', '!=', 'entity')
                    ->orWhere('panel_account_id', '!=', $entity->id)))
                ->exists();

            if ($hasPersonPrimary) {
                continue;
            }

            $candidates = Manager::query()
                ->with('user')
                ->where('entity_id', $entity->id)
                ->notInvitationRejected()
                ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', Manager::STATUS_INVITATION_REJECTED))
                ->whereHas('user', fn ($q) => $q->where(fn ($u) => $u
                    ->whereNull('panel_account_type')
                    ->orWhere('panel_account_type', '!=', 'entity')
                    ->orWhere('panel_account_id', '!=', $entity->id)))
                ->orderByDesc('status')
                ->orderBy('id')
                ->get();

            // Prefer active managers; if several actives, do not guess.
            $active = $candidates->filter(fn (Manager $m) => (int) $m->status === Manager::STATUS_ACTIVE)->values();
            $pool = $active->isNotEmpty() ? $active : $candidates;

            if ($pool->count() !== 1) {
                continue;
            }

            $manager = $pool->first();
            $user = $manager->user;
            $rows[] = [
                $entity->id,
                $entity->name,
                $manager->id,
                trim(($user->name ?? '').' '.($user->last_name ?? '')),
                $user->email ?? '',
                (string) $manager->status,
            ];

            if ($apply) {
                Manager::query()
                    ->where('entity_id', $entity->id)
                    ->where('id', '!=', $manager->id)
                    ->update(['is_primary' => false, 'pending_primary' => false]);

                $manager->update([
                    'is_primary' => true,
                    'pending_primary' => false,
                    'permission_sellers' => true,
                    'permission_design' => true,
                    'permission_statistics' => true,
                    'permission_payments' => true,
                ]);
            }
        }

        if ($rows === []) {
            $this->info('No hay entidades con un único gestor persona promocionable.');

            return self::SUCCESS;
        }

        $this->table(['Entidad', 'Nombre', 'Manager', 'Gestor', 'Email', 'Status'], $rows);
        $this->info(($apply ? 'Promocionados: ' : 'Se promocionarían: ').count($rows));

        return self::SUCCESS;
    }
}
