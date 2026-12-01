<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('periodos_aporte', function (Blueprint $table) {
            $table->id();
            $table->date('periodo')->unique();
            $table->timestamps();
        });

        Schema::create('importaciones_descuento', function (Blueprint $table) {
            $table->id();
            $table->foreignId('periodo_aporte_id')->constrained('periodos_aporte')->cascadeOnDelete();
            $table->string('perfil_codigo', 64);
            $table->unsignedSmallInteger('perfil_version');
            $table->string('estado', 20);
            $table->string('nombre_original');
            $table->string('mime', 120);
            $table->unsignedBigInteger('tamano_bytes');
            $table->char('sha256_archivo', 64);
            $table->string('ruta_interna');
            $table->foreignId('cargado_por')->constrained('users');
            $table->json('contadores')->nullable();
            $table->unsignedBigInteger('total_monto_clp')->nullable();
            $table->timestamp('validada_at')->nullable();
            $table->timestamps();

            $table->unique(['periodo_aporte_id', 'sha256_archivo']);
            $table->index(['estado', 'created_at']);
        });

        Schema::create('importacion_descuento_filas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('importacion_descuento_id')->constrained('importaciones_descuento')->cascadeOnDelete();
            $table->string('hoja', 80);
            $table->unsignedInteger('numero_fila');
            $table->string('codigo_movimiento', 10)->nullable();
            $table->string('nombre')->nullable();
            $table->string('apellido')->nullable();
            $table->string('run_texto', 32)->nullable();
            $table->string('run_normalizado', 16)->nullable();
            $table->foreignId('socio_id')->nullable()->constrained('socios')->nullOnDelete();
            $table->unsignedInteger('monto_clp')->nullable();
            $table->date('fecha_pago')->nullable();
            $table->string('estado_fila', 20);
            $table->json('incidencias')->nullable();
            $table->timestamps();

            $table->index(['importacion_descuento_id', 'numero_fila']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('importacion_descuento_filas');
        Schema::dropIfExists('importaciones_descuento');
        Schema::dropIfExists('periodos_aporte');
    }
};