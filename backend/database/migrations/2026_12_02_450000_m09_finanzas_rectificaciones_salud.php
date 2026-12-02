<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('solicitudes', function (Blueprint $table) {
            $table->unsignedInteger('revision_expediente')->default(1)->after('estado');
        });

        Schema::table('pagos', function (Blueprint $table) {
            $table->unsignedInteger('revision_financiera')->default(1)->after('estado_recepcion');
        });

        Schema::create('finanzas_rectificaciones_reembolso', function (Blueprint $table) {
            $table->id();
            $table->foreignId('movimiento_financiero_id')->constrained('movimientos_financieros');
            $table->foreignId('contramovimiento_id')->unique()->constrained('movimientos_financieros');
            $table->foreignId('pago_id')->unique()->constrained('pagos');
            $table->foreignId('solicitud_id')->constrained('solicitudes');
            $table->string('causal', 40);
            $table->boolean('restituyo_cupo')->default(false);
            $table->foreignId('cupo_ajuste_id')->nullable()->constrained('cupo_movimientos')->nullOnDelete();
            $table->unsignedSmallInteger('anio_cupo_restituido')->nullable();
            $table->foreignId('documento_id')->constrained('solicitud_documentos');
            $table->string('motivo', 500);
            $table->date('fecha_efectiva');
            $table->foreignId('actor_id')->constrained('users');
            $table->timestamps();
        });

        Schema::create('finanzas_idempotencias', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 128);
            $table->foreignId('actor_id')->constrained('users');
            $table->string('accion', 60);
            $table->string('recurso_tipo', 60);
            $table->unsignedBigInteger('recurso_id');
            $table->unsignedSmallInteger('http_status');
            $table->json('resultado');
            $table->timestamps();
            $table->unique(['actor_id', 'accion', 'recurso_tipo', 'recurso_id', 'clave'], 'finanzas_idem_uniq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finanzas_idempotencias');
        Schema::dropIfExists('finanzas_rectificaciones_reembolso');
        Schema::table('pagos', function (Blueprint $table) {
            $table->dropColumn('revision_financiera');
        });
        Schema::table('solicitudes', function (Blueprint $table) {
            $table->dropColumn('revision_expediente');
        });
    }
};