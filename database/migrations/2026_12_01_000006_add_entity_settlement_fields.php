<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sepa_payment_orders', function (Blueprint $table) {
            if (!Schema::hasColumn('sepa_payment_orders', 'order_type')) {
                $table->string('order_type', 32)->default('payouts')->after('administration_id');
                $table->index('order_type');
            }
        });

        Schema::table('sepa_payment_beneficiaries', function (Blueprint $table) {
            if (!Schema::hasColumn('sepa_payment_beneficiaries', 'entity_id')) {
                $table->unsignedBigInteger('entity_id')->nullable()->after('administration_id');
                $table->index('entity_id');
            }
            if (!Schema::hasColumn('sepa_payment_beneficiaries', 'entity_lottery_prize_setting_id')) {
                $table->unsignedBigInteger('entity_lottery_prize_setting_id')->nullable()->after('entity_id');
                $table->index('entity_lottery_prize_setting_id', 'sepa_ben_prize_setting_idx');
            }
            if (!Schema::hasColumn('sepa_payment_beneficiaries', 'settlement_concept')) {
                $table->string('settlement_concept', 32)->nullable()->after('entity_lottery_prize_setting_id');
            }
        });

        Schema::table('entity_lottery_prize_settings', function (Blueprint $table) {
            if (!Schema::hasColumn('entity_lottery_prize_settings', 'settlement_sepa_order_id')) {
                $table->unsignedBigInteger('settlement_sepa_order_id')->nullable()->after('funds_confirmed_by_user_id');
                $table->index('settlement_sepa_order_id', 'prize_settings_settlement_sepa_idx');
            }
            if (!Schema::hasColumn('entity_lottery_prize_settings', 'settlement_status')) {
                $table->string('settlement_status', 32)->default('pending')->after('settlement_sepa_order_id');
            }
            if (!Schema::hasColumn('entity_lottery_prize_settings', 'settlement_paid_at')) {
                $table->timestamp('settlement_paid_at')->nullable()->after('settlement_status');
            }
        });
    }

    public function down(): void
    {
        Schema::table('entity_lottery_prize_settings', function (Blueprint $table) {
            foreach (['settlement_paid_at', 'settlement_status', 'settlement_sepa_order_id'] as $col) {
                if (Schema::hasColumn('entity_lottery_prize_settings', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('sepa_payment_beneficiaries', function (Blueprint $table) {
            foreach (['settlement_concept', 'entity_lottery_prize_setting_id', 'entity_id'] as $col) {
                if (Schema::hasColumn('sepa_payment_beneficiaries', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('sepa_payment_orders', function (Blueprint $table) {
            if (Schema::hasColumn('sepa_payment_orders', 'order_type')) {
                $table->dropColumn('order_type');
            }
        });
    }
};
