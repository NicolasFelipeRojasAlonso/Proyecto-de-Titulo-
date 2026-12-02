<?php

namespace App\Services\M05;

use App\Exceptions\M11ConflictoException;
use App\Models\BeneficioSolicitud;
use App\Models\BeneficioSolicitudHistorial;
use App\Models\M11MutacionIdempotencia;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class M05ReenviarBeneficioSolicitudService
{
    public const ACCION_IDEMPOTENCIA = 'BENEFICIO_REENVIAR';

    public function __construct(
        private readonly M05BeneficiosAccesoM11 $acceso,
        private readonly M05Pv10SubsanacionSinteticaPolicy $politica,
        private readonly M05BeneficioReglaDatosService $reglaDatos,
        private readonly M05ElegibilidadService $elegibilidad,
        private readonly M05BeneficiosAuditoriaRegistro $auditoria,
    ) {}

    /**
     * @param  list<int>  $documentoSubsanacionIds
     * @return array{status: int, body: array<string, mixed>}
     */
    public function ejecutar(
        User $user,
        int $solicitudId,
        int $revisionExpedienteEsperada,
        int $evidenciaDeclaracionId,
        bool $declaracionSubsanacion,
        array $documentoSubsanacionIds,
        string $idempotencyKey,
    ): array {
        $clave = trim($idempotencyKey);
        if ($clave === '') {
            throw new HttpException(422, 'Idempotency-Key es obligatoria.');
        }

        $socio = $this->acceso->socioDesdeSesion($user);
        $this->acceso->puedeConsultarPropia($user, $socio);

        $solicitud = BeneficioSolicitud::query()
            ->with(['documentos', 'socio'])
            ->find($solicitudId);
        if ($solicitud === null || (int) $solicitud->socio_id !== (int) $socio->id) {
            throw new HttpException(404);
        }

        $previo = $this->buscarIdempotencia($user, $solicitudId, $clave);
        if ($previo !== null) {
            return ['status' => (int) $previo->http_status, 'body' => $previo->resultado];
        }

        $this->politica->asegurarHabilitada();
        if ($solicitud->estado !== 'OBSERVADA') {
            throw new HttpException(422, 'Solo puede reenviar solicitudes observadas.');
        }
        if (! $this->politica->dentroDeVentana($solicitud)) {
            throw new HttpException(422, 'La ventana de subsanación expiró para este expediente.');
        }
        if (! $declaracionSubsanacion) {
            throw new HttpException(422, 'Debe aceptar la declaración de subsanación.');
        }
        $cfg = $this->politica->config();
        if ($evidenciaDeclaracionId !== $cfg['evidencia_declaracion_id']) {
            throw new HttpException(422, 'Evidencia de declaración no válida.');
        }
        if ((int) $solicitud->revision_expediente !== $revisionExpedienteEsperada) {
            throw new M11ConflictoException('VERSION_OBSOLETA', 'La revisión del expediente cambió; recargue la ficha.');
        }
        if ($solicitud->regla_version_id === null || $solicitud->importe_calculado_clp === null) {
            throw new HttpException(422, 'Falta configuración congelada en el expediente.');
        }

        $docSub = $solicitud->documentos->where('es_subsanacion', true)
            ->whereIn('id', $documentoSubsanacionIds);
        if ($docSub->isEmpty()) {
            throw new HttpException(422, 'Debe adjuntar al menos un documento de subsanación.');
        }

        $reglaDatos = json_decode(
            (string) DB::table('configuracion_versiones')->where('id', $solicitud->regla_version_id)->value('datos'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        $this->validarConjuntoDocumental($solicitud, $reglaDatos, $documentoSubsanacionIds);

        $eval = $this->reevaluarElegibilidad($solicitud, $reglaDatos);
        if (! $eval['ok']) {
            throw new HttpException(422, implode(' ', $eval['errores']));
        }

        $nuevaRevision = (int) $solicitud->revision_expediente + 1;
        $importeCongelado = (int) $solicitud->importe_calculado_clp;
        $operacionId = hash('sha256', 'M05|REENVIAR|'.$user->id.'|'.$solicitud->id.'|'.Str::uuid());

        return DB::transaction(function () use (
            $user,
            $solicitud,
            $solicitudId,
            $clave,
            $nuevaRevision,
            $importeCongelado,
            $eval,
            $operacionId,
            $documentoSubsanacionIds,
        ) {
            DB::table('beneficios_solicitud_documentos')
                ->where('solicitud_id', $solicitud->id)
                ->whereIn('id', $documentoSubsanacionIds)
                ->update([
                    'revision_expediente_adjunto' => $nuevaRevision,
                ]);

            $solicitud->estado = 'PENDIENTE';
            $solicitud->revision_expediente = $nuevaRevision;
            $solicitud->revisor_id = null;
            $solicitud->en_revision_at = null;
            $solicitud->decision = null;
            $solicitud->decision_at = null;
            $solicitud->evidencia_acta_id = null;
            $solicitud->nota_interna = null;
            $solicitud->elegibilidad = $eval['hechos'];
            $solicitud->importe_calculado_clp = $importeCongelado;
            $solicitud->save();

            BeneficioSolicitudHistorial::query()->create([
                'solicitud_id' => $solicitud->id,
                'actor_id' => $user->id,
                'accion' => 'reenviada',
                'detalle_interno' => 'Subsanación PV-10; regla M14 congelada preservada.',
                'mensaje_socio' => null,
                'revision_expediente' => $nuevaRevision,
                'created_at' => now('UTC'),
            ]);

            $this->auditoria->resolucion(
                'SUBSANACION_REENVIADA',
                $user->id,
                (int) $solicitud->id,
                [
                    'folio' => $solicitud->folio,
                    'revision_expediente' => $nuevaRevision,
                    'regla_version_id' => $solicitud->regla_version_id,
                    'importe_calculado_clp' => $importeCongelado,
                ],
                $operacionId,
            );

            $body = [
                'data' => [
                    'id' => (int) $solicitud->id,
                    'folio' => $solicitud->folio,
                    'estado' => $solicitud->estado,
                    'revision_expediente' => $nuevaRevision,
                    'importe_calculado_clp' => $importeCongelado,
                    'regla_version_id' => $solicitud->regla_version_id,
                ],
            ];

            M11MutacionIdempotencia::query()->create([
                'clave' => $clave,
                'actor_id' => $user->id,
                'accion' => self::ACCION_IDEMPOTENCIA,
                'recurso_tipo' => M05BeneficiosSolicitudService::RECURSO_TIPO,
                'recurso_id' => $solicitudId,
                'http_status' => 200,
                'resultado' => $body,
            ]);

            return ['status' => 200, 'body' => $body];
        });
    }

    /**
     * @param  array<string, mixed>  $reglaDatos
     * @param  list<int>  $idsSubsanacion
     */
    private function validarConjuntoDocumental(BeneficioSolicitud $solicitud, array $reglaDatos, array $idsSubsanacion): void
    {
        $requeridos = $reglaDatos['requisitos_documento'] ?? [];
        $unoDe = (bool) ($reglaDatos['requisitos_documento_uno_de'] ?? false);
        $cubiertos = [];
        foreach ($solicitud->documentos as $d) {
            if (! in_array($d->proposito, $requeridos, true)) {
                continue;
            }
            if ($d->es_subsanacion && ! in_array((int) $d->id, $idsSubsanacion, true)) {
                continue;
            }
            $cubiertos[$d->proposito] = true;
        }

        if ($unoDe) {
            if ($cubiertos === []) {
                throw new HttpException(422, 'Falta documento respaldatorio tras la subsanación.');
            }

            return;
        }
        foreach ($requeridos as $p) {
            if (! isset($cubiertos[$p])) {
                throw new HttpException(422, "Falta documento: {$p}.");
            }
        }
    }

    /**
     * @param  array<string, mixed>  $reglaDatos
     * @return array{ok: bool, hechos: array<string, mixed>, errores: list<string>}
     */
    private function reevaluarElegibilidad(BeneficioSolicitud $solicitud, array $reglaDatos): array
    {
        return match ($solicitud->beneficio_codigo) {
            'ESCOLARIDAD' => $this->elegibilidad->evaluarEscolaridad(
                $solicitud->socio,
                (string) $solicitud->periodo_escolar,
                (string) $solicitud->categoria_estudio,
                $solicitud->carga_id,
                $reglaDatos,
            ),
            'NACIMIENTO' => $this->elegibilidad->evaluarNacimiento(
                $solicitud->socio,
                $solicitud->fecha_evento->toDateString(),
                (int) $solicitud->carga_id,
            ),
            default => ['ok' => true, 'hechos' => $solicitud->elegibilidad ?? [], 'errores' => []],
        };
    }

    private function buscarIdempotencia(User $user, int $solicitudId, string $clave): ?M11MutacionIdempotencia
    {
        return M11MutacionIdempotencia::query()
            ->where('actor_id', $user->id)
            ->where('accion', self::ACCION_IDEMPOTENCIA)
            ->where('recurso_tipo', M05BeneficiosSolicitudService::RECURSO_TIPO)
            ->where('recurso_id', $solicitudId)
            ->where('clave', $clave)
            ->first();
    }
}