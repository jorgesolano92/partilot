<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('entity_lottery_prize_settings', function (Blueprint $table) {
            $table->string('contract_reference', 40)->nullable()->after('contract_status');
            $table->string('contract_signer_nif', 40)->nullable()->after('contract_signer_name');
            $table->string('contract_signer_role', 120)->nullable()->after('contract_signer_nif');
            $table->string('contract_pdf_path', 255)->nullable()->after('contract_signer_role');
            $table->string('contract_document_hash', 64)->nullable()->after('contract_pdf_path');
        });
    }

    public function down(): void
    {
        Schema::table('entity_lottery_prize_settings', function (Blueprint $table) {
            $table->dropColumn([
                'contract_reference',
                'contract_signer_nif',
                'contract_signer_role',
                'contract_pdf_path',
                'contract_document_hash',
            ]);
        });
    }
};
