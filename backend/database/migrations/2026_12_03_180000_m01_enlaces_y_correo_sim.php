<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('m01_enlaces_acceso', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('proposito', 20);
            $table->string('token_hash', 64);
            $table->unsignedInteger('enlace_version')->default(1);
            $table->unsignedInteger('auth_version_emision')->default(1);
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->string('motivo_codigo', 40)->nullable();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['user_id', 'proposito', 'revoked_at', 'consumed_at']);
            $table->unique(['token_hash']);
        });

        Schema::create('m01_recuperacion_pendiente', function (Blueprint $table) {
            $table->id();
            $table->string('email_normalizado', 191);
            $table->string('correlacion_id', 36);
            $table->string('estado', 20)->default('PENDIENTE');
            $table->timestamps();
            $table->index(['estado', 'created_at']);
        });

        Schema::create('m01_correo_sim', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('proposito', 20);
            $table->string('destinatario', 191);
            $table->string('ruta_portal', 120);
            $table->text('token_sello')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('m01_correo_sim');
        Schema::dropIfExists('m01_recuperacion_pendiente');
        Schema::dropIfExists('m01_enlaces_acceso');
    }
};