<?php

namespace App\Services\Aportes;

use App\Enums\EstadoConciliacionAporte;
use App\Enums\EstadoImportacionDescuento;
use App\Enums\EstadoImportacionFila;
use App\Models\AporteEvento;
use App\Models\AporteIdempotencia;
use App\Models\ConciliacionAporte;
use App\Models\DescuentoSocio;
use App\Models\ImportacionDescuento;
use App\Models\PeriodoAporte;
use App\Models\User;
use App\Exceptions\AporteConflictoException;
use Illuminate\Support\Facades\DB;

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

        if ($importacion->estado === EstadoImportacionDescuento::Confirmada) {
            return [
                'status' => 200,
                'data' => $this->payloadConfirmacion($importacion->fresh(['periodoAporte'])),
            ];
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

            AporteEvento::query()->create([
                'codigo' => 'IMPORTACION_CONFIRMADA',
                'periodo_aporte_id' => $periodo->id,
                'importacion_descuento_id' => $importacion->id,
                'user_id' => $actor->id,
                'detalle' => [
                    'version_periodo' => $nuevaVersion,
                    'descuentos' => $filasValidas->count(),
                    'total_nomina_clp' => $totalNomina,
                ],
                'created_at' => now(),
            ]);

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

  /** @return array<string, mixed> */
    private function payloadConfirmacion(ImportacionDescuento $importacion): array
    {
        $importacion->loadMissing('periodoAporte');
        $periodo = $importacion->periodoAporte;

        return [
            'id' => $importacion->id,
            'periodo' => $periodo?->periodo?->format('Y-m'),
            'estado' => $importacion->estado->value,
            'periodo_version_vigente' => $periodo?->version_vigente,
            'conciliacion_estado' => EstadoConciliacionAporte::Pendiente->value,
            'totales' => [
                'monto_clp' => $importacion->total_monto_clp,
                'filas_validas' => $importacion->contadores['validas'] ?? 0,
            ],
            'confirmado_at' => $importacion->confirmado_at?->toIso8601String(),
        ];
    }
}