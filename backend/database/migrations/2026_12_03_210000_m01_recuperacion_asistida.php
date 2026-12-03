<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('m01_recuperacion_asistida_casos', function (Blueprint $table) {
            $table->id();
            $table->string('folio', 32)->unique();
            $table->foreignId('titular_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('actor_apertura_id')->constrained('users')->cascadeOnDelete();
            $table->string('estado', 20)->default('ABIERTO');
            $table->text('motivo');
            $table->unsignedBigInteger('evidencia_id');
            $table->unsignedInteger('version_control');
            $table->string('contacto_email_normalizado', 191)->nullable();
            $table->foreignId('actor_resolucion_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resuelto_at')->nullable();
            $table->timestamps();
            $table->index(['titular_user_id', 'estado']);
        });

        Schema::table('m01_enlaces_acceso', function (Blueprint $table) {
            $table->string('contacto_destino', 191)->nullable()->after('motivo_codigo');
            $table->foreignId('recuperacion_asistida_caso_id')
                ->nullable()
                ->after('contacto_destino')
                ->constrained('m01_recuperacion_asistida_casos')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('m01_enlaces_acceso', function (Blueprint $table) {
            $table->dropConstrainedForeignId('recuperacion_asistida_caso_id');
            $table->dropColumn('contacto_destino');
        });
        Schema::dropIfExists('m01_recuperacion_asistida_casos');
    }
};