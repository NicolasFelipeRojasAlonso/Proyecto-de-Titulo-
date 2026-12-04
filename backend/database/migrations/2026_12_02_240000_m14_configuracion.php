<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reglas_configuracion', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 64)->unique();
            $table->string('clase', 24);
            $table->string('esquema_codigo', 64);
            $table->unsignedInteger('revision_agenda')->default(0);
            $table->timestamp('creado_at')->useCurrent();
        });

        Schema::create('configuracion_versiones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('regla_id')->constrained('reglas_configuracion')->restrictOnDelete();
            $table->unsignedInteger('numero');
            $table->string('estado', 24);
            $table->unsignedInteger('revision')->default(1);
            $table->string('esquema_version', 16)->default('1');
            $table->json('datos');
            $table->string('hash', 64)->nullable();
            $table->string('fuente_ref', 128)->nullable();
            $table->text('motivo')->nullable();
            $table->unsignedBigInteger('evidencia_id')->nullable();
            $table->foreignId('autor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('publicado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('publicado_at')->nullable();
            $table->timestamps();
            $table->unique(['regla_id', 'numero']);
            $table->index(['regla_id', 'estado']);
        });

        Schema::create('configuracion_programaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('regla_id')->constrained('reglas_configuracion')->restrictOnDelete();
            $table->foreignId('version_id')->nullable()->constrained('configuracion_versiones')->restrictOnDelete();
            $table->date('fecha_desde');
            $table->string('tipo', 16);
            $table->date('dia_habilitado')->nullable();
            $table->timestamp('creada_at')->useCurrent();
            $table->timestamp('cancelada_at')->nullable();
            $table->string('causal', 500)->nullable();
            $table->unsignedBigInteger('evidencia_id')->nullable();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->index(['regla_id', 'fecha_desde']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('configuracion_programaciones');
        Schema::dropIfExists('configuracion_versiones');
        Schema::dropIfExists('reglas_configuracion');
    }
};