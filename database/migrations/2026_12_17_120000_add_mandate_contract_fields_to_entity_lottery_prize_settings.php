<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('entity_lottery_prize_settings')) {
            return;
        }

        Schema::table('entity_lottery_prize_settings', function (Blueprint $table) {
            if (! Schema::hasColumn('entity_lottery_prize_settings', 'contract_reference')) {
                $table->string('contract_reference', 40)->nullable()->after('contract_status');
            }
            if (! Schema::hasColumn('entity_lottery_prize_settings', 'contract_signer_nif')) {
                $table->string('contract_signer_nif', 40)->nullable()->after('contract_signer_name');
            }
            if (! Schema::hasColumn('entity_lottery_prize_settings', 'contract_signer_role')) {
                $table->string('contract_signer_role', 120)->nullable()->after('contract_signer_nif');
            }
            if (! Schema::hasColumn('entity_lottery_prize_settings', 'contract_pdf_path')) {
                $table->string('contract_pdf_path', 255)->nullable()->after('contract_signer_role');
            }
            if (! Schema::hasColumn('entity_lottery_prize_settings', 'contract_document_hash')) {
                $table->string('contract_document_hash', 64)->nullable()->after('contract_pdf_path');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('entity_lottery_prize_settings')) {
            return;
        }

        $columns = array_values(array_filter([
            'contract_reference',
            'contract_signer_nif',
            'contract_signer_role',
            'contract_pdf_path',
            'contract_document_hash',
        ], fn (string $column) => Schema::hasColumn('entity_lottery_prize_settings', $column)));

        if ($columns === []) {
            return;
        }

        Schema::table('entity_lottery_prize_settings', function (Blueprint $table) use ($columns) {
            $table->dropColumn($columns);
        });
    }
};
