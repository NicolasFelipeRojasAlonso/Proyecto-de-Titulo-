<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('m15_escalaciones_emitidas', function (Blueprint $table) {
            $table->id();
            $table->string('dedup_key', 64)->unique();
            $table->string('tipo_expediente', 16);
            $table->unsignedBigInteger('entidad_id');
            $table->timestampTz('ciclo_inicio_at');
            $table->string('nivel', 24);
            $table->foreignId('destinatario_id')->constrained('users');
            $table->unsignedBigInteger('politica_rf20_version')->nullable();
            $table->foreignId('notificacion_id')->nullable()->constrained('m15_notificaciones');
            $table->string('estado', 16)->default('EMITIDA');
            $table->timestampTz('emitida_at');
            $table->timestampTz('cancelada_at')->nullable();
            $table->timestamps();
            $table->index(['tipo_expediente', 'entidad_id', 'destinatario_id']);
        });

        Schema::create('m15_escalacion_tarea', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->string('estado', 16)->default('PENDIENTE');
            $table->string('intento_id', 64)->nullable();
            $table->timestampTz('lease_hasta')->nullable();
            $table->timestampTz('ultima_ejecucion_at')->nullable();
            $table->timestamps();
        });

        DB::table('m15_escalacion_tarea')->insert([
            'id' => 1,
            'estado' => 'PENDIENTE',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('m15_escalacion_tarea');
        Schema::dropIfExists('m15_escalaciones_emitidas');
    }
};