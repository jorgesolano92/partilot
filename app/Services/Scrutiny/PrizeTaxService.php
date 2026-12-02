<?php

namespace App\Services\Scrutiny;

/**
 * Cálculo del gravamen especial de loterías de la AEAT (España):
 * - Exento: primeros 40.000 € por décimo (prorrateado según importe jugado / precio del décimo).
 * - Retención: 20% sobre la parte que excede el mínimo exento.
 */
class PrizeTaxService
{
    public const EXEMPT_THRESHOLD_PER_DECIMO = 40000.0;

    public const TAX_RATE = 0.20;

    /**
     * Calcula bruto, exento, retención Hacienda (20%) y neto para una participación o décimo.
     *
     * @return array{gross: float, exempt: float, taxable_base: float, tax_withheld: float, net: float, has_tax: bool}
     */
    public function calculateForParticipation(float $grossAmount, float $playedAmount, float $ticketPrice): array
    {
        $gross = max(0.0, round($grossAmount, 2));
        if ($gross <= 0.0 || $ticketPrice <= 0.0 || $playedAmount <= 0.0) {
            return [
                'gross' => $gross,
                'exempt' => 0.0,
                'taxable_base' => 0.0,
                'tax_withheld' => 0.0,
                'net' => $gross,
                'has_tax' => false,
            ];
        }

        $fraction = $playedAmount / $ticketPrice;
        $exempt = round(self::EXEMPT_THRESHOLD_PER_DECIMO * $fraction, 2);
        $taxableBase = max(0.0, round($gross - $exempt, 2));
        $taxWithheld = round($taxableBase * self::TAX_RATE, 2);
        $net = round($gross - $taxWithheld, 2);

        return [
            'gross' => $gross,
            'exempt' => $exempt,
            'taxable_base' => $taxableBase,
            'tax_withheld' => $taxWithheld,
            'net' => $net,
            'has_tax' => $taxWithheld > 0.0,
        ];
    }

    /**
     * Calcula bruto, retención y neto para un décimo completo.
     *
     * @return array{gross: float, exempt: float, taxable_base: float, tax_withheld: float, net: float, has_tax: bool}
     */
    public function calculateForDecimo(float $grossPerDecimo): array
    {
        return $this->calculateForParticipation($grossPerDecimo, 1.0, 1.0);
    }

    /**
     * Normaliza un número de lotería a 5 cifras con ceros a la izquierda.
     */
    public static function padNumber(string|int $number): string
    {
        return str_pad((string) (int) $number, 5, '0', STR_PAD_LEFT);
    }

    /**
     * Genera variantes con y sin ceros a la izquierda para consultas compatibles con filas históricas.
     *
     * @param  array<int, string|int>  $numbers
     * @return list<string>
     */
    public static function queryNumberVariants(array $numbers): array
    {
        $variants = [];
        foreach ($numbers as $number) {
            $raw = trim((string) $number);
            if ($raw === '') {
                continue;
            }
            $variants[$raw] = true;
            if (ctype_digit($raw)) {
                $variants[self::padNumber($raw)] = true;
                $variants[(string) (int) $raw] = true;
            }
        }

        return array_map('strval', array_keys($variants));
    }
}
