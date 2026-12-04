<?php

namespace App\Services\Aportes;

use App\Enums\EstadoConciliacionAporte;
use App\Enums\Finanzas\SentidoMovimientoFinanciero;
use App\Enums\TipoCotejoFinancieroAporte;
use App\Enums\TipoComprobanteFinancieroM07;
use App\Enums\TipoRegularizacionAporte;
use App\Exceptions\AporteConflictoException;
use App\Services\M07\M07EventoAuditoriaRegistro;
use App\Services\M07\M07OperacionBitacora;
use App\Models\AporteIdempotencia;
use App\Models\ConciliacionAporte;
use App\Models\CotejoFinancieroAporte;
use App\Models\PeriodoAporte;
use App\Models\RegularizacionAporte;
use App\Models\User;
use App\Services\Finanzas\ComprobanteFinancieroVinculoService;
use App\Services\Finanzas\ComprobantePrivadoService;
use App\Services\Finanzas\RegistrarContramovimientoAporteService;
use App\Support\AporteReversoSolicitudHuella;
use App\Support\ConciliacionAporteMutacion;
use Illuminate\Support\Facades\DB;

final class RevertirRegularizacionAporteService
{
    public const ACCION = 'REGULARIZACION_REVERTIR';

    public function __construct(
        private readonly RegistrarContramovimientoAporteService $contramovimientos,
        private readonly ComprobantePrivadoService $comprobantes,
        private readonly ComprobanteFinancieroVinculoService $vinculoComprobante,
    ) {
    }

