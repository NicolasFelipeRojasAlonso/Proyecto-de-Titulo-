<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('m06_liquidacion_partidas', function (Blueprint $table) {
            $table->timestamp('cerrada_sin_pago_at')->nullable()->after('acreditado_at');
            $table->string('cerrada_sin_pago_motivo', 500)->nullable()->after('cerrada_sin_pago_at');
        });

        Schema::create('finanzas_rectificaciones_beneficio_socio', function (Blueprint $table) {
            $table->id();
            $table->foreignId('movimiento_financiero_id')->constrained('movimientos_financieros');
            $table->foreignId('contramovimiento_id')->unique()->constrained('movimientos_financieros');
            $table->foreignId('m09_orden_id')->unique()->constrained('m09_ordenes_pago');
            $table->foreignId('liquidacion_partida_id')->constrained('m06_liquidacion_partidas');
            $table->string('causal', 40);
            $table->unsignedBigInteger('documento_id');
            $table->string('motivo', 500);
            $table->date('fecha_efectiva');
            $table->foreignId('actor_id')->constrained('users');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finanzas_rectificaciones_beneficio_socio');
        Schema::table('m06_liquidacion_partidas', function (Blueprint $table) {
            $table->dropColumn(['cerrada_sin_pago_at', 'cerrada_sin_pago_motivo']);
        });
    }
};