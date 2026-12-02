<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('beneficios_solicitudes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('socio_id')->constrained('socios')->restrictOnDelete();
            $table->string('beneficio_codigo', 64);
            $table->foreignId('regla_id')->nullable()->constrained('reglas_configuracion')->nullOnDelete();
            $table->string('estado', 24);
            $table->unsignedInteger('revision')->default(1);
            $table->unsignedInteger('revision_expediente')->nullable();
            $table->string('folio', 32)->nullable()->unique();
            $table->date('fecha_evento')->nullable();
            $table->foreignId('carga_id')->nullable()->constrained('cargas_familiares')->nullOnDelete();
            $table->date('fecha_referencia_regla')->nullable();
            $table->unsignedBigInteger('regla_version_id')->nullable();
            $table->unsignedBigInteger('base_version_id')->nullable();
            $table->unsignedInteger('base_clp')->nullable();
            $table->string('tasa_pct', 16)->nullable();
            $table->string('importe_exacto_clp', 24)->nullable();
            $table->unsignedInteger('importe_calculado_clp')->nullable();
            $table->json('elegibilidad')->nullable();
            $table->json('calculo_snapshot')->nullable();
            $table->string('idempotency_envio', 128)->nullable();
            $table->timestamps();
            $table->index(['socio_id', 'estado']);
            $table->index(['beneficio_codigo', 'socio_id']);
        });

        Schema::create('beneficios_solicitud_documentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('solicitud_id')->constrained('beneficios_solicitudes')->cascadeOnDelete();
            $table->string('proposito', 64);
            $table->string('nombre_original', 255);
            $table->string('mime', 128);
            $table->unsignedBigInteger('tamano_bytes');
            $table->string('ruta_interna', 512);
            $table->timestamp('creado_at')->useCurrent();
        });

        Schema::create('beneficios_otorgamiento_reservas', function (Blueprint $table) {
            $table->id();
            $table->string('clave_canonica', 128)->unique();
            $table->string('beneficio_codigo', 64);
            $table->foreignId('socio_id')->constrained('socios')->restrictOnDelete();
            $table->foreignId('solicitud_id')->constrained('beneficios_solicitudes')->restrictOnDelete();
            $table->string('estado', 24);
            $table->timestamp('reservado_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('beneficios_otorgamiento_reservas');
        Schema::dropIfExists('beneficios_solicitud_documentos');
        Schema::dropIfExists('beneficios_solicitudes');
    }
};