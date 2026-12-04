<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('m04_salud_cupo_candados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('socio_id')->constrained('socios')->cascadeOnDelete();
            $table->unsignedSmallInteger('anio');
            $table->timestamps();
            $table->unique(['socio_id', 'anio']);
        });

        Schema::create('m04_salud_cupo_reservas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('socio_id')->constrained('socios')->cascadeOnDelete();
            $table->unsignedSmallInteger('anio');
            $table->foreignId('solicitud_id')->unique()->constrained('solicitudes')->cascadeOnDelete();
            $table->unsignedInteger('gasto_declarado_clp');
            $table->unsignedInteger('monto_reservado_clp');
            $table->string('estado', 20);
            $table->boolean('recorte_rn07')->default(false);
            $table->timestamp('reservado_at')->useCurrent();
            $table->timestamp('cerrado_at')->nullable();
            $table->timestamps();
            $table->index(['socio_id', 'anio', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('m04_salud_cupo_reservas');
        Schema::dropIfExists('m04_salud_cupo_candados');
    }
};