<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('beneficios_solicitudes', function (Blueprint $table) {
            $table->foreignId('revisor_id')->nullable()->after('idempotency_envio')->constrained('users')->nullOnDelete();
            $table->timestamp('en_revision_at')->nullable()->after('revisor_id');
            $table->string('mensaje_socio', 1000)->nullable()->after('en_revision_at');
            $table->text('nota_interna')->nullable()->after('mensaje_socio');
            $table->unsignedBigInteger('evidencia_acta_id')->nullable()->after('nota_interna');
            $table->timestamp('decision_at')->nullable()->after('evidencia_acta_id');
            $table->string('decision', 24)->nullable()->after('decision_at');
        });

        Schema::create('beneficios_solicitud_historial', function (Blueprint $table) {
            $table->id();
            $table->foreignId('solicitud_id')->constrained('beneficios_solicitudes')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('accion', 40);
            $table->text('detalle_interno')->nullable();
            $table->string('mensaje_socio', 1000)->nullable();
            $table->unsignedInteger('revision_expediente')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('m09_entregas_beneficio', function (Blueprint $table) {
            $table->id();
            $table->foreignId('beneficio_solicitud_id')->unique()->constrained('beneficios_solicitudes')->restrictOnDelete();
            $table->foreignId('socio_id')->constrained('socios')->restrictOnDelete();
            $table->string('origen_modulo', 8)->default('M05');
            $table->string('origen_folio', 64);
            $table->unsignedInteger('importe_clp');
            $table->string('estado', 24)->default('PENDIENTE_M09');
            $table->string('idempotency_key', 128)->unique();
            $table->json('payload')->nullable();
            $table->timestamp('creada_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('m09_entregas_beneficio');
        Schema::dropIfExists('beneficios_solicitud_historial');
        Schema::table('beneficios_solicitudes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('revisor_id');
            $table->dropColumn(['en_revision_at', 'mensaje_socio', 'nota_interna', 'evidencia_acta_id', 'decision_at', 'decision']);
        });
    }
};