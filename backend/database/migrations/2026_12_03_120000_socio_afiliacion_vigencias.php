<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('socio_afiliacion_vigencias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('socio_id')->constrained('socios')->cascadeOnDelete();
            $table->date('desde');
            $table->date('hasta_exclusivo')->nullable();
            $table->string('fuente', 48)->default('M02_SYNTH');
            $table->timestamps();
            $table->index(['socio_id', 'desde']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('socio_afiliacion_vigencias');
    }
};