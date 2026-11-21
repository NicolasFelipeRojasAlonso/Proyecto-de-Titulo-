<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('rol', 20)->default('socio')->after('email');
        });

        Schema::create('socios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('run', 20);
            $table->date('fecha_ingreso');
            $table->string('unidad')->nullable();
            $table->string('prevision', 20)->nullable();
            $table->timestamps();
        });

        Schema::create('solicitudes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('socio_id')->constrained('socios')->cascadeOnDelete();
            $table->string('folio', 12)->unique();
            $table->string('tipo_prestacion', 40);
            $table->date('fecha_prestacion');
            $table->unsignedInteger('monto_solicitado');
            $table->unsignedInteger('monto_aprobado')->nullable();
            $table->string('prevision', 20);
            $table->string('estado', 30)->default('pendiente');
            $table->text('ultima_observacion')->nullable();
            $table->timestamps();

            $table->index(['estado', 'created_at']);
        });

        Schema::create('solicitud_documentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('solicitud_id')->constrained('solicitudes')->cascadeOnDelete();
            $table->string('tipo_requisito', 80);
            $table->string('nombre_original');
            $table->string('mime', 120);
            $table->unsignedBigInteger('tamano_bytes');
            $table->string('ruta_interna');
            $table->timestamps();
        });

        Schema::create('solicitud_historial', function (Blueprint $table) {
            $table->id();
            $table->foreignId('solicitud_id')->constrained('solicitudes')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('accion', 40);
            $table->text('detalle')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('pagos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('solicitud_id')->unique()->constrained('solicitudes')->cascadeOnDelete();
            $table->foreignId('registrado_por')->constrained('users');
            $table->string('medio', 20);
            $table->string('referencia', 80);
            $table->date('fecha_pago');
            $table->unsignedInteger('monto');
            $table->timestamps();
        });

        Schema::create('cupo_movimientos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('socio_id')->constrained('socios')->cascadeOnDelete();
            $table->unsignedSmallInteger('anio');
            $table->string('concepto', 120);
            $table->string('medio', 30)->nullable();
            $table->string('referencia', 80)->nullable();
            $table->unsignedInteger('monto');
            $table->unsignedInteger('saldo_resultante');
            $table->foreignId('solicitud_id')->nullable()->constrained('solicitudes')->nullOnDelete();
            $table->foreignId('pago_id')->nullable()->constrained('pagos')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['socio_id', 'anio']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cupo_movimientos');
        Schema::dropIfExists('pagos');
        Schema::dropIfExists('solicitud_historial');
        Schema::dropIfExists('solicitud_documentos');
        Schema::dropIfExists('solicitudes');
        Schema::dropIfExists('socios');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('rol');
        });
    }
};