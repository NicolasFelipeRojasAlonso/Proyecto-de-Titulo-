<?php

namespace App\Services\M14;

use App\Exceptions\M11ConflictoException;
use App\Models\M11MutacionIdempotencia;
use App\Models\User;
use App\Services\M11\AutorizacionCapacidadM11;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class M14ConfiguracionReglasService
{
    public const RECURSO_TIPO = 'configuracion_regla';

    private const PERMISO_CONSULTAR = 'configuracion.regla.consultar';

    private const PERMISO_EDITAR = 'configuracion.regla.editar';

    private const PERMISO_SIMULAR = 'configuracion.regla.simular';

    private const PERMISO_PUBLICAR = 'configuracion.regla.publicar';

    public function __construct(
        private readonly AutorizacionCapacidadM11 $autorizacion,
        private readonly M14ConfiguracionAuditoriaRegistro $auditoria,
        private readonly M14ResolucionVersionService $resolucion,
        private readonly M14CalculoPorcentajeService $calculo,
    ) {}

    /**
     * @return array{data: list<array<string, mixed>>, meta: array<string, mixed>}
     */
    public function listarReglas(User $actor, ?string $clase = null, ?string $fechaRef = null, ?CarbonInterface $ahoraUtc = null): array
    {
        $this->assertPermiso($actor, self::PERMISO_CONSULTAR, $ahoraUtc);
        $fechaRef ??= $this->resolucion->fechaCivil($ahoraUtc);

        $q = DB::table('reglas_configuracion')->orderBy('codigo');
        if ($clase) {
            $q->where('clase', $clase);
        }
        $reglas = $q->get();
        $data = [];
        foreach ($reglas as $regla) {
            $data[] = $this->proyectarReglaResumen($regla, $fechaRef);
        }

        return [
            'data' => $data,
            'meta' => ['fecha_referencia' => $fechaRef, 'total' => count($data)],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function detalleRegla(User $actor, int $reglaId, ?string $fechaReferencia = null, ?CarbonInterface $ahoraUtc = null): array
    {
        $this->assertPermiso($actor, self::PERMISO_CONSULTAR, $ahoraUtc);
        $regla = $this->obligarRegla($reglaId);
        $fechaRef = $fechaReferencia ?? $this->resolucion->fechaCivil($ahoraUtc);

        return array_merge($this->proyectarReglaResumen($regla, $fechaRef), [
            'revision_agenda' => (int) $regla->revision_agenda,
            'versiones' => $this->listarVersionesInterno($reglaId),
            'programaciones' => $this->listarProgramacionesInterno($reglaId),
        ]);
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function crearRegla(
        User $actor,
        string $codigo,
        string $clase,
        string $esquemaCodigo,
        ?CarbonInterface $ahoraUtc = null,
    ): array {
        return DB::transaction(function () use ($actor, $codigo, $clase, $esquemaCodigo, $ahoraUtc) {
            $this->assertPermiso($actor, self::PERMISO_EDITAR, $ahoraUtc);
            if (DB::table('reglas_configuracion')->where('codigo', $codigo)->exists()) {
                throw new M11ConflictoException('CODIGO_DUPLICADO', 'Ya existe una regla con ese código.');
            }
            $id = DB::table('reglas_configuracion')->insertGetId([
                'codigo' => $codigo,
                'clase' => $clase,
                'esquema_codigo' => $esquemaCodigo,
                'revision_agenda' => 0,
                'creado_at' => now('UTC'),
            ]);
            $this->auditoria->registrar('REGLA_CREADA', $actor->id, [
                'regla_id' => $id,
                'codigo' => $codigo,
                'clase' => $clase,
            ]);

            return [
                'status' => 201,
                'body' => ['data' => ['regla_id' => $id, 'codigo' => $codigo, 'clase' => $clase]],
            ];
        });
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function crearVersionBorrador(
        User $actor,
        int $reglaId,
        ?int $desdeVersionId = null,
        ?CarbonInterface $ahoraUtc = null,
    ): array {
        return DB::transaction(function () use ($actor, $reglaId, $desdeVersionId, $ahoraUtc) {
            $this->assertPermiso($actor, self::PERMISO_EDITAR, $ahoraUtc);
            $regla = $this->obligarRegla($reglaId);
            DB::table('reglas_configuracion')->where('id', $reglaId)->lockForUpdate()->first();

            $borrador = DB::table('configuracion_versiones')
                ->where('regla_id', $reglaId)
                ->where('estado', 'BORRADOR')
                ->lockForUpdate()
                ->first();
            if ($borrador) {
                throw new M11ConflictoException('BORRADOR_ABIERTO', 'Ya existe un borrador abierto.');
            }

            $numero = (int) DB::table('configuracion_versiones')->where('regla_id', $reglaId)->max('numero') + 1;
            $datos = $this->plantillaDatos($regla->clase, $regla->codigo);
            if ($desdeVersionId) {
                $origen = DB::table('configuracion_versiones')->where('id', $desdeVersionId)->where('regla_id', $reglaId)->first();
                if ($origen && $origen->estado === 'PUBLICADA') {
                    $datos = json_decode($origen->datos, true, 512, JSON_THROW_ON_ERROR);
                }
            }

            $versionId = DB::table('configuracion_versiones')->insertGetId([
                'regla_id' => $reglaId,
                'numero' => $numero,
                'estado' => 'BORRADOR',
                'revision' => 1,
                'esquema_version' => '1',
                'datos' => json_encode($datos, JSON_THROW_ON_ERROR),
                'hash' => hash('sha256', json_encode($datos)),
                'autor_id' => $actor->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->auditoria->registrar('BORRADOR_EDITADO', $actor->id, [
                'regla_id' => $reglaId,
                'version_id' => $versionId,
                'accion' => 'CREAR',
            ]);

            return [
                'status' => 201,
                'body' => [
                    'data' => [
                        'regla_id' => $reglaId,
                        'version_id' => $versionId,
                        'numero' => $numero,
                        'revision' => 1,
                        'estado' => 'BORRADOR',
                        'datos' => $datos,
                    ],
                ],
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $datosPatch
     * @return array{status: int, body: array<string, mixed>}
     */
    public function editarBorrador(
        User $actor,
        int $reglaId,
        int $versionId,
        int $revisionEsperada,
        array $datosPatch,
        ?CarbonInterface $ahoraUtc = null,
    ): array {
        return DB::transaction(function () use ($actor, $reglaId, $versionId, $revisionEsperada, $datosPatch, $ahoraUtc) {
            $this->assertPermiso($actor, self::PERMISO_EDITAR, $ahoraUtc);
            $version = $this->obligarVersion($reglaId, $versionId);
            if ($version->estado !== 'BORRADOR') {
                throw new M11ConflictoException('VERSION_INMUTABLE', 'La versión publicada no puede editarse.');
            }
            if ((int) $version->revision !== $revisionEsperada) {
                throw new M11ConflictoException('VERSION_OBSOLETA', 'La revisión del borrador no coincide.');
            }

            $datos = json_decode($version->datos, true, 512, JSON_THROW_ON_ERROR);
            foreach ($datosPatch as $k => $v) {
                if (is_array($v) && isset($datos[$k]) && is_array($datos[$k])) {
                    $datos[$k] = array_merge($datos[$k], $v);
                } else {
                    $datos[$k] = $v;
                }
            }
            $nuevaRevision = $revisionEsperada + 1;
            DB::table('configuracion_versiones')->where('id', $versionId)->update([
                'datos' => json_encode($datos, JSON_THROW_ON_ERROR),
                'hash' => hash('sha256', json_encode($datos)),
                'revision' => $nuevaRevision,
                'updated_at' => now(),
            ]);
            $this->auditoria->registrar('BORRADOR_EDITADO', $actor->id, [
                'regla_id' => $reglaId,
                'version_id' => $versionId,
                'revision' => $nuevaRevision,
            ]);

            return [
                'status' => 200,
                'body' => ['data' => ['version_id' => $versionId, 'revision' => $nuevaRevision, 'datos' => $datos]],
            ];
        });
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function descartarBorrador(
        User $actor,
        int $reglaId,
        int $versionId,
        int $revisionEsperada,
        string $motivo,
        ?CarbonInterface $ahoraUtc = null,
    ): array {
        return DB::transaction(function () use ($actor, $reglaId, $versionId, $revisionEsperada, $motivo, $ahoraUtc) {
            $this->assertPermiso($actor, self::PERMISO_EDITAR, $ahoraUtc);
            $version = $this->obligarVersion($reglaId, $versionId);
            if ($version->estado !== 'BORRADOR') {
                throw new M11ConflictoException('VERSION_INMUTABLE', 'Solo se descartan borradores.');
            }
            if ((int) $version->revision !== $revisionEsperada) {
                throw new M11ConflictoException('VERSION_OBSOLETA', 'La revisión del borrador no coincide.');
            }
            DB::table('configuracion_versiones')->where('id', $versionId)->update([
                'estado' => 'DESCARTADA',
                'motivo' => Str::limit($motivo, 500, ''),
                'updated_at' => now(),
            ]);
            $this->auditoria->registrar('BORRADOR_DESCARTADO', $actor->id, [
                'regla_id' => $reglaId,
                'version_id' => $versionId,
            ]);

            return ['status' => 200, 'body' => ['data' => ['version_id' => $versionId, 'estado' => 'DESCARTADA']]];
        });
    }

    /**
     * @param  array<string, mixed>  $entradas
     * @return array<string, mixed>
     */
    public function simular(
        User $actor,
        int $reglaId,
        int $versionId,
        ?string $fechaEval = null,
        array $entradas = [],
        ?CarbonInterface $ahoraUtc = null,
    ): array {
        $this->assertPermiso($actor, self::PERMISO_SIMULAR, $ahoraUtc);
        $version = $this->obligarVersion($reglaId, $versionId);
        $regla = $this->obligarRegla($reglaId);
        $fechaEval ??= $this->resolucion->fechaCivil($ahoraUtc);
        $datos = json_decode($version->datos, true, 512, JSON_THROW_ON_ERROR);
        $modo = $version->estado === 'BORRADOR' ? 'BORRADOR' : 'VIGENTE';

        $calculo = null;
        if ($regla->clase === 'BENEFICIO' && isset($datos['calculo']['metodo']) && $datos['calculo']['metodo'] === 'PORCENTAJE_BASE') {
            $calculo = $this->calculo->calcular(
                $this->resolucion,
                (string) $datos['calculo']['base_codigo'],
                (string) $datos['calculo']['tasa_pct'],
                $fechaEval,
                (string) ($datos['calculo']['redondeo_codigo'] ?? 'HALF_UP'),
            );
        }

        return [
            'data' => [
                'modo' => $modo,
                'fecha_evaluacion' => $fechaEval,
                'version_id' => $versionId,
                'version_numero' => (int) $version->numero,
                'version_estado' => $version->estado,
                'entradas' => $entradas,
                'calculo' => $calculo,
                'motivos' => isset($calculo['code']) ? [$calculo['code']] : [],
            ],
        ];
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function publicar(
        User $actor,
        int $reglaId,
        int $versionId,
        int $revisionEsperada,
        int $revisionAgendaEsperada,
        string $fechaDesde,
        string $fuenteRef,
        string $motivo,
        ?int $evidenciaId,
        string $idempotencyKey,
        ?CarbonInterface $ahoraUtc = null,
    ): array {
        $clave = trim($idempotencyKey);
        if ($clave === '') {
            throw new \InvalidArgumentException('Idempotency-Key vacía');
        }
        $huella = hash('sha256', implode('|', [$reglaId, $versionId, $revisionEsperada, $fechaDesde, $fuenteRef, $motivo]));
        $previo = $this->buscarIdempotencia($actor, 'CONFIG_PUBLICAR', $versionId, $clave);
        if ($previo !== null) {
            $body = $previo->resultado;
            if (($body['huella_esperada'] ?? '') !== $huella) {
                throw new M11ConflictoException('IDEMPOTENCIA_CONFLICTO', 'La clave idempotente ya se usó con otro contenido.');
            }

            return ['status' => (int) $previo->http_status, 'body' => $body['respuesta'] ?? $body];
        }

        try {
            return DB::transaction(function () use (
                $actor, $reglaId, $versionId, $revisionEsperada, $revisionAgendaEsperada, $fechaDesde, $fuenteRef, $motivo, $evidenciaId, $clave, $huella, $ahoraUtc
            ) {
                return $this->transaccionPublicarVersion(
                    $actor, $reglaId, $versionId, $revisionEsperada, $revisionAgendaEsperada, $fechaDesde, $fuenteRef, $motivo, $evidenciaId, $clave, $huella, $ahoraUtc
                );
            });
        } catch (M11ConflictoException $e) {
            if (in_array($e->codigo, ['VERSION_INMUTABLE', 'FECHA_OCUPADA', 'VERSION_OBSOLETA'], true)) {
                $rejugada = $this->rejugarIdempotenciaPublicarSiExiste($actor, $versionId, $clave, $huella);
                if ($rejugada !== null) {
                    return $rejugada;
                }
                if ($e->codigo !== 'VERSION_OBSOLETA') {
                    throw $e;
                }

                return $this->resolverConflictoPublicacionTrasContencion(
                    $actor, $reglaId, $versionId, $fechaDesde, $clave, $huella
                );
            }

            throw $e;
        } catch (QueryException $e) {
            if (! $this->esSqliteBloqueo($e)) {
                throw $e;
            }

            return $this->resolverConflictoPublicacionTrasContencion(
                $actor, $reglaId, $versionId, $fechaDesde, $clave, $huella
            );
        }
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    private function transaccionPublicarVersion(
        User $actor,
        int $reglaId,
        int $versionId,
        int $revisionEsperada,
        int $revisionAgendaEsperada,
        string $fechaDesde,
        string $fuenteRef,
        string $motivo,
        ?int $evidenciaId,
        string $clave,
        string $huella,
        ?CarbonInterface $ahoraUtc,
    ): array {
        $this->assertPermiso($actor, self::PERMISO_PUBLICAR, $ahoraUtc);
        $regla = $this->obligarRegla($reglaId);
        DB::table('reglas_configuracion')->where('id', $reglaId)->lockForUpdate()->first();
        if ((int) $regla->revision_agenda !== $revisionAgendaEsperada) {
            throw new M11ConflictoException('VERSION_OBSOLETA', 'La revisión de agenda no coincide.');
        }

        $version = $this->obligarVersion($reglaId, $versionId);
        if ($version->estado !== 'BORRADOR') {
            throw new M11ConflictoException('VERSION_INMUTABLE', 'Solo se publican borradores.');
        }
        if ((int) $version->revision !== $revisionEsperada) {
            throw new M11ConflictoException('VERSION_OBSOLETA', 'La revisión del borrador no coincide.');
        }

        $ocupada = DB::table('configuracion_programaciones')
            ->where('regla_id', $reglaId)
            ->where('tipo', 'ACTIVAR')
            ->whereNull('cancelada_at')
            ->where('fecha_desde', $fechaDesde)
            ->exists();
        if ($ocupada) {
            throw new M11ConflictoException('FECHA_OCUPADA', 'Ya existe una programación en esa fecha.');
        }

        $publicadoAt = ($ahoraUtc ?? now('UTC'))->copy()->timezone('UTC');
        DB::table('configuracion_versiones')->where('id', $versionId)->update([
            'estado' => 'PUBLICADA',
            'fuente_ref' => $fuenteRef,
            'motivo' => Str::limit($motivo, 500, ''),
            'evidencia_id' => $evidenciaId,
            'publicado_por' => $actor->id,
            'publicado_at' => $publicadoAt,
            'updated_at' => now(),
        ]);

        $programacionId = DB::table('configuracion_programaciones')->insertGetId([
            'regla_id' => $reglaId,
            'version_id' => $versionId,
            'fecha_desde' => $fechaDesde,
            'tipo' => 'ACTIVAR',
            'dia_habilitado' => $fechaDesde,
            'creada_at' => $publicadoAt,
            'actor_id' => $actor->id,
            'evidencia_id' => $evidenciaId,
        ]);

        $nuevaAgenda = $revisionAgendaEsperada + 1;
        DB::table('reglas_configuracion')->where('id', $reglaId)->update([
            'revision_agenda' => $nuevaAgenda,
        ]);

        $hoy = $this->resolucion->fechaCivil($ahoraUtc);
        $estadoEfectivo = $fechaDesde > $hoy ? 'PROGRAMADA' : 'VIGENTE';

        $this->auditoria->registrar('REGLA_PUBLICADA', $actor->id, [
            'regla_id' => $reglaId,
            'version_id' => $versionId,
            'programacion_id' => $programacionId,
            'fecha_desde' => $fechaDesde,
            'publicado_at' => $publicadoAt->toIso8601String(),
        ], (string) Str::uuid());

        $body = [
            'data' => [
                'regla_id' => $reglaId,
                'version_id' => $versionId,
                'numero' => (int) $version->numero,
                'programacion_id' => $programacionId,
                'estado_version' => 'PUBLICADA',
                'estado_efectivo' => $estadoEfectivo,
                'fecha_desde' => $fechaDesde,
                'revision_agenda' => $nuevaAgenda,
            ],
        ];
        $this->persistirIdempotencia($actor, $clave, 'CONFIG_PUBLICAR', $versionId, 201, $huella, $body);

        return ['status' => 201, 'body' => $body];
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    /**
     * @return array{status: int, body: array<string, mixed>}|null
     */
    private function rejugarIdempotenciaPublicarSiExiste(User $actor, int $versionId, string $clave, string $huella, int $reintentos = 50): ?array
    {
        $previo = null;
        for ($intento = 0; $intento < $reintentos; $intento++) {
            $previo = $this->buscarIdempotencia($actor, 'CONFIG_PUBLICAR', $versionId, $clave);
            if ($previo !== null) {
                break;
            }
            usleep(100_000);
        }
        if ($previo === null) {
            return null;
        }
        $body = $previo->resultado;
        if (($body['huella_esperada'] ?? '') !== $huella) {
            throw new M11ConflictoException('IDEMPOTENCIA_CONFLICTO', 'La clave idempotente ya se usó con otro contenido.');
        }

        return ['status' => (int) $previo->http_status, 'body' => $body['respuesta'] ?? $body];
    }

    private function resolverConflictoPublicacionTrasContencion(
        User $actor,
        int $reglaId,
        int $versionId,
        string $fechaDesde,
        string $clave,
        string $huella,
    ): array {
        $rejugada = $this->rejugarIdempotenciaPublicarSiExiste($actor, $versionId, $clave, $huella);
        if ($rejugada !== null) {
            return $rejugada;
        }

        $version = DB::table('configuracion_versiones')->where('id', $versionId)->where('regla_id', $reglaId)->first();
        if ($version !== null && (string) $version->estado !== 'BORRADOR') {
            throw new M11ConflictoException('VERSION_INMUTABLE', 'Solo se publican borradores.');
        }

        $ocupada = DB::table('configuracion_programaciones')
            ->where('regla_id', $reglaId)
            ->where('tipo', 'ACTIVAR')
            ->whereNull('cancelada_at')
            ->where('fecha_desde', $fechaDesde)
            ->exists();
        if ($ocupada) {
            throw new M11ConflictoException('FECHA_OCUPADA', 'Ya existe una programación en esa fecha.');
        }

        $rejugada = $this->rejugarIdempotenciaPublicarSiExiste($actor, $versionId, $clave, $huella, 40);
        if ($rejugada !== null) {
            return $rejugada;
        }

        throw new M11ConflictoException('VERSION_INMUTABLE', 'La publicación concurrente ya consumió el borrador.');
    }

    private function esSqliteBloqueo(QueryException $e): bool
    {
        $msg = $e->getMessage();

        return str_contains($msg, 'database is locked') || str_contains($msg, 'SQLSTATE[HY000]: General error: 5');
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function cancelarProgramacion(
        User $actor,
        int $reglaId,
        int $hitoId,
        int $revisionAgendaEsperada,
        string $causal,
        ?CarbonInterface $ahoraUtc = null,
    ): array {
        return DB::transaction(function () use ($actor, $reglaId, $hitoId, $revisionAgendaEsperada, $causal, $ahoraUtc) {
            $this->assertPermiso($actor, self::PERMISO_PUBLICAR, $ahoraUtc);
            $regla = $this->obligarRegla($reglaId);
            if ((int) $regla->revision_agenda !== $revisionAgendaEsperada) {
                throw new M11ConflictoException('VERSION_OBSOLETA', 'La revisión de agenda no coincide.');
            }
            $hito = DB::table('configuracion_programaciones')
                ->where('id', $hitoId)
                ->where('regla_id', $reglaId)
                ->lockForUpdate()
                ->first();
            if (! $hito || $hito->cancelada_at) {
                throw new M11ConflictoException('ESTADO_INVALIDO', 'Programación no cancelable.');
            }
            $hoy = $this->resolucion->fechaCivil($ahoraUtc);
            if ((string) $hito->fecha_desde <= $hoy) {
                throw new M11ConflictoException('ESTADO_INVALIDO', 'Solo se cancelan hitos con fecha efectiva futura.');
            }

            DB::table('configuracion_programaciones')->where('id', $hitoId)->update([
                'cancelada_at' => ($ahoraUtc ?? now('UTC')),
                'causal' => Str::limit($causal, 500, ''),
                'dia_habilitado' => null,
            ]);
            $nuevaAgenda = $revisionAgendaEsperada + 1;
            DB::table('reglas_configuracion')->where('id', $reglaId)->update(['revision_agenda' => $nuevaAgenda]);

            $this->auditoria->registrar('PROGRAMACION_CANCELADA', $actor->id, [
                'regla_id' => $reglaId,
                'programacion_id' => $hitoId,
            ]);

            return [
                'status' => 200,
                'body' => ['data' => ['programacion_id' => $hitoId, 'revision_agenda' => $nuevaAgenda]],
            ];
        });
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listarProgramaciones(User $actor, int $reglaId, ?CarbonInterface $ahoraUtc = null): array
    {
        $this->assertPermiso($actor, self::PERMISO_CONSULTAR, $ahoraUtc);

        return $this->listarProgramacionesInterno($reglaId);
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function programarCierre(
        User $actor,
        int $reglaId,
        int $revisionAgendaEsperada,
        string $fechaDesde,
        string $causal,
        ?int $evidenciaId,
        string $idempotencyKey,
        ?CarbonInterface $ahoraUtc = null,
    ): array {
        $clave = trim($idempotencyKey);
        if ($clave === '') {
            throw new \InvalidArgumentException('Idempotency-Key vacía');
        }
        $huella = hash('sha256', implode('|', [$reglaId, $revisionAgendaEsperada, $fechaDesde, $causal, $evidenciaId]));
        $previo = $this->buscarIdempotencia($actor, 'CONFIG_CERRAR', $reglaId, $clave);
        if ($previo !== null) {
            $body = $previo->resultado;
            if (($body['huella_esperada'] ?? '') !== $huella) {
                throw new M11ConflictoException('IDEMPOTENCIA_CONFLICTO', 'La clave idempotente ya se usó con otro contenido.');
            }

            return ['status' => (int) $previo->http_status, 'body' => $body['respuesta'] ?? $body];
        }

        return DB::transaction(function () use (
            $actor, $reglaId, $revisionAgendaEsperada, $fechaDesde, $causal, $evidenciaId, $clave, $huella, $ahoraUtc
        ) {
            $this->assertPermiso($actor, self::PERMISO_PUBLICAR, $ahoraUtc);
            $regla = $this->obligarRegla($reglaId);
            DB::table('reglas_configuracion')->where('id', $reglaId)->lockForUpdate()->first();
            if ((int) $regla->revision_agenda !== $revisionAgendaEsperada) {
                throw new M11ConflictoException('VERSION_OBSOLETA', 'La revisión de agenda no coincide.');
            }

            $ocupada = DB::table('configuracion_programaciones')
                ->where('regla_id', $reglaId)
                ->whereNull('cancelada_at')
                ->where('fecha_desde', $fechaDesde)
                ->exists();
            if ($ocupada) {
                throw new M11ConflictoException('FECHA_OCUPADA', 'Ya existe una programación en esa fecha.');
            }

            $creadaAt = ($ahoraUtc ?? now('UTC'))->copy()->timezone('UTC');
            $programacionId = DB::table('configuracion_programaciones')->insertGetId([
                'regla_id' => $reglaId,
                'version_id' => null,
                'fecha_desde' => $fechaDesde,
                'tipo' => 'CERRAR',
                'dia_habilitado' => $fechaDesde,
                'creada_at' => $creadaAt,
                'actor_id' => $actor->id,
                'evidencia_id' => $evidenciaId,
                'causal' => Str::limit($causal, 500, ''),
            ]);

            $nuevaAgenda = $revisionAgendaEsperada + 1;
            DB::table('reglas_configuracion')->where('id', $reglaId)->update(['revision_agenda' => $nuevaAgenda]);

            $estado = $this->resolucion->resolverEstadoAgenda($reglaId, $this->resolucion->fechaCivil($ahoraUtc));

            $this->auditoria->registrar('REGLA_CERRADA', $actor->id, [
                'regla_id' => $reglaId,
                'programacion_id' => $programacionId,
                'fecha_desde' => $fechaDesde,
                'causal' => $causal,
            ], (string) Str::uuid());

            $body = [
                'data' => [
                    'regla_id' => $reglaId,
                    'programacion_id' => $programacionId,
                    'tipo' => 'CERRAR',
                    'fecha_desde' => $fechaDesde,
                    'estado_efectivo' => $estado['estado_efectivo'],
                    'revision_agenda' => $nuevaAgenda,
                ],
            ];
            $this->persistirIdempotencia($actor, $clave, 'CONFIG_CERRAR', $reglaId, 201, $huella, $body);

            return ['status' => 201, 'body' => $body];
        });
    }

    private function assertPermiso(User $user, string $codigo, ?CarbonInterface $ahoraUtc): void
    {
        if (! $this->autorizacion->autorizar($user, $codigo, null, [], $ahoraUtc)) {
            abort(403, 'Sin capacidad '.$codigo);
        }
    }

    private function obligarRegla(int $id): object
    {
        $regla = DB::table('reglas_configuracion')->where('id', $id)->first();
        if (! $regla) {
            abort(404);
        }

        return $regla;
    }

    private function obligarVersion(int $reglaId, int $versionId): object
    {
        $version = DB::table('configuracion_versiones')
            ->where('id', $versionId)
            ->where('regla_id', $reglaId)
            ->first();
        if (! $version) {
            abort(404);
        }

        return $version;
    }

    /**
     * @return array<string, mixed>
     */
    private function proyectarReglaResumen(object $regla, string $fechaRef): array
    {
        $borrador = DB::table('configuracion_versiones')
            ->where('regla_id', $regla->id)
            ->where('estado', 'BORRADOR')
            ->orderByDesc('numero')
            ->first();
        $agenda = $this->resolucion->resolverEstadoAgenda((int) $regla->id, $fechaRef);
        $vigente = $this->resolucion->versionVigenteProgramada((int) $regla->id, $fechaRef);
        $programada = $this->resolucion->proximaProgramada((int) $regla->id, $fechaRef);

        $estado = $agenda['estado_efectivo'];
        if ($estado === 'INACTIVA' && $borrador && $programada === null && $vigente === null) {
            $estado = 'BORRADOR';
        }

        return [
            'regla_id' => (int) $regla->id,
            'codigo' => $regla->codigo,
            'clase' => $regla->clase,
            'esquema_codigo' => $regla->esquema_codigo,
            'estado_efectivo' => $estado,
            'version_vigente_numero' => $vigente['numero'] ?? null,
            'version_programada_numero' => $programada['numero'] ?? null,
            'fecha_vigente_desde' => $vigente['fecha_desde'] ?? null,
            'fecha_programada_desde' => $programada['fecha_desde'] ?? null,
            'borrador_version_id' => $borrador ? (int) $borrador->id : null,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function listarVersionesInterno(int $reglaId): array
    {
        return DB::table('configuracion_versiones')
            ->where('regla_id', $reglaId)
            ->orderByDesc('numero')
            ->get()
            ->map(fn ($v) => [
                'version_id' => (int) $v->id,
                'numero' => (int) $v->numero,
                'estado' => $v->estado,
                'revision' => (int) $v->revision,
                'publicado_at' => $v->publicado_at,
                'fuente_ref' => $v->fuente_ref,
            ])
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function listarProgramacionesInterno(int $reglaId): array
    {
        return DB::table('configuracion_programaciones')
            ->where('regla_id', $reglaId)
            ->orderByDesc('fecha_desde')
            ->get()
            ->map(fn ($p) => [
                'programacion_id' => (int) $p->id,
                'version_id' => $p->version_id ? (int) $p->version_id : null,
                'fecha_desde' => $p->fecha_desde,
                'tipo' => $p->tipo,
                'cancelada_at' => $p->cancelada_at,
                'causal' => $p->causal,
            ])
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function plantillaDatos(string $clase, string $codigo): array
    {
        if ($clase === 'BASE' && $codigo === 'GRADO_15') {
            return [
                'concepto' => 'Grado 15 · demostración sintética (PV-04 pendiente)',
                'base_clp' => 401004,
                'moneda' => 'CLP',
                'periodo_inicio' => '2026-01-01',
                'periodo_fin_exclusivo' => '2027-01-01',
                'fuente_ref' => 'Acuerdo ficticio DEMO-CFG-12',
            ];
        }
        if ($clase === 'BASE' && $codigo === 'BASE_NACIMIENTO') {
            return [
                'concepto' => 'Base nacimiento · ejemplo M05',
                'base_clp' => 400_000,
                'moneda' => 'CLP',
                'periodo_inicio' => '2026-01-01',
                'periodo_fin_exclusivo' => '2027-01-01',
                'fuente_ref' => 'DEMO-M05-BASE',
            ];
        }
        if ($clase === 'BENEFICIO' && $codigo === 'NACIMIENTO') {
            return [
                'modalidad' => 'INDIVIDUAL',
                'etiqueta' => 'Nacimiento',
                'calculo' => [
                    'metodo' => 'PORCENTAJE_BASE',
                    'tasa_pct' => '20.0000',
                    'base_codigo' => 'BASE_NACIMIENTO',
                    'criterio_periodo' => 'FECHA_EVENTO',
                    'redondeo_codigo' => 'HALF_UP',
                ],
                'requisitos_documento' => ['certificado_nacimiento'],
                'requiere_carga' => true,
                'otorgamiento_unidad' => 'EVENTO',
            ];
        }
        if ($clase === 'BASE' && $codigo === 'BASE_ESCOLARIDAD') {
            return [
                'concepto' => 'Base escolaridad · ejemplo M05',
                'base_clp' => 400_000,
                'moneda' => 'CLP',
                'periodo_inicio' => '2026-01-01',
                'periodo_fin_exclusivo' => '2027-01-01',
                'fuente_ref' => 'DEMO-M05-ESC',
            ];
        }
        if ($clase === 'BENEFICIO' && $codigo === 'ESCOLARIDAD') {
            return [
                'modalidad' => 'INDIVIDUAL',
                'etiqueta' => 'Escolaridad',
                'referencia_devengo' => 'PRIMERA_QUINCENA_ABRIL',
                'calculo' => [
                    'metodo' => 'PORCENTAJE_BASE',
                    'tasa_pct' => '8.0000',
                    'base_codigo' => 'BASE_ESCOLARIDAD',
                    'criterio_periodo' => 'FECHA_REFERENCIA',
                    'redondeo_codigo' => 'HALF_UP',
                ],
                'elegibilidad' => [
                    'edad_max_inclusive_anos' => 24,
                    'fecha_evaluacion_edad' => '2026-03-15',
                ],
                'requisitos_documento' => ['certificado_alumno_regular'],
                'requiere_carga' => true,
                'otorgamiento_unidad' => 'PERIODO_ESCOLAR',
            ];
        }
        if ($clase === 'BASE' && $codigo === 'BASE_FALLECIMIENTO_FAMILIAR') {
            return [
                'concepto' => 'Base fallecimiento familiar · ejemplo M05',
                'base_clp' => 400_000,
                'moneda' => 'CLP',
                'periodo_inicio' => '2026-01-01',
                'periodo_fin_exclusivo' => '2027-01-01',
                'fuente_ref' => 'DEMO-M05-FALL',
            ];
        }
        if ($clase === 'BENEFICIO' && $codigo === 'FALLECIMIENTO_FAMILIAR') {
            return [
                'modalidad' => 'INDIVIDUAL',
                'etiqueta' => 'Fallecimiento familiar',
                'calculo' => [
                    'metodo' => 'PORCENTAJE_BASE',
                    'tasa_pct' => '25.0000',
                    'base_codigo' => 'BASE_FALLECIMIENTO_FAMILIAR',
                    'criterio_periodo' => 'FECHA_EVENTO',
                    'redondeo_codigo' => 'HALF_UP',
                ],
                'requisitos_documento' => ['certificado_defuncion'],
                'requiere_carga' => true,
                'otorgamiento_unidad' => 'EVENTO',
            ];
        }
        if ($clase === 'BASE' && $codigo === 'BASE_ENFERMEDAD_CATASTROFICA') {
            return [
                'concepto' => 'Base enfermedad catastrófica · ejemplo M05',
                'base_clp' => 400_000,
                'moneda' => 'CLP',
                'periodo_inicio' => '2026-01-01',
                'periodo_fin_exclusivo' => '2027-01-01',
                'fuente_ref' => 'DEMO-M05-CAT',
            ];
        }
        if ($clase === 'BENEFICIO' && $codigo === 'ENFERMEDAD_CATASTROFICA') {
            return [
                'modalidad' => 'INDIVIDUAL',
                'etiqueta' => 'Enfermedad catastrófica',
                'clasificacion_operativa_defecto' => 'CATASTROFICA_POR_VALIDAR',
                'calculo' => [
                    'metodo' => 'PORCENTAJE_BASE',
                    'tasa_pct' => '100.0000',
                    'base_codigo' => 'BASE_ENFERMEDAD_CATASTROFICA',
                    'criterio_periodo' => 'FECHA_EVENTO',
                    'redondeo_codigo' => 'HALF_UP',
                ],
                'requisitos_documento' => ['certificado_especialista', 'informe_especialista'],
                'requisitos_documento_uno_de' => true,
                'requiere_carga' => false,
                'otorgamiento_unidad' => 'EVENTO',
            ];
        }
        if ($clase === 'BASE' && $codigo === 'BASE_CATASTROFE_SINIESTRO') {
            return [
                'concepto' => 'Base catástrofe/siniestro · ejemplo M05',
                'base_clp' => 400_000,
                'moneda' => 'CLP',
                'periodo_inicio' => '2026-01-01',
                'periodo_fin_exclusivo' => '2027-01-01',
                'fuente_ref' => 'DEMO-M05-SIN',
            ];
        }
        if ($clase === 'BENEFICIO' && $codigo === 'CATASTROFE_SINIESTRO') {
            return [
                'modalidad' => 'INDIVIDUAL',
                'etiqueta' => 'Catástrofe o siniestro',
                'fuentes_informe_admitidas' => ['FIBE', 'BOMBEROS', 'DIDECO'],
                'calculo' => [
                    'metodo' => 'PORCENTAJE_BASE',
                    'tasa_pct' => '50.0000',
                    'base_codigo' => 'BASE_CATASTROFE_SINIESTRO',
                    'criterio_periodo' => 'FECHA_EVENTO',
                    'redondeo_codigo' => 'HALF_UP',
                ],
                'requisitos_documento' => ['certificado_fibe', 'informe_tecnico_institucion'],
                'requisitos_documento_uno_de' => true,
                'requiere_carga' => false,
                'otorgamiento_unidad' => 'EVENTO',
            ];
        }
        if ($clase === 'BASE' && $codigo === 'BASE_FALLECIMIENTO_AFILIADO') {
            return [
                'concepto' => 'Base fallecimiento afiliado · ejemplo M05',
                'base_clp' => 400_000,
                'moneda' => 'CLP',
                'periodo_inicio' => '2026-01-01',
                'periodo_fin_exclusivo' => '2027-01-01',
                'fuente_ref' => 'DEMO-M05-FALL-AFIL',
            ];
        }
        if ($clase === 'BENEFICIO' && $codigo === 'FALLECIMIENTO_AFILIADO') {
            return [
                'modalidad' => 'INDIVIDUAL',
                'etiqueta' => 'Fallecimiento del afiliado',
                'elegibilidad' => ['fecha_referencia_m02' => '2026-06-01'],
                'calculo' => [
                    'metodo' => 'PORCENTAJE_BASE',
                    'tasa_pct' => '50.0000',
                    'base_codigo' => 'BASE_FALLECIMIENTO_AFILIADO',
                    'criterio_periodo' => 'FECHA_EVENTO',
                    'redondeo_codigo' => 'HALF_UP',
                ],
                'requisitos_documento' => ['certificado_defuncion_afiliado'],
                'requiere_carga' => false,
                'otorgamiento_unidad' => 'EVENTO',
            ];
        }
        if ($clase === 'BENEFICIO' && $codigo === 'NAVIDAD') {
            return [
                'modalidad' => 'LOTE',
                'calculo' => [
                    'metodo' => 'PORCENTAJE_BASE',
                    'tasa_pct' => '12.5000',
                    'base_codigo' => 'GRADO_15',
                    'criterio_periodo' => 'PERIODO_LOTE',
                    'redondeo_codigo' => 'HALF_UP',
                ],
            ];
        }
        if ($clase === 'BENEFICIO' && $codigo === 'VACACIONES') {
            return [
                'modalidad' => 'INDIVIDUAL',
                'etiqueta' => 'Vacaciones',
                'calculo' => [
                    'metodo' => 'PORCENTAJE_BASE',
                    'tasa_pct' => '15.0000',
                    'base_codigo' => 'GRADO_15',
                    'criterio_periodo' => 'PERIODO_LOTE',
                    'redondeo_codigo' => 'HALF_UP',
                ],
            ];
        }

        return [];
    }

    private function buscarIdempotencia(User $actor, string $accion, int $recursoId, string $clave): ?M11MutacionIdempotencia
    {
        return M11MutacionIdempotencia::query()
            ->where('actor_id', $actor->id)
            ->where('accion', $accion)
            ->where('recurso_tipo', self::RECURSO_TIPO)
            ->where('recurso_id', $recursoId)
            ->where('clave', $clave)
            ->first();
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function persistirIdempotencia(User $actor, string $clave, string $accion, int $recursoId, int $status, string $huella, array $body): void
    {
        M11MutacionIdempotencia::query()->create([
            'clave' => $clave,
            'actor_id' => $actor->id,
            'accion' => $accion,
            'recurso_tipo' => self::RECURSO_TIPO,
            'recurso_id' => $recursoId,
            'http_status' => $status,
            'resultado' => ['huella_esperada' => $huella, 'respuesta' => $body],
        ]);
    }
}