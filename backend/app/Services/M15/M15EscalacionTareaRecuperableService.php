<?php

namespace App\Services\M15;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class M15EscalacionTareaRecuperableService
{
    private const ESTADO_PENDIENTE = 'PENDIENTE';

    private const ESTADO_PROCESANDO = 'PROCESANDO';

    public function __construct(
        private readonly M15EscalacionAntiguedadService $escalaciones,
    ) {}

    /**
     * @return array{procesado: bool, emitidas: int}
     */
    public function ejecutarConLease(): array
    {
        $puede = DB::transaction(function () {
            $tarea = DB::table('m15_escalacion_tarea')->where('id', 1)->lockForUpdate()->first();
            if ($tarea === null) {
                return false;
            }
            $ahora = now('UTC');
            if ($tarea->estado === self::ESTADO_PROCESANDO
                && $tarea->lease_hasta !== null
                && $ahora->lt($tarea->lease_hasta)) {
                return false;
            }
            DB::table('m15_escalacion_tarea')->where('id', 1)->update([
                'estado' => self::ESTADO_PROCESANDO,
                'intento_id' => (string) Str::uuid(),
                'lease_hasta' => $ahora->copy()->addMinutes(10),
                'updated_at' => $ahora,
            ]);

            return true;
        });

        if (! $puede) {
            return ['procesado' => false, 'emitidas' => 0];
        }

        $emitidas = $this->escalaciones->ejecutarCicloEvaluacion();

        DB::table('m15_escalacion_tarea')->where('id', 1)->update([
            'estado' => self::ESTADO_PENDIENTE,
            'lease_hasta' => null,
            'ultima_ejecucion_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        return ['procesado' => true, 'emitidas' => $emitidas];
    }
}