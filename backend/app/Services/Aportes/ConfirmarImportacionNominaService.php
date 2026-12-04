<?php

namespace App\Services\Aportes;

use App\Enums\EstadoConciliacionAporte;
use App\Enums\EstadoImportacionDescuento;
use App\Enums\EstadoImportacionFila;
use App\Services\M07\M07EventoAuditoriaRegistro;
use App\Services\M07\M07OperacionBitacora;
use App\Models\AporteIdempotencia;
use App\Models\ConciliacionAporte;
use App\Models\DescuentoSocio;
use App\Models\ImportacionDescuento;
use App\Models\PeriodoAporte;
use App\Models\User;
use App\Exceptions\AporteConflictoException;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;

class ConfirmarImportacionNominaService
{
    public const ACCION = 'IMPORTACION_CONFIRMAR';

    /**
     * @return array{status: int, data: array<string, mixed>}
     */
    public function ejecutar(
        ImportacionDescuento $importacion,
        User $actor,
        int $versionEsperada,
        string $idempotencyKey,
        ?int $reemplazaImportacionId = null,
        ?string $motivoReemplazo = null,
    ): array {
        $clave = trim($idempotencyKey);
        if ($clave === '' || strlen($clave) > 128) {
            throw new \DomainException('Idempotency-Key inválida.');
        }

        $existente = AporteIdempotencia::query()
            ->where('actor_id', $actor->id)
            ->where('accion', self::ACCION)
            ->where('recurso_tipo', 'importacion_descuento')
            ->where('recurso_id', $importacion->id)
            ->where('clave', $clave)
            ->first();
        if ($existente) {
            return [
                'status' => $existente->http_status,
                'data' => $existente->resultado,
            ];
        }

        if ($importacion->estado === EstadoImportacionDescuento::Descartada) {
            throw new AporteConflictoException('ESTADO_INVALIDO', 'El lote fue descartado.');
        }

        if ($importacion->estado === EstadoImportacionDescuento::Confirmada && $reemplazaImportacionId === null) {
            return [
                'status' => 200,
                'data' => $this->payloadConfirmacion($importacion->fresh(['periodoAporte'])),
            ];
        }

        if ($reemplazaImportacionId !== null) {
            return $this->ejecutarSustitucion(
                $importacion,
                $actor,
                $versionEsperada,
                $clave,
                $reemplazaImportacionId,
                (string) $motivoReemplazo,
            );
        }

        return DB::transaction(function () use ($importacion, $actor, $versionEsperada, $clave) {
            /** @var ImportacionDescuento $importacion */
            $importacion = ImportacionDescuento::query()
                ->whereKey($importacion->id)
                ->lockForUpdate()
                ->firstOrFail();

            $duplicado = AporteIdempotencia::query()
                ->where('actor_id', $actor->id)
                ->where('accion', self::ACCION)
                ->where('recurso_tipo', 'importacion_descuento')
                ->where('recurso_id', $importacion->id)
                ->where('clave', $clave)
                ->first();
            if ($duplicado) {
                return [
                    'status' => $duplicado->http_status,
                    'data' => $duplicado->resultado,
                ];
            }

            if ($importacion->estado !== EstadoImportacionDescuento::Validada) {
                throw new AporteConflictoException('ESTADO_INVALIDO', 'El lote no está en estado VALIDADA.');
            }

            $contadores = $importacion->contadores ?? [];
            if (($contadores['bloqueantes'] ?? 0) > 0 || ($contadores['errores'] ?? 0) > 0) {
                throw new AporteConflictoException('ESTADO_INVALIDO', 'El lote contiene errores bloqueantes o filas con error.');
            }
            if (($contadores['validas'] ?? 0) < 1) {
                throw new \DomainException('No hay filas válidas para confirmar.');
            }

            /** @var PeriodoAporte $periodo */
            $periodo = PeriodoAporte::query()
                ->whereKey($importacion->periodo_aporte_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $periodo->version_vigente !== $versionEsperada) {
                throw new AporteConflictoException(
                    'VERSION_OBSOLETA',
                    'La versión del período cambió. Actualice la información e intente nuevamente.',
                );
            }

            if ($versionEsperada === 0) {
                $otroConfirmado = ImportacionDescuento::query()
                    ->where('periodo_aporte_id', $periodo->id)
                    ->where('estado', EstadoImportacionDescuento::Confirmada)
                    ->where('id', '!=', $importacion->id)
                    ->exists();
                if ($otroConfirmado || $periodo->version_vigente > 0) {
                    throw new AporteConflictoException(
                        'VERSION_OBSOLETA',
                        'Ya existe un lote confirmado vigente para este período.',
                    );
                }
            }

            $filasValidas = $importacion->filas()
                ->where('estado_fila', EstadoImportacionFila::Valida)
                ->orderBy('numero_fila')
                ->get();

            foreach ($filasValidas as $fila) {
                DescuentoSocio::query()->create([
                    'importacion_descuento_id' => $importacion->id,
                    'importacion_descuento_fila_id' => $fila->id,
                    'socio_id' => $fila->socio_id,
                    'codigo' => (int) ($fila->codigo_movimiento ?? 47),
                    'monto_clp' => (int) $fila->monto_clp,
                    'fecha_pago' => $fila->fecha_pago,
                ]);
            }

            $nuevaVersion = $periodo->version_vigente + 1;
            $totalNomina = (int) ($importacion->total_monto_clp ?? 0);

            ConciliacionAporte::query()->create([
                'periodo_aporte_id' => $periodo->id,
                'version' => $nuevaVersion,
                'version_anterior' => $nuevaVersion > 1 ? $nuevaVersion - 1 : null,
                'importacion_descuento_id' => $importacion->id,
                'estado' => EstadoConciliacionAporte::Pendiente,
                'total_nomina_clp' => $totalNomina,
                'total_abono_clp' => 0,
                'total_directos_clp' => 0,
                'diferencia_global_clp' => null,
                'creado_por' => $actor->id,
            ]);

            $actualizado = PeriodoAporte::query()
                ->where('id', $periodo->id)
                ->where('version_vigente', $versionEsperada)
                ->update(['version_vigente' => $nuevaVersion]);

            if ($actualizado !== 1) {
                throw new AporteConflictoException(
                    'VERSION_OBSOLETA',
                    'Conflicto de versión del período durante la confirmación.',
                );
            }

            $importacion->estado = EstadoImportacionDescuento::Confirmada;
            $importacion->confirmado_por = $actor->id;
            $importacion->confirmado_at = now();
            $importacion->save();

            app(M07EventoAuditoriaRegistro::class)->registrar(
                'IMPORTACION_CONFIRMADA',
                $actor->id,
                (int) $periodo->id,
                (int) $importacion->id,
                [
                    'version_periodo' => $nuevaVersion,
                    'descuentos' => $filasValidas->count(),
                    'total_nomina_clp' => $totalNomina,
                ],
                'importacion_descuento',
                (string) $importacion->id,
                M07OperacionBitacora::desdeIdempotencia(self::ACCION, $actor->id, 'importacion_descuento', $importacion->id, $clave),
                correlacionId: (string) $periodo->id,
            );

            $payload = $this->payloadConfirmacion($importacion->fresh(['periodoAporte']));

            AporteIdempotencia::query()->create([
                'clave' => $clave,
                'actor_id' => $actor->id,
                'accion' => self::ACCION,
                'recurso_tipo' => 'importacion_descuento',
                'recurso_id' => $importacion->id,
                'http_status' => 200,
                'resultado' => $payload,
            ]);

            return [
                'status' => 200,
                'data' => $payload,
            ];
        });
    }

