<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('m06_liquidaciones', function (Blueprint $table) {
            $table->unsignedBigInteger('evidencia_acuerdo_id')->nullable()->after('revision_confirmada_id');
            $table->unsignedInteger('importe_acreditado_clp')->default(0)->after('evidencia_acuerdo_id');
        });

        Schema::table('m06_liquidacion_partidas', function (Blueprint $table) {
            $table->foreignId('m09_entrega_id')->nullable()->after('congelada');
            $table->foreignId('m09_orden_id')->nullable()->after('m09_entrega_id');
            $table->timestamp('acreditado_at')->nullable()->after('m09_orden_id');
        });

        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            DB::statement('PRAGMA foreign_keys=OFF');
            $this->rebuildEntregasBeneficio();
            $this->rebuildOrdenesPago();
            DB::statement('PRAGMA foreign_keys=ON');
        } else {
            Schema::table('m09_entregas_beneficio', function (Blueprint $table) {
                $table->dropForeign(['beneficio_solicitud_id']);
                $table->dropUnique(['beneficio_solicitud_id']);
                $table->unsignedBigInteger('beneficio_solicitud_id')->nullable()->change();
                $table->foreign('beneficio_solicitud_id')->references('id')->on('beneficios_solicitudes')->restrictOnDelete();
                $table->foreignId('liquidacion_partida_id')->nullable()->unique()->constrained('m06_liquidacion_partidas')->nullOnDelete();
            });

            Schema::table('m09_ordenes_pago', function (Blueprint $table) {
                $table->dropForeign(['beneficio_solicitud_id']);
                $table->dropUnique(['beneficio_solicitud_id']);
                $table->unsignedBigInteger('beneficio_solicitud_id')->nullable()->change();
                $table->foreign('beneficio_solicitud_id')->references('id')->on('beneficios_solicitudes')->restrictOnDelete();
                $table->foreignId('liquidacion_partida_id')->nullable()->unique()->constrained('m06_liquidacion_partidas')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::table('m06_liquidaciones', function (Blueprint $table) {
            $table->dropColumn(['evidencia_acuerdo_id', 'importe_acreditado_clp']);
        });

        Schema::table('m06_liquidacion_partidas', function (Blueprint $table) {
            $table->dropColumn(['m09_entrega_id', 'm09_orden_id', 'acreditado_at']);
        });
    }

    private function rebuildEntregasBeneficio(): void
    {
        Schema::rename('m09_entregas_beneficio', 'm09_entregas_beneficio_old');
        Schema::create('m09_entregas_beneficio_new', function (Blueprint $table) {
            $table->id();
            $table->foreignId('beneficio_solicitud_id')->nullable()->constrained('beneficios_solicitudes')->restrictOnDelete();
            $table->foreignId('liquidacion_partida_id')->nullable()->unique('m09_entrega_partida_uq')->constrained('m06_liquidacion_partidas')->nullOnDelete();
            $table->foreignId('socio_id')->constrained('socios')->restrictOnDelete();
            $table->string('origen_modulo', 8)->default('M05');
            $table->string('origen_folio', 64);
            $table->unsignedInteger('importe_clp');
            $table->string('estado', 24)->default('PENDIENTE_M09');
            $table->string('idempotency_key', 128)->unique('m09_entrega_idem_uq');
            $table->json('payload')->nullable();
            $table->timestamp('creada_at')->useCurrent();
        });

        DB::statement('INSERT INTO m09_entregas_beneficio_new (id, beneficio_solicitud_id, liquidacion_partida_id, socio_id, origen_modulo, origen_folio, importe_clp, estado, idempotency_key, payload, creada_at)
            SELECT id, beneficio_solicitud_id, NULL, socio_id, origen_modulo, origen_folio, importe_clp, estado, idempotency_key, payload, creada_at FROM m09_entregas_beneficio_old');
        Schema::drop('m09_entregas_beneficio_old');
        Schema::rename('m09_entregas_beneficio_new', 'm09_entregas_beneficio');
    }

    private function rebuildOrdenesPago(): void
    {
        Schema::rename('m09_ordenes_pago', 'm09_ordenes_pago_old');
        Schema::create('m09_ordenes_pago_new', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entrega_beneficio_id')->unique('m09_orden_entrega_uq')->constrained('m09_entregas_beneficio')->restrictOnDelete();
            $table->foreignId('beneficio_solicitud_id')->nullable()->constrained('beneficios_solicitudes')->restrictOnDelete();
            $table->foreignId('liquidacion_partida_id')->nullable()->unique('m09_orden_partida_uq')->constrained('m06_liquidacion_partidas')->nullOnDelete();
            $table->foreignId('socio_id')->constrained('socios')->restrictOnDelete();
            $table->string('folio_origen', 64);
            $table->string('concepto', 120);
            $table->unsignedInteger('importe_clp');
            $table->unsignedInteger('revision')->default(1);
            $table->unsignedBigInteger('evidencia_acta_id')->nullable();
            $table->string('estado', 32);
            $table->uuid('cartola_movimiento_id')->nullable()->unique('m09_orden_cartola_uq');
            $table->foreignId('movimiento_financiero_id')->nullable()->unique('m09_orden_mov_uq')->constrained('movimientos_financieros')->nullOnDelete();
            $table->foreignId('cuenta_id')->nullable()->constrained('cuentas_caja')->nullOnDelete();
            $table->string('comprobante_ruta', 512)->nullable();
            $table->string('comprobante_nombre', 255)->nullable();
            $table->foreignId('visado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('visado_at')->nullable();
            $table->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('registrado_at')->nullable();
            $table->string('referencia_pago', 120)->nullable();
            $table->date('fecha_pago_efectiva')->nullable();
            $table->timestamps();
            $table->index(['estado', 'socio_id'], 'm09_orden_estado_socio_idx');
        });

        DB::statement('INSERT INTO m09_ordenes_pago_new (id, entrega_beneficio_id, beneficio_solicitud_id, liquidacion_partida_id, socio_id, folio_origen, concepto, importe_clp, revision, evidencia_acta_id, estado, cartola_movimiento_id, movimiento_financiero_id, cuenta_id, comprobante_ruta, comprobante_nombre, visado_por, visado_at, registrado_por, registrado_at, referencia_pago, fecha_pago_efectiva, created_at, updated_at)
            SELECT id, entrega_beneficio_id, beneficio_solicitud_id, NULL, socio_id, folio_origen, concepto, importe_clp, revision, evidencia_acta_id, estado, cartola_movimiento_id, movimiento_financiero_id, cuenta_id, comprobante_ruta, comprobante_nombre, visado_por, visado_at, registrado_por, registrado_at, referencia_pago, fecha_pago_efectiva, created_at, updated_at FROM m09_ordenes_pago_old');
        Schema::drop('m09_ordenes_pago_old');
        Schema::rename('m09_ordenes_pago_new', 'm09_ordenes_pago');
    }
};