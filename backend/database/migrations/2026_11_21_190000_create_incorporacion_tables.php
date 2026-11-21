<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('solicitudes_incorporacion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('folio', 12)->unique();
            $table->string('nombre');
            $table->string('run', 20);
            $table->string('grado', 80);
            $table->string('calidad_contractual', 20);
            $table->boolean('acepta_descuento_4');
            $table->string('estado', 20)->default('pendiente');
            $table->text('observacion_resolucion')->nullable();
            $table->foreignId('resuelto_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resuelto_at')->nullable();
            $table->timestamps();

            $table->index(['estado', 'created_at']);
            $table->index('run');
        });

        Schema::create('incorporacion_cargas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('solicitud_incorporacion_id')->constrained('solicitudes_incorporacion')->cascadeOnDelete();
            $table->string('nombre');
            $table->string('run', 20);
            $table->timestamps();
        });

        Schema::create('incorporacion_historial', function (Blueprint $table) {
            $table->id();
            $table->foreignId('solicitud_incorporacion_id')->constrained('solicitudes_incorporacion')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('accion', 40);
            $table->text('detalle')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('cargas_familiares', function (Blueprint $table) {
            $table->id();
            $table->foreignId('socio_id')->constrained('socios')->cascadeOnDelete();
            $table->string('nombre');
            $table->string('run', 20);
            $table->string('estado', 20)->default('vigente');
            $table->timestamps();
        });

        Schema::table('socios', function (Blueprint $table) {
            $table->string('grado', 80)->nullable()->after('run');
            $table->string('calidad_contractual', 20)->nullable()->after('grado');
            $table->date('fecha_habilitacion_beneficios')->nullable()->after('fecha_ingreso');
        });
    }

    public function down(): void
    {
        Schema::table('socios', function (Blueprint $table) {
            $table->dropColumn(['grado', 'calidad_contractual', 'fecha_habilitacion_beneficios']);
        });
        Schema::dropIfExists('cargas_familiares');
        Schema::dropIfExists('incorporacion_historial');
        Schema::dropIfExists('incorporacion_cargas');
        Schema::dropIfExists('solicitudes_incorporacion');
    }
};