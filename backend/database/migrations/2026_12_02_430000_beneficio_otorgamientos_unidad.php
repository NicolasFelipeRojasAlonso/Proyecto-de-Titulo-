<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('beneficio_otorgamientos', function (Blueprint $table) {
            $table->string('unidad_acreditada', 128)->nullable()->after('periodo_clave');
            $table->string('decreto_ref', 64)->nullable()->after('unidad_acreditada');
        });
    }

    public function down(): void
    {
        Schema::table('beneficio_otorgamientos', function (Blueprint $table) {
            $table->dropColumn(['unidad_acreditada', 'decreto_ref']);
        });
    }
};