<?php

namespace App\Services\M15;

final class M15PlantillasCatalogo
{
    /**
     * @return array{titulo: string, plantilla_version: int, destino_ruta: string}
     */
    public static function portal(string $codigoEvento): array
    {
        return match ($codigoEvento) {
            'BENEFICIO_RESUELTO' => [
                'titulo' => 'Tu beneficio fue resuelto',
                'plantilla_version' => 1,
                'destino_ruta' => 'socio.beneficios.expediente',
            ],
            'PAGO_ACREDITADO' => [
                'titulo' => 'Se actualizó el estado de tu pago',
                'plantilla_version' => 1,
                'destino_ruta' => 'socio.cartola.movimiento',
            ],
            'ESCALACION_ANTIGUEDAD' => [
                'titulo' => 'Escalación por antigüedad de expediente',
                'plantilla_version' => 1,
                'destino_ruta' => 'directorio.expediente.detalle',
            ],
            'INCORPORACION_RECHAZADA' => [
                'titulo' => 'Tu solicitud de incorporación fue rechazada',
                'plantilla_version' => 1,
                'destino_ruta' => 'socio.incorporacion.estado',
            ],
            'CONCILIACION_DIFERENCIA_GLOBAL' => [
                'titulo' => 'Conciliación de aportes con diferencia global',
                'plantilla_version' => 1,
                'destino_ruta' => 'directorio.aportes.periodo',
            ],
            'REPORTE_CARTOLA_LISTO' => [
                'titulo' => 'Su exportación de cartola está lista',
                'plantilla_version' => 1,
                'destino_ruta' => 'socio.reportes.descarga',
            ],
            default => throw new \InvalidArgumentException('Evento M15 no habilitado: '.$codigoEvento),
        };
    }
}