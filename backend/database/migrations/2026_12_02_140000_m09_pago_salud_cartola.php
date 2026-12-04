<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cupo_movimientos', function (Blueprint $table) {
            $table->unsignedInteger('saldo_resultante')->nullable()->change();
        });

        Schema::table('pagos', function (Blueprint $table) {
            $table->uuid('cartola_movimiento_id')->nullable()->unique()->after('id');
            $table->foreignId('movimiento_financiero_id')->nullable()->unique()->constrained('movimientos_financieros')->nullOnDelete();
            $table->string('estado_recepcion', 24)->nullable()->after('monto');
            $table->foreignId('colilla_documento_id')->nullable()->constrained('solicitud_documentos')->nullOnDelete();
        });

        foreach (DB::table('pagos')->whereNull('cartola_movimiento_id')->pluck('id') as $pagoId) {
            DB::table('pagos')->where('id', $pagoId)->update([
                'cartola_movimiento_id' => (string) Str::uuid(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('pagos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('colilla_documento_id');
            $table->dropColumn('estado_recepcion');
            $table->dropConstrainedForeignId('movimiento_financiero_id');
            $table->dropColumn('cartola_movimiento_id');
        });

        Schema::table('cupo_movimientos', function (Blueprint $table) {
            $table->unsignedInteger('saldo_resultante')->nullable(false)->change();
        });
    }
};