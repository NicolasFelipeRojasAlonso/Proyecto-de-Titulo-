<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('m01_concurrencia_traza', function (Blueprint $table) {
            $table->id();
            $table->string('worker', 32);
            $table->string('fase', 48);
            $table->unsignedBigInteger('microtime_us');
            $table->timestamps();
            $table->index(['worker', 'microtime_us']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('m01_concurrencia_traza');
    }
};