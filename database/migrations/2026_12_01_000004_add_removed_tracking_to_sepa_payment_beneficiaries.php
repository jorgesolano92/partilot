<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sepa_payment_beneficiaries', function (Blueprint $table) {
            if (!Schema::hasColumn('sepa_payment_beneficiaries', 'removed_at')) {
                $table->timestamp('removed_at')->nullable()->after('paid_at');
            }
            if (!Schema::hasColumn('sepa_payment_beneficiaries', 'removed_by_user_id')) {
                $table->unsignedBigInteger('removed_by_user_id')->nullable()->after('removed_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('sepa_payment_beneficiaries', function (Blueprint $table) {
            if (Schema::hasColumn('sepa_payment_beneficiaries', 'removed_by_user_id')) {
                $table->dropColumn('removed_by_user_id');
            }
            if (Schema::hasColumn('sepa_payment_beneficiaries', 'removed_at')) {
                $table->dropColumn('removed_at');
            }
        });
    }
};
