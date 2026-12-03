<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('m02_entrega_rrhh', function (Blueprint $table) {
            $table->id();
            $table->foreignId('socio_id')->constrained('socios')->cascadeOnDelete();
            $table->foreignId('intervalo_vigencia_id')->nullable();
            $table->string('clave_canonica', 160)->unique();
            $table->unsignedSmallInteger('vigencia_version')->default(1);
            $table->date('fecha_alta_efectiva');
            $table->string('estado', 24)->default('PENDIENTE');
            $table->string('canal', 48)->default('M02_RRHH_SYNTH');
            $table->string('idempotency_envio', 120)->nullable();
            $table->timestamp('enviado_at')->nullable();
            $table->timestamp('acuse_at')->nullable();
            $table->string('acuse_ref', 128)->nullable();
            $table->foreignId('actor_envio_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('actor_acuse_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('m02_entrega_rrhh');
    }
};