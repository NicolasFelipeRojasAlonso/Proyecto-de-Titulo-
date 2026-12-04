<?php

namespace App\Services\M02;

use App\Models\Socio;
use App\Services\Reembolso\ReglasReembolso;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;

/**
 * Vigencia de afiliación y carencia al corte (M02 RF-05 · pp. 8–9 impresas).
 */
final class M02ConsultaAfiliacionService
{
    /**
     * @return array{
     *   acreditada: bool,
     *   codigo: string,
     *   mensaje: string,
     *   fecha_referencia: string,
     *   fuente: string,
     *   hechos: array<string, mixed>
     * }
     */
    public function vigenciaEnFecha(Socio $socio, string $fechaReferencia): array
    {
        if (! Config::get('bienestar.m02.pv_vigencia_afiliacion_sintetica', true)) {
            return [
                'acreditada' => false,
                'codigo' => 'M02_PRODUCTIVO_PENDIENTE',
                'mensaje' => 'Consulta de vigencia histórica M02 pendiente de aprobación municipal.',
                'fecha_referencia' => $fechaReferencia,
                'fuente' => 'M02_PENDIENTE',
                'hechos' => ['socio_id' => (int) $socio->id],
            ];
        }

        $fecha = Carbon::parse($fechaReferencia)->startOfDay();

        $intervalos = DB::table('socio_afiliacion_vigencias')
            ->where('socio_id', $socio->id)
            ->orderBy('desde')
            ->get(['id', 'desde', 'hasta_exclusivo', 'version', 'resolucion_ref', 'fuente']);
        if ($intervalos->isNotEmpty()) {
            return $this->vigenciaPorIntervalos($socio, $fecha, $intervalos);
        }

        $ingreso = Carbon::parse($socio->fecha_ingreso->toDateString())->startOfDay();
        $cese = $socio->fecha_cese
            ? Carbon::parse($socio->fecha_cese->toDateString())->startOfDay()
            : null;

        $habilitacion = $socio->fecha_habilitacion_beneficios
            ?? ReglasReembolso::fechaHabilitacionBeneficios($socio->fecha_ingreso);

        $hechos = [
            'socio_id' => (int) $socio->id,
            'fecha_referencia' => $fecha->toDateString(),
            'fecha_ingreso' => $ingreso->toDateString(),
            'fecha_cese' => $cese?->toDateString(),
            'fecha_habilitacion_beneficios' => $habilitacion->toDateString(),
            'fuente' => 'M02_AFILIACION_SYNTH',
        ];

        if ($ingreso->gt($fecha)) {
            return [
                'acreditada' => false,
                'codigo' => 'FUERA_VIGENCIA',
                'mensaje' => 'El afiliado no estaba incorporado a la fecha de referencia.',
                'fecha_referencia' => $fecha->toDateString(),
                'fuente' => 'M02_AFILIACION_SYNTH',
                'hechos' => $hechos,
            ];
        }

        if ($cese !== null && $cese->lte($fecha)) {
            return [
                'acreditada' => false,
                'codigo' => 'CESE_ANTERIOR',
                'mensaje' => 'El afiliado tenía cese registrado a la fecha de referencia (intervalo [desde, hasta_exclusivo)).',
                'fecha_referencia' => $fecha->toDateString(),
                'fuente' => 'M02_AFILIACION_SYNTH',
                'hechos' => $hechos,
            ];
        }

        $hechos['carencia_cumplida'] = ReglasReembolso::cumpleCarencia(
            $socio->fecha_ingreso,
            $fecha,
            $habilitacion,
        );

        if (! $hechos['carencia_cumplida']) {
            return [
                'acreditada' => false,
                'codigo' => 'CARENCIA',
                'mensaje' => 'Carencia de beneficios no cumplida a la fecha de referencia.',
                'fecha_referencia' => $fecha->toDateString(),
                'fuente' => 'M02_AFILIACION_SYNTH',
                'hechos' => $hechos,
            ];
        }

        return [
            'acreditada' => true,
            'codigo' => 'VIGENTE_ACREDITADA',
            'mensaje' => 'Afiliación vigente acreditada.',
            'fecha_referencia' => $fecha->toDateString(),
            'fuente' => 'M02_AFILIACION_SYNTH',
            'hechos' => $hechos,
        ];
    }

