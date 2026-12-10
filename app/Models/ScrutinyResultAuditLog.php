<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ScrutinyResultAuditLog extends Model
{
    use HasFactory;

    protected $table = 'scrutiny_result_audit_logs';

    protected $fillable = [
        'scrutiny_id',
        'detailed_result_id',
        'lottery_id',
        'administration_id',
        'entity_id',
        'set_id',
        'user_id',
        'action',
        'old_winning_number',
        'new_winning_number',
        'old_premio_por_decimo',
        'new_premio_por_decimo',
        'old_premio_por_participacion',
        'new_premio_por_participacion',
        'old_premio_total',
        'new_premio_total',
        'confirmation_word',
        'reason',
        'ip_address',
    ];

    protected $casts = [
        'old_premio_por_decimo' => 'decimal:2',
        'new_premio_por_decimo' => 'decimal:2',
        'old_premio_por_participacion' => 'decimal:2',
        'new_premio_por_participacion' => 'decimal:2',
        'old_premio_total' => 'decimal:2',
        'new_premio_total' => 'decimal:2',
    ];

    public function scrutiny()
    {
        return $this->belongsTo(AdministrationLotteryScrutiny::class, 'scrutiny_id');
    }

    public function lottery()
    {
        return $this->belongsTo(Lottery::class);
    }

    public function administration()
    {
        return $this->belongsTo(Administration::class);
    }

    public function entity()
    {
        return $this->belongsTo(Entity::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
