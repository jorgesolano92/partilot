<?php

namespace Tests\Feature;

use App\Mail\PrizePaymentContractMail;
use App\Mail\ScrutinyPrizeSummaryToEntityMail;
use App\Models\AdministrationLotteryScrutiny;
use App\Models\EntityLotteryPrizeSetting;
use App\Models\User;
use App\Services\ScrutinyPrizeNotificationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ScrutinyAutoContractAndResendTest extends TestCase
{
    use DatabaseTransactions;

    public function test_scrutiny_auto_sends_contract_and_super_admin_can_resend_both(): void
    {
        Mail::fake();

        $superAdmin = User::where('role', 'super_admin')->firstOrFail();
        $setting = EntityLotteryPrizeSetting::where('prize_payment_mode', EntityLotteryPrizeSetting::MODE_ONLINE)
            ->where('online_payer', EntityLotteryPrizeSetting::PAYER_PARTILOT)
            ->with('entity')
            ->firstOrFail();

        $scrutiny = AdministrationLotteryScrutiny::where('administration_id', $setting->entity->administration_id)
            ->where('lottery_id', $setting->lottery_id)
            ->where('is_saved', true)
            ->firstOrFail();

        $setting->entity->update(['email' => 'entidad.auto@partilot.test']);
        $setting->update([
            'contract_status' => EntityLotteryPrizeSetting::CONTRACT_PENDING,
            'contract_token' => null,
            'contract_sent_at' => null,
            'funds_required_amount' => 5120.00,
        ]);

        // Limpiar log previo para permitir el envío en el test
        \App\Models\EntityLotteryPrizeActivationLog::where('entity_lottery_prize_setting_id', $setting->id)
            ->where('event', 'scrutiny_emails_sent')
            ->delete();

        app(ScrutinyPrizeNotificationService::class)->sendAfterScrutinySaved($scrutiny);

        Mail::assertSent(ScrutinyPrizeSummaryToEntityMail::class, fn ($m) => $m->hasTo('entidad.auto@partilot.test'));
        Mail::assertSent(PrizePaymentContractMail::class, fn ($m) => $m->hasTo('entidad.auto@partilot.test'));

        $this->assertNotNull($setting->fresh()->contract_token);

        // SuperAdmin puede reenviar ambos correos por separado
        Mail::fake();
        $respSummary = $this->actingAs($superAdmin)->post(route('prize-payments.resend-scrutiny-email', $setting->id));
        $respSummary->assertSessionHas('success');
        Mail::assertSent(ScrutinyPrizeSummaryToEntityMail::class, fn ($m) => $m->hasTo('entidad.auto@partilot.test'));

        $respContract = $this->actingAs($superAdmin)->post(route('prize-payments.send-contract', $setting->id));
        $respContract->assertSessionHas('success');
        Mail::assertSent(PrizePaymentContractMail::class, fn ($m) => $m->hasTo('entidad.auto@partilot.test'));

        // Un usuario no SuperAdmin no puede reenviar
        $nonSuper = User::where('role', '!=', 'super_admin')->firstOrFail();
        $this->actingAs($nonSuper)
            ->post(route('prize-payments.resend-scrutiny-email', $setting->id))
            ->assertStatus(403);
    }
}
