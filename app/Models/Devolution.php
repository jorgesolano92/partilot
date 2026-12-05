<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\User;

class Devolution extends Model
{
    use HasFactory;

    protected $table = 'devolutions';

    protected $fillable = [
        'entity_id',
        'lottery_id',
        'reserve_id',
        'seller_id',
        'user_id',
        'total_participations',
        'total_liquidation',
        'return_reason',
        'devolution_date',
        'devolution_time',
        'status',
        'notes',
        'special_prize_settlement',
        'seller_accepted_at',
        'seller_accepted_by_user_id',
        'seller_signature_path',
        'seller_signed_at',
        'manager_signature_path',
        'manager_signed_at',
    ];

    protected $casts = [
        'devolution_date' => 'date',
        'devolution_time' => 'datetime:H:i:s',
        'total_liquidation' => 'decimal:2',
        'special_prize_settlement' => 'array',
        'seller_accepted_at' => 'datetime',
        'seller_signed_at' => 'datetime',
        'manager_signed_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Relación con Entity
     */
    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class);
    }

    /**
     * Relación con Lottery
     */
    public function lottery(): BelongsTo
    {
        return $this->belongsTo(Lottery::class);
    }

    /**
     * Relación con Reserve (opcional; PDF acumulativo por reserva)
     */
    public function reserve(): BelongsTo
    {
        return $this->belongsTo(Reserve::class);
    }

    /**
     * Relación con Seller (opcional)
     */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class);
    }

    /**
     * reserve_id persistido o inferido desde details → participation → set.
     */
    public function resolvedReserveId(): ?int
    {
        if ($this->reserve_id) {
            return (int) $this->reserve_id;
        }

        $this->loadMissing('details.participation.set');

        $counts = $this->details
            ->map(fn ($d) => $d->participation?->set?->reserve_id)
            ->filter()
            ->countBy();

        if ($counts->isEmpty()) {
            return null;
        }

        return (int) $counts->sortDesc()->keys()->first();
    }

    /**
     * Id del movimiento más reciente (fecha/hora/id) vinculado a una reserva.
     */
    public static function latestIdForReserve(int $reserveId): ?int
    {
        $id = static::query()
            ->where(function ($q) use ($reserveId) {
                $q->where('reserve_id', $reserveId)
                    ->orWhereHas('details.participation.set', fn ($sq) => $sq->where('reserve_id', $reserveId));
            })
            ->orderByDesc('devolution_date')
            ->orderByDesc('devolution_time')
            ->orderByDesc('id')
            ->value('id');

        return $id !== null ? (int) $id : null;
    }

    /**
     * Solo la última devolución/anulación de la reserva muestra el PDF acumulado.
     */
    public function isLatestForReservePdf(): bool
    {
        $reserveId = $this->resolvedReserveId();
        if (! $reserveId) {
            return false;
        }

        return static::latestIdForReserve($reserveId) === (int) $this->id;
    }

    /**
     * Etiqueta para la columna "Set / Reserva" del listado:
     * - 1 set en el detalle → nombre del set
     * - varios sets, o sin movimientos pero con reserva → "Reserva …"
     * - si no hay datos → N/A
     */
    public function setOrReserveLabel(): string
    {
        $this->loadMissing(['reserve', 'details.participation.set.reserve']);

        $sets = $this->details
            ->map(fn ($d) => $d->participation?->set)
            ->filter()
            ->unique('id')
            ->values();

        if ($sets->count() === 1) {
            $set = $sets->first();
            $name = trim((string) ($set->set_name ?? ''));

            return $name !== '' ? $name : ('Set #'.$set->id);
        }

        $reserve = $this->reserve;
        if (! $reserve) {
            $reserveId = $this->resolvedReserveId();
            if ($reserveId) {
                $reserve = Reserve::query()->find($reserveId);
            }
        }
        if (! $reserve && $sets->isNotEmpty()) {
            $reserve = $sets->first()?->reserve;
        }

        if ($reserve) {
            return 'Reserva '.$this->formatReserveDisplayLabel($reserve);
        }

        if ($sets->count() > 1) {
            return $sets
                ->map(fn ($set) => trim((string) ($set->set_name ?? '')) ?: ('Set #'.$set->id))
                ->implode(', ');
        }

        return 'N/A';
    }

    public function formatReserveDisplayLabel(?Reserve $reserve = null): string
    {
        $reserve = $reserve ?? $this->reserve;
        if (! $reserve) {
            return 'N/A';
        }

        $nums = $reserve->reservation_numbers;
        if (is_string($nums)) {
            $decoded = json_decode($nums, true);
            $nums = is_array($decoded) ? $decoded : $nums;
        }
        if (is_array($nums) && count($nums) > 0) {
            return implode(' - ', array_map('strval', $nums));
        }

        return '#'.str_pad((string) $reserve->id, 5, '0', STR_PAD_LEFT);
    }

    /**
     * Relación con User (quien procesa la devolución)
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Relación con DevolutionDetail
     */
    public function details(): HasMany
    {
        return $this->hasMany(DevolutionDetail::class);
    }

    /**
     * Relación con DevolutionPayment
     */
    public function payments(): HasMany
    {
        return $this->hasMany(DevolutionPayment::class);
    }

    /**
     * Scope para filtrar por entidad
     */
    public function scopeByEntity($query, $entityId)
    {
        return $query->where('entity_id', $entityId);
    }

    /**
     * Scope para filtrar por sorteo
     */
    public function scopeByLottery($query, $lotteryId)
    {
        return $query->where('lottery_id', $lotteryId);
    }

    /**
     * Scope para filtrar por vendedor
     */
    public function scopeBySeller($query, $sellerId)
    {
        return $query->where('seller_id', $sellerId);
    }

    public function isAnnulment(): bool
    {
        if ($this->relationLoaded('details')) {
            return $this->details->contains(fn ($d) => (string) $d->action === 'anular');
        }

        return $this->details()->where('action', 'anular')->exists();
    }

    public function typeLabel(): string
    {
        if ($this->isAnnulment()) {
            return 'Anulación';
        }

        return $this->seller_id ? 'Vendedor → Entidad' : 'Entidad → Administración';
    }

    public function annulmentReason(): ?string
    {
        $reason = trim((string) ($this->return_reason ?? ''));
        if ($reason === '') {
            return null;
        }

        return preg_replace('/^Anulaci[oó]n:\s*/iu', '', $reason) ?: $reason;
    }

    /**
     * Accessor para obtener el nombre completo de la devolución
     */
    public function getFullNameAttribute()
    {
        $seller = $this->seller ? " - {$this->seller->name}" : "";
        $prefix = $this->isAnnulment() ? 'Anulación' : 'Devolución';

        return "{$prefix} #{$this->id} - {$this->entity->name}{$seller}";
    }

    /**
     * Scope para filtrar devoluciones accesibles por el usuario.
     */
    public function scopeForUser($query, User $user)
    {
        if ($user->isSuperAdmin()) {
            return $query;
        }

        $entityIds = $user->accessibleEntityIds();
        $sellerIds = $user->accessibleSellerIds();

        if (empty($entityIds) && empty($sellerIds)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function ($q) use ($entityIds, $sellerIds) {
            if (!empty($entityIds)) {
                $q->whereIn('entity_id', $entityIds);
            }

            if (!empty($sellerIds)) {
                $q->orWhereIn('seller_id', $sellerIds);
            }
        });
    }
}
