<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bases_aporte_periodo', function (Blueprint $table) {
            $table->id();
            $table->foreignId('periodo_aporte_id')->constrained('periodos_aporte')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('fuente_ref', 150);
            $table->unsignedBigInteger('documento_id');
            $table->string('estado', 24);
            $table->string('criterio_corte', 80)->nullable();
            $table->string('regla_version', 60)->nullable();
            $table->string('certificado_por_ref', 120)->nullable();
            $table->timestamp('certificado_at')->nullable();
            $table->foreignId('registrado_por')->constrained('users');
            $table->timestamps();

            $table->unique(['periodo_aporte_id', 'version']);
        });

        Schema::create('bases_aporte_socio', function (Blueprint $table) {
            $table->id();
            $table->foreignId('base_periodo_id')->constrained('bases_aporte_periodo')->cascadeOnDelete();
            $table->foreignId('socio_id')->constrained('socios');
            $table->string('vigencia_ref', 120)->nullable();
            $table->string('autorizacion_ref', 120)->nullable();
            $table->string('condicion', 24);
            $table->unsignedBigInteger('sueldo_base_clp')->nullable();
            $table->unsignedBigInteger('esperado_clp')->nullable();
            $table->decimal('tasa', 5, 4)->nullable();
            $table->string('causal_ref', 120)->nullable();
            $table->timestamps();

            $table->unique(['base_periodo_id', 'socio_id']);
        });

        Schema::table('conciliaciones_aporte', function (Blueprint $table) {
            $table->foreignId('base_periodo_id')
                ->nullable()
                ->after('importacion_descuento_id')
                ->constrained('bases_aporte_periodo');
        });
    }

    public function down(): void
    {
        Schema::table('conciliaciones_aporte', function (Blueprint $table) {
            $table->dropConstrainedForeignId('base_periodo_id');
        });
        Schema::dropIfExists('bases_aporte_socio');
        Schema::dropIfExists('bases_aporte_periodo');
    }
};