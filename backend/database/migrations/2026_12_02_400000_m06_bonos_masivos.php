<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('m06_liquidaciones', function (Blueprint $table) {
            $table->id();
            $table->string('beneficio_codigo', 64);
            $table->string('periodo_clave', 16);
            $table->date('fecha_corte');
            $table->date('fecha_referencia_regla');
            $table->string('estado', 32);
            $table->unsignedInteger('version')->default(1);
            $table->unsignedBigInteger('respaldo_documento_id')->nullable();
            $table->string('origen_candidatos', 24)->default('PADRON');
            $table->unsignedBigInteger('revision_activa_id')->nullable();
            $table->unsignedBigInteger('revision_confirmada_id')->nullable();
            $table->foreignId('creado_por')->constrained('users')->restrictOnDelete();
            $table->timestamp('candidatos_generados_at')->nullable();
            $table->timestamps();
            $table->unique(['beneficio_codigo', 'periodo_clave']);
        });

        Schema::create('m06_liquidacion_candidatos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('liquidacion_id')->constrained('m06_liquidaciones')->cascadeOnDelete();
            $table->foreignId('socio_id')->constrained('socios')->restrictOnDelete();
            $table->string('decision', 16);
            $table->string('motivo', 255)->nullable();
            $table->json('hechos_m02')->nullable();
            $table->timestamps();
            $table->unique(['liquidacion_id', 'socio_id']);
        });

        Schema::create('m06_liquidacion_revisiones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('liquidacion_id')->constrained('m06_liquidaciones')->cascadeOnDelete();
            $table->unsignedInteger('numero');
            $table->string('estado', 24);
            $table->foreignId('regla_version_id')->nullable();
            $table->foreignId('programacion_id')->nullable();
            $table->foreignId('base_version_id')->nullable();
            $table->string('huella', 64)->nullable();
            $table->unsignedInteger('total_clp')->default(0);
            $table->unsignedInteger('incluidas')->default(0);
            $table->unsignedInteger('excluidas')->default(0);
            $table->unsignedInteger('incidencias_bloqueantes')->default(0);
            $table->timestamp('calculada_at')->nullable();
            $table->timestamp('validada_at')->nullable();
            $table->timestamps();
            $table->unique(['liquidacion_id', 'numero']);
        });

        Schema::create('m06_liquidacion_partidas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('revision_id')->constrained('m06_liquidacion_revisiones')->cascadeOnDelete();
            $table->foreignId('socio_id')->constrained('socios')->restrictOnDelete();
            $table->string('clave_otorgamiento', 128);
            $table->string('decision', 16);
            $table->string('motivo', 255)->nullable();
            $table->json('hechos_m02')->nullable();
            $table->unsignedInteger('base_clp')->nullable();
            $table->string('tasa_pct', 16)->nullable();
            $table->decimal('importe_exacto_clp', 25, 4)->nullable();
            $table->unsignedInteger('importe_clp')->default(0);
            $table->boolean('incidencia_bloqueante')->default(false);
            $table->boolean('congelada')->default(false);
            $table->timestamps();
            $table->index(['revision_id', 'decision']);
        });

        Schema::create('beneficio_otorgamientos', function (Blueprint $table) {
            $table->id();
            $table->string('clave_canonica', 128)->unique();
            $table->string('beneficio_codigo', 64);
            $table->foreignId('socio_id')->constrained('socios')->restrictOnDelete();
            $table->string('periodo_clave', 16);
            $table->foreignId('liquidacion_partida_id')->nullable()->constrained('m06_liquidacion_partidas')->nullOnDelete();
            $table->foreignId('solicitud_id')->nullable()->constrained('beneficios_solicitudes')->nullOnDelete();
            $table->string('estado', 24);
            $table->timestamp('confirmado_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('beneficio_otorgamientos');
        Schema::dropIfExists('m06_liquidacion_candidatos');
        Schema::dropIfExists('m06_liquidacion_partidas');
        Schema::dropIfExists('m06_liquidacion_revisiones');
        Schema::dropIfExists('m06_liquidaciones');
    }
};