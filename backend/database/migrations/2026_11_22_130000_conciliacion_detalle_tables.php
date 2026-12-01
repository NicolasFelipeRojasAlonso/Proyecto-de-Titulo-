<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conciliaciones_aporte', function (Blueprint $table) {
            $table->char('huella', 64)->nullable()->after('diferencia_global_clp');
            $table->timestamp('revisado_at')->nullable()->after('updated_at');
        });

        Schema::create('conciliacion_detalle_socio', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conciliacion_aporte_id')->constrained('conciliaciones_aporte')->cascadeOnDelete();
            $table->foreignId('socio_id')->constrained('socios');
            $table->foreignId('base_socio_id')->nullable()->constrained('bases_aporte_socio')->nullOnDelete();
            $table->foreignId('descuento_id')->nullable()->constrained('descuentos_socio')->nullOnDelete();
            $table->bigInteger('esperado_clp')->nullable();
            $table->unsignedBigInteger('retenido_clp')->default(0);
            $table->unsignedBigInteger('pago_directo_neto_clp')->default(0);
            $table->bigInteger('brecha_clp')->nullable();
            $table->string('estado', 32);
            $table->json('causas')->nullable();
            $table->timestamps();

            $table->unique(['conciliacion_aporte_id', 'socio_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conciliacion_detalle_socio');
        Schema::table('conciliaciones_aporte', function (Blueprint $table) {
            $table->dropColumn(['huella', 'revisado_at']);
        });
    }
};