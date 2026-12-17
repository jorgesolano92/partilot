<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('participation_donations', function (Blueprint $table) {
            if (! Schema::hasColumn('participation_donations', 'email')) {
                $table->string('email', 255)->nullable()->after('nif');
            }
            if (! Schema::hasColumn('participation_donations', 'direccion')) {
                $table->string('direccion', 255)->nullable()->after('email');
            }
            if (! Schema::hasColumn('participation_donations', 'codigo_postal')) {
                $table->string('codigo_postal', 20)->nullable()->after('direccion');
            }
            if (! Schema::hasColumn('participation_donations', 'ciudad')) {
                $table->string('ciudad', 120)->nullable()->after('codigo_postal');
            }
            if (! Schema::hasColumn('participation_donations', 'provincia')) {
                $table->string('provincia', 120)->nullable()->after('ciudad');
            }
        });
    }

    public function down(): void
    {
        Schema::table('participation_donations', function (Blueprint $table) {
            $cols = array_filter([
                Schema::hasColumn('participation_donations', 'email') ? 'email' : null,
                Schema::hasColumn('participation_donations', 'direccion') ? 'direccion' : null,
                Schema::hasColumn('participation_donations', 'codigo_postal') ? 'codigo_postal' : null,
                Schema::hasColumn('participation_donations', 'ciudad') ? 'ciudad' : null,
                Schema::hasColumn('participation_donations', 'provincia') ? 'provincia' : null,
            ]);
            if (! empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
