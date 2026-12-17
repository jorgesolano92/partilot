<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $tables = [
        'user_activity_audit_logs',
        'administration_audit_logs',
        'manager_permission_audits',
        'payment_operation_audit_logs',
    ];

    public function up(): void
    {
        foreach ($this->tables as $tableName) {
            if (! Schema::hasTable($tableName) || Schema::hasColumn($tableName, 'impersonated_by_user_id')) {
                continue;
            }
            Schema::table($tableName, function (Blueprint $table) {
                $table->unsignedBigInteger('impersonated_by_user_id')->nullable()->after('user_id');
                $table->index('impersonated_by_user_id');
            });
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $tableName) {
            if (! Schema::hasTable($tableName) || ! Schema::hasColumn($tableName, 'impersonated_by_user_id')) {
                continue;
            }
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropIndex(['impersonated_by_user_id']);
                $table->dropColumn('impersonated_by_user_id');
            });
        }
    }
};
