<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('devolutions', function (Blueprint $table) {
            $table->timestamp('seller_accepted_at')->nullable()->after('special_prize_settlement');
            $table->unsignedBigInteger('seller_accepted_by_user_id')->nullable()->after('seller_accepted_at');
            $table->string('seller_signature_path')->nullable()->after('seller_accepted_by_user_id');
            $table->timestamp('seller_signed_at')->nullable()->after('seller_signature_path');
            $table->string('manager_signature_path')->nullable()->after('seller_signed_at');
            $table->timestamp('manager_signed_at')->nullable()->after('manager_signature_path');
        });
    }

    public function down(): void
    {
        Schema::table('devolutions', function (Blueprint $table) {
            $table->dropColumn([
                'seller_accepted_at',
                'seller_accepted_by_user_id',
                'seller_signature_path',
                'seller_signed_at',
                'manager_signature_path',
                'manager_signed_at',
            ]);
        });
    }
};
