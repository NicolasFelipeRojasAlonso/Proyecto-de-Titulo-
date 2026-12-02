<?php

namespace App\Services\M05;

use App\Exceptions\M11ConflictoException;
use App\Models\BeneficioSolicitud;
use App\Models\BeneficioSolicitudHistorial;
use App\Models\BeneficioSolicitudVoto;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class M05BeneficioVotacionService
{
    public const ACCION_VOTO = 'BENEFICIO_VOTAR';

    public function __construct(
        private readonly M05BeneficiosAccesoM11 $acceso,
        private readonly M05Pv03ColegiadaSinteticaPolicy $politica,
        private readonly M05BeneficiosAuditoriaRegistro $auditoria,
    ) {}

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function votar(
        User $actor,
        int $solicitudId,
        int $revisionExpedienteEsperada,
        string $posicion,
        int $evidenciaActaId,
        string $idempotencyKey,
    ): array {
        $this->acceso->puedeVotarDirectorio($actor);

        $posicion = strtoupper(trim($posicion));
        if (! in_array($posicion, ['FAVOR', 'CONTRA'], true)) {
            throw new HttpException(422, 'Posición de voto no válida.');
        }

        $cfg = $this->politica->config();
        if ($evidenciaActaId !== $cfg['evidencia_acta_id']) {
            throw new HttpException(422, 'Evidencia de acta no válida para el voto.');
        }

        $solicitud = BeneficioSolicitud::query()->with('votos.votante')->find($solicitudId);
        if ($solicitud === null || $solicitud->estado === 'BORRADOR') {
            throw new HttpException(404);
        }
        if ($solicitud->modalidad_resolucion !== M05Pv03ColegiadaSinteticaPolicy::MODALIDAD_COLEGIADA_SYNTH) {
            throw new HttpException(422, 'Este expediente no admite votación colegiada.');
        }
        if ($solicitud->estado !== 'EN_REVISION') {
            throw new HttpException(422, 'Solo se registran votos con el expediente en revisión.');
        }
        if ((int) $solicitud->revision_expediente !== $revisionExpedienteEsperada) {
            throw new M11ConflictoException('VERSION_OBSOLETA', 'La revisión del expediente no coincide.');
        }

        $clave = trim($idempotencyKey);
        if ($clave === '') {
            throw new HttpException(422, 'Idempotency-Key es obligatoria.');
        }

        $operacionId = hash('sha256', 'M05|VOTO|'.$actor->id.'|'.$solicitudId.'|'.$revisionExpedienteEsperada.'|'.$posicion);

        try {
            return DB::transaction(function () use ($actor, $solicitud, $revisionExpedienteEsperada, $posicion, $evidenciaActaId, $operacionId) {
                $voto = BeneficioSolicitudVoto::query()->create([
                    'solicitud_id' => $solicitud->id,
                    'revision_expediente' => $revisionExpedienteEsperada,
                    'votante_user_id' => $actor->id,
                    'posicion' => $posicion,
                    'evidencia_acta_id' => $evidenciaActaId,
                    'registrado_at' => now(),
                ]);

                BeneficioSolicitudHistorial::query()->create([
                    'solicitud_id' => $solicitud->id,
                    'actor_id' => $actor->id,
                    'accion' => 'voto_registrado',
                    'detalle_interno' => "Voto {$posicion} en revisión {$revisionExpedienteEsperada}.",
                    'mensaje_socio' => null,
                    'revision_expediente' => $revisionExpedienteEsperada,
                    'created_at' => now(),
                ]);

                $this->auditoria->resolucion(
                    'VOTO_BENEFICIO_REGISTRADO',
                    $actor->id,
                    (int) $solicitud->id,
                    [
                        'folio' => $solicitud->folio,
                        'revision_expediente' => $revisionExpedienteEsperada,
                        'posicion' => $posicion,
                        'voto_id' => (int) $voto->id,
                    ],
                    $operacionId,
                );

                $solicitud->load(['socio.user', 'documentos', 'historial', 'votos.votante']);

                return [
                    'status' => 201,
                    'body' => [
                        'data' => [
                            'voto_id' => (int) $voto->id,
                            'revision_expediente' => $revisionExpedienteEsperada,
                            'posicion' => $posicion,
                            'votacion' => $this->proyectarVotacion($solicitud),
                        ],
                    ],
                ];
            });
        } catch (UniqueConstraintViolationException) {
            throw new M11ConflictoException('VOTO_DUPLICADO', 'Ya registró un voto en esta revisión del expediente.');
        }
    }

    public function contarFavorablesRevision(BeneficioSolicitud $solicitud, int $revisionExpediente): int
    {
        return BeneficioSolicitudVoto::query()
            ->where('solicitud_id', $solicitud->id)
            ->where('revision_expediente', $revisionExpediente)
            ->where('posicion', 'FAVOR')
            ->count();
    }

    public function asegurarQuorumAprobacion(BeneficioSolicitud $solicitud, ?int $evidenciaActaId): void
    {
        if (! $this->politica->requiereQuorum((string) $solicitud->modalidad_resolucion)) {
            return;
        }

        $cfg = $this->politica->config();
        if ($evidenciaActaId === null || $evidenciaActaId !== $cfg['evidencia_acta_id']) {
            throw new HttpException(422, 'La aprobación colegiada requiere evidencia de acta PV-03 sintética.');
        }

        $revision = (int) $solicitud->revision_expediente;
        $favorables = $this->contarFavorablesRevision($solicitud, $revision);
        if ($favorables < $cfg['quorum_favorables']) {
            throw new M11ConflictoException(
                'QUORUM_INSUFICIENTE',
                "Faltan votos favorables para la revisión {$revision} ({$favorables}/{$cfg['quorum_favorables']}).",
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function proyectarVotacion(BeneficioSolicitud $solicitud): array
    {
        $cfg = $this->politica->config();
        $revision = (int) $solicitud->revision_expediente;
        $votos = $solicitud->relationLoaded('votos')
            ? $solicitud->votos
            : BeneficioSolicitudVoto::query()->where('solicitud_id', $solicitud->id)->with('votante')->orderBy('id')->get();

        $porRevision = [];
        foreach ($votos as $v) {
            $rev = (int) $v->revision_expediente;
            $porRevision[$rev][] = [
                'id' => (int) $v->id,
                'revision_expediente' => $rev,
                'posicion' => $v->posicion,
                'evidencia_acta_id' => (int) $v->evidencia_acta_id,
                'registrado_at' => $v->registrado_at?->toIso8601String(),
                'votante' => [
                    'id' => (int) $v->votante_user_id,
                    'nombre' => $v->votante?->name,
                ],
            ];
        }

        $vigentes = $porRevision[$revision] ?? [];

        return [
            'modalidad_resolucion' => $solicitud->modalidad_resolucion ?? M05Pv03ColegiadaSinteticaPolicy::MODALIDAD_INDIVIDUAL,
            'revision_vigente' => $revision,
            'quorum_favorables_requerido' => $cfg['quorum_favorables'],
            'favorables_revision_vigente' => count(array_filter($vigentes, fn ($f) => $f['posicion'] === 'FAVOR')),
            'votos_revision_vigente' => $vigentes,
            'historial_por_revision' => collect($porRevision)->map(
                fn ($items, $rev) => ['revision_expediente' => (int) $rev, 'votos' => $items],
            )->values()->all(),
        ];
    }
}