<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cargas_familiares', function (Blueprint $table) {
            $table->unique(['socio_id', 'run'], 'cargas_familiares_socio_run_unique');
        });

        Schema::create('m03_alta_carga_idempotencia', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 120)->unique();
            $table->foreignId('socio_id')->constrained('socios')->cascadeOnDelete();
            $table->foreignId('carga_id')->constrained('cargas_familiares')->cascadeOnDelete();
            $table->string('run_normalizado', 20);
            $table->timestamps();
        });

        Schema::create('m03_run_cruce_revisiones', function (Blueprint $table) {
            $table->id();
            $table->string('run_normalizado', 20)->index();
            $table->foreignId('socio_destino_id')->constrained('socios')->cascadeOnDelete();
            $table->string('estado', 24)->default('PENDIENTE');
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('motivo', 255);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('m03_run_cruce_revisiones');
        Schema::dropIfExists('m03_alta_carga_idempotencia');
        Schema::table('cargas_familiares', function (Blueprint $table) {
            $table->dropUnique('cargas_familiares_socio_run_unique');
        });
    }
};