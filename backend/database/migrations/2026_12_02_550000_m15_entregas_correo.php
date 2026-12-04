<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('m15_entregas_correo', function (Blueprint $table) {
            $table->id();
            $table->foreignId('notificacion_id')->constrained('m15_notificaciones')->cascadeOnDelete();
            $table->foreignId('destinatario_id')->constrained('users')->cascadeOnDelete();
            $table->string('canal', 16)->default('CORREO');
            $table->string('estado', 24)->default('PENDIENTE');
            $table->unsignedSmallInteger('intentos')->default(0);
            $table->string('proveedor_mensaje_id', 64)->nullable();
            $table->string('ultimo_error', 255)->nullable();
            $table->timestampTz('cancelada_at')->nullable();
            $table->timestampTz('enviada_at')->nullable();
            $table->timestamps();
            $table->unique(['notificacion_id', 'destinatario_id', 'canal'], 'm15_entrega_corr_uq');
            $table->index(['estado', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('m15_entregas_correo');
    }
};