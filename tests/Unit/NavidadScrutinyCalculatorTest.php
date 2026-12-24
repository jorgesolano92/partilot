<?php

namespace Tests\Unit;

use App\Services\Scrutiny\LotteryPrizeCalculator;
use App\Services\Scrutiny\PrizeTaxService;
use Tests\TestCase;

class NavidadScrutinyCalculatorTest extends TestCase
{
    private function makeNavidadResult(): object
    {
        return (object) [
            'primer_premio' => ['decimo' => '72480'],
            'segundo_premio' => ['decimo' => '40014'],
            'terceros_premios' => [['decimo' => '11840']],
            'cuartos_premios' => [['decimo' => '77768'], ['decimo' => '48020']],
            'quintos_premios' => [
                ['decimo' => '37876'],
                ['decimo' => '72853'],
                ['decimo' => '74778'],
                ['decimo' => '45456'],
                ['decimo' => '45225'],
                ['decimo' => '97345'],
                ['decimo' => '75143'],
                ['decimo' => '60622'],
            ],
            'extracciones_cinco_cifras' => [],
            'extracciones_cuatro_cifras' => [],
            'extracciones_tres_cifras' => [],
            'extracciones_dos_cifras' => [],
            'reintegros' => [['decimo' => '0']],
            'pedreas' => [
                ['decimo' => '72415'], // Centena del 1º + pedrea
                ['decimo' => '00348'], // Pedrea con ceros a la izquierda
            ],
        ];
    }

    public function test_gordo_navidad_main_prizes_and_no_double_reintegro(): void
    {
        $calc = new LotteryPrizeCalculator();
        $result = $this->makeNavidadResult();

        $first = $calc->calculate('72480', $result, '20_N');
        $this->assertSame(400000.0, $first['total_prize'] / 10);

        $second = $calc->calculate('40014', $result, '20_N');
        $this->assertSame(125000.0, $second['total_prize'] / 10);

        // 11840 (3º premio 2024) termina en 0 como el Gordo 72480: 50.000€ + 20€ última cifra/reintegro = 50.020€
        $third = $calc->calculate('11840', $result, '20_N');
        $this->assertSame(50020.0, $third['total_prize'] / 10);

        $fourth = $calc->calculate('77768', $result, '20_N');
        $this->assertSame(20000.0, $fourth['total_prize'] / 10);

        $fifth = $calc->calculate('37876', $result, '20_N');
        $this->assertSame(6000.0, $fifth['total_prize'] / 10);
    }

    public function test_navidad_approximations_centenas_terminations_pedrea_and_reintegro(): void
    {
        $calc = new LotteryPrizeCalculator();
        $result = $this->makeNavidadResult();

        // Anterior y posterior al 1º (72480 -> 72479 y 72481): 2.000€ + 100€ centena = 2.100€ al décimo
        $prevFirst = $calc->calculate('72479', $result, '20_N');
        $this->assertSame(2100.0, $prevFirst['total_prize'] / 10);

        // Centena del 1º (72415) + Pedrea = 100€ + 100€ = 200€ al décimo
        $centenaPedrea = $calc->calculate('72415', $result, '20_N');
        $this->assertSame(200.0, $centenaPedrea['total_prize'] / 10);

        // Pedrea con ceros a la izquierda (348 == 00348) = 100€ al décimo
        $pedreaZero = $calc->calculate(348, $result, '20_N');
        $this->assertSame(100.0, $pedreaZero['total_prize'] / 10);

        // Reintegro puro (terminado en 0 distinto de 80/40/20/etc.): 20€ al décimo (sin duplicar)
        $reintegro = $calc->calculate('12350', $result, '20_N');
        $this->assertSame(20.0, $reintegro['total_prize'] / 10);
    }

    public function test_navidad_tax_withholding_for_participation_with_gordo(): void
    {
        $tax = new PrizeTaxService();
        // Participación de 10€ sobre décimo de 20€ que gana el Gordo (400.000€/décimo -> 200.000€ bruto)
        $res = $tax->calculateForParticipation(200000.0, 10.0, 20.0);

        $this->assertSame(20000.0, $res['exempt']);
        $this->assertSame(180000.0, $res['taxable_base']);
        $this->assertSame(36000.0, $res['tax_withheld']);
        $this->assertSame(164000.0, $res['net']);
        $this->assertTrue($res['has_tax']);
    }
}
