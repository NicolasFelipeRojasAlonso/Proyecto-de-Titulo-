<?php

namespace App\Services\M13;

use App\Enums\EstadoReporteSocio;
use App\Models\ReporteSocioSolicitud;
use App\Models\Socio;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class DescargarReporteCartolaSocioService
{
    public function __construct(
        private readonly AutorizacionReporteCartolaSocioService $autorizacion,
        private readonly ReporteCartolaSocioRevisionService $revisiones,
        private readonly M13ReporteAuditoriaRegistro $auditoria,
    ) {}

    public function ejecutar(User $user, string $publicId): array
    {
        $solicitud = ReporteSocioSolicitud::query()->where('public_id', $publicId)->first();
        if ($solicitud === null) {
            throw new NotFoundHttpException;
        }

        if ($user->esDirectorio()) {
            $socio = Socio::query()->findOrFail((int) $solicitud->socio_id);
            if ((int) $solicitud->solicitante_user_id !== (int) $user->id) {
                throw new NotFoundHttpException;
            }
            $this->autorizacion->revalidarDescargaDirectorio($user, $socio);
        } else {
            $this->autorizacion->revalidarPermisoExportacion($user);
            $socio = $this->autorizacion->socioDesdeSesion($user);
            if ((int) $solicitud->socio_id !== (int) $socio->id) {
                throw new NotFoundHttpException;
            }
            $this->autorizacion->revalidarAlcancePropio($user, $socio);
        }

        if ($solicitud->estado === EstadoReporteSocio::CambioDatos) {
            throw new HttpException(409, 'Los datos cambiaron durante la generación.');
        }

        if ($this->revisiones->datosObsoletos($solicitud, $socio)) {
            $act = $this->revisiones->revisionesActuales($socio, (int) $solicitud->anio, $solicitud->secciones ?? []);
            throw new ReporteCartolaRevisionObsoletaException($act['salud'], $act['aportes'], $act['ayudas']);
        }

        if ($solicitud->estado !== EstadoReporteSocio::Listo || $solicitud->archivo_ruta === null) {
            throw new HttpException(409, 'El archivo aún no está disponible.');
        }

        if (! Storage::disk('local')->exists($solicitud->archivo_ruta)) {
            throw new NotFoundHttpException;
        }

        $this->auditoria->descarga($solicitud);

        return [
            'ruta' => $solicitud->archivo_ruta,
            'nombre' => 'cartola-socio-'.$solicitud->anio.'.xlsx',
        ];
    }
}