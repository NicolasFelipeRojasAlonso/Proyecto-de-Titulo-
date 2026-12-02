<?php

namespace App\Services\M05;

use App\Models\Socio;
use App\Services\Reembolso\ReglasReembolso;
use Carbon\Carbon;

/**
 * Consulta de afiliación / carencia al corte (M02) para beneficios excepcionales.
 */
final class M05ConsultaAfiliacionM02Service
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
    public function vigenciaAfiliadoEnFecha(Socio $socio, string $fechaReferencia): array
    {
        $fecha = Carbon::parse($fechaReferencia)->startOfDay();
        $ingreso = Carbon::parse($socio->fecha_ingreso->toDateString())->startOfDay();
        $cese = $socio->fecha_cese
            ? Carbon::parse($socio->fecha_cese->toDateString())->startOfDay()
            : null;

        $hechos = [
            'socio_id' => (int) $socio->id,
            'fecha_referencia' => $fecha->toDateString(),
            'fecha_ingreso' => $ingreso->toDateString(),
            'fecha_cese' => $cese?->toDateString(),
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
                'mensaje' => 'El afiliado tenía cese registrado a la fecha de referencia.',
                'fecha_referencia' => $fecha->toDateString(),
                'fuente' => 'M02_AFILIACION_SYNTH',
                'hechos' => $hechos,
            ];
        }

        $habilitacion = $socio->fecha_habilitacion_beneficios
            ?? ReglasReembolso::fechaHabilitacionBeneficios($socio->fecha_ingreso);
        $hechos['fecha_habilitacion_beneficios'] = $habilitacion->toDateString();
        $hechos['carencia_cumplida'] = $fecha->gte($habilitacion->copy()->startOfDay());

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