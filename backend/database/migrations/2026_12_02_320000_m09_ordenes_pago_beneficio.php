<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('m09_ordenes_pago', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entrega_beneficio_id')->unique()->constrained('m09_entregas_beneficio')->restrictOnDelete();
            $table->foreignId('beneficio_solicitud_id')->unique()->constrained('beneficios_solicitudes')->restrictOnDelete();
            $table->foreignId('socio_id')->constrained('socios')->restrictOnDelete();
            $table->string('folio_origen', 64);
            $table->string('concepto', 120);
            $table->unsignedInteger('importe_clp');
            $table->unsignedInteger('revision')->default(1);
            $table->unsignedBigInteger('evidencia_acta_id')->nullable();
            $table->string('estado', 32);
            $table->uuid('cartola_movimiento_id')->nullable()->unique();
            $table->foreignId('movimiento_financiero_id')->nullable()->unique()->constrained('movimientos_financieros')->nullOnDelete();
            $table->foreignId('cuenta_id')->nullable()->constrained('cuentas_caja')->nullOnDelete();
            $table->string('comprobante_ruta', 512)->nullable();
            $table->string('comprobante_nombre', 255)->nullable();
            $table->foreignId('visado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('visado_at')->nullable();
            $table->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('registrado_at')->nullable();
            $table->string('referencia_pago', 120)->nullable();
            $table->date('fecha_pago_efectiva')->nullable();
            $table->timestamps();
            $table->index(['estado', 'socio_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('m09_ordenes_pago');
    }
};