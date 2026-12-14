<?php

namespace App\Models;

use App\Support\ParticipationTicketReference;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Set extends Model
{
    use HasFactory;

    private ?int $ticketNumberBase = null;

    protected $fillable = [
        'entity_id',
        'reserve_id',
        'set_name',
        'set_description',
        'set_number',
        'total_participations',
        'participation_price',
        'total_amount',
        'played_amount',
        'donation_amount',
        'total_participation_amount',
        'physical_participations',
        'digital_participations',
        'deadline_date',
        'tickets',
        'status',
        'management_fee_status',
        'management_fee_amount',
        'management_fee_unit_price',
        'management_fee_participation_count',
        'management_fee_payer',
        'management_fee_paid_at',
        'management_fee_paid_by_user_id',
        'management_fee_stripe_payment_intent_id',
        'management_fee_payment_provider',
        'management_fee_billing_charge_id',
        'created_at',
        'updated_at'
    ];

    protected $casts = [
        'set_number' => 'integer',
        'total_participations' => 'integer',
        'participation_price' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'played_amount' => 'decimal:2',
        'donation_amount' => 'decimal:2',
        'total_participation_amount' => 'decimal:2',
        'physical_participations' => 'integer',
        'digital_participations' => 'integer',
        'deadline_date' => 'date',
        'tickets' => 'array',
        'management_fee_amount' => 'decimal:2',
        'management_fee_unit_price' => 'decimal:4',
        'management_fee_participation_count' => 'integer',
        'management_fee_paid_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime'
    ];

    /**
     * Relación con la entidad
     */
    public function entity()
    {
        return $this->belongsTo(Entity::class);
    }

    /**
     * Relación con la reserva
     */
    public function reserve()
    {
        return $this->belongsTo(Reserve::class);
    }

    /**
     * Relación con las participaciones
     */
    public function participations()
    {
        return $this->hasMany(Participation::class);
    }

    /**
     * Relación con los design formats
     */
    public function designFormats()
    {
        return $this->hasMany(DesignFormat::class);
    }

    public function managementFeeBillingCharge()
    {
        return $this->belongsTo(BillingCharge::class, 'management_fee_billing_charge_id');
    }

    /**
     * Scope para sets activos
     */
    public function scopeActive($query)
    {
        return $query->where('status', 1);
    }

    /**
     * Scope para sets inactivos
     */
    public function scopeInactive($query)
    {
        return $query->where('status', 0);
    }

    /**
     * Scope para sets pausados
     */
    public function scopePaused($query)
    {
        return $query->where('status', 2);
    }

    /**
     * Obtener el texto del status
     */
    public function getStatusTextAttribute()
    {
        return match($this->status) {
            0 => 'Inactivo',
            1 => 'Activo',
            2 => 'Pausado',
            default => 'Desconocido'
        };
    }

    /**
     * Obtener la clase CSS del status
     */
    public function getStatusClassAttribute()
    {
        return match($this->status) {
            0 => 'bg-danger',
            1 => 'bg-success',
            2 => 'bg-warning',
            default => 'bg-secondary'
        };
    }

    /**
     * Genera el array de tickets con referencias únicas (21 dígitos + dígito de control).
     *
     * @param int $entityId
     * @param int $reserveId
     * @param \DateTime|string|null $createdAt Reservado por compatibilidad; ya no interviene en la referencia
     * @param int $totalParticipations
     * @param array $oldTickets (opcional, no usado)
     * @return array
     */
    public static function generateTickets($entityId, $reserveId, $createdAt, $totalParticipations, $oldTickets = [])
    {
        $tickets = [];
        $usedReferences = [];

        for ($i = 1; $i <= $totalParticipations; $i++) {
            $referencia = ParticipationTicketReference::generateUnique(
                (int) $entityId,
                (int) $reserveId,
                static fn (string $ref): bool => isset($usedReferences[$ref])
            );
            $usedReferences[$referencia] = true;
            $tickets[] = [
                'n' => $i,
                'r' => $referencia,
            ];
        }

        return $tickets;
    }

    /**
     * Los tickets numeran n = 1..N dentro del set, pero en sets físicos participation_number sigue
     * la numeración correlativa de la reserva: el ticket n es la participación (mínimo del set + n − 1).
     */
    public function ticketNumberBase(): int
    {
        if ($this->ticketNumberBase === null) {
            $min = $this->participations()->min('participation_number');
            $this->ticketNumberBase = $min !== null ? (int) $min : 1;
        }

        return $this->ticketNumberBase;
    }

    public function findTicketByReference(string $reference): ?array
    {
        if ($reference === '' || ! is_array($this->tickets)) {
            return null;
        }
        foreach ($this->tickets as $ticket) {
            if (isset($ticket['r']) && (string) $ticket['r'] === $reference) {
                return $ticket;
            }
        }

        return null;
    }

    public function participationNumberForTicket(array $ticket): ?int
    {
        if (! isset($ticket['n']) || ! is_numeric($ticket['n'])) {
            return null;
        }

        return $this->ticketNumberBase() + (int) $ticket['n'] - 1;
    }

    public function participationNumberForReference(string $reference): ?int
    {
        $ticket = $this->findTicketByReference($reference);

        return $ticket !== null ? $this->participationNumberForTicket($ticket) : null;
    }

    public function referenceForParticipationNumber(int $participationNumber): ?string
    {
        if (! is_array($this->tickets)) {
            return null;
        }
        $n = $participationNumber - $this->ticketNumberBase() + 1;
        foreach ($this->tickets as $ticket) {
            if (isset($ticket['n']) && (int) $ticket['n'] === $n) {
                $reference = (string) ($ticket['r'] ?? '');

                return $reference !== '' ? $reference : null;
            }
        }

        return null;
    }

    /**
     * Tickets con el código visible de su participación en 'c' (el que se imprime en la papeleta).
     *
     * @return list<array{n?: int|string, r?: string, c?: string}>
     */
    public function ticketsWithPrintedCodes(): array
    {
        $tickets = is_array($this->tickets) ? $this->tickets : [];
        if ($tickets === []) {
            return [];
        }
        $codes = $this->participations()->pluck('participation_code', 'participation_number');
        $base = $this->ticketNumberBase();
        foreach ($tickets as $i => $ticket) {
            $code = (string) ($codes[$base + (int) ($ticket['n'] ?? 0) - 1] ?? '');
            if ($code !== '') {
                $tickets[$i]['c'] = str_starts_with($code, '1D/') ? '1/'.substr($code, 3) : $code;
            }
        }

        return $tickets;
    }

    /**
     * Boot del modelo para eventos automáticos
     */
    protected static function boot()
    {
        parent::boot();

        // Asignar set_number al crear: solo los sets FÍSICOS cuentan (1, 2, 3...). Los digitales siempre 1 (no cuentan).
        static::creating(function ($set) {
            if (empty($set->set_number)) {
                $isDigitalOnly = $set->digital_participations > 0 && (int) ($set->physical_participations ?? 0) === 0;
                $set->set_number = $isDigitalOnly ? 1 : static::getNextSetNumberPhysical($set->reserve_id);
            }
        });

        // Renumerar sets físicos cuando se elimina uno (los digitales siguen con set_number = 1)
        static::deleted(function ($deletedSet) {
            self::renumberSetsInReserve($deletedSet->reserve_id);
        });
    }

    /**
     * Siguiente número de set para una reserva (solo sets FÍSICOS; los digitales no cuentan).
     * Si existen otras reservas de la misma entidad+sorteo con los mismos números jugados,
     * continúa la numeración del pool (inventario unificado).
     */
    private static function getNextSetNumberPhysical($reserveId)
    {
        $siblingIds = static::siblingReserveIdsForNumbering((int) $reserveId);

        $lastPhysical = self::whereIn('reserve_id', $siblingIds)
            ->where('physical_participations', '>', 0)
            ->orderBy('set_number', 'desc')
            ->first();

        return ($lastPhysical ? $lastPhysical->set_number : 0) + 1;
    }

    /**
     * Renumerar sets en una reserva después de eliminar uno: solo físicos (1, 2, 3...); digitales quedan en 1.
     * Respeta el offset del pool de reservas hermanas (mismos números) para no pisar códigos ya impresos.
     */
    private static function renumberSetsInReserve($reserveId)
    {
        $reserveId = (int) $reserveId;
        $siblingIds = static::siblingReserveIdsForNumbering($reserveId);
        $otherIds = array_values(array_filter($siblingIds, fn ($id) => (int) $id !== $reserveId));

        $physicalNumber = 0;
        if ($otherIds !== []) {
            $physicalNumber = (int) (self::whereIn('reserve_id', $otherIds)
                ->where('physical_participations', '>', 0)
                ->max('set_number') ?? 0);
        }

        $sets = self::where('reserve_id', $reserveId)->orderBy('id')->get();
        foreach ($sets as $set) {
            $isDigitalOnly = $set->digital_participations > 0 && (int) ($set->physical_participations ?? 0) === 0;
            $newNumber = $isDigitalOnly ? 1 : ++$physicalNumber;
            if ($set->set_number != $newNumber) {
                $set->update(['set_number' => $newNumber]);
            }
        }
    }

    /**
     * Obtener el siguiente número de participación para una reserva (todos los sets).
     * Usado cuando se necesita la consecución global histórica.
     */
    public static function getNextParticipationNumberForReserve($reserveId)
    {
        $siblingIds = static::siblingReserveIdsForNumbering((int) $reserveId);

        $maxParticipationNumber = \App\Models\Participation::whereHas('set', function ($query) use ($siblingIds) {
            $query->whereIn('reserve_id', $siblingIds);
        })->max('participation_number') ?? 0;

        return $maxParticipationNumber + 1;
    }

    /**
     * Obtener el siguiente número de participación solo entre sets FÍSICOS del pool de números.
     * Las participaciones digitales no comparten esta consecución; cada set digital empieza en 1.
     */
    public static function getNextParticipationNumberForReservePhysical($reserveId)
    {
        $siblingIds = static::siblingReserveIdsForNumbering((int) $reserveId);

        $maxParticipationNumber = \App\Models\Participation::whereHas('set', function ($query) use ($siblingIds) {
            $query->whereIn('reserve_id', $siblingIds)->where('physical_participations', '>', 0);
        })->max('participation_number') ?? 0;

        return $maxParticipationNumber + 1;
    }

    /**
     * Reservas de la misma entidad + sorteo con el mismo conjunto de números jugados.
     * Sirve para tratar 2ª/3ª reserva del mismo número como continuación de inventario.
     *
     * @return array<int>
     */
    public static function siblingReserveIdsForNumbering(int $reserveId): array
    {
        $reserve = Reserve::query()->find($reserveId);
        if (! $reserve) {
            return [$reserveId];
        }

        $targetKey = static::normalizeReservationNumbersKey($reserve->reservation_numbers ?? []);
        $ids = [$reserveId];

        $candidates = Reserve::query()
            ->where('entity_id', $reserve->entity_id)
            ->where('lottery_id', $reserve->lottery_id)
            ->where('id', '!=', $reserveId)
            ->whereIn('status', [0, 1])
            ->get(['id', 'reservation_numbers']);

        foreach ($candidates as $candidate) {
            if (static::normalizeReservationNumbersKey($candidate->reservation_numbers ?? []) === $targetKey) {
                $ids[] = (int) $candidate->id;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Clave comparable de números de reserva (ordenada, sin ceros a la izquierda).
     *
     * @param  array<int, mixed>|null  $numbers
     */
    public static function normalizeReservationNumbersKey($numbers): string
    {
        if (! is_array($numbers) || $numbers === []) {
            return '';
        }

        $normalized = array_map(static function ($n) {
            return (string) intval($n);
        }, $numbers);

        sort($normalized, SORT_STRING);

        return implode('|', $normalized);
    }

    /**
     * Obtener el rango de números de participación para un set.
     * - Sets DIGITALES (solo digital_participations): numeración siempre 1..N por set (sin consecución global).
     * - Sets FÍSICOS (o mixtos): consecución global solo entre sets físicos de la misma reserva (1-100, 101-200, ...).
     */
    public function getParticipationNumberRange()
    {
        $total = (int) ($this->total_participations ?? 0);
        $isDigitalOnly = $this->digital_participations > 0 && (int) ($this->physical_participations ?? 0) === 0;

        if ($isDigitalOnly) {
            // Digitales: siempre del 1 al total del set (cada set digital empieza en 1)
            return [
                'start' => 1,
                'end' => $total,
                'count' => $total,
            ];
        }

        // Físicos (o mixtos): siguiente rango disponible solo entre sets físicos de la reserva
        $startNumber = static::getNextParticipationNumberForReservePhysical($this->reserve_id);
        $endNumber = $startNumber + $total - 1;

        return [
            'start' => $startNumber,
            'end' => $endNumber,
            'count' => $total,
        ];
    }

    /**
     * Participaciones ya generadas por un diseño (con design_format_id), excluyendo anuladas.
     */
    public function participationsAllocatedToDesignCount(): int
    {
        return (int) $this->participations()
            ->whereNotNull('design_format_id')
            ->where('status', '!=', 'anulada')
            ->count();
    }

    /**
     * Participaciones que aún pueden asignarse a un diseño nuevo en este set.
     */
    public function availableParticipationsForNewDesign(): int
    {
        return max(0, (int) $this->total_participations - $this->participationsAllocatedToDesignCount());
    }

    public function hasExistingDesign(): bool
    {
        return $this->designFormats()->exists();
    }

    /**
     * Hay trabajo real de diseño (no solo un placeholder vacío).
     * Mientras sea false, el set se puede reconfigurar o borrar.
     */
    public function hasRealDesignWork(): bool
    {
        $this->loadMissing('designFormats');

        $approval = app(\App\Services\DesignApprovalService::class);

        foreach ($this->designFormats as $design) {
            if ($approval->designHasParticipationContent($design)) {
                return true;
            }

            $cover = trim(strip_tags((string) ($design->cover_html ?? '')));
            $back = trim(strip_tags((string) ($design->back_html ?? '')));
            if ($cover !== '' || $back !== '') {
                return true;
            }

            if ($design->participation_export_locked_at !== null) {
                return true;
            }

            $status = $approval->normalizedApprovalStatus($design->approval_status);
            if (in_array($status, [
                \App\Services\DesignApprovalService::STATUS_PENDING,
                \App\Services\DesignApprovalService::STATUS_APPROVED,
            ], true)) {
                return true;
            }
        }

        return \App\Models\PrintOrder::query()
            ->where('set_id', $this->id)
            ->exists();
    }

    /**
     * Elimina diseños vacíos (placeholders) y sus participaciones asociadas.
     */
    public function purgeEmptyDesignFormats(): int
    {
        $deleted = 0;
        $approval = app(\App\Services\DesignApprovalService::class);

        foreach ($this->designFormats()->get() as $design) {
            if ($approval->designHasParticipationContent($design)) {
                continue;
            }
            $cover = trim(strip_tags((string) ($design->cover_html ?? '')));
            $back = trim(strip_tags((string) ($design->back_html ?? '')));
            if ($cover !== '' || $back !== '') {
                continue;
            }
            if ($design->participation_export_locked_at !== null) {
                continue;
            }
            $status = $approval->normalizedApprovalStatus($design->approval_status);
            if (in_array($status, [
                \App\Services\DesignApprovalService::STATUS_PENDING,
                \App\Services\DesignApprovalService::STATUS_APPROVED,
            ], true)) {
                continue;
            }

            $design->delete();
            $deleted++;
        }

        return $deleted;
    }

    /**
     * Total configurado del set (valor en BD, sin descontar anuladas).
     */
    public function configuredTotalParticipations(): int
    {
        return (int) ($this->attributes['total_participations'] ?? 0);
    }

    /**
     * Obtener el total de participaciones restando las anuladas
     */
    public function getTotalParticipationsAttribute()
    {
        $cancelledCount = $this->participations()->where('status', 'anulada')->count();
        return $this->attributes['total_participations'] - $cancelledCount;
    }

    /**
     * Obtener el importe total restando las participaciones anuladas
     */
    public function getTotalAmountAttribute()
    {
        $cancelledCount = $this->participations()->where('status', 'anulada')->count();
        $numNumbers = is_array($this->reserve?->reservation_numbers) ? count($this->reserve->reservation_numbers) : 0;
        $unitPlayed = $numNumbers <= 1
            ? (float) ($this->played_amount ?? 0)
            : (float) ($this->played_amount ?? 0) * $numNumbers;
        $cancelledAmount = $cancelledCount * $unitPlayed;
        return $this->attributes['total_amount'] - $cancelledAmount;
    }

    /**
     * Importe total por participación (jugado + donativo).
     */
    public function pricePerParticipation(): float
    {
        $total = $this->total_participation_amount ?? null;
        if ($total !== null && (float) $total > 0) {
            return (float) $total;
        }

        return (float) (($this->played_amount ?? 0) + ($this->donation_amount ?? 0));
    }

    /**
     * Precio unitario entidad→administración según LOTTERY_DONATION_RECIPIENT:
     * administration → PVP completo (jugado + donación).
     * entity → PVP menos donativo (el donativo se queda en la entidad).
     */
    public function administrationLiquidationUnitPrice(): float
    {
        $pvp = round($this->pricePerParticipation(), 2);
        $recipient = strtolower((string) config('lottery.donation_recipient', 'entity'));
        if (in_array($recipient, ['administration', 'admin', 'administracion'], true)) {
            return $pvp;
        }

        $donation = round((float) ($this->donation_amount ?? 0), 2);

        return round(max(0.0, $pvp - $donation), 2);
    }

    /**
     * Scope para filtrar sets accesibles por usuario.
     */
    public function scopeForUser($query, User $user)
    {
        if ($user->isSuperAdmin()) {
            return $query;
        }

        $entityIds = $user->accessibleEntityIds();

        if (empty($entityIds)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereIn('entity_id', $entityIds);
    }
}
