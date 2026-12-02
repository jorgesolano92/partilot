<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partilot_billing_settings', function (Blueprint $table) {
            if (! Schema::hasColumn('partilot_billing_settings', 'orphan_code_routing_mode')) {
                $table->string('orphan_code_routing_mode', 40)
                    ->default('buho_lotero')
                    ->after('stripe_webhook_secret');
            }
            if (! Schema::hasColumn('partilot_billing_settings', 'orphan_code_buho_lotero_administration_id')) {
                $table->unsignedBigInteger('orphan_code_buho_lotero_administration_id')
                    ->nullable()
                    ->after('orphan_code_routing_mode');
            }
            if (! Schema::hasColumn('partilot_billing_settings', 'orphan_code_pool_administration_ids')) {
                $table->json('orphan_code_pool_administration_ids')
                    ->nullable()
                    ->after('orphan_code_buho_lotero_administration_id');
            }
        });

        Schema::table('participation_donations', function (Blueprint $table) {
            if (! Schema::hasColumn('participation_donations', 'target_administration_id')) {
                $table->unsignedBigInteger('target_administration_id')
                    ->nullable()
                    ->after('entity_id');
            }
            if (! Schema::hasColumn('participation_donations', 'is_orphan_code')) {
                $table->boolean('is_orphan_code')
                    ->default(false)
                    ->after('codigo_recarga');
            }
            if (! Schema::hasColumn('participation_donations', 'orphan_status')) {
                $table->string('orphan_status', 32)
                    ->nullable()
                    ->after('is_orphan_code');
            }
            if (! Schema::hasColumn('participation_donations', 'orphan_assigned_at')) {
                $table->timestamp('orphan_assigned_at')
                    ->nullable()
                    ->after('orphan_status');
            }
        });
    }

    public function down(): void
    {
        Schema::table('participation_donations', function (Blueprint $table) {
            $cols = array_filter([
                Schema::hasColumn('participation_donations', 'target_administration_id') ? 'target_administration_id' : null,
                Schema::hasColumn('participation_donations', 'is_orphan_code') ? 'is_orphan_code' : null,
                Schema::hasColumn('participation_donations', 'orphan_status') ? 'orphan_status' : null,
                Schema::hasColumn('participation_donations', 'orphan_assigned_at') ? 'orphan_assigned_at' : null,
            ]);
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('partilot_billing_settings', function (Blueprint $table) {
            $cols = array_filter([
                Schema::hasColumn('partilot_billing_settings', 'orphan_code_routing_mode') ? 'orphan_code_routing_mode' : null,
                Schema::hasColumn('partilot_billing_settings', 'orphan_code_buho_lotero_administration_id') ? 'orphan_code_buho_lotero_administration_id' : null,
                Schema::hasColumn('partilot_billing_settings', 'orphan_code_pool_administration_ids') ? 'orphan_code_pool_administration_ids' : null,
            ]);
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
