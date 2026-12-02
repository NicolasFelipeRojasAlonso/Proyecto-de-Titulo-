<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('beneficios_solicitudes', function (Blueprint $table) {
            $table->string('clasificacion_operativa', 64)->nullable()->after('categoria_estudio');
            $table->string('evento_catastrofe', 64)->nullable()->after('clasificacion_operativa');
            $table->string('fuente_informe', 32)->nullable()->after('evento_catastrofe');
            $table->string('afectacion_acreditada', 128)->nullable()->after('fuente_informe');
            $table->foreignId('socio_causante_id')->nullable()->after('socio_id')->constrained('socios');
            $table->foreignId('solicitante_user_id')->nullable()->after('socio_causante_id')->constrained('users');
            $table->boolean('destinatario_pago_verificado')->default(false)->after('solicitante_user_id');
            $table->string('motivo_revision_destinatario', 255)->nullable()->after('destinatario_pago_verificado');
            $table->text('destinatario_pago_privado')->nullable()->after('motivo_revision_destinatario');
        });

        Schema::table('beneficios_solicitud_documentos', function (Blueprint $table) {
            $table->string('sensibilidad', 16)->default('ESTANDAR')->after('proposito');
        });

        Schema::create('m09_entrega_destinatario_privado', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entrega_id')->unique()->constrained('m09_entregas_beneficio')->cascadeOnDelete();
            $table->text('datos_cifrados');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('m09_entrega_destinatario_privado');
        Schema::table('beneficios_solicitud_documentos', function (Blueprint $table) {
            $table->dropColumn('sensibilidad');
        });
        Schema::table('beneficios_solicitudes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('socio_causante_id');
            $table->dropConstrainedForeignId('solicitante_user_id');
            $table->dropColumn([
                'clasificacion_operativa',
                'evento_catastrofe',
                'fuente_informe',
                'afectacion_acreditada',
                'destinatario_pago_verificado',
                'motivo_revision_destinatario',
                'destinatario_pago_privado',
            ]);
        });
    }
};