<?php

namespace App\Services\M03;

use App\Exceptions\M11ConflictoException;
use App\Models\CargaFamiliar;
use App\Models\Socio;
use App\Models\User;
use App\Support\RunChileno;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class M03DirectorioAltaCargaService
{
    public function __construct(
        private readonly M03Pv02RunCrucePolicy $pv02,
        private readonly M03AccesoM11 $acceso,
    ) {}

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function materializar(
        User $actor,
        int $socioId,
        string $nombre,
        string $run,
        string $fechaEfectiva,
        string $idempotencyKey,
    ): array {
        $this->acceso->puedeMaterializarAlta($actor);
        if (! $this->pv02->sinteticoHabilitado()) {
            throw new HttpException(503, 'PV-M03-02 alta sintética no habilitada.');
        }

        $runNorm = RunChileno::normalizar($run);
        if (! RunChileno::valido($runNorm)) {
            throw new HttpException(422, 'RUN de carga inválido.');
        }
        $nombre = trim($nombre);
        if (strlen($nombre) < 3) {
            throw new HttpException(422, 'Nombre de carga inválido.');
        }
        $fecha = Carbon::parse($fechaEfectiva)->toDateString();
        $clave = trim($idempotencyKey);
        if ($clave === '') {
            throw new HttpException(422, 'Idempotency-Key es obligatoria.');
        }

        $this->barreraAntesRecursoSerializa($idempotencyKey);

        $previo = DB::table('m03_alta_carga_idempotencia')->where('clave', $clave)->first();
        $concurrenciaDual = (bool) getenv('M03_CONCURRENCIA_BARRIER_DIR');
        if ($previo !== null && ! $concurrenciaDual) {
            return $this->respuestaCarga((int) $previo->carga_id, (int) $previo->socio_id, true);
        }

        Socio::query()->findOrFail($socioId);

        if (! $this->pv02->politicaRunValidada()) {
            $cruceAjeno = CargaFamiliar::query()
                ->where('run', $runNorm)
                ->where('socio_id', '!=', $socioId)
                ->exists();
            if ($cruceAjeno) {
                $revisionId = DB::table('m03_run_cruce_revisiones')->insertGetId([
                    'run_normalizado' => $runNorm,
                    'socio_destino_id' => $socioId,
                    'estado' => 'PENDIENTE',
                    'actor_id' => $actor->id,
                    'motivo' => 'Cruce de RUN detectado; revisión autorizada sin revelar otra ficha.',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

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
        } elseif (CargaFamiliar::query()->where('run', $runNorm)->where('socio_id', '!=', $socioId)->exists()) {
            throw new M11ConflictoException(
                'RUN_CRUCE_BLOQUEADO',
                'El RUN ya está vinculado en otra ficha según política validada (sin detalle de terceros).',
            );
        }

        try {
            return DB::transaction(function () use ($actor, $socioId, $nombre, $runNorm, $fecha, $clave, $idempotencyKey) {
                $this->trazaConcurrencia($idempotencyKey, 'antes_lock_recurso');
                Socio::query()->whereKey($socioId)->lockForUpdate()->firstOrFail();
                $this->trazaConcurrencia($idempotencyKey, 'inicio_transaccion');

                $previoEnTx = DB::table('m03_alta_carga_idempotencia')->where('clave', $clave)->first();
                if ($previoEnTx !== null) {
                    $this->trazaConcurrencia($idempotencyKey, 'replay_idempotencia_'.$previoEnTx->carga_id);

                    return $this->respuestaCarga((int) $previoEnTx->carga_id, (int) $previoEnTx->socio_id, true);
                }

                $existente = CargaFamiliar::query()->where('socio_id', $socioId)->where('run', $runNorm)->first();
                if ($existente !== null) {
                    if (strcasecmp(trim($existente->nombre), $nombre) !== 0) {
                        throw new M11ConflictoException(
                            'CARGA_RUN_YA_VINCULADA',
                            'El RUN ya está vinculado a este socio con otro registro.',
                        );
                    }
                    if (! DB::table('m03_alta_carga_idempotencia')->where('clave', $clave)->exists()) {
                        DB::table('m03_alta_carga_idempotencia')->insert([
                            'clave' => $clave,
                            'socio_id' => $socioId,
                            'carga_id' => $existente->id,
                            'run_normalizado' => $runNorm,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }

                    return $this->respuestaCarga((int) $existente->id, $socioId, true);
                }

                $hoy = now()->startOfDay();
                $fechaInicio = Carbon::parse($fecha)->startOfDay();
                $estado = $fechaInicio->gt($hoy) ? 'programada' : 'vigente';
                $carga = CargaFamiliar::query()->create([
                    'socio_id' => $socioId,
                    'nombre' => $nombre,
                    'run' => $runNorm,
                    'estado' => $estado,
                    'revision_identidad' => 1,
                ]);

                DB::table('carga_familiar_vigencias')->insert([
                    'carga_id' => $carga->id,
                    'desde' => $fecha,
                    'hasta_exclusivo' => null,
                    'fuente' => 'M03_ALTA_POSTERIOR',
                    'resolucion_ref' => 'ALTA|'.$clave,
                    'identidad_version_id' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                DB::table('m03_alta_carga_idempotencia')->insert([
                    'clave' => $clave,
                    'socio_id' => $socioId,
                    'carga_id' => $carga->id,
                    'run_normalizado' => $runNorm,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $this->trazaConcurrencia($idempotencyKey, 'commit_carga_'.$carga->id);

                return $this->respuestaCarga((int) $carga->id, $socioId, false);
            });
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'm03_alta_carga_idempotencia') && str_contains($e->getMessage(), 'UNIQUE')) {
                $previo = DB::table('m03_alta_carga_idempotencia')->where('clave', $clave)->first();
                if ($previo !== null) {
                    return $this->respuestaCarga((int) $previo->carga_id, (int) $previo->socio_id, true);
                }
            }
            if (str_contains($e->getMessage(), 'cargas_familiares_socio_run_unique')) {
                $existente = CargaFamiliar::query()->where('socio_id', $socioId)->where('run', $runNorm)->firstOrFail();

                return $this->respuestaCarga((int) $existente->id, $socioId, true);
            }
            throw $e;
        }
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    private function barreraAntesRecursoSerializa(string $idempotencyKey): void
    {
        $dir = getenv('M03_CONCURRENCIA_BARRIER_DIR');
        if ($dir === false || $dir === '') {
            return;
        }
        $worker = getenv('M03_CONCURRENCIA_WORKER') ?: 'default';
        touch($dir.'/at_recurso_'.$worker);
        $deadline = microtime(true) + 30;
        while (! is_file($dir.'/at_recurso_w1') || ! is_file($dir.'/at_recurso_w2')) {
            if (microtime(true) > $deadline) {
                throw new HttpException(503, 'Barrera de concurrencia at_recurso expirada.');
            }
            usleep(400);
        }
        $this->trazaConcurrencia($idempotencyKey, 'pre_recurso_sincronizado');
    }

    private function trazaConcurrencia(string $clave, string $fase): void
    {
        if (! getenv('M03_CONCURRENCIA_TRACE')) {
            return;
        }
        $worker = getenv('M03_CONCURRENCIA_WORKER') ?: 'default';
        DB::table('m03_concurrencia_traza')->insert([
            'worker' => substr($worker, 0, 32),
            'fase' => substr($fase, 0, 48),
            'idempotency_key' => substr($clave, 0, 120),
            'microtime_us' => (int) (microtime(true) * 1_000_000),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function respuestaCarga(int $cargaId, int $socioId, bool $reutilizada): array
    {
        $carga = CargaFamiliar::query()->findOrFail($cargaId);
        $intervalos = DB::table('carga_familiar_vigencias')->where('carga_id', $cargaId)->count();

        return [
            'status' => 200,
            'body' => [
                'data' => [
                    'carga_id' => $cargaId,
                    'socio_id' => $socioId,
                    'run' => $carga->run,
                    'estado' => $carga->estado,
                    'reutilizada' => $reutilizada,
                    'intervalos' => $intervalos,
                ],
            ],
        ];
    }
}