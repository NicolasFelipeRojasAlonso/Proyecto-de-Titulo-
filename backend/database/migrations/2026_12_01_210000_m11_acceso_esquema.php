<?php

use Database\Seeders\M11CatalogoSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 60)->unique();
            $table->string('nombre', 120);
            $table->string('descripcion', 500)->nullable();
            $table->string('tipo', 20);
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        Schema::create('permisos', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 80)->unique();
            $table->string('nombre', 160);
            $table->string('descripcion', 500)->nullable();
            $table->string('contexto', 24);
            $table->boolean('reservado')->default(false);
            $table->boolean('delegable')->default(false);
            $table->json('alcances_admisibles')->nullable();
            $table->timestamps();
        });

        Schema::create('politicas_acceso', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('version')->unique();
            $table->string('estado', 20);
            $table->unsignedBigInteger('evidencia_id')->nullable();
            $table->string('motivo', 500)->nullable();
            $table->foreignId('creado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('publicado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('publicado_at')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
        });

        Schema::create('acceso_control', function (Blueprint $table) {
            $table->unsignedSmallInteger('id')->primary();
            $table->foreignId('politica_vigente_id')->nullable()->constrained('politicas_acceso')->nullOnDelete();
            $table->unsignedInteger('version')->default(0);
            $table->timestamps();
        });

        Schema::create('cupos_directivos', function (Blueprint $table) {
            $table->unsignedSmallInteger('numero')->primary();
            $table->unsignedBigInteger('ocupacion_vigente_id')->nullable()->unique();
            $table->foreignId('usuario_vigente_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique('usuario_vigente_id');
        });

        Schema::create('ocupaciones_directivas', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('cupo_numero');
            $table->foreignId('usuario_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('desde_at');
            $table->timestamp('hasta_at')->nullable();
            $table->string('estado', 20);
            $table->foreignId('creado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('creado_at')->useCurrent();
            $table->unsignedBigInteger('evidencia_id')->nullable();
            $table->string('motivo', 500)->nullable();
            $table->timestamp('cerrado_at')->nullable();
            $table->foreignId('cerrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->string('motivo_cierre', 500)->nullable();

            $table->foreign('cupo_numero')->references('numero')->on('cupos_directivos')->cascadeOnDelete();
            $table->index(['cupo_numero', 'desde_at']);
            $table->index(['usuario_id', 'desde_at']);
        });

        Schema::table('cupos_directivos', function (Blueprint $table) {
            $table->foreign('ocupacion_vigente_id')->references('id')->on('ocupaciones_directivas')->nullOnDelete();
        });

        Schema::create('usuario_rol', function (Blueprint $table) {
            $table->foreignId('ocupacion_id')->constrained('ocupaciones_directivas')->cascadeOnDelete();
            $table->foreignId('rol_id')->constrained('roles')->cascadeOnDelete();
            $table->primary(['ocupacion_id', 'rol_id']);
            $table->foreignId('asignado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('asignado_at')->useCurrent();
            $table->timestamp('revocado_at')->nullable();
        });

        Schema::create('politica_cupo_rol', function (Blueprint $table) {
            $table->foreignId('politica_id')->constrained('politicas_acceso')->cascadeOnDelete();
            $table->unsignedSmallInteger('numero_cupo');
            $table->foreignId('rol_id')->constrained('roles')->cascadeOnDelete();
            $table->primary(['politica_id', 'numero_cupo', 'rol_id']);
            $table->foreign('numero_cupo')->references('numero')->on('cupos_directivos')->cascadeOnDelete();
        });

        Schema::create('rol_permiso', function (Blueprint $table) {
            $table->foreignId('politica_id')->constrained('politicas_acceso')->cascadeOnDelete();
            $table->foreignId('rol_id')->constrained('roles')->cascadeOnDelete();
            $table->foreignId('permiso_id')->constrained('permisos')->cascadeOnDelete();
            $table->string('alcance', 24);
            $table->primary(['politica_id', 'rol_id', 'permiso_id']);
        });

        Schema::create('politica_delegable', function (Blueprint $table) {
            $table->foreignId('politica_id')->constrained('politicas_acceso')->cascadeOnDelete();
            $table->unsignedSmallInteger('numero_cupo');
            $table->foreignId('permiso_id')->constrained('permisos')->cascadeOnDelete();
            $table->string('alcance_maximo', 24);
            $table->primary(['politica_id', 'numero_cupo', 'permiso_id']);
            $table->foreign('numero_cupo')->references('numero')->on('cupos_directivos')->cascadeOnDelete();
        });

        Schema::create('delegaciones_permiso', function (Blueprint $table) {
            $table->id();
            $table->foreignId('politica_id')->constrained('politicas_acceso')->cascadeOnDelete();
            $table->foreignId('ocupacion_otorgante_id')->constrained('ocupaciones_directivas')->cascadeOnDelete();
            $table->foreignId('ocupacion_destino_id')->constrained('ocupaciones_directivas')->cascadeOnDelete();
            $table->foreignId('permiso_id')->constrained('permisos')->cascadeOnDelete();
            $table->string('alcance', 24);
            $table->timestamp('desde_at');
            $table->timestamp('hasta_at')->nullable();
            $table->string('motivo', 500)->nullable();
            $table->unsignedBigInteger('evidencia_id')->nullable();
            $table->timestamp('creado_at')->useCurrent();
            $table->timestamp('revocado_at')->nullable();
            $table->foreignId('revocado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->string('motivo_revocacion', 500)->nullable();
        });

        DB::table('acceso_control')->insert([
            'id' => 1,
            'politica_vigente_id' => null,
            'version' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $cupos = [];
        for ($n = 1; $n <= 7; $n++) {
            $cupos[] = [
                'numero' => $n,
                'ocupacion_vigente_id' => null,
                'usuario_vigente_id' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }
        DB::table('cupos_directivos')->insert($cupos);

        (new M11CatalogoSeeder)->run();
    }

    public function down(): void
    {
        Schema::dropIfExists('delegaciones_permiso');
        Schema::dropIfExists('politica_delegable');
        Schema::dropIfExists('rol_permiso');
        Schema::dropIfExists('politica_cupo_rol');
        Schema::dropIfExists('usuario_rol');
        Schema::table('cupos_directivos', function (Blueprint $table) {
            $table->dropForeign(['ocupacion_vigente_id']);
        });
        Schema::dropIfExists('ocupaciones_directivas');
        Schema::dropIfExists('cupos_directivos');
        Schema::dropIfExists('acceso_control');
        Schema::dropIfExists('politicas_acceso');
        Schema::dropIfExists('permisos');
        Schema::dropIfExists('roles');
    }
};