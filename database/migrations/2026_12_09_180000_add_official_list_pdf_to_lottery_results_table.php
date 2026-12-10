<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lottery_results', function (Blueprint $table) {
            if (!Schema::hasColumn('lottery_results', 'official_list_pdf_path')) {
                $table->string('official_list_pdf_path')->nullable()->after('pedreas');
            }
            if (!Schema::hasColumn('lottery_results', 'official_list_pdf_url')) {
                $table->string('official_list_pdf_url')->nullable()->after('official_list_pdf_path');
            }
            if (!Schema::hasColumn('lottery_results', 'official_list_pdf_downloaded_at')) {
                $table->timestamp('official_list_pdf_downloaded_at')->nullable()->after('official_list_pdf_url');
            }
        });
    }

    public function down(): void
    {
        Schema::table('lottery_results', function (Blueprint $table) {
            $cols = array_filter([
                Schema::hasColumn('lottery_results', 'official_list_pdf_path') ? 'official_list_pdf_path' : null,
                Schema::hasColumn('lottery_results', 'official_list_pdf_url') ? 'official_list_pdf_url' : null,
                Schema::hasColumn('lottery_results', 'official_list_pdf_downloaded_at') ? 'official_list_pdf_downloaded_at' : null,
            ]);
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
