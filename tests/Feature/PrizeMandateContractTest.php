<?php

namespace Tests\Feature;

use App\Models\EntityLotteryPrizeSetting;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PrizeMandateContractTest extends TestCase
{
    use DatabaseTransactions;

    public function test_mandate_contract_displays_entity_data_and_generates_signed_pdf(): void
    {
        $setting = EntityLotteryPrizeSetting::where('prize_payment_mode', EntityLotteryPrizeSetting::MODE_ONLINE)
            ->where('online_payer', EntityLotteryPrizeSetting::PAYER_PARTILOT)
            ->with(['entity', 'lottery'])
            ->firstOrFail();

        $token = 'test-mandate-token-'.uniqid();
        $setting->update([
            'contract_status' => EntityLotteryPrizeSetting::CONTRACT_PENDING,
            'contract_token' => $token,
            'funds_required_amount' => 5120.00,
        ]);

        $showResponse = $this->get(route('prize-contract.sign', $token));
        $showResponse->assertOk()
            ->assertSee('ACUERDO ESPECÍFICO DE MANDATO DE PAGO DE PREMIOS')
            ->assertSee('Estipulación Decimotercera')
            ->assertSee($setting->entity->name)
            ->assertSee('5.120,00 €');

        $postResponse = $this->post(route('prize-contract.sign.submit', $token), [
            'signer_name' => 'Sergio Prueba Mandato',
            'signer_nif' => '12345678A',
            'signer_role' => 'Presidente',
            'accept_terms' => '1',
        ]);
        $postResponse->assertOk()
            ->assertSee('Acuerdo de Mandato firmado')
            ->assertSee('Descargar contrato firmado (PDF)');

        $fresh = $setting->fresh();
        $this->assertSame(EntityLotteryPrizeSetting::CONTRACT_SIGNED, $fresh->contract_status);
        $this->assertSame('Sergio Prueba Mandato', $fresh->contract_signer_name);
        $this->assertSame('12345678A', $fresh->contract_signer_nif);
        $this->assertSame('Presidente', $fresh->contract_signer_role);
        $this->assertNotNull($fresh->contract_reference);
        $this->assertNotNull($fresh->contract_document_hash);
        $this->assertNotNull($fresh->contract_pdf_path);
        $this->assertTrue(Storage::disk('local')->exists($fresh->contract_pdf_path));

        // Sin firma URL ni SuperAdmin debe dar 403
        $this->get(route('prize-contract.pdf', $fresh->id))->assertStatus(403);

        // Limpiar el PDF generado en el test
        Storage::disk('local')->delete($fresh->contract_pdf_path);
    }
}
