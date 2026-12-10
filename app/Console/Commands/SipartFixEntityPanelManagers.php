<?php

namespace App\Console\Commands;

use App\Models\Entity;
use App\Models\Manager;
use App\Models\User;
use Illuminate\Console\Command;

class SipartFixEntityPanelManagers extends Command
{
    protected $signature = 'sipart:fix-entity-panel-managers
                            {--apply : Guardar los cambios (sin esta opción solo lista)}';

    protected $description = 'Quita is_primary a las cuentas panel de entidad: son solo informativas y no pueden ser gestor responsable';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        if (! $apply) {
            $this->warn('Simulación: no se guardará nada. Usa --apply para aplicar los cambios.');
        }

        $rows = [];

        $panelUsers = User::query()
            ->where('panel_account_type', 'entity')
            ->whereNotNull('panel_account_id')
            ->get();

        foreach ($panelUsers as $user) {
            $entity = Entity::find((int) $user->panel_account_id);
            if (! $entity) {
                continue;
            }

            $manager = Manager::query()
                ->where('entity_id', $entity->id)
                ->where('user_id', $user->id)
                ->where(function ($q) {
                    $q->where('is_primary', true)->orWhere('pending_primary', true);
                })
                ->first();

            if (! $manager) {
                continue;
            }

            $rows[] = [
                $entity->id,
                $entity->name,
                $user->id,
                $user->email,
                $manager->is_primary ? 'primary' : 'pending_primary',
            ];

            if ($apply) {
                $manager->update([
                    'is_primary' => false,
                    'pending_primary' => false,
                ]);
            }
        }

        if ($rows === []) {
            $this->info('No hay cuentas panel marcadas como gestor responsable.');

            return self::SUCCESS;
        }

        $this->table(['Entidad', 'Nombre', 'Usuario', 'Email', 'Antes'], $rows);
        $this->info(($apply ? 'Desmarcadas: ' : 'Se desmarcarían: ').count($rows));
        $this->line('La cuenta panel se conserva (acceso informativo). La entidad queda sin gestor responsable hasta invitar/registrar uno real.');

        return self::SUCCESS;
    }
}
