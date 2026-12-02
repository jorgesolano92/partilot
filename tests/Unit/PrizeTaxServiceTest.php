<?php

namespace Tests\Unit;

use App\Services\Scrutiny\PrizeTaxService;
use Tests\TestCase;

class PrizeTaxServiceTest extends TestCase
{
    public function test_gordo_navidad_decimo_and_participation_tax(): void
    {
        $service = new PrizeTaxService();

        // Décimo completo: 400.000 € bruto -> 40.000 € exento -> 360.000 € base -> 72.000 € retención -> 328.000 € neto
        $decimo = $service->calculateForDecimo(400000.0);
        $this->assertSame(400000.0, $decimo['gross']);
        $this->assertSame(40000.0, $decimo['exempt']);
        $this->assertSame(360000.0, $decimo['taxable_base']);
        $this->assertSame(72000.0, $decimo['tax_withheld']);
        $this->assertSame(328000.0, $decimo['net']);
        $this->assertTrue($decimo['has_tax']);

        // Participación de 5 € en décimo de 20 € (1/4): 100.000 € bruto -> 10.000 € exento -> 90.000 € base -> 18.000 € retención -> 82.000 € neto
        $part = $service->calculateForParticipation(100000.0, 5.0, 20.0);
        $this->assertSame(100000.0, $part['gross']);
        $this->assertSame(10000.0, $part['exempt']);
        $this->assertSame(90000.0, $part['taxable_base']);
        $this->assertSame(18000.0, $part['tax_withheld']);
        $this->assertSame(82000.0, $part['net']);
        $this->assertTrue($part['has_tax']);
    }

    public function test_prizes_at_or_below_exempt_threshold_have_zero_tax(): void
    {
        $service = new PrizeTaxService();

        // Quinto premio (6.000 € / décimo) en participación de 5 € de 20 € -> 1.500 € bruto, 0 € retención
        $part = $service->calculateForParticipation(1500.0, 5.0, 20.0);
        $this->assertSame(0.0, $part['tax_withheld']);
        $this->assertSame(1500.0, $part['net']);
        $this->assertFalse($part['has_tax']);

        // Justo 40.000 € al décimo -> exento al 100%
        $exact = $service->calculateForDecimo(40000.0);
        $this->assertSame(0.0, $exact['tax_withheld']);
        $this->assertSame(40000.0, $exact['net']);
        $this->assertFalse($exact['has_tax']);
    }

    public function test_number_normalization_handles_leading_zeros(): void
    {
        $this->assertSame('04521', PrizeTaxService::padNumber('4521'));
        $this->assertSame('04521', PrizeTaxService::padNumber('04521'));

        $variants = PrizeTaxService::queryNumberVariants(['04521']);
        $this->assertContains('04521', $variants);
        $this->assertContains('4521', $variants);
    }
}
