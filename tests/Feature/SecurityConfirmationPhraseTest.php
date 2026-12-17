<?php

namespace Tests\Feature;

use App\Models\EntityLotteryPrizeSetting;
use App\Models\Participation;
use App\Models\ParticipationActivityLog;
use App\Models\Set;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class SecurityConfirmationPhraseTest extends TestCase
{
    use DatabaseTransactions;

    public function test_superadmin_status_change_uses_confirm_word_without_manager_password(): void
    {
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();
        $participation = Participation::whereIn('status', ['disponible', 'devuelta', 'asignada'])->firstOrFail();
        $targetStatus = $participation->status === 'devuelta' ? 'disponible' : 'devuelta';

        $badResponse = $this->actingAs($superAdmin)->postJson(route('participations.status-change.store'), [
            'set_id' => $participation->set_id,
            'participation_ids' => [$participation->id],
            'new_status' => $targetStatus,
            'motivo' => 'Prueba de seguridad',
            'confirm_word' => 'OTRA',
        ]);
        $badResponse->assertStatus(422);

        $okResponse = $this->actingAs($superAdmin)->postJson(route('participations.status-change.store'), [
            'set_id' => $participation->set_id,
            'participation_ids' => [$participation->id],
            'new_status' => $targetStatus,
            'motivo' => 'Rescate verificado sin contraseña de gestor',
            'confirm_word' => 'CAMBIAR',
        ]);
        $okResponse->assertOk()->assertJson(['success' => true]);

        $this->assertDatabaseHas('participations', [
            'id' => $participation->id,
            'status' => $targetStatus,
        ]);
        $this->assertDatabaseHas('participation_activity_logs', [
            'participation_id' => $participation->id,
            'activity_type' => 'status_changed_superadmin',
        ]);
    }

    public function test_entity_revert_sold_requires_confirmar_cambio_phrase(): void
    {
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();
        $set = Set::firstOrFail();

        $badResponse = $this->actingAs($superAdmin)->postJson(route('participations.entity-revert-sold.store'), [
            'set_id' => $set->id,
            'control_code' => '123456789012345678901',
            'motivo' => 'Prueba sin palabra correcta',
            'confirm_word' => 'INCORRECTA',
        ]);
        $badResponse->assertStatus(422)
            ->assertJsonFragment(['message' => 'Frase de confirmación incorrecta. Escribe exactamente CONFIRMAR CAMBIO.']);
    }

    public function test_presencial_contact_update_requires_confirmar_cambio_phrase(): void
    {
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();
        $setting = EntityLotteryPrizeSetting::where('prize_payment_mode', EntityLotteryPrizeSetting::MODE_PRESENCIAL)->first()
            ?? EntityLotteryPrizeSetting::firstOrFail();

        $badResponse = $this->actingAs($superAdmin)->put(
            route('lotteries.update-prize-presencial-contact', [$setting->lottery_id]),
            [
                'entity_id' => $setting->entity_id,
                'presencial_contact_phone' => '941000111',
                'confirm_word' => 'MAL',
            ]
        );
        $badResponse->assertSessionHas('error', 'Frase de confirmación incorrecta. Escribe exactamente CONFIRMAR CAMBIO.');

        $okResponse = $this->actingAs($superAdmin)->put(
            route('lotteries.update-prize-presencial-contact', [$setting->lottery_id]),
            [
                'entity_id' => $setting->entity_id,
                'presencial_contact_phone' => '941000222',
                'confirm_word' => 'CONFIRMAR CAMBIO',
            ]
        );
        $okResponse->assertSessionHas('success', 'Contacto presencial actualizado.');
        $this->assertDatabaseHas('entity_lottery_prize_settings', [
            'id' => $setting->id,
            'presencial_contact_phone' => '941000222',
        ]);
    }
}
