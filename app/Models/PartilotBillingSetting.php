<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PartilotBillingSetting extends Model
{
    public const ORPHAN_MODE_BUHO_LOTERO = 'buho_lotero';
    public const ORPHAN_MODE_MANUAL = 'manual';
    public const ORPHAN_MODE_AUTO_DISCRIMINATIVE = 'automatico_discriminativo';

    protected $fillable = [
        'company_name',
        'nif_cif',
        'address',
        'postal_code',
        'province',
        'city',
        'phone',
        'email',
        'fee_per_participation_1000',
        'fee_per_participation_5000',
        'fee_per_participation_10000',
        'fee_administration_per_participation',
        'payment_management_commission',
        'bank_account',
        'sepa_creditor_id',
        'stripe_publishable_key',
        'stripe_secret_key',
        'stripe_webhook_secret',
        'orphan_code_routing_mode',
        'orphan_code_buho_lotero_administration_id',
        'orphan_code_pool_administration_ids',
    ];

    protected $hidden = [
        'stripe_secret_key',
        'stripe_webhook_secret',
    ];

    protected $casts = [
        'fee_per_participation_1000' => 'decimal:4',
        'fee_per_participation_5000' => 'decimal:4',
        'fee_per_participation_10000' => 'decimal:4',
        'fee_administration_per_participation' => 'decimal:4',
        'payment_management_commission' => 'decimal:4',
        'orphan_code_buho_lotero_administration_id' => 'integer',
        'orphan_code_pool_administration_ids' => 'array',
    ];

    public static function current(): self
    {
        $settings = static::query()->orderBy('id')->first();

        if ($settings) {
            return $settings;
        }

        return static::query()->create([]);
    }

    public function hasStripeConfigured(): bool
    {
        return $this->stripePublishableKey() !== '' && $this->stripeSecretKey() !== '';
    }

    public function stripePublishableKey(): string
    {
        return trim((string) ($this->stripe_publishable_key ?? ''));
    }

    public function stripeSecretKey(): string
    {
        return trim((string) ($this->stripe_secret_key ?? ''));
    }

    public function stripeWebhookSecret(): string
    {
        return trim((string) ($this->stripe_webhook_secret ?? ''));
    }

    public function creditorIban(): string
    {
        $raw = preg_replace('/\s+/', '', (string) ($this->bank_account ?? ''));
        if ($raw === '') {
            return '';
        }
        if (str_starts_with(strtoupper($raw), 'ES')) {
            return strtoupper($raw);
        }
        $digits = preg_replace('/\D/', '', $raw);

        return strlen($digits) === 22 ? 'ES'.$digits : '';
    }

    public function creditorSchemeId(): string
    {
        $configured = trim((string) ($this->sepa_creditor_id ?? ''));
        if ($configured !== '') {
            return $configured;
        }

        $nif = strtoupper(preg_replace('/\s+/', '', (string) ($this->nif_cif ?? '')));
        if ($nif === '') {
            return '';
        }

        return 'ES'.$nif.'001';
    }

    /**
     * Documento del ordenante PARTILOT en órdenes SEPA de pago (pain.001).
     * Prioriza Identificador acreedor SEPA (config) sobre el NIF/CIF legal.
     */
    public function paymentDebtorDocument(): string
    {
        $creditorId = trim((string) ($this->sepa_creditor_id ?? ''));
        if ($creditorId !== '') {
            return strtoupper(preg_replace('/\s+/', '', $creditorId) ?? $creditorId);
        }

        return strtoupper(preg_replace('/\s+/', '', (string) ($this->nif_cif ?? '')) ?? '');
    }
}