    /**
     * @return array{status: int, data: array<string, mixed>}
     */
    public function ejecutar(
        RegularizacionAporte $original,
        User $actor,
        int $versionEsperada,
        string $motivo,
        int $documentoId,
        string $fechaEfectiva,
        string $idempotencyKey,
    ): array {
        $clave = trim($idempotencyKey);
        if ($clave === '' || strlen($clave) > 128) {
            throw new \DomainException('Idempotency-Key inválida.');
        }

        $motivoLimpio = trim($motivo);
        if ($motivoLimpio === '' || strlen($motivoLimpio) > 500) {
            throw new \DomainException('El motivo es obligatorio y debe tener hasta 500 caracteres.');
        }

        $solicitudHuella = AporteReversoSolicitudHuella::calcular(
            $versionEsperada,
            $motivoLimpio,
            $documentoId,
            $fechaEfectiva,
        );

        $existente = AporteIdempotencia::query()
            ->where('actor_id', $actor->id)
            ->where('accion', self::ACCION)
            ->where('recurso_tipo', 'regularizacion_aporte')
            ->where('recurso_id', $original->id)
            ->where('clave', $clave)
            ->first();
        if ($existente) {
            $guardada = $existente->resultado['solicitud_huella'] ?? null;
            if ($guardada !== null && $guardada !== $solicitudHuella) {
                throw new AporteConflictoException(
                    'IDEMPOTENCIA_CONFLICTO',
                    'La clave idempotente ya fue usada con otra solicitud.',
                );
            }

            return [
                'status' => $existente->http_status,
                'data' => $existente->resultado,
            ];
        }

        if ($original->tipo === TipoRegularizacionAporte::Reverso) {
            throw new AporteConflictoException(
                'ESTADO_INVALIDO',
                'No se puede revertir un registro que ya es un reverso.',
            );
        }

        if (RegularizacionAporte::query()->where('corrige_id', $original->id)->exists()) {
            throw new AporteConflictoException(
                'ESTADO_INVALIDO',
                'La regularización ya fue revertida.',
            );
        }

        return DB::transaction(function () use (
            $original,
            $actor,
            $versionEsperada,
            $motivoLimpio,
            $documentoId,
            $fechaEfectiva,
            $clave,
            $solicitudHuella,
        ) {
            $duplicado = AporteIdempotencia::query()
                ->where('actor_id', $actor->id)
                ->where('accion', self::ACCION)
                ->where('recurso_tipo', 'regularizacion_aporte')
                ->where('recurso_id', $original->id)
                ->where('clave', $clave)
                ->first();
            if ($duplicado) {
                return ['status' => $duplicado->http_status, 'data' => $duplicado->resultado];
            }

            if (RegularizacionAporte::query()->where('corrige_id', $original->id)->lockForUpdate()->exists()) {
                throw new AporteConflictoException(
                    'ESTADO_INVALIDO',
                    'La regularización ya fue revertida.',
                );
            }

            /** @var PeriodoAporte $periodo */
            $periodo = PeriodoAporte::query()->whereKey($original->periodo_aporte_id)->lockForUpdate()->firstOrFail();

            if ((int) $periodo->version_vigente !== $versionEsperada) {
                throw new AporteConflictoException(
                    'VERSION_OBSOLETA',
                    'La versión del período cambió. Actualice la información e intente nuevamente.',
                );
            }

            $conciliacionVigente = ConciliacionAporte::query()
                ->where('periodo_aporte_id', $periodo->id)
                ->where('version', $versionEsperada)
                ->first();
            if (! $conciliacionVigente || ! ConciliacionAporteMutacion::admiteReversoFinanciero($conciliacionVigente)) {
                throw new AporteConflictoException(
                    'ESTADO_INVALIDO',
                    'El snapshot vigente no admite reversos.',
                );
            }

            $ingresoOriginal = $original->movimiento()->firstOrFail();
            if ($ingresoOriginal->sentido !== SentidoMovimientoFinanciero::Ingreso) {
                throw new AporteConflictoException(
                    'ESTADO_INVALIDO',
                    'El movimiento original no es un ingreso reversible.',
                );
            }

            $this->comprobantes->validarPresente($documentoId);
            $this->vinculoComprobante->validarParaOperacion(
                $documentoId,
                TipoComprobanteFinancieroM07::Reverso,
                $periodo,
                $actor,
            );

            $contramovimiento = $this->contramovimientos->revertirIngreso(
                $actor,
                $ingresoOriginal,
                $documentoId,
                $fechaEfectiva,
                'REG',
            );

            CotejoFinancieroAporte::query()->create([
                'movimiento_financiero_id' => $contramovimiento->id,
                'periodo_aporte_id' => $periodo->id,
                'tipo' => TipoCotejoFinancieroAporte::Individual,
            ]);

            $reverso = RegularizacionAporte::query()->create([
                'periodo_aporte_id' => $periodo->id,
                'socio_id' => $original->socio_id,
                'movimiento_financiero_id' => $contramovimiento->id,
                'documento_id' => $documentoId,
                'tipo' => TipoRegularizacionAporte::Reverso,
                'corrige_id' => $original->id,
                'monto_clp' => (int) $original->monto_clp,
                'fecha_efectiva' => $fechaEfectiva,
                'motivo' => $motivoLimpio,
                'actor_id' => $actor->id,
            ]);

            $this->vinculoComprobante->marcarConsumido($documentoId, 'regularizacion_aporte_reverso', (int) $reverso->id);

            $nuevaVersion = $periodo->version_vigente + 1;
            $monto = (int) $original->monto_clp;
            $totalDirectos = max(0, (int) $conciliacionVigente->total_directos_clp - $monto);

            $nuevaConciliacion = ConciliacionAporte::query()->create([
                'periodo_aporte_id' => $periodo->id,
                'version' => $nuevaVersion,
                'version_anterior' => $periodo->version_vigente,
                'importacion_descuento_id' => $conciliacionVigente->importacion_descuento_id,
                'base_periodo_id' => $conciliacionVigente->base_periodo_id,
                'estado' => EstadoConciliacionAporte::Pendiente,
                'total_nomina_clp' => $conciliacionVigente->total_nomina_clp,
                'total_abono_clp' => $conciliacionVigente->total_abono_clp,
                'total_directos_clp' => $totalDirectos,
                'diferencia_global_clp' => $conciliacionVigente->diferencia_global_clp,
                'creado_por' => $actor->id,
            ]);

            ConciliacionSnapshotClonador::copiarEnlacesFinancieros($conciliacionVigente, $nuevaConciliacion);

            DB::table('conciliacion_regularizaciones')->insert([
                'conciliacion_aporte_id' => $nuevaConciliacion->id,
                'regularizacion_aporte_id' => $reverso->id,
            ]);

            $actualizado = PeriodoAporte::query()
                ->where('id', $periodo->id)
                ->where('version_vigente', $versionEsperada)
                ->update(['version_vigente' => $nuevaVersion]);

            if ($actualizado !== 1) {
                throw new AporteConflictoException(
                    'VERSION_OBSOLETA',
                    'Conflicto de versión durante el reverso de la regularización.',
                );
            }

            app(M07EventoAuditoriaRegistro::class)->registrar(
                'REVERSO_REGISTRADO',
                $actor->id,
                (int) $periodo->id,
                (int) $conciliacionVigente->importacion_descuento_id,
                [
                    'tipo' => 'REGULARIZACION',
                    'regularizacion_id' => $reverso->id,
                    'regularizacion_original_id' => $original->id,
                    'socio_id' => $original->socio_id,
                    'movimiento_financiero_id' => $contramovimiento->id,
                    'movimiento_original_id' => $ingresoOriginal->id,
                    'monto_clp' => $monto,
                    'version_periodo' => $nuevaVersion,
                ],
                'periodo_aporte',
                (string) $periodo->id,
                M07OperacionBitacora::desdeIdempotencia(self::ACCION, $actor->id, 'periodo_aporte', $periodo->id, $clave),
                correlacionId: (string) $periodo->id,
            );

            $payload = [
                'solicitud_huella' => $solicitudHuella,
                'periodo' => $periodo->periodo->format('Y-m'),
                'periodo_version_vigente' => $nuevaVersion,
                'reverso' => [
                    'id' => $reverso->id,
                    'tipo' => $reverso->tipo->value,
                    'corrige_id' => $original->id,
                    'socio_id' => $original->socio_id,
                    'movimiento_contramovimiento_id' => $contramovimiento->id,
                    'movimiento_original_id' => $ingresoOriginal->id,
                    'monto_clp' => $monto,
                    'fecha_efectiva' => $fechaEfectiva,
                    'documento_id' => $documentoId,
                    'motivo' => $motivoLimpio,
                ],
                'total_directos_clp' => $totalDirectos,
            ];

            AporteIdempotencia::query()->create([
                'clave' => $clave,
                'actor_id' => $actor->id,
                'accion' => self::ACCION,
                'recurso_tipo' => 'regularizacion_aporte',
                'recurso_id' => $original->id,
                'http_status' => 201,
                'resultado' => $payload,
            ]);

            return ['status' => 201, 'data' => $payload];
        });
    }
}