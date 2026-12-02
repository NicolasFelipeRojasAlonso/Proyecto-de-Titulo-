<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cargas_familiares', function (Blueprint $table) {
            $table->date('fecha_nacimiento')->nullable()->after('run');
        });

        Schema::create('carga_familiar_vigencias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('carga_id')->constrained('cargas_familiares')->cascadeOnDelete();
            $table->date('desde');
            $table->date('hasta_exclusivo')->nullable();
            $table->string('fuente', 64)->default('M03_SYNTH');
            $table->string('resolucion_ref', 128)->nullable();
            $table->unsignedInteger('identidad_version_id')->nullable();
            $table->timestamps();
            $table->index(['carga_id', 'desde']);
        });

        Schema::table('beneficios_solicitudes', function (Blueprint $table) {
            $table->string('periodo_escolar', 16)->nullable()->after('carga_id');
            $table->string('categoria_estudio', 32)->nullable()->after('periodo_escolar');
        });
    }

    public function down(): void
    {
        Schema::table('beneficios_solicitudes', function (Blueprint $table) {
            $table->dropColumn(['periodo_escolar', 'categoria_estudio']);
        });
        Schema::dropIfExists('carga_familiar_vigencias');
        Schema::table('cargas_familiares', function (Blueprint $table) {
            $table->dropColumn('fecha_nacimiento');
        });
    }
};