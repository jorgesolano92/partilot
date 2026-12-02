<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('entities', function (Blueprint $table) {
            if (!Schema::hasColumn('entities', 'billing_account_holder')) {
                $table->string('billing_account_holder', 255)->nullable()->after('billing_iban');
            }
            if (!Schema::hasColumn('entities', 'billing_account_nif')) {
                $table->string('billing_account_nif', 50)->nullable()->after('billing_account_holder');
            }
            if (!Schema::hasColumn('entities', 'billing_iban_confirmed_at')) {
                $table->timestamp('billing_iban_confirmed_at')->nullable()->after('billing_account_nif');
            }
            if (!Schema::hasColumn('entities', 'billing_iban_confirmed_by_user_id')) {
                $table->unsignedBigInteger('billing_iban_confirmed_by_user_id')->nullable()->after('billing_iban_confirmed_at');
            }
        });

        Schema::table('entity_lottery_prize_settings', function (Blueprint $table) {
            if (!Schema::hasColumn('entity_lottery_prize_settings', 'iban_reminder_sent_at')) {
                $table->timestamp('iban_reminder_sent_at')->nullable()->after('settlement_paid_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('entity_lottery_prize_settings', function (Blueprint $table) {
            if (Schema::hasColumn('entity_lottery_prize_settings', 'iban_reminder_sent_at')) {
                $table->dropColumn('iban_reminder_sent_at');
            }
        });

        Schema::table('entities', function (Blueprint $table) {
            foreach (['billing_iban_confirmed_by_user_id', 'billing_iban_confirmed_at', 'billing_account_nif', 'billing_account_holder'] as $col) {
                if (Schema::hasColumn('entities', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
