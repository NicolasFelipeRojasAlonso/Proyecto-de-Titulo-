<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('socio_afiliacion_vigencias', function (Blueprint $table) {
            $table->unsignedSmallInteger('version')->default(1)->after('fuente');
            $table->string('resolucion_ref', 128)->nullable()->after('version');
        });

        Schema::create('m02_reingreso_idempotencia', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 120)->unique();
            $table->foreignId('socio_id')->constrained('socios')->cascadeOnDelete();
            $table->foreignId('intervalo_id')->nullable();
            $table->json('resultado');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('m02_reingreso_idempotencia');
        Schema::table('socio_afiliacion_vigencias', function (Blueprint $table) {
            $table->dropColumn(['version', 'resolucion_ref']);
        });
    }
};