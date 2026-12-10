<?php

namespace App\Models;

use App\Support\HtmlText;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Entity extends Model
{
    use HasFactory;

    public const CONTRACT_PENDING = 'pending';

    public const CONTRACT_SIGNED = 'signed';

    public const CLIENT_TYPE_LEGAL_ENTITY = 'legal_entity';

    public const CLIENT_TYPE_NATURAL_ORGANIZER = 'natural_organizer';

    protected $fillable = [
        'administration_id',
        'image',
        'name',
        'province',
        'city',
        'postal_code',
        'address',
        'nif_cif',
        'phone',
        'email',
        'comments',
        'client_type',
        'signer_name',
        'signer_last_name',
        'signer_last_name2',
        'signer_nif',
        'signer_email',
        'signer_birthday',
        'signer_is_primary_manager',
        'is_non_profit',
        'status',
        'billing_iban',
        'billing_account_holder',
        'billing_account_nif',
        'billing_iban_confirmed_at',
        'billing_iban_confirmed_by_user_id',
        'entity_pays_management_fee',
        'entity_pays_print_fee',
        'stripe_customer_id',
        'contract_status',
        'contract_reference',
        'contract_version',
        'contract_token',
        'contract_sent_at',
        'contract_signed_at',
        'contract_signed_by_user_id',
        'contract_signer_name',
        'contract_signer_nif',
        'contract_pdf_path',
    ];

    protected $casts = [
        'status' => 'integer',
        'is_non_profit' => 'boolean',
        'entity_pays_management_fee' => 'boolean',
        'entity_pays_print_fee' => 'boolean',
        'signer_is_primary_manager' => 'boolean',
        'signer_birthday' => 'date',
        'contract_sent_at' => 'datetime',
        'contract_signed_at' => 'datetime',
    ];

    public function isNaturalOrganizer(): bool
    {
        return $this->client_type === self::CLIENT_TYPE_NATURAL_ORGANIZER;
    }

    public function isLegalEntityClient(): bool
    {
        return ($this->client_type ?: self::CLIENT_TYPE_LEGAL_ENTITY) === self::CLIENT_TYPE_LEGAL_ENTITY;
    }

    public function hasPendingFrameworkContract(): bool
    {
        return $this->contract_status === self::CONTRACT_PENDING;
    }

    public function hasSignedFrameworkContract(): bool
    {
        return $this->contract_status === self::CONTRACT_SIGNED;
    }

    /**
     * Gestor responsable que ya aceptó el cargo (la cuenta panel de solo consulta no cuenta).
     * Sin él la entidad no debe pasar a activa.
     */
    public function hasAcceptedPrimaryManager(): bool
    {
        return Manager::query()
            ->where('entity_id', $this->id)
            ->where('is_primary', true)
            ->where('status', Manager::STATUS_ACTIVE)
            ->whereHas('user', fn ($q) => $q->where(fn ($u) => $u
                ->whereNull('panel_account_type')
                ->orWhere('panel_account_type', '!=', 'entity')
                ->orWhere('panel_account_id', '!=', $this->id)))
            ->exists();
    }

    /**
     * Usuario del gestor responsable activo (persona). La cuenta panel no cuenta.
     */
    public function primaryManagerUser(): ?User
    {
        $manager = Manager::query()
            ->where('entity_id', $this->id)
            ->where('is_primary', true)
            ->where('status', Manager::STATUS_ACTIVE)
            ->whereHas('user', fn ($q) => $q->where(fn ($u) => $u
                ->whereNull('panel_account_type')
                ->orWhere('panel_account_type', '!=', 'entity')
                ->orWhere('panel_account_id', '!=', $this->id)))
            ->with('user')
            ->first();

        return $manager?->user;
    }

    public function signerFullName(): string
    {
        return trim(implode(' ', array_filter([
            (string) ($this->signer_name ?? ''),
            (string) ($this->signer_last_name ?? ''),
            (string) ($this->signer_last_name2 ?? ''),
        ])));
    }

    public function clientTypeLabel(): string
    {
        return match ($this->client_type) {
            self::CLIENT_TYPE_NATURAL_ORGANIZER => 'Organizador / persona física',
            default => 'Entidad con personalidad jurídica',
        };
    }

    public function contractStatusLabel(): string
    {
        return match ($this->contract_status) {
            self::CONTRACT_SIGNED => 'Firmado',
            self::CONTRACT_PENDING => 'Pendiente de firma',
            default => 'Sin contrato',
        };
    }

    protected function name(): Attribute
    {
        return $this->htmlDecodedTextAttribute();
    }

    protected function city(): Attribute
    {
        return $this->htmlDecodedTextAttribute();
    }

    protected function address(): Attribute
    {
        return $this->htmlDecodedTextAttribute();
    }

    protected function comments(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => HtmlText::decode($value),
            set: fn (?string $value) => HtmlText::sanitizePlainText($value),
        );
    }

    protected function province(): Attribute
    {
        return $this->htmlDecodedTextAttribute();
    }

    private function htmlDecodedTextAttribute(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => HtmlText::decode($value),
            set: fn (?string $value) => HtmlText::decode($value),
        );
    }

    /**
     * Relación con Administration
     */
    public function administration()
    {
        return $this->belongsTo(Administration::class);
    }

    /**
     * Relación con Manager (singular - gestor principal persona).
     * La cuenta panel de la entidad es solo informativa: nunca cuenta como responsable.
     */
    public function manager()
    {
        return $this->hasOne(Manager::class, 'entity_id', 'id')
            ->where('is_primary', true)
            ->notInvitationRejected()
            ->whereDoesntHave('user', function ($q) {
                $q->where('panel_account_type', 'entity')
                    ->whereColumn('users.panel_account_id', 'managers.entity_id');
            });
    }

    /**
     * True si el usuario es la cuenta de acceso al panel (solo consulta) de esta entidad.
     */
    public function isOwnPanelAccount(?User $user): bool
    {
        return $user
            && $user->panel_account_type === 'entity'
            && (int) $user->panel_account_id === (int) $this->id;
    }

    /**
     * Relación con Managers (plural)
     */
    public function managers()
    {
        return $this->hasMany(Manager::class,'entity_id','id');
    }

    public function pendingManagerInvitations()
    {
        return $this->hasMany(PendingEntityManagerInvitation::class, 'entity_id', 'id');
    }

    /**
     * Relación con Reservas
     */
    public function reserves()
    {
        return $this->hasMany(Reserve::class);
    }

    public function lotteryPrizeSettings()
    {
        return $this->hasMany(EntityLotteryPrizeSetting::class);
    }

    /**
     * Relación con los resultados de escrutinio
     */
    public function scrutinyResults()
    {
        return $this->hasMany(ScrutinyEntityResult::class);
    }

    /**
     * Relación con Sellers (Many to Many)
     */
    public function sellers()
    {
        return $this->belongsToMany(Seller::class, 'entity_seller')
            ->withTimestamps();
    }

    /**
     * Obtener el estado como texto
     */
    public function getStatusTextAttribute()
    {
        if ($this->status === null || $this->status === -1) {
            return 'Pendiente';
        } elseif ($this->status == 1) {
            return 'Activo';
        } else {
            return 'Inactivo';
        }
    }

    /**
     * Obtener el estado como clase CSS
     */
    public function getStatusClassAttribute()
    {
        if ($this->status === null || $this->status === -1) {
            return 'secondary';
        } elseif ($this->status == 1) {
            return 'success';
        } else {
            return 'danger';
        }
    }

    /**
     * Scope para filtrar entidades accesibles por usuario.
     */
    public function scopeForUser($query, User $user)
    {
        if ($user->isSuperAdmin()) {
            return $query;
        }

        $entityIds = $user->accessibleEntityIds();

        // Filtrado por permiso según módulo para usuarios entidad.
        if ($user->isEntity() && !$user->isAdministration()) {
            if (request()->routeIs('sellers.*')) {
                $entityIds = $user->accessibleEntityIdsByPermission('sellers');
            } elseif (request()->routeIs('design.*')) {
                $entityIds = $user->accessibleEntityIdsByPermission('design');
            } elseif (request()->routeIs('configuration.*') || request()->routeIs('sepa-payments.*')) {
                $entityIds = $user->accessibleEntityIdsByPermission('payments');
            }
        }

        if (empty($entityIds)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereIn('id', $entityIds);
    }

    /** Etiqueta del pagador de la cuota de gestión PARTILOT según Switch 1. */
    public function managementFeePayerLabel(): string
    {
        return $this->entity_pays_management_fee ? 'Entidad' : 'Administración';
    }

    /** Etiqueta del pagador de diseño e impresión según Switch 2. */
    public function printFeePayerLabel(): string
    {
        return $this->entity_pays_print_fee ? 'Entidad' : 'Administración';
    }
}
