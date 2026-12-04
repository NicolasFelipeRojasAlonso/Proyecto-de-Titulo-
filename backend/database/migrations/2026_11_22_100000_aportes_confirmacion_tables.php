<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('periodos_aporte', function (Blueprint $table) {
            $table->unsignedInteger('version_vigente')->default(0)->after('periodo');
        });

        Schema::table('importaciones_descuento', function (Blueprint $table) {
            $table->foreignId('confirmado_por')->nullable()->after('validada_at')->constrained('users');
            $table->timestamp('confirmado_at')->nullable()->after('confirmado_por');
        });

        Schema::create('descuentos_socio', function (Blueprint $table) {
            $table->id();
            $table->foreignId('importacion_descuento_id')->constrained('importaciones_descuento')->cascadeOnDelete();
            $table->foreignId('importacion_descuento_fila_id')->unique()->constrained('importacion_descuento_filas')->cascadeOnDelete();
            $table->foreignId('socio_id')->constrained('socios');
            $table->unsignedSmallInteger('codigo')->default(47);
            $table->unsignedInteger('monto_clp');
            $table->date('fecha_pago');
            $table->timestamps();

            $table->unique(['importacion_descuento_id', 'socio_id']);
        });

        Schema::create('conciliaciones_aporte', function (Blueprint $table) {
            $table->id();
            $table->foreignId('periodo_aporte_id')->constrained('periodos_aporte')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->unsignedInteger('version_anterior')->nullable();
            $table->foreignId('importacion_descuento_id')->constrained('importaciones_descuento');
            $table->string('estado', 24);
            $table->unsignedBigInteger('total_nomina_clp');
            $table->unsignedBigInteger('total_abono_clp')->default(0);
            $table->unsignedBigInteger('total_directos_clp')->default(0);
            $table->bigInteger('diferencia_global_clp')->nullable();
            $table->foreignId('creado_por')->constrained('users');
            $table->timestamps();

            $table->unique(['periodo_aporte_id', 'version']);
        });

        Schema::create('aporte_eventos', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 40);
            $table->foreignId('periodo_aporte_id')->nullable()->constrained('periodos_aporte')->nullOnDelete();
            $table->foreignId('importacion_descuento_id')->nullable()->constrained('importaciones_descuento')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('detalle')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('aporte_idempotencia', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 128);
            $table->foreignId('actor_id')->constrained('users');
            $table->string('accion', 40);
            $table->string('recurso_tipo', 40);
            $table->unsignedBigInteger('recurso_id');
            $table->unsignedSmallInteger('http_status');
            $table->json('resultado');
            $table->timestamps();

            $table->unique(['actor_id', 'accion', 'recurso_tipo', 'recurso_id', 'clave']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aporte_idempotencia');
        Schema::dropIfExists('aporte_eventos');
        Schema::dropIfExists('conciliaciones_aporte');
        Schema::dropIfExists('descuentos_socio');
        Schema::table('importaciones_descuento', function (Blueprint $table) {
            $table->dropConstrainedForeignId('confirmado_por');
            $table->dropColumn('confirmado_at');
        });
        Schema::table('periodos_aporte', function (Blueprint $table) {
            $table->dropColumn('version_vigente');
        });
    }
};