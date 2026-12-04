<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('socios', function (Blueprint $table) {
            $table->string('cobertura_historica', 24)->default('operativa')->after('prevision');
            $table->string('folio_incorporacion_ref', 12)->nullable()->after('cobertura_historica');
        });

        Schema::create('m02_socios_legado_staging', function (Blueprint $table) {
            $table->id();
            $table->string('clave_lote', 64);
            $table->unsignedBigInteger('socio_id_preservar');
            $table->string('folio_incorporacion', 12);
            $table->string('run', 20);
            $table->string('nombre', 120);
            $table->string('email', 120);
            $table->date('fecha_ingreso');
            $table->date('fecha_habilitacion');
            $table->date('fecha_cese')->nullable();
            $table->string('grado', 80);
            $table->string('calidad_contractual', 24);
            $table->boolean('tiene_evidencia_intervalo')->default(false);
            $table->boolean('procesado')->default(false);
            $table->timestamps();
            $table->unique(['clave_lote', 'socio_id_preservar']);
            $table->unique(['clave_lote', 'folio_incorporacion']);
        });

        Schema::create('m02_socios_legado_cargas_staging', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staging_socio_id')->constrained('m02_socios_legado_staging')->cascadeOnDelete();
            $table->string('nombre', 120);
            $table->string('run', 20);
            $table->timestamps();
        });

        Schema::create('m02_socios_legado_evidencia', function (Blueprint $table) {
            $table->id();
            $table->foreignId('socio_id')->constrained('socios')->cascadeOnDelete();
            $table->date('desde');
            $table->date('hasta_exclusivo')->nullable();
            $table->string('fuente_ref', 128);
            $table->timestamps();
        });

        Schema::create('m02_run_colision_socio_revision', function (Blueprint $table) {
            $table->id();
            $table->string('run_normalizado', 20);
            $table->unsignedBigInteger('staging_socio_id');
            $table->unsignedBigInteger('staging_conflicto_id');
            $table->string('estado', 24)->default('REVISION_PENDIENTE');
            $table->string('motivo', 255);
            $table->timestamps();
        });

        Schema::create('m02_backfill_socios_ledger', function (Blueprint $table) {
            $table->id();
            $table->string('clave_lote', 64);
            $table->unsignedInteger('pasada');
            $table->unique(['clave_lote', 'pasada'], 'm02_backfill_soc_lote_pasada_uq');
            $table->json('conteos');
            $table->string('motor', 64);
            $table->timestamp('ejecutado_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('m02_backfill_socios_ledger');
        Schema::dropIfExists('m02_run_colision_socio_revision');
        Schema::dropIfExists('m02_socios_legado_evidencia');
        Schema::dropIfExists('m02_socios_legado_cargas_staging');
        Schema::dropIfExists('m02_socios_legado_staging');
        Schema::table('socios', function (Blueprint $table) {
            $table->dropColumn(['cobertura_historica', 'folio_incorporacion_ref']);
        });
    }
};