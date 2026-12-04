<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('m11_eventos_auditoria', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 48);
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('cupo_numero')->nullable();
            $table->unsignedBigInteger('ocupacion_id')->nullable();
            $table->unsignedInteger('version_control')->nullable();
            $table->json('detalle')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('m11_mutacion_idempotencia', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 128);
            $table->foreignId('actor_id')->constrained('users')->cascadeOnDelete();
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
        Schema::dropIfExists('m11_mutacion_idempotencia');
        Schema::dropIfExists('m11_eventos_auditoria');
    }
};