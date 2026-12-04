<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cargas_familiares', function (Blueprint $table) {
            $table->unsignedInteger('revision_identidad')->default(1)->after('estado');
        });

        Schema::create('carga_familiar_resoluciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('carga_id')->constrained('cargas_familiares')->cascadeOnDelete();
            $table->foreignId('socio_id')->constrained('socios')->restrictOnDelete();
            $table->string('tipo', 16);
            $table->string('estado', 16);
            $table->date('fecha_efectiva');
            $table->string('causal', 255);
            $table->text('evidencia_privada')->nullable();
            $table->unsignedInteger('revision_carga');
            $table->string('resolucion_ref', 128);
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['carga_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('carga_familiar_resoluciones');
        Schema::table('cargas_familiares', function (Blueprint $table) {
            $table->dropColumn('revision_identidad');
        });
    }
};