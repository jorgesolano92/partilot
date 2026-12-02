<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('participation_donations', function (Blueprint $table) {
            if (! Schema::hasColumn('participation_donations', 'sepa_payment_order_id')) {
                $table->unsignedBigInteger('sepa_payment_order_id')->nullable()->index()->after('target_administration_id');
            }
            if (! Schema::hasColumn('participation_donations', 'code_sepa_paid_at')) {
                $table->timestamp('code_sepa_paid_at')->nullable()->after('sepa_payment_order_id');
            }
        });

        Schema::table('sepa_payment_beneficiaries', function (Blueprint $table) {
            if (! Schema::hasColumn('sepa_payment_beneficiaries', 'beneficiary_type')) {
                $table->string('beneficiary_type', 32)->default('user')->after('participation_collection_id');
            }
            if (! Schema::hasColumn('sepa_payment_beneficiaries', 'administration_id')) {
                $table->unsignedBigInteger('administration_id')->nullable()->after('beneficiary_type');
            }
            if (! Schema::hasColumn('sepa_payment_beneficiaries', 'donation_ids')) {
                $table->json('donation_ids')->nullable()->after('administration_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('sepa_payment_beneficiaries', function (Blueprint $table) {
            foreach (['donation_ids', 'administration_id', 'beneficiary_type'] as $col) {
                if (Schema::hasColumn('sepa_payment_beneficiaries', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('participation_donations', function (Blueprint $table) {
            foreach (['code_sepa_paid_at', 'sepa_payment_order_id'] as $col) {
                if (Schema::hasColumn('participation_donations', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
