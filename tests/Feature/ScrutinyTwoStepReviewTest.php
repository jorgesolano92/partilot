<?php

namespace Tests\Feature;

use App\Mail\ScrutinyResultModifiedAlertMail;
use App\Models\Administration;
use App\Models\AdministrationLotteryScrutiny;
use App\Models\Entity;
use App\Models\Lottery;
use App\Models\LotteryResult;
use App\Models\LotteryType;
use App\Models\Participation;
use App\Models\Reserve;
use App\Models\ScrutinyResultAuditLog;
use App\Models\Set;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ScrutinyTwoStepReviewTest extends TestCase
{
    use DatabaseTransactions;

    public function test_two_step_scrutiny_shows_only_filled_fields_and_requires_reason_on_accept_when_modified(): void
    {
        Mail::fake();

        $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
        $adminUser = User::where('panel_account_type', 'administration')->firstOrFail();
        $admin = Administration::findOrFail($adminUser->panel_account_id);

        $type = LotteryType::where('identificador', 'N')->first()
            ?? LotteryType::create([
                'name' => 'Navidad Test',
                'identificador' => 'N',
                'ticket_price' => 20.00,
                'series' => 10,
                'billetes_serie' => 100000,
                'is_active' => true,
            ]);

        $lottery = Lottery::create([
            'name' => 'TEST-999/26',
            'description' => 'Sorteo Test 2 Pasos',
            'draw_date' => now()->subDay(),
            'lottery_type_id' => $type->id,
            'ticket_price' => 20.00,
            'status' => 1,
        ]);

        $result = LotteryResult::create([
            'lottery_id' => $lottery->id,
            'results_date' => now(),
            'is_published' => true,
            'primer_premio' => ['decimo' => '11076'],
            'segundo_premio' => ['decimo' => '41078'],
            'reintegros' => [['decimo' => '6']],
            'pedreas' => [],
        ]);

        $entity = Entity::create([
            'administration_id' => $admin->id,
            'name' => 'Entidad Escrutinio Test',
            'status' => 1,
        ]);

        $reserve = Reserve::create([
            'entity_id' => $entity->id,
            'lottery_id' => $lottery->id,
            'reservation_numbers' => ['11077'],
            'reservation_tickets' => 1,
            'reservation_amount' => 20.00,
            'total_amount' => 20.00,
            'total_tickets' => 1,
            'status' => 1,
            'reservation_date' => now()->subDays(5),
            'expiration_date' => now()->addDays(5),
        ]);

        $set = Set::create([
            'entity_id' => $entity->id,
            'reserve_id' => $reserve->id,
            'set_name' => 'Set Test',
            'set_number' => 1,
            'total_participations' => 1,
            'physical_participations' => 1,
            'digital_participations' => 0,
            'played_amount' => 2.00,
            'donation_amount' => 0.00,
            'total_amount' => 20.00,
            'status' => 1,
        ]);

        Participation::create([
            'entity_id' => $entity->id,
            'set_id' => $set->id,
            'design_format_id' => \App\Models\DesignFormat::value('id') ?? 1,
            'book_number' => 1,
            'participation_number' => 1,
            'participation_code' => '1/00001',
            'status' => 'vendida',
        ]);

        \App\Models\EntityLotteryPrizeSetting::create([
            'entity_id' => $entity->id,
            'lottery_id' => $lottery->id,
            'prize_payment_mode' => 'online',
            'mode_locked_at' => now(),
        ]);

        // Paso 1: GET /lottery/scrutiny/{lottery} muestra solo campos rellenados (sin extracciones vacías)
        $respStep1 = $this->actingAs($adminUser)
            ->withSession(['selected_administration' => ['id' => $admin->id, 'name' => $admin->name]])
            ->get(route('lottery.scrutiny', $lottery->id));

        $respStep1->assertOk();
        $respStep1->assertSee('Primer Premio');
        $respStep1->assertSee('11076');
        $respStep1->assertDontSee('Extracciones 5 cifras');
        $respStep1->assertDontSee('Serie (1.º Premio)');

        // Paso 1 -> Paso 2: modificar primer_premio a 11077
        $respNext = $this->actingAs($adminUser)
            ->withSession(['selected_administration' => ['id' => $admin->id, 'name' => $admin->name]])
            ->post(route('lottery.scrutiny-review-next', $lottery->id), [
                'primer_premio' => '11077',
                'segundo_premio' => '41078',
                'reintegros' => '6',
            ]);

        $respNext->assertRedirect(route('lottery.show-administration-scrutiny', [$lottery->id, $admin->id]));

        // El resultado global en BD NO debe haberse alterado
        $this->assertSame('11076', $result->fresh()->primer_premio['decimo']);

        // En Paso 2 debe mostrarse el cambio detectado y el modal de motivo
        $respStep2 = $this->actingAs($adminUser)
            ->withSession(['selected_administration' => ['id' => $admin->id, 'name' => $admin->name]])
            ->get(route('lottery.show-administration-scrutiny', [$lottery->id, $admin->id]));

        $respStep2->assertOk();
        $respStep2->assertSee('11076');
        $respStep2->assertSee('11077');
        $respStep2->assertSee('acceptWithChangesModal');

        // Intentar aceptar sin motivo debe fallar y mantener is_saved = false
        $respNoReason = $this->actingAs($adminUser)
            ->withSession(['selected_administration' => ['id' => $admin->id, 'name' => $admin->name]])
            ->post(route('lottery.save-scrutiny', $lottery->id), []);
        $respNoReason->assertRedirect();

        $scrutiny = AdministrationLotteryScrutiny::where('administration_id', $admin->id)
            ->where('lottery_id', $lottery->id)
            ->firstOrFail();
        $this->assertFalse((bool) $scrutiny->is_saved);

        // Aceptar CON motivo confirma el escrutinio, guarda auditoría y notifica al SuperAdmin
        $respSave = $this->actingAs($adminUser)
            ->withSession(['selected_administration' => ['id' => $admin->id, 'name' => $admin->name]])
            ->post(route('lottery.save-scrutiny', $lottery->id), [
                'reason' => 'He comprobado el décimo en terminal y el primer premio es 11077.',
            ]);
        $respSave->assertRedirect(route('lottery.show-administration-scrutiny', [$lottery->id, $admin->id]));

        $this->assertTrue((bool) $scrutiny->fresh()->is_saved);
        $this->assertDatabaseHas('scrutiny_result_audit_logs', [
            'scrutiny_id' => $scrutiny->id,
            'action' => 'admin_result_override',
            'old_winning_number' => '11076',
            'new_winning_number' => '11077',
            'reason' => 'He comprobado el décimo en terminal y el primer premio es 11077.',
        ]);

        Mail::assertSent(ScrutinyResultModifiedAlertMail::class, function (ScrutinyResultModifiedAlertMail $mail) use ($superAdmin) {
            return $mail->hasTo($superAdmin->email)
                && ! empty($mail->fieldChanges)
                && $mail->fieldChanges[0]['old'] === '11076'
                && $mail->fieldChanges[0]['new'] === '11077';
        });
    }
}
