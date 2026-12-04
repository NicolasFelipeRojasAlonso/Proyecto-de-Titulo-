<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('regularizaciones_aporte', function (Blueprint $table) {
            $table->id();
            $table->foreignId('periodo_aporte_id')->constrained('periodos_aporte');
            $table->foreignId('socio_id')->constrained('socios');
            $table->foreignId('movimiento_financiero_id')->unique()->constrained('movimientos_financieros');
            $table->unsignedBigInteger('documento_id');
            $table->string('tipo', 24)->default('PAGO');
            $table->foreignId('corrige_id')->nullable()->unique()->constrained('regularizaciones_aporte');
            $table->unsignedBigInteger('monto_clp');
            $table->date('fecha_efectiva');
            $table->string('motivo', 500);
            $table->foreignId('actor_id')->constrained('users');
            $table->timestamps();

            $table->index(['periodo_aporte_id', 'socio_id']);
        });

        Schema::create('conciliacion_regularizaciones', function (Blueprint $table) {
            $table->foreignId('conciliacion_aporte_id')->constrained('conciliaciones_aporte')->cascadeOnDelete();
            $table->foreignId('regularizacion_aporte_id')->constrained('regularizaciones_aporte')->cascadeOnDelete();

            $table->primary(['conciliacion_aporte_id', 'regularizacion_aporte_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conciliacion_regularizaciones');
        Schema::dropIfExists('regularizaciones_aporte');
    }
};