<?php

namespace App\Services\M06;

use App\Exceptions\M11ConflictoException;
use App\Models\M06ImportacionBonos;
use App\Models\M06Liquidacion;
use App\Support\BeneficioClaveOtorgamiento;
use App\Models\M06LiquidacionPartida;
use App\Models\M06LiquidacionRevision;
use App\Models\M11MutacionIdempotencia;
use App\Models\Socio;
use App\Models\User;
use App\Services\Finanzas\ComprobantePrivadoService;
use App\Services\M14\M14CalculoPorcentajeService;
use App\Services\M14\M14ResolucionVersionService;
use App\Services\Reembolso\ReglasReembolso;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class M06LiquidacionBonosService
{
    public const RECURSO_LIQUIDACION = 'm06_liquidacion';

    private const ACCION_CONFIRMAR = 'M06_CONFIRMAR_LIQUIDACION';

    public function __construct(
        private readonly M06BonosAccesoM11 $acceso,
        private readonly M06BonosAuditoriaRegistro $auditoria,
        private readonly M14ResolucionVersionService $resolucion,
        private readonly M14CalculoPorcentajeService $calculo,
        private readonly ComprobantePrivadoService $comprobantes,
    ) {}

    /**
     * @return array{data: list<array<string, mixed>>, meta: array<string, mixed>}
     */
    public function listar(User $actor, int $page = 1, int $perPage = 20): array
    {
        $this->acceso->puedeConsultar($actor);
        $perPage = min(max($perPage, 1), 100);
        $paginator = M06Liquidacion::query()->orderByDesc('id')->paginate($perPage, ['*'], 'page', $page);

        return [
            'data' => collect($paginator->items())->map(fn (M06Liquidacion $l) => $this->proyectarLiquidacion($l))->all(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ];
    }

    /**
     * @return array{data: array<string, mixed>}
     */
    public function detalle(User $actor, int $id): array
    {
        $this->acceso->puedeConsultar($actor);

        return ['data' => $this->proyectarLiquidacion($this->obligarLiquidacion($id), true)];
    }

    /**
     * @param  array{beneficio_codigo: string, periodo_clave: string, fecha_corte: string, fecha_referencia_regla: string, respaldo_documento_id: int}  $payload
     * @return array{status: int, body: array<string, mixed>}
     */
    public function crear(User $actor, array $payload): array
    {
        $this->acceso->puedePreparar($actor);
        $codigo = strtoupper(trim($payload['beneficio_codigo']));
        if (! in_array($codigo, ['INVIERNO', 'NAVIDAD', 'VACACIONES'], true)) {
            throw new HttpException(422, 'Beneficio no habilitado en esta entrega.');
        }
        try {
            $this->comprobantes->validarPresente((int) $payload['respaldo_documento_id']);
        } catch (\DomainException $e) {
            throw new HttpException(422, $e->getMessage());
        }

        $liquidacion = M06Liquidacion::query()->create([
            'beneficio_codigo' => $codigo,
            'periodo_clave' => trim($payload['periodo_clave']),
            'fecha_corte' => $payload['fecha_corte'],
            'fecha_referencia_regla' => $payload['fecha_referencia_regla'],
            'estado' => 'BORRADOR',
            'version' => 1,
            'respaldo_documento_id' => (int) $payload['respaldo_documento_id'],
            'origen_candidatos' => in_array($codigo, ['NAVIDAD', 'VACACIONES'], true) ? 'EXCEL' : 'PADRON',
            'creado_por' => $actor->id,
        ]);

        return ['status' => 201, 'body' => ['data' => $this->proyectarLiquidacion($liquidacion)]];
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function cargarPadron(User $actor, int $liquidacionId): array
    {
        $this->acceso->puedePreparar($actor);
        $liquidacion = $this->obligarLiquidacion($liquidacionId);
        if ($liquidacion->beneficio_codigo !== 'INVIERNO') {
            throw new HttpException(422, 'El padrón M02 aplica solo a liquidaciones Invierno.');
        }
        if ($liquidacion->estado === 'CONFIRMADA') {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'La liquidación ya está confirmada.');
        }

        $corte = Carbon::parse($liquidacion->fecha_corte->toDateString())->startOfDay();
        $socios = Socio::query()->with('user')->orderBy('id')->get();

        return DB::transaction(function () use ($liquidacion, $socios, $corte, $actor, $liquidacionId) {
            DB::table('m06_liquidacion_candidatos')->where('liquidacion_id', $liquidacion->id)->delete();

            $incluidos = 0;
            $excluidos = 0;
            foreach ($socios as $socio) {
                $eval = $this->evaluarInvierno($socio, $corte, $liquidacion->periodo_clave);
                DB::table('m06_liquidacion_candidatos')->insert([
                    'liquidacion_id' => $liquidacion->id,
                    'socio_id' => $socio->id,
                    'decision' => $eval['decision'],
                    'motivo' => $eval['motivo'],
                    'hechos_m02' => json_encode($eval['hechos'], JSON_THROW_ON_ERROR),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                if ($eval['decision'] === 'INCLUIDO') {
                    $incluidos++;
                } else {
                    $excluidos++;
                }
            }

            $liquidacion->candidatos_generados_at = now();
            $liquidacion->save();

            $operacionId = hash('sha256', 'M06|PADRON|'.$liquidacion->id);
            $this->auditoria->registrar('PADRON_CARGADO', $actor->id, [
                'liquidacion_id' => $liquidacion->id,
                'incluidos' => $incluidos,
                'excluidos' => $excluidos,
            ], (string) $liquidacion->id, $operacionId);

            return [
                'status' => 200,
                'body' => [
                    'data' => [
                        'liquidacion_id' => (int) $liquidacion->id,
                        'incluidos' => $incluidos,
                        'excluidos' => $excluidos,
                        'candidatos' => $this->listarCandidatos($liquidacionId),
                    ],
                ],
            ];
        });
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function calcular(User $actor, int $liquidacionId): array
    {
        $this->acceso->puedeCalcular($actor);
        $liquidacion = $this->obligarLiquidacion($liquidacionId);
        if ($liquidacion->candidatos_generados_at === null) {
            throw new HttpException(422, 'Debe cargar el padrón o importar Excel antes de calcular.');
        }
        if ($liquidacion->estado === 'CONFIRMADA') {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'Liquidación confirmada.');
        }

        $calcRegla = $this->resolverCalculoBeneficio($liquidacion);
        if (isset($calcRegla['code'])) {
            throw new M11ConflictoException($calcRegla['code'], 'No hay configuración vigente para calcular.');
        }

        return DB::transaction(function () use ($liquidacion, $calcRegla, $actor) {
            $numero = (int) M06LiquidacionRevision::query()->where('liquidacion_id', $liquidacion->id)->max('numero') + 1;
            $revision = M06LiquidacionRevision::query()->create([
                'liquidacion_id' => $liquidacion->id,
                'numero' => $numero,
                'estado' => 'CALCULADA',
                'regla_version_id' => $calcRegla['regla_version_id'],
                'programacion_id' => $calcRegla['programacion_id'],
                'base_version_id' => $calcRegla['base_version_id'],
                'calculada_at' => now(),
            ]);

            $candidatos = DB::table('m06_liquidacion_candidatos')
                ->where('liquidacion_id', $liquidacion->id)
                ->orderBy('socio_id')
                ->get();

            $incluidas = 0;
            $excluidas = 0;
            $bloqueantes = 0;
            if ($liquidacion->importacion_activa_id !== null) {
                $bloqueantes = (int) M06ImportacionBonos::query()
                    ->where('id', $liquidacion->importacion_activa_id)
                    ->value('incidencias_bloqueantes');
            }
            $total = 0;

            foreach ($candidatos as $c) {
                $importe = 0;
                $base = null;
                $tasa = null;
                $exacto = null;
                $bloqueante = false;
                $hechos = json_decode($c->hechos_m02, true) ?? [];
                if ($c->decision === 'INCLUIDO') {
                    $importe = (int) $calcRegla['calculo']['importe_redondeado_clp'];
                    $base = (int) $calcRegla['calculo']['base_clp'];
                    $tasa = (string) $calcRegla['calculo']['tasa_pct'];
                    $exacto = (string) $calcRegla['calculo']['importe_exacto_clp'];
                    $total += $importe;
                    $incluidas++;
                    $ref = $hechos['importe_referencia_clp'] ?? null;
                    if ($ref !== null && (int) $ref !== $importe) {
                        $hechos['contraste_importe_referencia'] = [
                            'importe_archivo_clp' => (int) $ref,
                            'importe_servidor_clp' => $importe,
                            'coincide' => false,
                        ];
                    }
                } else {
                    $excluidas++;
                    if (($hechos['incidencia_bloqueante'] ?? false) === true) {
                        $bloqueante = true;
                    }
                }

                M06LiquidacionPartida::query()->create([
                    'revision_id' => $revision->id,
                    'socio_id' => (int) $c->socio_id,
                    'clave_otorgamiento' => $this->claveOtorgamiento($liquidacion, (int) $c->socio_id, $hechos),
                    'decision' => $c->decision,
                    'motivo' => $c->motivo,
                    'hechos_m02' => $hechos,
                    'base_clp' => $base,
                    'tasa_pct' => $tasa,
                    'importe_exacto_clp' => $exacto,
                    'importe_clp' => $importe,
                    'incidencia_bloqueante' => $bloqueante,
                ]);
            }

            $revision->total_clp = $total;
            $revision->incluidas = $incluidas;
            $revision->excluidas = $excluidas;
            $revision->incidencias_bloqueantes = $bloqueantes;
            $revision->save();

            $liquidacion->revision_activa_id = $revision->id;
            $liquidacion->estado = 'EN_REVISION';
            $liquidacion->save();

            $this->auditoria->registrar('REVISION_CALCULADA', $actor->id, [
                'liquidacion_id' => $liquidacion->id,
                'revision_id' => $revision->id,
                'total_clp' => $total,
            ], (string) $liquidacion->id, hash('sha256', 'M06|CALC|'.$revision->id));

            return [
                'status' => 201,
                'body' => ['data' => $this->proyectarRevision($revision->fresh('partidas.socio.user'))],
            ];
        });
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function validar(User $actor, int $liquidacionId, int $revisionId, int $versionEsperada): array
    {
        $this->acceso->puedeValidar($actor);
        $liquidacion = $this->obligarLiquidacion($liquidacionId);
        if ((int) $liquidacion->version !== $versionEsperada) {
            throw new M11ConflictoException('VERSION_OBSOLETA', 'La versión del lote no coincide.');
        }
        $revision = $this->obligarRevision($liquidacionId, $revisionId);
        if ($revision->estado !== 'CALCULADA') {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'La revisión no admite validación.');
        }
        if ($revision->incidencias_bloqueantes > 0) {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'Existen incidencias bloqueantes sin resolver.');
        }

        $huella = $this->calcularHuella($revision);
        $revision->estado = 'VALIDADA';
        $revision->huella = $huella;
        $revision->validada_at = now();
        $revision->save();

        $liquidacion->version = (int) $liquidacion->version + 1;
        $liquidacion->save();

        return [
            'status' => 200,
            'body' => ['data' => $this->proyectarRevision($revision->fresh('partidas.socio.user'))],
        ];
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array<string, mixed>}
     */
    public function listarPartidas(User $actor, int $liquidacionId, int $revisionId, int $page = 1, int $perPage = 50): array
    {
        $this->acceso->puedeConsultar($actor);
        $revision = $this->obligarRevision($liquidacionId, $revisionId);
        $perPage = min(max($perPage, 1), 100);
        $paginator = M06LiquidacionPartida::query()
            ->with(['socio.user'])
            ->where('revision_id', $revision->id)
            ->orderBy('socio_id')
            ->paginate($perPage, ['*'], 'page', $page);

        return [
            'data' => collect($paginator->items())->map(fn (M06LiquidacionPartida $p) => $this->proyectarPartida($p))->all(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'revision' => $this->proyectarRevisionResumen($revision),
            ],
        ];
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function confirmar(
        User $actor,
        int $liquidacionId,
        int $revisionId,
        int $versionEsperada,
        string $huella,
        int $evidenciaActaId,
        string $idempotencyKey,
    ): array {
        $this->acceso->puedeConfirmar($actor);
        $clave = trim($idempotencyKey);
        if ($clave === '') {
            throw new HttpException(422, 'Idempotency-Key es obligatoria.');
        }

        $previo = M11MutacionIdempotencia::query()
            ->where('actor_id', $actor->id)
            ->where('accion', self::ACCION_CONFIRMAR)
            ->where('recurso_tipo', self::RECURSO_LIQUIDACION)
            ->where('recurso_id', $liquidacionId)
            ->where('clave', $clave)
            ->first();
        if ($previo !== null) {
            return ['status' => (int) $previo->http_status, 'body' => $previo->resultado];
        }

        $liquidacion = $this->obligarLiquidacion($liquidacionId);
        if ((int) $liquidacion->version !== $versionEsperada) {
            throw new M11ConflictoException('VERSION_OBSOLETA', 'La versión del lote no coincide.');
        }
        if ($liquidacion->estado === 'CONFIRMADA') {
            $body = ['data' => $this->proyectarLiquidacion($liquidacion, true)];

            return ['status' => 200, 'body' => $body];
        }

        $revision = $this->obligarRevision($liquidacionId, $revisionId);
        if ($revision->estado !== 'VALIDADA') {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'Solo se confirma una revisión validada.');
        }
        if ($revision->huella !== $huella) {
            throw new M11ConflictoException('VERSION_OBSOLETA', 'La huella de la revisión no coincide.');
        }

        $huellaActual = $this->revalidarHuella($liquidacion, $revision);
        if ($huellaActual !== $huella) {
            throw new M11ConflictoException('REVISION_CAMBIADA', 'Elegibilidad o configuración cambiaron desde la vista previa.');
        }

        $movsAntes = DB::table('movimientos_financieros')->count();

        try {
            $resultado = DB::transaction(function () use ($actor, $liquidacion, $revision, $evidenciaActaId, $movsAntes) {
                $revision->load('partidas');
                foreach ($revision->partidas->where('decision', 'INCLUIDO') as $partida) {
                    if (DB::table('beneficio_otorgamientos')->where('clave_canonica', $partida->clave_otorgamiento)->exists()) {
                        throw new M11ConflictoException('OTORGAMIENTO_DUPLICADO', 'Ya existe otorgamiento para una partida incluida.');
                    }
                }

                $revision->estado = 'CONFIRMADA';
                $revision->save();

                foreach ($revision->partidas as $partida) {
                    $partida->congelada = true;
                    $partida->save();
                    if ($partida->decision === 'INCLUIDO') {
                        $hechosPartida = is_array($partida->hechos_m02) ? $partida->hechos_m02 : [];
                        try {
                            DB::table('beneficio_otorgamientos')->insert([
                                'clave_canonica' => $partida->clave_otorgamiento,
                                'beneficio_codigo' => $liquidacion->beneficio_codigo,
                                'socio_id' => $partida->socio_id,
                                'periodo_clave' => $liquidacion->periodo_clave,
                                'unidad_acreditada' => $hechosPartida['unidad_acreditada'] ?? null,
                                'decreto_ref' => $hechosPartida['decreto_ref'] ?? null,
                                'liquidacion_partida_id' => $partida->id,
                                'estado' => 'CONFIRMADO',
                                'confirmado_at' => now(),
                            ]);
                        } catch (\Illuminate\Database\QueryException $e) {
                            if (str_contains($e->getMessage(), 'beneficio_otorgamientos.clave_canonica')) {
                                throw new M11ConflictoException('OTORGAMIENTO_DUPLICADO', 'Ya existe otorgamiento para una partida incluida.');
                            }
                            throw $e;
                        }
                    }
                }

                $liquidacion->estado = 'CONFIRMADA';
                $liquidacion->revision_confirmada_id = $revision->id;
                $liquidacion->evidencia_acuerdo_id = $evidenciaActaId;
                $liquidacion->importe_acreditado_clp = 0;
                $liquidacion->version = (int) $liquidacion->version + 1;
                $liquidacion->save();

                $operacionId = hash('sha256', 'M06|CONFIRMAR|'.$liquidacion->id.'|'.$revision->id);
                $this->auditoria->registrar('LIQUIDACION_CONFIRMADA', $actor->id, [
                    'liquidacion_id' => $liquidacion->id,
                    'revision_id' => $revision->id,
                    'total_clp' => $revision->total_clp,
                    'evidencia_acta_id' => $evidenciaActaId,
                    'incluidas' => $revision->incluidas,
                    'excluidas' => $revision->excluidas,
                ], (string) $liquidacion->id, $operacionId);

                if (DB::table('movimientos_financieros')->count() !== $movsAntes) {
                    throw new \RuntimeException('La confirmación no debe alterar caja.');
                }

                return $this->proyectarLiquidacion($liquidacion->fresh(), true);
            });
        } catch (M11ConflictoException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw $e;
        }

        $body = ['data' => $resultado];
        $this->persistirIdempotencia($actor, $clave, $liquidacionId, 200, $body);

        return ['status' => 200, 'body' => $body];
    }

    /**
     * @return array{decision: string, motivo: string|null, hechos: array<string, mixed>}
     */
    private function evaluarInvierno(Socio $socio, Carbon $corte, string $periodoClave, bool $verificarOtorgamientoDuplicado = true): array
    {
        $ingreso = Carbon::parse($socio->fecha_ingreso->toDateString())->startOfDay();
        $carencia = ReglasReembolso::cumpleCarencia($ingreso, $corte);
        $hechos = [
            'socio_id' => (int) $socio->id,
            'run' => $socio->run,
            'fecha_ingreso' => $ingreso->toDateString(),
            'fecha_corte' => $corte->toDateString(),
            'carencia_cumplida' => $carencia,
            'meses_antiguedad' => $ingreso->diffInMonths($corte),
            'periodo_clave' => $periodoClave,
        ];

        if (! $carencia) {
            return [
                'decision' => 'EXCLUIDO',
                'motivo' => 'Carencia no cumplida (seis meses de permanencia).',
                'hechos' => $hechos,
            ];
        }

        if ($verificarOtorgamientoDuplicado && DB::table('beneficio_otorgamientos')
            ->where('beneficio_codigo', 'INVIERNO')
            ->where('socio_id', $socio->id)
            ->where('periodo_clave', $periodoClave)
            ->exists()) {
            return [
                'decision' => 'EXCLUIDO',
                'motivo' => 'Otorgamiento duplicado para el período.',
                'hechos' => $hechos,
            ];
        }

        return ['decision' => 'INCLUIDO', 'motivo' => null, 'hechos' => $hechos];
    }

    /**
     * @return array{
     *   regla_version_id: int,
     *   programacion_id: int|null,
     *   base_version_id: int,
     *   calculo: array<string, mixed>,
     *   code?: string
     * }
     */
    private function resolverCalculoBeneficio(M06Liquidacion $liquidacion): array
    {
        $fechaRef = $liquidacion->fecha_referencia_regla->toDateString();
        $regla = DB::table('reglas_configuracion')
            ->where('codigo', $liquidacion->beneficio_codigo)
            ->where('clase', 'BENEFICIO')
            ->first();
        if (! $regla) {
            return ['regla_version_id' => 0, 'programacion_id' => null, 'base_version_id' => 0, 'calculo' => [], 'code' => 'BASE_NO_VIGENTE'];
        }

        $agenda = $this->resolucion->resolverEstadoAgenda((int) $regla->id, $fechaRef);
        if ($agenda['estado_efectivo'] !== 'VIGENTE' || $agenda['version_id'] === null) {
            return ['regla_version_id' => 0, 'programacion_id' => null, 'base_version_id' => 0, 'calculo' => [], 'code' => 'BASE_NO_VIGENTE'];
        }

        $version = DB::table('configuracion_versiones')->where('id', $agenda['version_id'])->first();
        $datos = json_decode($version->datos, true, 512, JSON_THROW_ON_ERROR);
        $calculoDatos = $datos['calculo'] ?? $datos;
        if (($calculoDatos['metodo'] ?? '') !== 'PORCENTAJE_BASE') {
            return ['regla_version_id' => (int) $version->id, 'programacion_id' => $agenda['programacion_id'], 'base_version_id' => 0, 'calculo' => [], 'code' => 'BASE_NO_VIGENTE'];
        }

        $calculo = $this->calculo->calcular(
            $this->resolucion,
            (string) $calculoDatos['base_codigo'],
            (string) $calculoDatos['tasa_pct'],
            $fechaRef,
            (string) ($calculoDatos['redondeo_codigo'] ?? 'HALF_UP'),
        );

        if (isset($calculo['code'])) {
            return ['regla_version_id' => (int) $version->id, 'programacion_id' => $agenda['programacion_id'], 'base_version_id' => 0, 'calculo' => $calculo, 'code' => $calculo['code']];
        }

        return [
            'regla_version_id' => (int) $version->id,
            'programacion_id' => $agenda['programacion_id'],
            'base_version_id' => (int) $calculo['base_version_id'],
            'calculo' => $calculo,
        ];
    }

    private function calcularHuella(M06LiquidacionRevision $revision): string
    {
        $partidas = M06LiquidacionPartida::query()
            ->where('revision_id', $revision->id)
            ->orderBy('socio_id')
            ->get()
            ->map(fn (M06LiquidacionPartida $p) => [
                'socio_id' => (int) $p->socio_id,
                'decision' => $p->decision,
                'importe_clp' => (int) $p->importe_clp,
            ])
            ->values()
            ->all();

        return hash('sha256', json_encode([
            'regla_version_id' => $revision->regla_version_id,
            'base_version_id' => $revision->base_version_id,
            'partidas' => $partidas,
        ], JSON_THROW_ON_ERROR));
    }

    private function revalidarHuella(M06Liquidacion $liquidacion, M06LiquidacionRevision $revision): string
    {
        $calcRegla = $this->resolverCalculoBeneficio($liquidacion);
        if (isset($calcRegla['code'])) {
            return '';
        }

        if (in_array($liquidacion->origen_candidatos, ['EXCEL'], true)) {
            return $this->calcularHuella($revision);
        }

        $corte = Carbon::parse($liquidacion->fecha_corte->toDateString())->startOfDay();
        $partidasPayload = [];
        foreach ($revision->partidas()->orderBy('socio_id')->get() as $partida) {
            $socio = Socio::query()->findOrFail($partida->socio_id);
            $eval = $this->evaluarInvierno($socio, $corte, $liquidacion->periodo_clave, false);
            $importe = $eval['decision'] === 'INCLUIDO'
                ? (int) $calcRegla['calculo']['importe_redondeado_clp']
                : 0;
            $partidasPayload[] = [
                'socio_id' => (int) $partida->socio_id,
                'decision' => $eval['decision'],
                'importe_clp' => $importe,
            ];
        }

        return hash('sha256', json_encode([
            'regla_version_id' => $calcRegla['regla_version_id'],
            'base_version_id' => $calcRegla['base_version_id'],
            'partidas' => $partidasPayload,
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * @param  array<string, mixed>  $hechos
     */
    private function claveOtorgamiento(M06Liquidacion $liquidacion, int $socioId, array $hechos): string
    {
        if ($liquidacion->beneficio_codigo === BeneficioClaveOtorgamiento::BENEFICIO_VACACIONES) {
            $unidad = (string) ($hechos['unidad_acreditada'] ?? '');
            if ($unidad === '') {
                throw new HttpException(422, 'Falta unidad acreditada para clave de Vacaciones.');
            }

            return BeneficioClaveOtorgamiento::generarVacaciones($socioId, $liquidacion->periodo_clave, $unidad);
        }

        return BeneficioClaveOtorgamiento::generarMasivo($liquidacion->beneficio_codigo, $socioId, $liquidacion->periodo_clave);
    }

    private function obligarLiquidacion(int $id): M06Liquidacion
    {
        $l = M06Liquidacion::query()->find($id);
        if ($l === null) {
            throw new HttpException(404);
        }

        return $l;
    }

    private function obligarRevision(int $liquidacionId, int $revisionId): M06LiquidacionRevision
    {
        $r = M06LiquidacionRevision::query()->where('liquidacion_id', $liquidacionId)->where('id', $revisionId)->first();
        if ($r === null) {
            throw new HttpException(404);
        }

        return $r;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function listarCandidatos(int $liquidacionId): array
    {
        return DB::table('m06_liquidacion_candidatos as c')
            ->join('socios as s', 's.id', '=', 'c.socio_id')
            ->join('users as u', 'u.id', '=', 's.user_id')
            ->where('c.liquidacion_id', $liquidacionId)
            ->orderBy('c.socio_id')
            ->get(['c.*', 'u.name as socio_nombre', 's.run'])
            ->map(fn ($row) => [
                'socio_id' => (int) $row->socio_id,
                'nombre' => $row->socio_nombre,
                'run' => $row->run,
                'decision' => $row->decision,
                'motivo' => $row->motivo,
                'hechos_m02' => json_decode($row->hechos_m02, true),
            ])
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function proyectarLiquidacion(M06Liquidacion $l, bool $conRevision = false): array
    {
        $data = [
            'liquidacion_id' => (int) $l->id,
            'beneficio_codigo' => $l->beneficio_codigo,
            'periodo_clave' => $l->periodo_clave,
            'fecha_corte' => $l->fecha_corte->toDateString(),
            'fecha_referencia_regla' => $l->fecha_referencia_regla->toDateString(),
            'estado' => $l->estado,
            'version' => (int) $l->version,
            'respaldo_documento_id' => $l->respaldo_documento_id,
            'origen_candidatos' => $l->origen_candidatos,
            'importacion_activa_id' => $l->importacion_activa_id,
            'revision_activa_id' => $l->revision_activa_id,
            'revision_confirmada_id' => $l->revision_confirmada_id,
            'candidatos_generados_at' => $l->candidatos_generados_at?->toIso8601String(),
        ];
        if ($conRevision && $l->revision_confirmada_id) {
            $rev = M06LiquidacionRevision::query()->find($l->revision_confirmada_id);
            if ($rev) {
                $data['revision_confirmada'] = $this->proyectarRevisionResumen($rev);
            }
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function proyectarRevision(M06LiquidacionRevision $r): array
    {
        return array_merge($this->proyectarRevisionResumen($r), [
            'partidas' => $r->partidas->map(fn (M06LiquidacionPartida $p) => $this->proyectarPartida($p))->values()->all(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function proyectarRevisionResumen(M06LiquidacionRevision $r): array
    {
        return [
            'revision_id' => (int) $r->id,
            'numero' => (int) $r->numero,
            'estado' => $r->estado,
            'regla_version_id' => $r->regla_version_id,
            'base_version_id' => $r->base_version_id,
            'huella' => $r->huella,
            'total_clp' => (int) $r->total_clp,
            'incluidas' => (int) $r->incluidas,
            'excluidas' => (int) $r->excluidas,
            'incidencias_bloqueantes' => (int) $r->incidencias_bloqueantes,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function proyectarPartida(M06LiquidacionPartida $p): array
    {
        return [
            'partida_id' => (int) $p->id,
            'socio_id' => (int) $p->socio_id,
            'nombre' => $p->socio?->user?->name,
            'run' => $p->socio?->run,
            'decision' => $p->decision,
            'motivo' => $p->motivo,
            'hechos_m02' => $p->hechos_m02,
            'base_clp' => $p->base_clp,
            'tasa_pct' => $p->tasa_pct,
            'importe_clp' => (int) $p->importe_clp,
            'congelada' => $p->congelada,
        ];
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function persistirIdempotencia(User $actor, string $clave, int $liquidacionId, int $status, array $body): void
    {
        M11MutacionIdempotencia::query()->create([
            'clave' => $clave,
            'actor_id' => $actor->id,
            'accion' => self::ACCION_CONFIRMAR,
            'recurso_tipo' => self::RECURSO_LIQUIDACION,
            'recurso_id' => $liquidacionId,
            'http_status' => $status,
            'resultado' => $body,
        ]);
    }
}