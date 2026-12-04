<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('comprobantes_financieros_privados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('periodo_aporte_id')->constrained('periodos_aporte')->cascadeOnDelete();
            $table->string('tipo_comprobante', 40);
            $table->string('ruta_interna', 255);
            $table->string('nombre_original', 180);
            $table->string('mime', 120);
            $table->string('extension', 12);
            $table->char('sha256', 64);
            $table->unsignedInteger('tamanio_bytes');
            $table->foreignId('subido_por')->constrained('users')->cascadeOnDelete();
            $table->timestamp('consumido_at')->nullable();
            $table->string('consumido_en', 40)->nullable();
            $table->unsignedBigInteger('consumido_referencia_id')->nullable();
            $table->timestamps();

            $table->index(['periodo_aporte_id', 'tipo_comprobante']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comprobantes_financieros_privados');
    }
};