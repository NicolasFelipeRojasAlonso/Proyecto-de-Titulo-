<?php

namespace App\Services\M13;

use App\Enums\EstadoReporteSocio;
use App\Enums\TipoReporteSocio;
use App\Jobs\GenerarReporteCartolaSocioJob;
use App\Models\ReporteSocioSolicitud;
use App\Models\User;
use App\Services\M10\CartolaDirectorioContextoService;
use App\Support\ReporteCartolaSocioOperativo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class SolicitarReporteCartolaDirectorioService
{
    public function __construct(
        private readonly CartolaDirectorioContextoService $cartolaContexto,
        private readonly AutorizacionReporteCartolaSocioService $autorizacion,
        private readonly ReporteCartolaSocioRevisionService $revisiones,
        private readonly M13ReporteAuditoriaRegistro $auditoria,
    ) {}

    /**
     * @param  array{
     *   tipo: string,
     *   anio: int,
     *   secciones: list<string>,
     *   revision_cartola?: string|null,
     *   revision_cartola_aportes?: string|null,
     *   revision_cartola_ayudas?: string|null,
     *   mes?: int|null,
     *   bono_orden_id?: int|null
     * }  $payload
     */
    public function ejecutar(User $directorio, int $socioId, array $payload, ?string $idempotencyKey): array
    {
        if (! ReporteCartolaSocioOperativo::disponible()) {
            throw new HttpException(503, 'Exportación no habilitada.');
        }

        $socio = $this->cartolaContexto->obligarSocio($directorio, $socioId);
        $this->autorizacion->revalidarPermisoExportacionDirectorio($directorio);

        $anio = (int) $payload['anio'];
        $tipo = TipoReporteSocio::tryFrom($payload['tipo'] ?? '');
        if ($tipo !== TipoReporteSocio::CartolaSocio) {
            throw new HttpException(422, 'Tipo de reporte no soportado.');
        }

        $secciones = array_values(array_unique($payload['secciones'] ?? []));
        if ($secciones === []) {
            throw new HttpException(422, 'Debe indicar al menos una sección.');
        }

        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            $previo = ReporteSocioSolicitud::query()
                ->where('solicitante_user_id', $directorio->id)
                ->where('socio_id', $socio->id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();
            if ($previo !== null) {
                return $this->respuesta($previo, 200);
            }
        }

        $actuales = $this->revisiones->revisionesActuales($socio, $anio, $secciones);

        if (in_array('salud', $secciones, true)) {
            $esperada = $payload['revision_cartola'] ?? '';
            if ($esperada === '' || ! hash_equals($actuales['salud'] ?? '', $esperada)) {
                throw new ReporteCartolaRevisionObsoletaException($actuales['salud'], null);
            }
        }

        if (in_array('aportes', $secciones, true)) {
            $esperada = $payload['revision_cartola_aportes'] ?? '';
            if ($esperada === '' || ! hash_equals($actuales['aportes'] ?? '', $esperada)) {
                throw new ReporteCartolaRevisionObsoletaException(null, $actuales['aportes']);
            }
        }

        if (in_array('ayudas', $secciones, true)) {
            $esperada = $payload['revision_cartola_ayudas'] ?? '';
            if ($esperada === '' || ! hash_equals($actuales['ayudas'] ?? '', $esperada)) {
                throw new ReporteCartolaRevisionObsoletaException(null, null, $actuales['ayudas']);
            }
        }

        $mes = isset($payload['mes']) ? (int) $payload['mes'] : null;
        $bonoOrdenId = isset($payload['bono_orden_id']) ? (int) $payload['bono_orden_id'] : null;
        $parametros = [];
        if ($mes !== null) {
            $parametros['mes'] = $mes;
        }
        if ($bonoOrdenId !== null && $bonoOrdenId > 0) {
            $parametros['bono_orden_id'] = $bonoOrdenId;
        }
        $operacionId = hash('sha256', 'M13|CARTOLA_DIR|'.$directorio->id.'|'.$socio->id.'|'.Str::uuid());

        $solicitud = DB::transaction(function () use ($directorio, $socio, $anio, $secciones, $actuales, $parametros, $idempotencyKey, $operacionId) {
            return ReporteSocioSolicitud::query()->create([
                'public_id' => (string) Str::uuid(),
                'tipo' => TipoReporteSocio::CartolaSocio,
                'socio_id' => $socio->id,
                'solicitante_user_id' => $directorio->id,
                'anio' => $anio,
                'secciones' => $secciones,
                'parametros' => $parametros !== [] ? $parametros : null,
                'revision_salud' => $actuales['salud'],
                'revision_aportes' => $actuales['aportes'],
                'revision_ayudas' => $actuales['ayudas'],
                'idempotency_key' => $idempotencyKey ?: null,
                'estado' => EstadoReporteSocio::EnCola,
                'operacion_id' => $operacionId,
            ]);
        });

        $this->auditoria->solicitud($solicitud);
        if (app()->environment(['local', 'testing'])) {
            GenerarReporteCartolaSocioJob::dispatchSync($solicitud->id);
        } else {
            GenerarReporteCartolaSocioJob::dispatch($solicitud->id);
        }

        return $this->respuesta($solicitud->fresh(), 201);
    }

    /**
     * @return array{data: array<string, mixed>, status: int}
     */
    private function respuesta(ReporteSocioSolicitud $solicitud, int $status): array
    {
        return [
            'data' => [
                'reporte_id' => $solicitud->public_id,
                'tipo' => $solicitud->tipo->value,
                'estado' => $solicitud->estado->value,
                'estado_etiqueta' => $solicitud->estado->etiqueta(),
                'socio_id' => $solicitud->socio_id,
                'anio' => $solicitud->anio,
                'secciones' => $solicitud->secciones,
            ],
            'status' => $status,
        ];
    }
}