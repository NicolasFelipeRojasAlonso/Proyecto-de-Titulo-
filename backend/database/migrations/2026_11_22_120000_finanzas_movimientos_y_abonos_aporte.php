<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cuentas_caja', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 40)->unique();
            $table->string('nombre', 120);
            $table->string('medio_default', 40)->nullable();
            $table->timestamps();
        });

        Schema::create('movimientos_financieros', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cuenta_id')->constrained('cuentas_caja');
            $table->string('categoria', 40);
            $table->string('sentido', 16);
            $table->string('origen', 40);
            $table->unsignedBigInteger('monto_clp');
            $table->date('fecha_efectiva');
            $table->string('medio', 40);
            $table->string('referencia', 120);
            $table->string('referencia_normalizada', 120);
            $table->unsignedBigInteger('documento_id')->nullable();
            $table->string('estado', 24)->default('ACREDITADO');
            $table->string('imputacion_estado', 24)->default('DISPONIBLE');
            $table->foreignId('registrado_por')->constrained('users');
            $table->timestamps();

            $table->unique(['cuenta_id', 'medio', 'referencia_normalizada']);
        });

        Schema::create('cotejo_financiero_aporte', function (Blueprint $table) {
            $table->foreignId('movimiento_financiero_id')->primary()->constrained('movimientos_financieros');
            $table->foreignId('periodo_aporte_id')->constrained('periodos_aporte');
            $table->string('tipo', 24);
            $table->timestamps();

            $table->index(['periodo_aporte_id', 'tipo']);
        });

        Schema::create('abonos_aporte', function (Blueprint $table) {
            $table->id();
            $table->foreignId('periodo_aporte_id')->constrained('periodos_aporte');
            $table->foreignId('movimiento_financiero_id')->unique()->constrained('movimientos_financieros');
            $table->unsignedBigInteger('documento_id');
            $table->string('tipo', 24)->default('ABONO');
            $table->foreignId('corrige_id')->nullable()->constrained('abonos_aporte');
            $table->unsignedBigInteger('monto_clp');
            $table->date('fecha_efectiva');
            $table->foreignId('actor_id')->constrained('users');
            $table->string('motivo', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('conciliacion_abonos', function (Blueprint $table) {
            $table->foreignId('conciliacion_aporte_id')->constrained('conciliaciones_aporte')->cascadeOnDelete();
            $table->foreignId('abono_aporte_id')->constrained('abonos_aporte')->cascadeOnDelete();

            $table->primary(['conciliacion_aporte_id', 'abono_aporte_id']);
        });

        if (app()->environment(['local', 'testing'])) {
            DB::table('cuentas_caja')->insert([
                'id' => 1,
                'codigo' => 'BANCO_ESTADO_OP',
                'nombre' => 'Cuenta operativa demo BancoEstado',
                'medio_default' => 'TRANSFERENCIA',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('conciliacion_abonos');
        Schema::dropIfExists('abonos_aporte');
        Schema::dropIfExists('cotejo_financiero_aporte');
        Schema::dropIfExists('movimientos_financieros');
        Schema::dropIfExists('cuentas_caja');
    }
};