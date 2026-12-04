<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('beneficios_solicitud_documentos', function (Blueprint $table) {
            $table->boolean('es_subsanacion')->default(false)->after('sensibilidad');
            $table->unsignedInteger('revision_expediente_adjunto')->nullable()->after('es_subsanacion');
        });
    }

    public function down(): void
    {
        Schema::table('beneficios_solicitud_documentos', function (Blueprint $table) {
            $table->dropColumn(['es_subsanacion', 'revision_expediente_adjunto']);
        });
    }
};