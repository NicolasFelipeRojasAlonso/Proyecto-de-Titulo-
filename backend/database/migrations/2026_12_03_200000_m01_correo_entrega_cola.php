<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('m01_correo_sim', function (Blueprint $table) {
            $table->foreignId('enlace_acceso_id')->nullable()->after('user_id')->constrained('m01_enlaces_acceso')->nullOnDelete();
            $table->string('estado', 24)->default('PENDIENTE')->after('ruta_portal');
            $table->unsignedSmallInteger('intentos')->default(0)->after('estado');
            $table->string('proveedor_mensaje_id', 64)->nullable()->after('intentos');
            $table->string('ultimo_error', 255)->nullable()->after('proveedor_mensaje_id');
            $table->timestamp('cancelada_at')->nullable()->after('ultimo_error');
            $table->timestamp('enviada_at')->nullable()->after('cancelada_at');
            $table->timestamp('vence_at')->nullable()->after('enviada_at');
            $table->index(['estado', 'vence_at']);
        });
    }

    public function down(): void
    {
        Schema::table('m01_correo_sim', function (Blueprint $table) {
            $table->dropIndex(['estado', 'vence_at']);
            $table->dropConstrainedForeignId('enlace_acceso_id');
            $table->dropColumn([
                'estado',
                'intentos',
                'proveedor_mensaje_id',
                'ultimo_error',
                'cancelada_at',
                'enviada_at',
                'vence_at',
            ]);
        });
    }
};