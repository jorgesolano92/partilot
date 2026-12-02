<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sepa_payment_orders', function (Blueprint $table) {
            if (!Schema::hasColumn('sepa_payment_orders', 'last_edited_at')) {
                $table->timestamp('last_edited_at')->nullable()->after('modified_after_export_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('sepa_payment_orders', function (Blueprint $table) {
            if (Schema::hasColumn('sepa_payment_orders', 'last_edited_at')) {
                $table->dropColumn('last_edited_at');
            }
        });
    }
};
