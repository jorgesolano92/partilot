<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\EntityLotteryPrizeActivationLog;
use App\Models\EntityLotteryPrizeSetting;
use App\Models\Lottery;
use App\Models\Reserve;
use App\Models\User;
use App\Services\EntityLotteryPrizePaymentService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class PrizePaymentModeDeadlineTest extends TestCase
{
    use DatabaseTransactions;

    private function resolveEntityAndUser(): array
    {
        $entityUser = User::where('panel_account_type', 'entity')->first()
            ?? User::where('role', 'entity')->first();
        if ($entityUser && $entityUser->panel_account_id) {
            $entity = Entity::findOrFail($entityUser->panel_account_id);
        } else {
            $entity = Entity::firstOrFail();
            $entityUser = User::factory()->create([
                'role' => 'entity',
                'panel_account_type' => 'entity',
                'panel_account_id' => $entity->id,
                'entity_access_mode' => 'all',
            ]);
        }

        $reserve = Reserve::where('entity_id', $entity->id)->first();
        $lottery = $reserve ? Lottery::find($reserve->lottery_id) : Lottery::firstOrFail();

        return [$entity, $entityUser, $lottery];
    }

    public function test_entity_can_define_and_change_mode_before_draw_date(): void
    {
        [$entity, $entityUser, $lottery] = $this->resolveEntityAndUser();
        $lottery->draw_date = now()->addDays(3)->format('Y-m-d');
        $lottery->save();

        EntityLotteryPrizeSetting::where('entity_id', $entity->id)
            ->where('lottery_id', $lottery->id)
            ->delete();

        /** @var EntityLotteryPrizePaymentService $service */
        $service = app(EntityLotteryPrizePaymentService::class);

        $this->assertTrue($service->canChangePrizePaymentMode($entityUser, $lottery));

        $first = $service->lockModeFromDevolution(
            $entity->id,
            $lottery->id,
            EntityLotteryPrizeSetting::MODE_PRESENCIAL,
            $entityUser->id
        );
        $this->assertSame(EntityLotteryPrizeSetting::MODE_PRESENCIAL, $first->prize_payment_mode);
        $this->assertNotNull($first->mode_locked_at);

        $second = $service->lockModeFromDevolution(
            $entity->id,
            $lottery->id,
            EntityLotteryPrizeSetting::MODE_ONLINE,
            $entityUser->id,
            EntityLotteryPrizeSetting::PAYER_PARTILOT
        );
        $this->assertSame(EntityLotteryPrizeSetting::MODE_ONLINE, $second->prize_payment_mode);

        $changeLog = EntityLotteryPrizeActivationLog::where('entity_lottery_prize_setting_id', $second->id)
            ->where('event', 'mode_changed_before_draw')
            ->latest('id')
            ->first();
        $this->assertNotNull($changeLog);
    }

    public function test_entity_cannot_change_mode_on_or_after_draw_date(): void
    {
        [$entity, $entityUser, $lottery] = $this->resolveEntityAndUser();
        $lottery->draw_date = now()->format('Y-m-d');
        $lottery->save();

        /** @var EntityLotteryPrizePaymentService $service */
        $service = app(EntityLotteryPrizePaymentService::class);

        $this->assertFalse($service->canChangePrizePaymentMode($entityUser, $lottery));

        $this->expectException(\InvalidArgumentException::class);
        $service->lockModeFromDevolution(
            $entity->id,
            $lottery->id,
            EntityLotteryPrizeSetting::MODE_ONLINE,
            $entityUser->id,
            EntityLotteryPrizeSetting::PAYER_PARTILOT
        );
    }

    public function test_super_admin_can_always_change_mode_even_on_draw_day(): void
    {
        [$entity, $entityUser, $lottery] = $this->resolveEntityAndUser();
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();

        $lottery->draw_date = now()->addDays(2)->format('Y-m-d');
        $lottery->save();

        /** @var EntityLotteryPrizePaymentService $service */
        $service = app(EntityLotteryPrizePaymentService::class);

        $setting = $service->lockModeFromDevolution(
            $entity->id,
            $lottery->id,
            EntityLotteryPrizeSetting::MODE_ONLINE,
            $entityUser->id,
            EntityLotteryPrizeSetting::PAYER_PARTILOT
        );

        $lottery->draw_date = now()->format('Y-m-d');
        $lottery->save();

        $this->assertTrue($service->canChangePrizePaymentMode($superAdmin, $lottery));

        $updated = $service->changeModeBySuperAdmin(
            $setting,
            EntityLotteryPrizeSetting::MODE_PRESENCIAL,
            $superAdmin->id
        );

        $this->assertSame(EntityLotteryPrizeSetting::MODE_PRESENCIAL, $updated->prize_payment_mode);
    }
}
