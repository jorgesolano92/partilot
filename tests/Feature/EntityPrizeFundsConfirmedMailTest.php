<?php

namespace Tests\Feature;

use App\Mail\EntityPrizeFundsConfirmedMail;
use App\Models\EntityLotteryPrizeSetting;
use App\Models\User;
use App\Services\EntityLotteryPrizePaymentService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class EntityPrizeFundsConfirmedMailTest extends TestCase
{
    use DatabaseTransactions;

    public function test_confirm_funds_and_activate_online_send_entity_confirmation_emails(): void
    {
        Mail::fake();

        $superAdmin = User::where('role', 'super_admin')->firstOrFail();
        $setting = EntityLotteryPrizeSetting::where('prize_payment_mode', EntityLotteryPrizeSetting::MODE_ONLINE)
            ->where('online_payer', EntityLotteryPrizeSetting::PAYER_PARTILOT)
            ->with('entity')
            ->firstOrFail();

        $setting->entity->update(['email' => 'entidad.test@partilot.test']);
        $setting->update([
            'funds_required_amount' => 5120.00,
            'funds_status' => EntityLotteryPrizeSetting::FUNDS_PENDING,
            'contract_status' => EntityLotteryPrizeSetting::CONTRACT_SIGNED,
            'online_payments_enabled' => false,
        ]);

        /** @var EntityLotteryPrizePaymentService $service */
        $service = app(EntityLotteryPrizePaymentService::class);

        $confirmed = $service->confirmFunds($setting->fresh(), $superAdmin->id, 5120.00);
        Mail::assertSent(EntityPrizeFundsConfirmedMail::class, function (EntityPrizeFundsConfirmedMail $mail) {
            return $mail->hasTo('entidad.test@partilot.test')
                && abs($mail->confirmedAmount - 5120.00) < 0.01
                && $mail->paymentsActivated === false;
        });

        $service->activateOnlinePayments($confirmed, $superAdmin->id);
        Mail::assertSent(EntityPrizeFundsConfirmedMail::class, function (EntityPrizeFundsConfirmedMail $mail) {
            return $mail->hasTo('entidad.test@partilot.test')
                && abs($mail->confirmedAmount - 5120.00) < 0.01
                && $mail->paymentsActivated === true;
        });
    }
}
