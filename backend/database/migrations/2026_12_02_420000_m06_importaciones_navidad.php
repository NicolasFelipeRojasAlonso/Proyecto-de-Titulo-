<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('m06_importaciones_bonos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('liquidacion_id')->constrained('m06_liquidaciones')->cascadeOnDelete();
            $table->string('perfil_codigo', 64);
            $table->unsignedInteger('perfil_version');
            $table->string('sha256_archivo', 64);
            $table->string('nombre_original', 255);
            $table->string('ruta_interna', 512);
            $table->string('estado', 24)->default('CARGADA');
            $table->unsignedInteger('filas_total')->default(0);
            $table->unsignedInteger('filas_incluidas')->default(0);
            $table->unsignedInteger('incidencias_total')->default(0);
            $table->unsignedInteger('incidencias_bloqueantes')->default(0);
            $table->foreignId('creado_por')->constrained('users')->restrictOnDelete();
            $table->timestamp('cargada_at')->useCurrent();
            $table->unique(['liquidacion_id', 'perfil_codigo', 'sha256_archivo'], 'm06_imp_liq_perfil_hash_uq');
        });

        Schema::create('m06_importacion_bonos_incidencias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('importacion_id')->constrained('m06_importaciones_bonos')->cascadeOnDelete();
            $table->string('hoja', 64);
            $table->unsignedInteger('numero_fila');
            $table->string('columna', 8)->nullable();
            $table->string('codigo', 48);
            $table->string('mensaje', 500);
            $table->boolean('bloqueante')->default(false);
            $table->foreignId('socio_id')->nullable()->constrained('socios')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::table('m06_liquidaciones', function (Blueprint $table) {
            $table->foreignId('importacion_activa_id')->nullable()->after('origen_candidatos')
                ->constrained('m06_importaciones_bonos')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('m06_liquidaciones', function (Blueprint $table) {
            $table->dropConstrainedForeignId('importacion_activa_id');
        });
        Schema::dropIfExists('m06_importacion_bonos_incidencias');
        Schema::dropIfExists('m06_importaciones_bonos');
    }
};