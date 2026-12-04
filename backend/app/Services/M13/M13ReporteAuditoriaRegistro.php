<?php

namespace App\Services\M13;

use App\Models\ReporteSocioSolicitud;
use App\Services\M12\M12BitacoraEscritor;

final class M13ReporteAuditoriaRegistro
{
    public function __construct(
        private readonly M12BitacoraEscritor $m12,
    ) {}

    public function solicitud(ReporteSocioSolicitud $solicitud): void
    {
        $this->registrar(
            'REPORTE_CARTOLA_SOLICITADO',
            $solicitud,
            1,
            [
                'tipo' => $solicitud->tipo->value,
                'anio' => $solicitud->anio,
                'secciones' => $solicitud->secciones,
            ],
        );
    }

  public function generacion(ReporteSocioSolicitud $solicitud, bool $exito, ?string $codigo = null): void
    {
        $this->registrar(
            'REPORTE_CARTOLA_GENERADO',
            $solicitud,
            2,
            [
                'exito' => $exito,
                'resultado_codigo' => $codigo,
                'estado' => $solicitud->estado->value,
            ],
        );
    }

    public function descarga(ReporteSocioSolicitud $solicitud): void
    {
        $this->registrar('REPORTE_CARTOLA_DESCARGADO', $solicitud, 3, [
            'anio' => $solicitud->anio,
        ]);
    }

    /**
     * @param  array<string, mixed>  $detalle
     */
    private function registrar(string $accion, ReporteSocioSolicitud $solicitud, int $secuencia, array $detalle): void
    {
        $this->m12->agregarDesdeM13(
            $accion,
            (int) $solicitud->solicitante_user_id,
            array_merge($detalle, ['reporte_public_id' => $solicitud->public_id]),
            'reporte_socio',
            $solicitud->public_id,
            $solicitud->operacion_id,
            $secuencia,
            $solicitud->operacion_id,
            'reporte:'.$solicitud->public_id,
        );
    }
}