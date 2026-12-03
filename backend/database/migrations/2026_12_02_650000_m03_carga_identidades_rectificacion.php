<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('carga_identidades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('carga_id')->constrained('cargas_familiares')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('nombre', 120);
            $table->string('run_normalizado', 20);
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('causal', 255);
            $table->string('acto_ref', 128);
            $table->text('evidencia_privada')->nullable();
            $table->timestamps();
            $table->unique(['carga_id', 'version'], 'carga_identidades_carga_version_uq');
        });

        Schema::create('m03_concurrencia_traza', function (Blueprint $table) {
            $table->id();
            $table->string('worker', 32);
            $table->string('fase', 48);
            $table->string('idempotency_key', 120)->nullable();
            $table->unsignedBigInteger('microtime_us');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('m03_concurrencia_traza');
        Schema::dropIfExists('carga_identidades');
    }
};