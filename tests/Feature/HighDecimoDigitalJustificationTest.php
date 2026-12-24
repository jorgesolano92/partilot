<?php

namespace Tests\Feature;

use App\Models\Administration;
use App\Models\AdministrationLotteryScrutiny;
use App\Models\Entity;
use App\Models\EntityLotteryPrizeSetting;
use App\Models\Lottery;
use App\Models\LotteryType;
use App\Models\Participation;
use App\Models\Reserve;
use App\Models\ScrutinyDetailedResult;
use App\Models\Set;
use App\Models\User;
use App\Services\CounterPrizePaymentService;
use App\Services\EntityLotteryPrizePaymentService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class HighDecimoDigitalJustificationTest extends TestCase
{
    use DatabaseTransactions;

    private function createScenario(float $premioPorDecimo): array
    {
        $admin = Administration::create([
            'name' => 'Admin Test High Prize',
            'receiving' => '99998',
            'status' => 1,
        ]);

        $entityUser = User::create([
            'name' => 'Entidad',
            'last_name' => 'HighPrize',
            'email' => 'entidad-high-' . uniqid() . '@partilot.test',
            'password' => Hash::make('secret123'),
            'role' => User::ROLE_ENTITY,
            'status' => 1,
        ]);

        $entity = Entity::create([
            'administration_id' => $admin->id,
            'user_id' => $entityUser->id,
            'name' => 'Club High Prize',
            'status' => 1,
        ]);

        $entityUser->update([
            'panel_account_type' => 'entity',
            'panel_account_id' => $entity->id,
        ]);
        $entityUser->refresh();

        $lotteryType = LotteryType::first() ?? LotteryType::create([
            'name' => 'Nacional',
            'identificador' => 'NAC',
            'ticket_price' => 20,
        ]);

        $lottery = Lottery::create([
            'name' => 'Sorteo Test High ' . uniqid(),
            'description' => 'Test',
            'lottery_type_id' => $lotteryType->id,
            'draw_date' => now()->addDays(10)->toDateString(),
            'draw_time' => '12:00:00',
            'ticket_price' => 20,
            'status' => 1,
        ]);

        $reserve = Reserve::create([
            'administration_id' => $admin->id,
            'entity_id' => $entity->id,
            'lottery_id' => $lottery->id,
            'reservation_numbers' => ['63042'],
            'reservation_tickets' => 1,
            'total_tickets' => 1,
            'reservation_amount' => 20,
            'total_amount' => 20,
            'status' => 1,
        ]);

        $set = Set::create([
            'entity_id' => $entity->id,
            'reserve_id' => $reserve->id,
            'set_name' => 'Set Digital',
            'set_number' => 1,
            'total_participations' => 10,
            'digital_participations' => 10,
            'physical_participations' => 0,
            'played_amount' => 4,
            'donation_amount' => 1,
            'total_amount' => 5,
            'status' => 1,
        ]);

        $designFormatId = \App\Models\DesignFormat::value('id') ?? 1;

        $participation = Participation::create([
            'entity_id' => $entity->id,
            'set_id' => $set->id,
            'design_format_id' => $designFormatId,
            'book_number' => 1,
            'participation_number' => 1,
            'participation_code' => '1D/00001',
            'status' => 'vendida',
            'wallet_mode' => Participation::WALLET_MODE_DIGITAL,
        ]);

        $setting = EntityLotteryPrizeSetting::create([
            'entity_id' => $entity->id,
            'lottery_id' => $lottery->id,
            'prize_payment_mode' => EntityLotteryPrizeSetting::MODE_ONLINE,
            'online_payments_enabled' => true,
            'presencial_payments_enabled' => false,
            'funds_status' => EntityLotteryPrizeSetting::FUNDS_CONFIRMED,
            'contract_status' => EntityLotteryPrizeSetting::CONTRACT_SIGNED,
        ]);

        $lotteryResult = \App\Models\LotteryResult::create([
            'lottery_id' => $lottery->id,
            'draw_date' => now()->addDays(10)->toDateString(),
            'results_data' => [],
        ]);

        $scrutiny = AdministrationLotteryScrutiny::create([
            'administration_id' => $admin->id,
            'lottery_id' => $lottery->id,
            'lottery_result_id' => $lotteryResult->id,
            'is_scrutinized' => true,
            'is_saved' => true,
            'scrutinized_at' => now(),
        ]);

        $premioParticipacion = round($premioPorDecimo * (4 / 20), 2);
        ScrutinyDetailedResult::create([
            'scrutiny_id' => $scrutiny->id,
            'entity_id' => $entity->id,
            'set_id' => $set->id,
            'winning_number' => '63042',
            'prize_category' => $premioPorDecimo > 2000 ? 'Primer Premio' : 'Pedrea',
            'decimos_count' => 1,
            'total_participations' => 10,
            'premio_por_decimo' => $premioPorDecimo,
            'premio_por_participacion' => $premioParticipacion,
            'premio_total' => $premioParticipacion * 10,
        ]);

        return compact('entityUser', 'entity', 'lottery', 'reserve', 'set', 'participation', 'setting', 'scrutiny');
    }

    public function test_online_entity_without_high_prize_cannot_see_counter_or_digital_qr_panel(): void
    {
        $this->withoutMiddleware([
            \App\Http\Middleware\EnsureEntityFrameworkContractSigned::class,
            \App\Http\Middleware\EnsurePanelLegalAccepted::class,
            \App\Http\Middleware\EnsureAssociatedPanelAccountActive::class,
            \App\Http\Middleware\EnsureActiveEntityContext::class,
            \App\Http\Middleware\EntityPanelReadOnly::class,
        ]);
        $ctx = $this->createScenario(100.0); // Pedrea <= 2000€/décimo
        $counterService = app(CounterPrizePaymentService::class);

        $this->assertFalse($counterService->hasCounterAccessForEntities([$ctx['entity']->id]));
        $this->assertCount(0, $counterService->listPresencialSettingsForUser($ctx['entityUser']));

        $response = $this->actingAs($ctx['entityUser'])->get(route('counter-payments.index'));
        $response->assertOk();
        $response->assertDontSee('vpDigitalCodeInput');
        $response->assertDontSee('vpDigitalScanQrBtn');
    }

    public function test_online_entity_with_high_prize_enables_counter_and_validates_digital_qr_and_code(): void
    {
        $this->withoutMiddleware([
            \App\Http\Middleware\EnsureEntityFrameworkContractSigned::class,
            \App\Http\Middleware\EnsurePanelLegalAccepted::class,
            \App\Http\Middleware\EnsureAssociatedPanelAccountActive::class,
            \App\Http\Middleware\EnsureActiveEntityContext::class,
            \App\Http\Middleware\EntityPanelReadOnly::class,
        ]);
        $ctx = $this->createScenario(400000.0); // > 2000€/décimo
        $counterService = app(CounterPrizePaymentService::class);
        $prizeService = app(EntityLotteryPrizePaymentService::class);

        $this->assertTrue($counterService->hasCounterAccessForEntities([$ctx['entity']->id]));
        $groups = $counterService->listPresencialGroupsForUser($ctx['entityUser']);
        $this->assertCount(1, $groups);
        $groupKey = $groups->first()['group_key'];

        $response = $this->actingAs($ctx['entityUser'])->get(route('counter-payments.index', ['group_key' => $groupKey]));
        $response->assertOk();
        $response->assertSee('vpDigitalCodeInput');
        $response->assertSee('vpDigitalScanQrBtn');

        $payload = $prizeService->highPrizeJustificationPayload($ctx['participation']);
        $this->assertMatchesRegularExpression('/^\d{6}-\d{4}$/', $payload['code']);
        $this->assertStringStartsWith('PARTILOT-HD:', $payload['qr_payload']);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $payload['qr_image_base64']);

        // Código inválido rechazado
        $badResp = $this->actingAs($ctx['entityUser'])->postJson(route('counter-payments.resolve-digital-code'), [
            'group_key' => $groupKey,
            'digital_code' => '999999-0000',
        ]);
        $badResp->assertStatus(422);

        // Código numérico válido aceptado
        $okResp = $this->actingAs($ctx['entityUser'])->postJson(route('counter-payments.resolve-digital-code'), [
            'group_key' => $groupKey,
            'digital_code' => $payload['code'],
        ]);
        $okResp->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('item.participation_id', $ctx['participation']->id)
            ->assertJsonPath('item.is_digital', true);

        // Pago en ventanilla permitido para digital con premio superior
        $payResp = $this->actingAs($ctx['entityUser'])->postJson(route('counter-payments.pay'), [
            'group_key' => $groupKey,
            'participation_ids' => [$ctx['participation']->id],
        ]);
        $payResp->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('count', 1);

        $ctx['participation']->refresh();
        $this->assertNotNull($ctx['participation']->collected_at);
    }
}
