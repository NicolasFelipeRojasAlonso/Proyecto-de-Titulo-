<?php

namespace App\Services\Aportes;

use App\Enums\CondicionBaseAporteSocio;
use App\Enums\EstadoBaseAportePeriodo;
use App\Enums\EstadoConciliacionAporte;
use App\Enums\EstadoImportacionDescuento;
use App\Exceptions\AporteConflictoException;
use App\Models\AporteEvento;
use App\Models\AporteIdempotencia;
use App\Models\BaseAportePeriodo;
use App\Models\BaseAporteSocio;
use App\Models\ConciliacionAporte;
use App\Models\ImportacionDescuento;
use App\Models\PeriodoAporte;
use App\Models\User;
use App\Services\Aportes\Fuentes\FuenteBaseAporteSynth;
use App\Support\AportesBaseOperativo;
use App\Support\RunChileno;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class RegistrarBaseAportePeriodoService
{
    public const ACCION = 'BASE_REGISTRAR';

    public function __construct(
        private readonly FuenteBaseAporteSynth $fuenteSynth,
        private readonly SocioPorRunResolver $resolverSocio,
    ) {
    }

    /**
     * @return array{status: int, data: array<string, mixed>}
     */
    public function ejecutar(
        PeriodoAporte $periodo,
        User $actor,
        int $versionEsperada,
        string $fuenteRef,
        int $documentoId,
        string $idempotencyKey,
    ): array {
        $clave = trim($idempotencyKey);
        if ($clave === '' || strlen($clave) > 128) {
            throw new \DomainException('Idempotency-Key inválida.');
        }

        if (! AportesBaseOperativo::fuentePermitida($fuenteRef)) {
            throw new \DomainException('La fuente de base no está habilitada en este entorno.');
        }

        $existente = AporteIdempotencia::query()
            ->where('actor_id', $actor->id)
            ->where('accion', self::ACCION)
            ->where('recurso_tipo', 'periodo_aporte')
            ->where('recurso_id', $periodo->id)
            ->where('clave', $clave)
            ->first();
        if ($existente) {
            return [
                'status' => $existente->http_status,
                'data' => $existente->resultado,
            ];
        }

        return DB::transaction(function () use ($periodo, $actor, $versionEsperada, $fuenteRef, $documentoId, $clave) {
            /** @var PeriodoAporte $periodo */
            $periodo = PeriodoAporte::query()->whereKey($periodo->id)->lockForUpdate()->firstOrFail();

            $duplicado = AporteIdempotencia::query()
                ->where('actor_id', $actor->id)
                ->where('accion', self::ACCION)
                ->where('recurso_tipo', 'periodo_aporte')
                ->where('recurso_id', $periodo->id)
                ->where('clave', $clave)
                ->first();
            if ($duplicado) {
                return [
                    'status' => $duplicado->http_status,
                    'data' => $duplicado->resultado,
                ];
            }

            if ((int) $periodo->version_vigente !== $versionEsperada) {
                throw new AporteConflictoException(
                    'VERSION_OBSOLETA',
                    'La versión del período cambió. Actualice la información e intente nuevamente.',
                );
            }

            if ($versionEsperada < 1) {
                throw new AporteConflictoException(
                    'ESTADO_INVALIDO',
                    'Debe existir una nómina confirmada antes de acreditar bases.',
                );
            }

            $conciliacionVigente = ConciliacionAporte::query()
                ->where('periodo_aporte_id', $periodo->id)
                ->where('version', $versionEsperada)
                ->first();
            if (! $conciliacionVigente) {
                throw new AporteConflictoException(
                    'ESTADO_INVALIDO',
                    'No hay snapshot de conciliación vigente para este período.',
                );
            }

            if ($conciliacionVigente->estado !== EstadoConciliacionAporte::Pendiente) {
                throw new AporteConflictoException(
                    'ESTADO_INVALIDO',
                    'El snapshot vigente no admite registro de base.',
                );
            }

            $importacion = ImportacionDescuento::query()->find($conciliacionVigente->importacion_descuento_id);
            if (! $importacion || $importacion->estado !== EstadoImportacionDescuento::Confirmada) {
                throw new AporteConflictoException(
                    'ESTADO_INVALIDO',
                    'El lote de nómina vigente no está confirmado.',
                );
            }

            $snapshot = $this->obtenerSnapshotFuente($fuenteRef, $documentoId);
            $nuevaVersionBase = (int) BaseAportePeriodo::query()
                ->where('periodo_aporte_id', $periodo->id)
                ->max('version') + 1;

            $filasSocio = $this->materializarFilas($snapshot['registros']);
            $estadoCabecera = $this->estadoCabecera($filasSocio);

            $reglaVersion = $snapshot['regla_version']
                ?? AportesBaseOperativo::reglaVersionFuente($fuenteRef);

            $base = BaseAportePeriodo::query()->create([
                'periodo_aporte_id' => $periodo->id,
                'version' => $nuevaVersionBase,
                'fuente_ref' => $fuenteRef,
                'documento_id' => $documentoId,
                'estado' => $estadoCabecera,
                'criterio_corte' => $snapshot['criterio_corte'],
                'regla_version' => $reglaVersion,
                'certificado_por_ref' => $snapshot['certificado_por_ref'],
                'certificado_at' => $snapshot['certificado_at']
                    ? Carbon::parse($snapshot['certificado_at'])
                    : null,
                'registrado_por' => $actor->id,
            ]);

            foreach ($filasSocio as $fila) {
                BaseAporteSocio::query()->create([
                    'base_periodo_id' => $base->id,
                    'socio_id' => $fila['socio_id'],
                    'vigencia_ref' => $fila['vigencia_ref'],
                    'autorizacion_ref' => $fila['autorizacion_ref'],
                    'condicion' => $fila['condicion'],
                    'sueldo_base_clp' => $fila['sueldo_base_clp'],
                    'esperado_clp' => $fila['esperado_clp'],
                    'tasa' => $fila['tasa'],
                    'causal_ref' => $fila['causal_ref'],
                ]);
            }

            $nuevaVersionPeriodo = $periodo->version_vigente + 1;

            ConciliacionAporte::query()->create([
                'periodo_aporte_id' => $periodo->id,
                'version' => $nuevaVersionPeriodo,
                'version_anterior' => $periodo->version_vigente,
                'importacion_descuento_id' => $conciliacionVigente->importacion_descuento_id,
                'base_periodo_id' => $base->id,
                'estado' => EstadoConciliacionAporte::Pendiente,
                'total_nomina_clp' => $conciliacionVigente->total_nomina_clp,
                'total_abono_clp' => $conciliacionVigente->total_abono_clp,
                'total_directos_clp' => $conciliacionVigente->total_directos_clp,
                'diferencia_global_clp' => $conciliacionVigente->diferencia_global_clp,
                'creado_por' => $actor->id,
            ]);

            $actualizado = PeriodoAporte::query()
                ->where('id', $periodo->id)
                ->where('version_vigente', $versionEsperada)
                ->update(['version_vigente' => $nuevaVersionPeriodo]);

            if ($actualizado !== 1) {
                throw new AporteConflictoException(
                    'VERSION_OBSOLETA',
                    'Conflicto de versión del período durante el registro de base.',
                );
            }

            AporteEvento::query()->create([
                'codigo' => 'BASE_REGISTRADA',
                'periodo_aporte_id' => $periodo->id,
                'importacion_descuento_id' => $importacion->id,
                'user_id' => $actor->id,
                'detalle' => [
                    'base_periodo_id' => $base->id,
                    'base_version' => $nuevaVersionBase,
                    'version_periodo' => $nuevaVersionPeriodo,
                    'fuente_ref' => $fuenteRef,
                    'documento_id' => $documentoId,
                    'estado' => $estadoCabecera->value,
                    'socios' => count($filasSocio),
                ],
                'created_at' => now(),
            ]);

            $payload = $this->payloadRegistro($base->fresh(['socios.socio']), $periodo->fresh(), $nuevaVersionPeriodo);

            AporteIdempotencia::query()->create([
                'clave' => $clave,
                'actor_id' => $actor->id,
                'accion' => self::ACCION,
                'recurso_tipo' => 'periodo_aporte',
                'recurso_id' => $periodo->id,
                'http_status' => 201,
                'resultado' => $payload,
            ]);

            return [
                'status' => 201,
                'data' => $payload,
            ];
        });
    }

    /**
     * @param list<array<string, mixed>> $registros
     * @return list<array<string, mixed>>
     */
    private function materializarFilas(array $registros): array
    {
        $mapa = $this->resolverSocio->mapaPorRun();
        $filas = [];

        foreach ($registros as $registro) {
            $run = isset($registro['run']) ? (string) $registro['run'] : '';
            if ($run === '') {
                throw new \DomainException('Registro de base sin RUN.');
            }

            if (! RunChileno::valido($run)) {
                throw new \DomainException('RUN inválido en respaldo de base.');
            }

            $runNorm = RunChileno::normalizar($run);
            $socioId = $mapa[$runNorm] ?? null;
            if ($socioId === null) {
                throw new \DomainException('Socio no encontrado para el RUN del respaldo de base.');
            }

            $condicionRaw = strtoupper((string) ($registro['condicion'] ?? 'PENDIENTE'));
            $condicion = CondicionBaseAporteSocio::tryFrom($condicionRaw) ?? CondicionBaseAporteSocio::Pendiente;

            $sueldo = isset($registro['sueldo_base_clp']) ? (int) $registro['sueldo_base_clp'] : null;
            $vigenciaRef = isset($registro['vigencia_ref']) ? (string) $registro['vigencia_ref'] : null;
            $autorizacionRef = isset($registro['autorizacion_ref']) ? (string) $registro['autorizacion_ref'] : null;
            $causalRef = isset($registro['causal_ref']) ? (string) $registro['causal_ref'] : null;

            $esperado = null;
            $tasa = null;

            if ($condicion === CondicionBaseAporteSocio::Exento) {
                if ($autorizacionRef === null && $causalRef === null) {
                    $condicion = CondicionBaseAporteSocio::Pendiente;
                } else {
                    $esperado = 0;
                }
            } elseif ($condicion === CondicionBaseAporteSocio::Obligado) {
                if ($sueldo === null) {
                    $condicion = CondicionBaseAporteSocio::Pendiente;
                    $sueldo = null;
                } else {
                    $esperado = CalcularEsperadoAporte::desdeSueldoBase($sueldo);
                    if ($esperado === null) {
                        $tasa = CalcularEsperadoAporte::TASA;
                    } else {
                        $tasa = CalcularEsperadoAporte::TASA;
                    }
                }
            }

            $filas[] = [
                'socio_id' => $socioId,
                'vigencia_ref' => $vigenciaRef,
                'autorizacion_ref' => $autorizacionRef,
                'condicion' => $condicion,
                'sueldo_base_clp' => $sueldo,
                'esperado_clp' => $esperado,
                'tasa' => $tasa,
                'causal_ref' => $causalRef,
            ];
        }

        return $filas;
    }

    /**
     * @param list<array<string, mixed>> $filas
     */
    private function estadoCabecera(array $filas): EstadoBaseAportePeriodo
    {
        foreach ($filas as $fila) {
            /** @var CondicionBaseAporteSocio $condicion */
            $condicion = $fila['condicion'];
            if ($condicion === CondicionBaseAporteSocio::Pendiente) {
                return EstadoBaseAportePeriodo::Incompleta;
            }
            if ($condicion === CondicionBaseAporteSocio::Obligado && $fila['esperado_clp'] === null) {
                return EstadoBaseAportePeriodo::Incompleta;
            }
        }

        return EstadoBaseAportePeriodo::Verificada;
    }

    /**
     * @return array{
     *   criterio_corte: ?string,
     *   regla_version: ?string,
     *   certificado_por_ref: ?string,
     *   certificado_at: ?string,
     *   registros: list<array<string, mixed>>
     * }
     */
    private function obtenerSnapshotFuente(string $fuenteRef, int $documentoId): array
    {
        if ($fuenteRef !== FuenteBaseAporteSynth::CODIGO) {
            throw new \DomainException('Fuente no implementada en esta entrega.');
        }

        return $this->fuenteSynth->leerRespaldo($documentoId);
    }

    /**
     * @return array<string, mixed>
     */
    public function payloadRegistro(BaseAportePeriodo $base, PeriodoAporte $periodo, int $versionPeriodo): array
    {
        $base->loadMissing(['socios.socio']);

        $conteos = [
            'obligados' => 0,
            'exentos' => 0,
            'pendientes' => 0,
        ];

        $sociosPublicos = [];
        foreach ($base->socios as $fila) {
            $claveConteo = match ($fila->condicion) {
                CondicionBaseAporteSocio::Obligado => 'obligados',
                CondicionBaseAporteSocio::Exento => 'exentos',
                CondicionBaseAporteSocio::Pendiente => 'pendientes',
            };
            $conteos[$claveConteo]++;
            $sociosPublicos[] = [
                'socio_id' => $fila->socio_id,
                'run' => $fila->socio?->run,
                'condicion' => $fila->condicion->value,
                'esperado_clp' => $fila->esperado_clp,
            ];
        }

        return [
            'periodo' => $periodo->periodo->format('Y-m'),
            'base_version' => $base->version,
            'estado' => $base->estado->value,
            'fuente_ref' => $base->fuente_ref,
            'documento_id' => $base->documento_id,
            'periodo_version_vigente' => $versionPeriodo,
            'conteos' => [
                'obligados' => $conteos['obligados'] ?? 0,
                'exentos' => $conteos['exentos'] ?? 0,
                'pendientes' => $conteos['pendientes'] ?? 0,
            ],
            'socios' => $sociosPublicos,
            'registrado_at' => $base->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function payloadConsultaPeriodo(PeriodoAporte $periodo): array
    {
        $conciliacion = ConciliacionAporte::query()
            ->where('periodo_aporte_id', $periodo->id)
            ->where('version', $periodo->version_vigente)
            ->first();

        $baseResumen = null;
        if ($conciliacion?->base_periodo_id) {
            $base = BaseAportePeriodo::query()
                ->with(['socios.socio'])
                ->find($conciliacion->base_periodo_id);
            if ($base) {
                $baseResumen = [
                    'base_version' => $base->version,
                    'estado' => $base->estado->value,
                    'fuente_ref' => $base->fuente_ref,
                    'documento_id' => $base->documento_id,
                    'registrado_at' => $base->created_at?->toIso8601String(),
                    'socios' => $base->socios->map(fn (BaseAporteSocio $fila) => [
                        'socio_id' => $fila->socio_id,
                        'run' => $fila->socio?->run,
                        'condicion' => $fila->condicion->value,
                        'esperado_clp' => $fila->esperado_clp,
                    ])->values()->all(),
                ];
            }
        }

        return [
            'periodo' => $periodo->periodo->format('Y-m'),
            'periodo_version_vigente' => $periodo->version_vigente,
            'conciliacion_estado' => $conciliacion?->estado->value,
            'base_vigente' => $baseResumen,
        ];
    }
}