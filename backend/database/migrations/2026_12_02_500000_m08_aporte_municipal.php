<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('socios', function (Blueprint $table) {
            $table->date('fecha_cese')->nullable()->after('fecha_ingreso');
        });

        Schema::create('m02_vigencias_certificadas', function (Blueprint $table) {
            $table->foreignId('socio_id')->primary()->constrained('socios')->cascadeOnDelete();
            $table->boolean('certificado_historico')->default(false);
            $table->unsignedBigInteger('documento_evidencia_id')->nullable();
            $table->timestamps();
        });

        Schema::create('padrones_aporte', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('anio_presupuestario');
            $table->date('fecha_corte');
            $table->string('estado', 20)->default('BORRADOR');
            $table->unsignedInteger('version')->default(1);
            $table->string('fuente_tipo', 40)->nullable();
            $table->string('fuente_ref', 200)->nullable();
            $table->unsignedBigInteger('fuente_documento_id')->nullable();
            $table->unsignedBigInteger('fuente_certificada_demostracion_id')->nullable();
            $table->unsignedInteger('cantidad_socios')->default(0);
            $table->boolean('requiere_fuente_demostracion')->default(false);
            $table->boolean('evidencia_m02_completa')->default(false);
            $table->boolean('es_sintetico')->default(true);
            $table->foreignId('creado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('confirmado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('confirmado_at')->nullable();
            $table->timestamps();

            $table->unique('anio_presupuestario');
        });

        Schema::create('padron_aporte_socios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('padron_id')->constrained('padrones_aporte')->cascadeOnDelete();
            $table->foreignId('socio_id')->constrained('socios')->restrictOnDelete();
            $table->string('identificacion_historica', 200);
            $table->date('fecha_ingreso_ref');
            $table->date('fecha_cese_ref')->nullable();
            $table->timestamps();

            $table->unique(['padron_id', 'socio_id']);
        });

        Schema::create('aportes_municipales_calculos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('padron_id')->constrained('padrones_aporte')->restrictOnDelete();
            $table->unsignedSmallInteger('anio_presupuestario');
            $table->char('mes_referencia_utm', 7);
            $table->decimal('valor_utm_clp', 14, 2);
            $table->decimal('factor_utm', 5, 2)->default(4);
            $table->unsignedInteger('cantidad_socios');
            $table->decimal('total_utm', 14, 2);
            $table->decimal('monto_calculado_clp', 16, 2);
            $table->string('estado', 20)->default('CALCULADO');
            $table->boolean('es_simulacion')->default(true);
            $table->boolean('utm_sintetica')->default(true);
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['padron_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aportes_municipales_calculos');
        Schema::dropIfExists('padron_aporte_socios');
        Schema::dropIfExists('padrones_aporte');
        Schema::dropIfExists('m02_vigencias_certificadas');
        Schema::table('socios', function (Blueprint $table) {
            $table->dropColumn('fecha_cese');
        });
    }
};