<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('entity_counter_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entity_id')->constrained('entities')->cascadeOnDelete();
            $table->foreignId('lottery_id')->constrained('lotteries')->cascadeOnDelete();
            $table->foreignId('participation_id')->constrained('participations')->cascadeOnDelete();
            $table->string('participation_code', 50);
            $table->string('control_number', 64);
            $table->string('security_code', 32);
            $table->decimal('prize_amount', 12, 2);
            $table->foreignId('paid_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at');
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->index(['entity_id', 'lottery_id', 'cancelled_at'], 'ecp_entity_lottery_active_idx');
            $table->index(['participation_id', 'cancelled_at'], 'ecp_participation_active_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('entity_counter_payments');
    }
};
