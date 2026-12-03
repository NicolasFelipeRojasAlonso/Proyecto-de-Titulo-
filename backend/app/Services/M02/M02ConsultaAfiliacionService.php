<?php

namespace App\Services\M02;

use App\Models\Socio;
use App\Services\Reembolso\ReglasReembolso;
use Carbon\Carbon;
use Illuminate\Support\Facades\Config;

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
}