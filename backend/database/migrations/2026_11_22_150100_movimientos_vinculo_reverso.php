<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('movimientos_financieros', function (Blueprint $table) {
            $table->foreignId('movimiento_original_id')
                ->nullable()
                ->after('registrado_por')
                ->constrained('movimientos_financieros');
            $table->unique('movimiento_original_id');
        });
    }

    public function down(): void
    {
        Schema::table('movimientos_financieros', function (Blueprint $table) {
            $table->dropConstrainedForeignId('movimiento_original_id');
        });
    }
};