<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EntityLotteryPrizeSetting extends Model
{
    public const MODE_PRESENCIAL = 'presencial';

    public const MODE_ONLINE = 'online';

    public const PAYER_PARTILOT = 'partilot';

    public const PAYER_ENTITY = 'entity';

    public const FUNDS_NOT_REQUIRED = 'not_required';

    public const FUNDS_PENDING = 'pending';

    public const FUNDS_CONFIRMED = 'confirmed';

    public const CONTRACT_NOT_REQUIRED = 'not_required';

    public const CONTRACT_PENDING = 'pending';

    public const CONTRACT_SIGNED = 'signed';

    public const DEFAULT_BLOCKED_MESSAGE = 'Enhorabuena!! Tu participación tiene un premio de {amount}€. Estamos en trámite con la entidad para habilitar el cobro lo antes posible.';

    public const DEFAULT_UNLOCKED_MESSAGE = 'Enhorabuena!! Tu participación tiene un premio de {amount}€.';

    public const DEFAULT_UNILATERAL_BLOCK_MESSAGE = 'El cobro de premios a través de Partilot ha sido bloqueado por falta de liquidación de la entidad. Por favor, ponte en contacto directamente con la entidad emisora para gestionar tu premio de {amount}€.';

    /** Mensaje genérico LOPD cuando el premio ya fue gestionado por otra vía. */
    public const LOPD_ALREADY_MANAGED_MESSAGE = 'Esta participación ya ha sido gestionada.';

    /** Premio por décimo por encima del umbral online: contactar con la entidad. */
    public const HIGH_DECIMO_PRIZE_MESSAGE = 'Enhorabuena, tu participación tiene un premio de {amount} €. Ponte en contacto con la entidad para gestionar el premio.';

    protected $fillable = [
        'entity_id',
        'lottery_id',
        'prize_payment_mode',
        'online_payer',
        'mode_locked_at',
        'mode_locked_by_user_id',
        'has_sold_digital_participations',
        'funds_required_amount',
        'funds_deposited_amount',
        'funds_status',
        'funds_confirmed_at',
        'funds_confirmed_by_user_id',
        'settlement_sepa_order_id',
        'settlement_status',
        'settlement_paid_at',
        'iban_reminder_sent_at',
        'contract_status',
        'contract_reference',
        'contract_signed_at',
        'contract_signed_by_user_id',
        'contract_signer_name',
        'contract_signer_nif',
        'contract_signer_role',
        'contract_pdf_path',
        'contract_document_hash',
        'contract_token',
        'contract_sent_at',
        'online_payments_enabled',
        'presencial_payments_enabled',
        'is_unilaterally_blocked',
        'unilaterally_blocked_at',
        'unilaterally_blocked_by_user_id',
        'blocked_user_message',
        'unlocked_user_message',
        'unilateral_block_user_message',
        'presencial_contact_text',
        'presencial_contact_address',
        'presencial_contact_city',
        'presencial_contact_province',
        'presencial_contact_schedule',
        'presencial_contact_phone',
        'presencial_contact_email',
        'presencial_contact_notes',
    ];

    protected $casts = [
        'mode_locked_at' => 'datetime',
        'funds_confirmed_at' => 'datetime',
        'settlement_paid_at' => 'datetime',
        'iban_reminder_sent_at' => 'datetime',
        'contract_signed_at' => 'datetime',
        'contract_sent_at' => 'datetime',
        'has_sold_digital_participations' => 'boolean',
        'online_payments_enabled' => 'boolean',
        'presencial_payments_enabled' => 'boolean',
        'is_unilaterally_blocked' => 'boolean',
        'unilaterally_blocked_at' => 'datetime',
        'funds_required_amount' => 'decimal:2',
        'funds_deposited_amount' => 'decimal:2',
    ];

    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class);
    }

    public function lottery(): BelongsTo
    {
        return $this->belongsTo(Lottery::class);
    }

    public function modeLockedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mode_locked_by_user_id');
    }

    public function contractSignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'contract_signed_by_user_id');
    }

    public function activationLogs(): HasMany
    {
        return $this->hasMany(EntityLotteryPrizeActivationLog::class);
    }

    public function isModePresencial(): bool
    {
        return $this->prize_payment_mode === self::MODE_PRESENCIAL;
    }

    public function isModeOnline(): bool
    {
        return $this->prize_payment_mode === self::MODE_ONLINE;
    }

    public function isOnlinePayerPartilot(): bool
    {
        return $this->isModeOnline()
            && ($this->online_payer === null || $this->online_payer === self::PAYER_PARTILOT);
    }

    public function isOnlinePayerEntity(): bool
    {
        return $this->isModeOnline() && $this->online_payer === self::PAYER_ENTITY;
    }

    public function fundsAreConfirmed(): bool
    {
        return $this->funds_status === self::FUNDS_CONFIRMED
            || $this->funds_status === self::FUNDS_NOT_REQUIRED;
    }

    public function contractIsSatisfied(): bool
    {
        return in_array($this->contract_status, [self::CONTRACT_NOT_REQUIRED, self::CONTRACT_SIGNED], true);
    }

    public function fundsStatusLabel(): string
    {
        return match ($this->funds_status) {
            self::FUNDS_PENDING => 'Pendiente',
            self::FUNDS_CONFIRMED => 'Confirmado',
            default => 'No requerido',
        };
    }

    public function modeLabel(): string
    {
        return match ($this->prize_payment_mode) {
            self::MODE_ONLINE => $this->isOnlinePayerEntity()
                ? 'Online (entidad)'
                : 'Online (PARTILOT)',
            self::MODE_PRESENCIAL => 'Presencial',
            default => '—',
        };
    }

    public function activationSummary(): string
    {
        if ($this->is_unilaterally_blocked) {
            return 'Bloqueado (impago / incidencia)';
        }

        if ($this->isModeOnline()) {
            return $this->online_payments_enabled ? 'Activo (cobro online habilitado)' : 'En trámite (pendiente de fondos/activación)';
        }

        return $this->presencial_payments_enabled ? 'Activo (pago presencial habilitado)' : 'En trámite (pendiente de activación)';
    }
}
