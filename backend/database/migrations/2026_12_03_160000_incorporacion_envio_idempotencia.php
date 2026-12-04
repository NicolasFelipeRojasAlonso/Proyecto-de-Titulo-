<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('incorporacion_envio_idempotencia', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('clave', 120);
            $table->foreignId('solicitud_incorporacion_id')->constrained('solicitudes_incorporacion')->cascadeOnDelete();
            $table->string('payload_hash', 64);
            $table->timestamps();

            $table->unique(['user_id', 'clave']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('incorporacion_envio_idempotencia');
    }
};