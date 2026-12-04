<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cargas_familiares', function (Blueprint $table) {
            $table->string('run_normalizado', 20)->nullable()->after('run');
            $table->string('cobertura_historica', 24)->default('pendiente')->after('revision_identidad');
            $table->boolean('es_canonica')->default(true)->after('cobertura_historica');
            $table->foreignId('carga_canonica_id')->nullable()->after('es_canonica')
                ->constrained('cargas_familiares')->nullOnDelete();
        });

        Schema::table('carga_familiar_vigencias', function (Blueprint $table) {
            $table->string('estado_evidencia', 32)->default('certificado')->after('fuente');
        });

        Schema::create('m03_legado_evidencia_vigencia', function (Blueprint $table) {
            $table->id();
            $table->foreignId('carga_id')->constrained('cargas_familiares')->cascadeOnDelete();
            $table->date('desde');
            $table->date('hasta_exclusivo')->nullable();
            $table->string('fuente_ref', 128);
            $table->string('resolucion_ref', 128)->nullable();
            $table->timestamps();
        });

        Schema::create('m03_enlaces_declaracion_carga', function (Blueprint $table) {
            $table->id();
            $table->foreignId('incorporacion_carga_id')->constrained('incorporacion_cargas')->cascadeOnDelete();
            $table->foreignId('carga_id')->constrained('cargas_familiares')->cascadeOnDelete();
            $table->string('resolucion_origen_ref', 128)->nullable();
            $table->timestamp('conciliado_at')->nullable();
            $table->timestamps();
            $table->unique(['incorporacion_carga_id', 'carga_id'], 'm03_enlace_decl_carga_uq');
        });

        Schema::create('m03_carga_duplicado_revision', function (Blueprint $table) {
            $table->id();
            $table->foreignId('socio_id')->constrained('socios')->cascadeOnDelete();
            $table->string('run_normalizado', 20);
            $table->foreignId('carga_id')->constrained('cargas_familiares')->cascadeOnDelete();
            $table->string('estado', 24)->default('REVISION_PENDIENTE');
            $table->string('motivo', 255);
            $table->timestamps();
            $table->unique(['carga_id'], 'm03_dup_rev_carga_uq');
        });

        Schema::create('m03_backfill_legado_ledger', function (Blueprint $table) {
            $table->id();
            $table->string('clave_lote', 64);
            $table->unsignedInteger('pasada');
            $table->unique(['clave_lote', 'pasada'], 'm03_backfill_legado_lote_pasada_uq');
            $table->json('conteos');
            $table->string('motor', 64);
            $table->timestamp('ejecutado_at')->useCurrent();
        });

        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            try {
                Schema::table('cargas_familiares', function (Blueprint $table) {
                    $table->dropUnique('cargas_familiares_socio_run_unique');
                });
            } catch (\Throwable) {
                // Ya sustituido o esquema sin restricción.
            }
            DB::statement(
                'CREATE UNIQUE INDEX IF NOT EXISTS cargas_familiares_canon_run_uq ON cargas_familiares (socio_id, run_normalizado) WHERE es_canonica = 1 AND run_normalizado IS NOT NULL'
            );
        }
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            DB::statement('DROP INDEX IF EXISTS cargas_familiares_canon_run_uq');
            Schema::table('cargas_familiares', function (Blueprint $table) {
                $table->unique(['socio_id', 'run'], 'cargas_familiares_socio_run_unique');
            });
        }

        Schema::dropIfExists('m03_backfill_legado_ledger');
        Schema::dropIfExists('m03_carga_duplicado_revision');
        Schema::dropIfExists('m03_enlaces_declaracion_carga');
        Schema::dropIfExists('m03_legado_evidencia_vigencia');
        Schema::table('carga_familiar_vigencias', function (Blueprint $table) {
            $table->dropColumn('estado_evidencia');
        });
        Schema::table('cargas_familiares', function (Blueprint $table) {
            $table->dropConstrainedForeignId('carga_canonica_id');
            $table->dropColumn(['run_normalizado', 'cobertura_historica', 'es_canonica']);
        });
    }
};