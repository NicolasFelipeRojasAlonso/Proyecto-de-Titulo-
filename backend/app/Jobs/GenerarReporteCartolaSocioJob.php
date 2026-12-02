<?php

namespace App\Jobs;

use App\Enums\EstadoReporteSocio;
use App\Models\ReporteSocioSolicitud;
use App\Models\Socio;
use App\Services\M13\GenerarXlsxCartolaSocioService;
use App\Services\M13\M13ReporteAuditoriaRegistro;
use App\Services\M13\ReporteCartolaSocioRevisionService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Throwable;

class GenerarReporteCartolaSocioJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $solicitudId,
    ) {}

    public function handle(
        GenerarXlsxCartolaSocioService $xlsx,
        ReporteCartolaSocioRevisionService $revisiones,
        M13ReporteAuditoriaRegistro $auditoria,
    ): void {
        $solicitud = ReporteSocioSolicitud::query()->find($this->solicitudId);
        if ($solicitud === null) {
            return;
        }

        if ($solicitud->estado === EstadoReporteSocio::Listo || $solicitud->estado === EstadoReporteSocio::CambioDatos) {
            return;
        }

        $solicitud->update(['estado' => EstadoReporteSocio::Generando]);
        $socio = Socio::query()->findOrFail($solicitud->socio_id);

        if ($revisiones->datosObsoletos($solicitud, $socio)) {
            $solicitud->update([
                'estado' => EstadoReporteSocio::CambioDatos,
                'resultado_codigo' => 'CAMBIO_DATOS',
                'archivo_ruta' => null,
            ]);
            $auditoria->generacion($solicitud->fresh(), false, 'CAMBIO_DATOS');

            return;
        }

        try {
            $relativa = sprintf(
                'private/reportes/socio/%d/%s.xlsx',
                $socio->id,
                $solicitud->public_id,
            );
            $absoluta = Storage::disk('local')->path($relativa);
            if (! is_dir(dirname($absoluta))) {
                mkdir(dirname($absoluta), 0755, true);
            }

            $xlsx->generarYGuardar($solicitud, $socio, $absoluta);

            $solicitud->update([
                'estado' => EstadoReporteSocio::Listo,
                'resultado_codigo' => null,
                'archivo_ruta' => $relativa,
            ]);
            $auditoria->generacion($solicitud->fresh(), true, null);
        } catch (Throwable) {
            $solicitud->update([
                'estado' => EstadoReporteSocio::Error,
                'resultado_codigo' => 'ERROR_GENERACION',
            ]);
            $auditoria->generacion($solicitud->fresh(), false, 'ERROR_GENERACION');
        }
    }
}