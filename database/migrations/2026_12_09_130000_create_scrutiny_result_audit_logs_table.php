<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('scrutiny_result_audit_logs')) {
            return;
        }

        Schema::create('scrutiny_result_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('scrutiny_id')
                ->constrained('administration_lottery_scrutinies')
                ->cascadeOnDelete();
            $table->unsignedBigInteger('detailed_result_id')->nullable();
            $table->foreignId('lottery_id')->constrained('lotteries')->cascadeOnDelete();
            $table->foreignId('administration_id')->constrained('administrations')->cascadeOnDelete();
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->unsignedBigInteger('set_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('action', 40)->default('update_detailed_result');
            $table->string('old_winning_number', 10)->nullable();
            $table->string('new_winning_number', 10)->nullable();
            $table->decimal('old_premio_por_decimo', 12, 2)->nullable();
            $table->decimal('new_premio_por_decimo', 12, 2)->nullable();
            $table->decimal('old_premio_por_participacion', 12, 2)->nullable();
            $table->decimal('new_premio_por_participacion', 12, 2)->nullable();
            $table->decimal('old_premio_total', 12, 2)->nullable();
            $table->decimal('new_premio_total', 12, 2)->nullable();
            $table->string('confirmation_word', 50);
            $table->text('reason')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();

            $table->index(['lottery_id', 'administration_id'], 'sral_lottery_admin_idx');
            $table->index('scrutiny_id', 'sral_scrutiny_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scrutiny_result_audit_logs');
    }
};
