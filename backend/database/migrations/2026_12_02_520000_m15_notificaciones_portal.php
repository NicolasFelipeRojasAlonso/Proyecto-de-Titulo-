<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('m15_eventos_pendientes', function (Blueprint $table) {
            $table->id();
            $table->string('evento_id', 64)->unique();
            $table->string('productor', 16);
            $table->string('tipo_evento', 64);
            $table->unsignedSmallInteger('version_esquema')->default(1);
            $table->string('entidad_tipo', 64);
            $table->string('entidad_ref', 64);
            $table->string('correlacion_id', 64)->nullable();
            $table->timestampTz('ocurrido_at');
            $table->json('payload');
            $table->string('estado', 24)->default('PENDIENTE');
            $table->string('intento_id', 64)->nullable();
            $table->timestampTz('lease_hasta')->nullable();
            $table->timestampTz('consumido_at')->nullable();
            $table->timestamps();
            $table->index(['estado', 'lease_hasta']);
        });

        Schema::create('m15_notificaciones', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 32)->unique();
            $table->string('evento_id', 64);
            $table->foreignId('destinatario_id')->constrained('users');
            $table->string('contexto', 24)->default('socio');
            $table->string('codigo_evento', 64);
            $table->unsignedSmallInteger('plantilla_version')->default(1);
            $table->string('titulo', 160);
            $table->string('destino_ruta', 64);
            $table->string('destino_ref', 64);
            $table->timestampTz('creada_at');
            $table->timestampTz('leida_at')->nullable();
            $table->timestampTz('suprimida_at')->nullable();
            $table->unique(['evento_id', 'destinatario_id'], 'm15_notif_evento_dest_uq');
            $table->index(['destinatario_id', 'contexto', 'creada_at']);
            $table->index(['destinatario_id', 'leida_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('m15_notificaciones');
        Schema::dropIfExists('m15_eventos_pendientes');
    }
};