<?php

namespace App\Services\M13;

use App\Models\ReporteSocioSolicitud;
use App\Models\User;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class ConsultarReporteCartolaSocioService
{
    public function __construct(
        private readonly AutorizacionReporteCartolaSocioService $autorizacion,
    ) {}

    public function ejecutar(User $user, string $publicId): array
    {
        $this->autorizacion->revalidarPermisoExportacion($user);
        $socio = $this->autorizacion->socioDesdeSesion($user);

        $solicitud = ReporteSocioSolicitud::query()->where('public_id', $publicId)->first();
        if ($solicitud === null || (int) $solicitud->socio_id !== (int) $socio->id) {
            throw new NotFoundHttpException;
        }
        $this->autorizacion->revalidarAlcancePropio($user, $socio);

        return [
            'reporte_id' => $solicitud->public_id,
            'tipo' => $solicitud->tipo->value,
            'estado' => $solicitud->estado->value,
            'estado_etiqueta' => $solicitud->estado->etiqueta(),
            'resultado_codigo' => $solicitud->resultado_codigo,
            'descarga_disponible' => $solicitud->estado === \App\Enums\EstadoReporteSocio::Listo,
            'anio' => $solicitud->anio,
            'secciones' => $solicitud->secciones,
        ];
    }
}