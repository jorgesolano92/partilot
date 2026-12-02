<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sepa_payment_orders', function (Blueprint $table) {
            if (!Schema::hasColumn('sepa_payment_orders', 'exported_at')) {
                $table->timestamp('exported_at')->nullable()->after('xml_filename');
            }
            if (!Schema::hasColumn('sepa_payment_orders', 'modified_after_export_at')) {
                $table->timestamp('modified_after_export_at')->nullable()->after('exported_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('sepa_payment_orders', function (Blueprint $table) {
            if (Schema::hasColumn('sepa_payment_orders', 'modified_after_export_at')) {
                $table->dropColumn('modified_after_export_at');
            }
            if (Schema::hasColumn('sepa_payment_orders', 'exported_at')) {
                $table->dropColumn('exported_at');
            }
        });
    }
};
