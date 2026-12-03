<?php

namespace App\Services\M03;

use App\Exceptions\M11ConflictoException;
use App\Models\CargaFamiliar;
use App\Models\User;
use App\Support\RunChileno;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class M03DirectorioCargaRectificacionRunService
{
    public function __construct(
        private readonly M03Pv06RectificacionRunPolicy $pv06,
        private readonly M03Pv02RunCrucePolicy $pv02,
        private readonly M03AccesoM11 $acceso,
        private readonly M03CargaVigenciaAuditoriaRegistro $auditoria,
        private readonly ConsultaVigenciaCargaFamiliarService $consulta,
    ) {}

    /**
     * @param  array{
     *   revision_carga_esperada: int,
     *   run_nuevo: string,
     *   confirmacion_misma_persona: bool,
     *   causal: string,
     *   evidencia_privada: array{referencia: string},
     *   acto_ref?: string
     * }  $payload
     * @return array{status: int, body: array<string, mixed>}
     */
    public function rectificar(User $actor, int $socioId, int $cargaId, array $payload, string $idempotencyKey): array
    {
        $this->acceso->puedeRectificarRun($actor);
        if (! $this->pv06->sinteticoHabilitado()) {
            throw new HttpException(503, 'PV-M03-06 rectificación RUN sintética no habilitada.');
        }

        $revisionEsp = (int) $payload['revision_carga_esperada'];
        $runNuevo = trim($payload['run_nuevo']);
        $causal = trim($payload['causal']);
        $evidencia = trim($payload['evidencia_privada']['referencia'] ?? '');
        $mismaPersona = (bool) ($payload['confirmacion_misma_persona'] ?? false);
        $actoRef = trim($payload['acto_ref'] ?? '') ?: 'RECT|'.$idempotencyKey;

        if (! $mismaPersona) {
            throw new HttpException(422, 'Debe confirmar que se trata de la misma persona.');
        }
        if ($causal === '' || strlen($causal) < 8) {
            throw new HttpException(422, 'La causal debe tener al menos 8 caracteres.');
        }
        if ($evidencia === '') {
            throw new HttpException(422, 'Evidencia privada obligatoria.');
        }
        $runNorm = RunChileno::normalizar($runNuevo);
        if (! RunChileno::valido($runNorm)) {
            throw new HttpException(422, 'RUN nuevo inválido.');
        }

        /** @var CargaFamiliar|null $pre */
        $pre = CargaFamiliar::query()->where('socio_id', $socioId)->find($cargaId);
        if ($pre === null) {
            throw new HttpException(404);
        }
        if ((int) $pre->revision_identidad !== $revisionEsp) {
            throw new M11ConflictoException('VERSION_OBSOLETA', 'La revisión de la carga no coincide.');
        }
        if (RunChileno::normalizar($pre->run) === $runNorm) {
            throw new HttpException(422, 'El RUN nuevo es equivalente al actual.');
        }
        $colisionMismoSocio = CargaFamiliar::query()
            ->where('socio_id', $socioId)
            ->where('id', '!=', $cargaId)
            ->where(function ($q) {
                $q->where('es_canonica', true)->orWhereNull('es_canonica');
            })
            ->where(function ($q) use ($runNorm) {
                $q->where('run_normalizado', $runNorm)->orWhere('run', $runNorm);
            })
            ->exists();
        if ($colisionMismoSocio) {
            DB::table('m03_carga_duplicado_revision')->updateOrInsert(
                ['carga_id' => $cargaId],
                [
                    'socio_id' => $socioId,
                    'run_normalizado' => $runNorm,
                    'estado' => 'REVISION_PENDIENTE',
                    'motivo' => 'Rectificación RUN colisiona con otro vínculo del mismo socio.',
                    'updated_at' => now(),
                    'created_at' => now(),
                ]
            );

            throw new M11ConflictoException(
                'RUN_COLISION_SOCIO_REVISION',
                'El RUN ya está vinculado a otra carga de este socio; caso en revisión.',
            );
        }

        DB::beginTransaction();
        try {
            /** @var CargaFamiliar $carga */
            $carga = CargaFamiliar::query()->where('socio_id', $socioId)->lockForUpdate()->find($cargaId);
            if ($carga === null) {
                throw new HttpException(404);
            }
            if ((int) $carga->revision_identidad !== $revisionEsp) {
                throw new M11ConflictoException('VERSION_OBSOLETA', 'La revisión de la carga no coincide.');
            }

            $runAnterior = RunChileno::normalizar($carga->run);
            if ($runAnterior === $runNorm) {
                throw new HttpException(422, 'El RUN nuevo es equivalente al actual.');
            }

            if (! $this->pv02->politicaRunValidada()) {
                $cruceAjeno = CargaFamiliar::query()
                    ->where('run_normalizado', $runNorm)
                    ->where('socio_id', '!=', $socioId)
                    ->where('es_canonica', true)
                    ->exists();
                if ($cruceAjeno) {
                    $revisionId = DB::table('m03_run_cruce_revisiones')->insertGetId([
                        'run_normalizado' => $runNorm,
                        'socio_destino_id' => $socioId,
                        'estado' => 'PENDIENTE',
                        'actor_id' => $actor->id,
                        'motivo' => 'Rectificación RUN con cruce en otra ficha (sin revelar datos).',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    DB::commit();

                    return [
                        'status' => 202,
                        'body' => [
                            'data' => [
                                'codigo' => 'REVISION_AUTORIZADA',
                                'mensaje' => 'El RUN requiere revisión institucional. No se revelan datos de otras fichas.',
                                'revision_id' => (int) $revisionId,
                            ],
                        ],
                    ];
                }
            } elseif (CargaFamiliar::query()->where('run_normalizado', $runNorm)->where('socio_id', '!=', $socioId)->where('es_canonica', true)->exists()) {
                throw new M11ConflictoException(
                    'RUN_CRUCE_BLOQUEADO',
                    'El RUN ya está vinculado en otra ficha según política validada (sin detalle de terceros).',
                );
            }

            $versionArchivada = (int) $carga->revision_identidad;
            DB::table('carga_identidades')->insert([
                'carga_id' => $carga->id,
                'version' => $versionArchivada,
                'nombre' => $carga->nombre,
                'run_normalizado' => $runAnterior !== '' ? $runAnterior : RunChileno::normalizar($carga->run),
                'actor_id' => $actor->id,
                'causal' => $causal,
                'acto_ref' => $actoRef,
                'evidencia_privada' => encrypt(['referencia' => $evidencia]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $carga->run = $runNuevo;
            $carga->run_normalizado = $runNorm;
            $carga->revision_identidad = $versionArchivada + 1;
            $carga->save();

            $resolucionId = DB::table('carga_familiar_resoluciones')->insertGetId([
                'carga_id' => $carga->id,
                'socio_id' => $socioId,
                'tipo' => 'RECTIFICACION_RUN',
                'estado' => 'CONFIRMADA',
                'fecha_efectiva' => now()->toDateString(),
                'causal' => $causal,
                'evidencia_privada' => encrypt(['referencia' => $evidencia]),
                'revision_carga' => $revisionEsp,
                'resolucion_ref' => hash('sha256', 'M03|RECT|'.$carga->id.'|'.$idempotencyKey),
                'actor_id' => $actor->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $operacionId = hash('sha256', 'M03|RECT_RUN|'.$resolucionId);
            $this->auditoria->registrar('CARGA_RUN_RECTIFICADA', $actor->id, [
                'carga_id' => $carga->id,
                'socio_id' => $socioId,
                'run_anterior' => $runAnterior,
                'run_nuevo' => $runNorm,
                'version_archivada' => $versionArchivada,
                'resolucion_id' => $resolucionId,
            ], (string) $carga->id, $operacionId);

            DB::commit();

            return [
                'status' => 200,
                'body' => [
                    'data' => [
                        'carga_id' => (int) $carga->id,
                        'nombre' => $carga->nombre,
                        'run' => $carga->run,
                        'run_normalizado' => $runNorm,
                        'revision_identidad' => (int) $carga->revision_identidad,
                        'version_archivada' => $versionArchivada,
                        'resolucion_id' => (int) $resolucionId,
                        'intervalos' => $this->consulta->intervalos($carga),
                    ],
                ],
            ];
        } catch (\Throwable $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            throw $e;
        }
    }

    /**
     * @return list<array{version: int, nombre: string, run_normalizado: string, acto_ref: string, created_at: string}>
     */
    public function identidadesHistoricas(int $cargaId): array
    {
        return DB::table('carga_identidades')
            ->where('carga_id', $cargaId)
            ->orderBy('version')
            ->get(['version', 'nombre', 'run_normalizado', 'acto_ref', 'created_at'])
            ->map(fn ($f) => [
                'version' => (int) $f->version,
                'nombre' => (string) $f->nombre,
                'run_normalizado' => (string) $f->run_normalizado,
                'acto_ref' => (string) $f->acto_ref,
                'created_at' => (string) $f->created_at,
            ])
            ->all();
    }
}