<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('entity_lottery_prize_settings', function (Blueprint $table) {
            if (! Schema::hasColumn('entity_lottery_prize_settings', 'is_unilaterally_blocked')) {
                $table->boolean('is_unilaterally_blocked')->default(false)->after('presencial_payments_enabled');
            }
            if (! Schema::hasColumn('entity_lottery_prize_settings', 'unilaterally_blocked_at')) {
                $table->timestamp('unilaterally_blocked_at')->nullable()->after('is_unilaterally_blocked');
            }
            if (! Schema::hasColumn('entity_lottery_prize_settings', 'unilaterally_blocked_by_user_id')) {
                $table->unsignedBigInteger('unilaterally_blocked_by_user_id')->nullable()->after('unilaterally_blocked_at');
            }
            if (! Schema::hasColumn('entity_lottery_prize_settings', 'unilateral_block_user_message')) {
                $table->text('unilateral_block_user_message')->nullable()->after('unlocked_user_message');
            }
        });
    }

    public function down(): void
    {
        Schema::table('entity_lottery_prize_settings', function (Blueprint $table) {
            foreach (['unilateral_block_user_message', 'unilaterally_blocked_by_user_id', 'unilaterally_blocked_at', 'is_unilaterally_blocked'] as $col) {
                if (Schema::hasColumn('entity_lottery_prize_settings', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
