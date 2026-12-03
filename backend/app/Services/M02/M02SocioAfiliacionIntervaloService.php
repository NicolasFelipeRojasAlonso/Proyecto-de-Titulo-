<?php

namespace App\Services\M02;

use App\Exceptions\M11ConflictoException;
use App\Models\Socio;
use Carbon\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Intervalos de vigencia de afiliación (sintético local · SOC-04).
 */
final class M02SocioAfiliacionIntervaloService
{
    public function cerrarIntervalosAbiertos(Socio $socio, string $hastaExclusivo): int
    {
        if (! Config::get('bienestar.m02.pv_intervalos_afiliacion_sintetico', true)) {
            throw new HttpException(503, 'Registro de intervalos M02 sintético no habilitado.');
        }

        $hasta = Carbon::parse($hastaExclusivo)->startOfDay();

        return DB::table('socio_afiliacion_vigencias')
            ->where('socio_id', $socio->id)
            ->whereNull('hasta_exclusivo')
            ->where('desde', '<', $hasta->toDateString())
            ->update([
                'hasta_exclusivo' => $hasta->toDateString(),
                'updated_at' => now(),
            ]);
    }

    public function registrarIntervalo(
        Socio $socio,
        string $desde,
        ?string $hastaExclusivo,
        string $fuente = 'M02_SYNTH',
        int $version = 1,
        ?string $resolucionRef = null,
    ): int {
        if (! Config::get('bienestar.m02.pv_intervalos_afiliacion_sintetico', true)) {
            throw new HttpException(503, 'Registro de intervalos M02 sintético no habilitado.');
        }

        $a0 = Carbon::parse($desde)->startOfDay();
        $a1 = $hastaExclusivo !== null && $hastaExclusivo !== ''
            ? Carbon::parse($hastaExclusivo)->startOfDay()
            : null;

        if ($a1 !== null && $a1->lte($a0)) {
            throw new HttpException(422, 'hasta_exclusivo debe ser posterior a desde.');
        }

        $existentes = DB::table('socio_afiliacion_vigencias')
            ->where('socio_id', $socio->id)
            ->get(['desde', 'hasta_exclusivo']);

        foreach ($existentes as $row) {
            $b0 = Carbon::parse($row->desde)->startOfDay();
            $b1 = $row->hasta_exclusivo
                ? Carbon::parse($row->hasta_exclusivo)->startOfDay()
                : null;
            if ($this->intervalosSolapan($a0, $a1, $b0, $b1)) {
                throw new M11ConflictoException(
                    'VIGENCIA_INTERVALO_SOLAPADO',
                    'El intervalo de afiliación solapa con otro registro del mismo socio.',
                );
            }
        }

        return (int) DB::table('socio_afiliacion_vigencias')->insertGetId([
            'socio_id' => $socio->id,
            'desde' => $a0->toDateString(),
            'hasta_exclusivo' => $a1?->toDateString(),
            'fuente' => substr($fuente, 0, 48),
            'version' => max(1, $version),
            'resolucion_ref' => $resolucionRef !== null && $resolucionRef !== ''
                ? substr($resolucionRef, 0, 128)
                : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function intervalosSolapan(
        Carbon $a0,
        ?Carbon $a1,
        Carbon $b0,
        ?Carbon $b1,
    ): bool {
        $aFin = $a1?->timestamp ?? PHP_INT_MAX;
        $bFin = $b1?->timestamp ?? PHP_INT_MAX;

        return $a0->timestamp < $bFin && $b0->timestamp < $aFin;
    }
}