  /**
   * @param  Collection<int, object>  $intervalos
   * @return array{
   *   acreditada: bool,
   *   codigo: string,
   *   mensaje: string,
   *   fecha_referencia: string,
   *   fuente: string,
   *   hechos: array<string, mixed>
   * }
   */
    private function vigenciaPorIntervalos(Socio $socio, Carbon $fecha, Collection $intervalos): array
    {
        $activo = null;
        foreach ($intervalos as $row) {
            $desde = Carbon::parse($row->desde)->startOfDay();
            $hasta = $row->hasta_exclusivo
                ? Carbon::parse($row->hasta_exclusivo)->startOfDay()
                : null;
            if ($desde->lte($fecha) && ($hasta === null || $hasta->gt($fecha))) {
                $activo = $row;
                break;
            }
        }

        $primerDesde = Carbon::parse($intervalos->first()->desde)->startOfDay();
        $hechosBase = [
            'socio_id' => (int) $socio->id,
            'fecha_referencia' => $fecha->toDateString(),
            'fuente' => 'M02_INTERVALOS_SYNTH',
            'intervalos_registrados' => $intervalos->count(),
        ];

        if ($fecha->lt($primerDesde)) {
            return [
                'acreditada' => false,
                'codigo' => 'FUERA_VIGENCIA',
                'mensaje' => 'El afiliado no estaba incorporado a la fecha de referencia.',
                'fecha_referencia' => $fecha->toDateString(),
                'fuente' => 'M02_INTERVALOS_SYNTH',
                'hechos' => array_merge($hechosBase, [
                    'fecha_ingreso_min' => $primerDesde->toDateString(),
                ]),
            ];
        }

        if ($activo === null) {
            return [
                'acreditada' => false,
                'codigo' => 'CESE_ANTERIOR',
                'mensaje' => 'Sin intervalo de afiliación vigente a la fecha (período de cesación o gap).',
                'fecha_referencia' => $fecha->toDateString(),
                'fuente' => 'M02_INTERVALOS_SYNTH',
                'hechos' => $hechosBase,
            ];
        }

        $ingresoIntervalo = Carbon::parse($activo->desde)->startOfDay();
        $habilitacion = ReglasReembolso::fechaHabilitacionBeneficios($ingresoIntervalo);

        if (
            $socio->fecha_ingreso
            && Carbon::parse($socio->fecha_ingreso->toDateString())->equalTo($ingresoIntervalo)
            && $socio->fecha_habilitacion_beneficios
        ) {
            $habilitacion = Carbon::parse($socio->fecha_habilitacion_beneficios->toDateString())->startOfDay();
        }

        $hechos = array_merge($hechosBase, [
            'intervalo_id' => (int) $activo->id,
            'intervalo_desde' => $ingresoIntervalo->toDateString(),
            'intervalo_hasta_exclusivo' => $activo->hasta_exclusivo,
            'vigencia_version' => (int) ($activo->version ?? 1),
            'resolucion_ref' => $activo->resolucion_ref,
            'fecha_habilitacion_beneficios' => $habilitacion->toDateString(),
        ]);

        $hechos['carencia_cumplida'] = ReglasReembolso::cumpleCarencia(
            $ingresoIntervalo,
            $fecha,
            $habilitacion,
        );

        if (! $hechos['carencia_cumplida']) {
            return [
                'acreditada' => false,
                'codigo' => 'CARENCIA',
                'mensaje' => 'Carencia de beneficios no cumplida a la fecha de referencia.',
                'fecha_referencia' => $fecha->toDateString(),
                'fuente' => 'M02_INTERVALOS_SYNTH',
                'hechos' => $hechos,
            ];
        }

        return [
            'acreditada' => true,
            'codigo' => 'VIGENTE_ACREDITADA',
            'mensaje' => 'Afiliación vigente acreditada.',
            'fecha_referencia' => $fecha->toDateString(),
            'fuente' => 'M02_INTERVALOS_SYNTH',
            'hechos' => $hechos,
        ];
    }
}