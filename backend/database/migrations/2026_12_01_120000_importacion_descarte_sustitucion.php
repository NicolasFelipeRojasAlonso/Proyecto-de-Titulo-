<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('importaciones_descuento', function (Blueprint $table) {
            $table->foreignId('descartado_por')->nullable()->after('confirmado_at')->constrained('users');
            $table->timestamp('descartado_at')->nullable()->after('descartado_por');
            $table->string('motivo_descarte', 500)->nullable()->after('descartado_at');
            $table->foreignId('reemplaza_importacion_id')->nullable()->after('motivo_descarte')
                ->constrained('importaciones_descuento');
            $table->string('motivo_reemplazo', 500)->nullable()->after('reemplaza_importacion_id');
        });
    }

    public function down(): void
    {
        Schema::table('importaciones_descuento', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reemplaza_importacion_id');
            $table->dropColumn('motivo_reemplazo');
            $table->dropConstrainedForeignId('descartado_por');
            $table->dropColumn(['descartado_at', 'motivo_descarte']);
        });
    }
};