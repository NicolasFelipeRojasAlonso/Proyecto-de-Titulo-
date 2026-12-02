<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('m09_ordenes_pago', function (Blueprint $table) {
            $table->boolean('pago_a_tercero')->default(false)->after('estado');
            $table->unsignedInteger('revision_origen_expediente')->nullable()->after('pago_a_tercero');
            $table->char('autorizacion_destinatario_hash', 64)->nullable()->after('revision_origen_expediente');
        });
    }

    public function down(): void
    {
        Schema::table('m09_ordenes_pago', function (Blueprint $table) {
            $table->dropColumn(['pago_a_tercero', 'revision_origen_expediente', 'autorizacion_destinatario_hash']);
        });
    }
};