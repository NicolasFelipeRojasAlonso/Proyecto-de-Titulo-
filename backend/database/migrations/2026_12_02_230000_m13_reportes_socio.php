<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reporte_socio_solicitudes', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->string('tipo', 32);
            $table->foreignId('socio_id')->constrained('socios')->cascadeOnDelete();
            $table->foreignId('solicitante_user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedSmallInteger('anio');
            $table->json('secciones');
            $table->json('parametros')->nullable();
            $table->string('revision_salud', 64)->nullable();
            $table->string('revision_aportes', 64)->nullable();
            $table->string('idempotency_key', 128)->nullable();
            $table->string('estado', 24);
            $table->string('resultado_codigo', 24)->nullable();
            $table->string('archivo_ruta', 512)->nullable();
            $table->string('operacion_id', 64);
            $table->timestamps();

            $table->unique(['solicitante_user_id', 'idempotency_key'], 'reporte_socio_idem_user_key');
            $table->index(['socio_id', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reporte_socio_solicitudes');
    }
};