<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('abonos_aporte', function (Blueprint $table) {
            $table->unique('corrige_id');
        });
    }

    public function down(): void
    {
        Schema::table('abonos_aporte', function (Blueprint $table) {
            $table->dropUnique(['corrige_id']);
        });
    }
};