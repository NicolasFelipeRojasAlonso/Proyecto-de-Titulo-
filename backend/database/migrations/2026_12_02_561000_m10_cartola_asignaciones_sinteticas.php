<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('m10_cartola_asignaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('directivo_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('socio_id')->constrained('socios')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['directivo_user_id', 'socio_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('m10_cartola_asignaciones');
    }
};