    /**
     * @return array{status: int, data: array<string, mixed>}
     */
    private function ejecutarSustitucion(
        ImportacionDescuento $importacion,
        User $actor,
        int $versionEsperada,
        string $clave,
        int $reemplazaImportacionId,
        string $motivoReemplazo,
    ): array {
        $motivoReemplazo = trim($motivoReemplazo);
        if ($motivoReemplazo === '') {
            throw new \DomainException('El motivo de sustitución es obligatorio.');
        }

        try {
            return DB::transaction(function () use (
                $importacion,
                $actor,
                $versionEsperada,
                $clave,
                $reemplazaImportacionId,
                $motivoReemplazo,
            ) {
                /** @var ImportacionDescuento $importacion */
                $importacion = ImportacionDescuento::query()
                    ->whereKey($importacion->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $duplicado = AporteIdempotencia::query()
                    ->where('actor_id', $actor->id)
                    ->where('accion', self::ACCION)
                    ->where('recurso_tipo', 'importacion_descuento')
                    ->where('recurso_id', $importacion->id)
                    ->where('clave', $clave)
                    ->first();
                if ($duplicado) {
                    return [
                        'status' => $duplicado->http_status,
                        'data' => $duplicado->resultado,
                    ];
                }

                if ($importacion->estado !== EstadoImportacionDescuento::Validada) {
                    throw new AporteConflictoException('ESTADO_INVALIDO', 'El lote sustituto debe estar VALIDADA.');
                }

                $contadores = $importacion->contadores ?? [];
                if (($contadores['bloqueantes'] ?? 0) > 0 || ($contadores['errores'] ?? 0) > 0) {
                    throw new AporteConflictoException('ESTADO_INVALIDO', 'El lote sustituto contiene errores bloqueantes.');
                }

                /** @var PeriodoAporte $periodo */
                $periodo = PeriodoAporte::query()
                    ->whereKey($importacion->periodo_aporte_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ((int) $periodo->version_vigente !== $versionEsperada || $versionEsperada < 1) {
                    throw new AporteConflictoException(
                        'VERSION_OBSOLETA',
                        'La versión del período cambió. Actualice la información e intente nuevamente.',
                    );
                }

                $vigente = ConciliacionAporte::query()
                    ->where('periodo_aporte_id', $periodo->id)
                    ->where('version', $periodo->version_vigente)
                    ->lockForUpdate()
                    ->first();

                if (! $vigente) {
                    throw new AporteConflictoException('ESTADO_INVALIDO', 'No hay snapshot vigente para sustituir la nómina.');
                }

                if ((int) $vigente->importacion_descuento_id !== $reemplazaImportacionId) {
                    throw new AporteConflictoException(
                        'VERSION_OBSOLETA',
                        'El lote indicado no es la nómina vigente del período.',
                    );
                }

                $loteAnterior = ImportacionDescuento::query()->lockForUpdate()->find($reemplazaImportacionId);
                if (! $loteAnterior
                    || (int) $loteAnterior->periodo_aporte_id !== (int) $periodo->id
                    || $loteAnterior->estado !== EstadoImportacionDescuento::Confirmada) {
                    throw new AporteConflictoException(
                        'ESTADO_INVALIDO',
                        'El lote a reemplazar no está confirmado en este período.',
                    );
                }

                $filasValidas = $importacion->filas()
                    ->where('estado_fila', EstadoImportacionFila::Valida)
                    ->orderBy('numero_fila')
                    ->get();

                foreach ($filasValidas as $fila) {
                    DescuentoSocio::query()->create([
                        'importacion_descuento_id' => $importacion->id,
                        'importacion_descuento_fila_id' => $fila->id,
                        'socio_id' => $fila->socio_id,
                        'codigo' => (int) ($fila->codigo_movimiento ?? 47),
                        'monto_clp' => (int) $fila->monto_clp,
                        'fecha_pago' => $fila->fecha_pago,
                    ]);
                }

                $nuevaVersion = $periodo->version_vigente + 1;
                $totalNomina = (int) ($importacion->total_monto_clp ?? 0);

                $nuevaConciliacion = ConciliacionAporte::query()->create([
                    'periodo_aporte_id' => $periodo->id,
                    'version' => $nuevaVersion,
                    'version_anterior' => $periodo->version_vigente,
                    'importacion_descuento_id' => $importacion->id,
                    'base_periodo_id' => $vigente->base_periodo_id,
                    'estado' => EstadoConciliacionAporte::Pendiente,
                    'total_nomina_clp' => $totalNomina,
                    'total_abono_clp' => (int) $vigente->total_abono_clp,
                    'total_directos_clp' => (int) $vigente->total_directos_clp,
                    'diferencia_global_clp' => $vigente->diferencia_global_clp,
                    'creado_por' => $actor->id,
                ]);

                $this->copiarVinculosSnapshot($vigente, $nuevaConciliacion);

                $actualizado = PeriodoAporte::query()
                    ->where('id', $periodo->id)
                    ->where('version_vigente', $versionEsperada)
                    ->update(['version_vigente' => $nuevaVersion]);

                if ($actualizado !== 1) {
                    throw new AporteConflictoException(
                        'VERSION_OBSOLETA',
                        'Conflicto de versión del período durante la sustitución.',
                    );
                }

                $importacion->estado = EstadoImportacionDescuento::Confirmada;
                $importacion->confirmado_por = $actor->id;
                $importacion->confirmado_at = now();
                $importacion->reemplaza_importacion_id = $loteAnterior->id;
                $importacion->motivo_reemplazo = $motivoReemplazo;
                $importacion->save();

                app(M07EventoAuditoriaRegistro::class)->registrar(
                    'IMPORTACION_SUSTITUIDA',
                    $actor->id,
                    (int) $periodo->id,
                    (int) $importacion->id,
                    [
                        'version_periodo' => $nuevaVersion,
                        'reemplaza_importacion_id' => $loteAnterior->id,
                        'motivo' => $motivoReemplazo,
                        'total_nomina_clp' => $totalNomina,
                    ],
                    'importacion_descuento',
                    (string) $importacion->id,
                    M07OperacionBitacora::desdeIdempotencia(self::ACCION, $actor->id, 'importacion_descuento', $importacion->id, $clave),
                    correlacionId: (string) $periodo->id,
                );

                $payload = $this->payloadConfirmacion($importacion->fresh(['periodoAporte']), true, $loteAnterior->id);

                AporteIdempotencia::query()->create([
                    'clave' => $clave,
                    'actor_id' => $actor->id,
                    'accion' => self::ACCION,
                    'recurso_tipo' => 'importacion_descuento',
                    'recurso_id' => $importacion->id,
                    'http_status' => 200,
                    'resultado' => $payload,
                ]);

                return [
                    'status' => 200,
                    'data' => $payload,
                ];
            });
        } catch (QueryException $e) {
            throw $e;
        }
    }

    private function copiarVinculosSnapshot(ConciliacionAporte $origen, ConciliacionAporte $destino): void
    {
        $abonos = DB::table('conciliacion_abonos')
            ->where('conciliacion_aporte_id', $origen->id)
            ->pluck('abono_aporte_id');
        foreach ($abonos as $abonoId) {
            DB::table('conciliacion_abonos')->insert([
                'conciliacion_aporte_id' => $destino->id,
                'abono_aporte_id' => $abonoId,
            ]);
        }

        $regularizaciones = DB::table('conciliacion_regularizaciones')
            ->where('conciliacion_aporte_id', $origen->id)
            ->pluck('regularizacion_aporte_id');
        foreach ($regularizaciones as $regId) {
            DB::table('conciliacion_regularizaciones')->insert([
                'conciliacion_aporte_id' => $destino->id,
                'regularizacion_aporte_id' => $regId,
            ]);
        }
    }

    /** @return array<string, mixed> */
    private function payloadConfirmacion(
        ImportacionDescuento $importacion,
        bool $sustitucion = false,
        ?int $reemplazaId = null,
    ): array {
        $importacion->loadMissing('periodoAporte');
        $periodo = $importacion->periodoAporte;

        $sustituida = $importacion->estado === EstadoImportacionDescuento::Confirmada
            && ImportacionDescuento::query()
                ->where('reemplaza_importacion_id', $importacion->id)
                ->exists();

        return [
            'id' => $importacion->id,
            'periodo' => $periodo?->periodo?->format('Y-m'),
            'estado' => $importacion->estado->value,
            'etiqueta_estado' => $sustituida ? 'Sustituida' : $importacion->estado->value,
            'periodo_version_vigente' => $periodo?->version_vigente,
            'conciliacion_estado' => EstadoConciliacionAporte::Pendiente->value,
            'sustitucion' => $sustitucion,
            'reemplaza_importacion_id' => $reemplazaId ?? $importacion->reemplaza_importacion_id,
            'motivo_reemplazo' => $importacion->motivo_reemplazo,
            'totales' => [
                'monto_clp' => $importacion->total_monto_clp,
                'filas_validas' => $importacion->contadores['validas'] ?? 0,
            ],
            'confirmado_at' => $importacion->confirmado_at?->toIso8601String(),
        ];
    }
}