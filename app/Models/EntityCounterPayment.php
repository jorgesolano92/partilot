<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EntityCounterPayment extends Model
{
    protected $fillable = [
        'entity_id',
        'lottery_id',
        'participation_id',
        'participation_code',
        'control_number',
        'security_code',
        'prize_amount',
        'paid_by_user_id',
        'paid_at',
        'cancelled_at',
        'cancelled_by_user_id',
        'notes',
    ];

    protected $casts = [
        'prize_amount' => 'decimal:2',
        'paid_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function scopeActive($query)
    {
        return $query->whereNull('cancelled_at');
    }

    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class);
    }

    public function lottery(): BelongsTo
    {
        return $this->belongsTo(Lottery::class);
    }

    public function participation(): BelongsTo
    {
        return $this->belongsTo(Participation::class);
    }

    public function paidByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by_user_id');
    }

    public function cancelledByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by_user_id');
    }
}
