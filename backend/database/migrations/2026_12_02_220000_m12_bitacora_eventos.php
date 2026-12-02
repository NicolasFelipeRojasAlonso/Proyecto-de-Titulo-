<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('m12_bitacora_eventos', function (Blueprint $table) {
            $table->uuid('event_id')->primary();
            $table->string('productor', 16);
            $table->string('operacion_id', 64);
            $table->unsignedInteger('secuencia');
            $table->uuid('correlacion_id');
            $table->string('modulo', 8);
            $table->string('accion', 48);
            $table->string('tipo_entidad', 40)->nullable();
            $table->string('entidad_id', 64)->nullable();
            $table->string('resultado', 20)->default('CONFIRMADO');
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('version_esquema')->default(1);
            $table->json('cambio')->nullable();
            $table->timestamp('registrado_at')->useCurrent();
            $table->uuid('evento_m11_ref')->nullable();

            $table->unique(['productor', 'operacion_id', 'secuencia']);
            $table->index(['modulo', 'registrado_at']);
            $table->index('correlacion_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('m12_bitacora_eventos');
    }
};