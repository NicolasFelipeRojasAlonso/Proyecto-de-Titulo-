<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aportes_municipales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('padron_id')->constrained('padrones_aporte')->restrictOnDelete();
            $table->unsignedSmallInteger('anio_presupuestario');
            $table->unsignedInteger('version')->default(1);
            $table->string('estado', 20)->default('GUARDADO');
            $table->char('mes_referencia_utm', 7);
            $table->decimal('valor_utm_clp', 14, 2);
            $table->decimal('factor_utm', 5, 2);
            $table->unsignedInteger('cantidad_socios');
            $table->unsignedInteger('padron_version_congelada');
            $table->date('fecha_corte_congelada');
            $table->decimal('total_utm', 14, 2);
            $table->decimal('monto_calculado_clp', 16, 2);
            $table->boolean('utm_sintetica')->default(true);
            $table->boolean('es_sintetico')->default(true);
            $table->foreignId('creado_por')->constrained('users')->restrictOnDelete();
            $table->foreignId('confirmado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('confirmado_at')->nullable();
            $table->unsignedBigInteger('evidencia_acta_id')->nullable();
            $table->timestamps();

            $table->index(['anio_presupuestario', 'estado']);
        });

        Schema::create('aporte_municipal_transferencias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aporte_municipal_id')->constrained('aportes_municipales')->restrictOnDelete();
            $table->date('fecha_transferencia');
            $table->unsignedBigInteger('monto_clp');
            $table->string('referencia', 120);
            $table->string('referencia_normalizada', 120);
            $table->foreignId('cuenta_id')->constrained('cuentas_caja')->restrictOnDelete();
            $table->string('medio', 40);
            $table->foreignId('movimiento_financiero_id')->unique()->constrained('movimientos_financieros')->restrictOnDelete();
            $table->unsignedBigInteger('documento_id');
            $table->foreignId('registrado_por')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['aporte_municipal_id', 'fecha_transferencia']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aporte_municipal_transferencias');
        Schema::dropIfExists('aportes_municipales');
    }
};