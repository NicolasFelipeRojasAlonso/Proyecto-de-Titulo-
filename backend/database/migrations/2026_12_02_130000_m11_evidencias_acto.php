<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('m11_evidencias_acto', function (Blueprint $table) {
            $table->unsignedBigInteger('id')->primary();
            $table->string('tipo_acto', 40);
            $table->string('estado', 20);
            $table->foreignId('usuario_sucesor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('referencia', 255)->nullable();
            $table->timestamp('registrado_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('m11_evidencias_acto');
    }
};