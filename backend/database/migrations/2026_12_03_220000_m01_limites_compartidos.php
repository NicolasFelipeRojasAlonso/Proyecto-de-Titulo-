<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('m01_limite_contadores', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 120)->unique();
            $table->unsignedInteger('ventana_segundos');
            $table->timestamp('ventana_inicio')->nullable();
            $table->unsignedInteger('conteo')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('m01_limite_contadores');
    }
};