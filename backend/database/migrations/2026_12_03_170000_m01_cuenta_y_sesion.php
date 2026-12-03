<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('m01_estado_cuenta', 20)->default('activa')->after('rol');
            $table->unsignedInteger('m01_auth_version')->default(1)->after('m01_estado_cuenta');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['m01_estado_cuenta', 'm01_auth_version']);
        });
    }
};