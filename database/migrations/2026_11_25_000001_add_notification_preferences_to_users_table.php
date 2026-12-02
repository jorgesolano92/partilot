<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'push_notifications')) {
                $table->boolean('push_notifications')->default(true)->after('status');
            }
            if (! Schema::hasColumn('users', 'promo_campaigns')) {
                $table->boolean('promo_campaigns')->default(false)->after('push_notifications');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'promo_campaigns')) {
                $table->dropColumn('promo_campaigns');
            }
            if (Schema::hasColumn('users', 'push_notifications')) {
                $table->dropColumn('push_notifications');
            }
        });
    }
};
