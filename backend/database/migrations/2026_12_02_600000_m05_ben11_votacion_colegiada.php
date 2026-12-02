<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('beneficios_solicitudes', function (Blueprint $table) {
            $table->string('modalidad_resolucion', 24)->default('INDIVIDUAL')->after('decision');
        });

        Schema::create('beneficios_solicitud_votos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('solicitud_id')->constrained('beneficios_solicitudes')->cascadeOnDelete();
            $table->unsignedInteger('revision_expediente');
            $table->foreignId('votante_user_id')->constrained('users')->restrictOnDelete();
            $table->string('posicion', 16);
            $table->unsignedBigInteger('evidencia_acta_id');
            $table->timestamp('registrado_at')->useCurrent();
            $table->unique(['solicitud_id', 'revision_expediente', 'votante_user_id'], 'ben_voto_unico_revision');
            $table->index(['solicitud_id', 'revision_expediente']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('beneficios_solicitud_votos');
        Schema::table('beneficios_solicitudes', function (Blueprint $table) {
            $table->dropColumn('modalidad_resolucion');
        });
    }
};