<?php

namespace App\Services\Aportes;

use App\Enums\Finanzas\CategoriaMovimientoFinanciero;
use App\Enums\Finanzas\EstadoImputacionMovimiento;
use App\Enums\Finanzas\SentidoMovimientoFinanciero;
use App\Enums\EstadoConciliacionAporte;
use App\Enums\TipoCotejoFinancieroAporte;
use App\Enums\TipoComprobanteFinancieroM07;
use App\Enums\TipoRegularizacionAporte;
use App\Exceptions\AporteConflictoException;
use App\Services\M07\M07EventoAuditoriaRegistro;
use App\Services\M07\M07OperacionBitacora;
use App\Models\AporteIdempotencia;
use App\Models\BaseAporteSocio;
use App\Models\ConciliacionAporte;
use App\Models\CotejoFinancieroAporte;
use App\Models\DescuentoSocio;
use App\Models\MovimientoFinanciero;
use App\Models\PeriodoAporte;
use App\Models\RegularizacionAporte;
use App\Models\User;
use App\Services\Finanzas\ComprobanteFinancieroVinculoService;
use App\Services\Finanzas\ComprobantePrivadoService;
use App\Services\Finanzas\RegistrarIngresoRegularizacionSocioService;
use App\Support\ConciliacionAporteMutacion;
use Illuminate\Support\Facades\DB;

class RegistrarRegularizacionAportePeriodoService
{
    public const ACCION = 'REGULARIZACION_REGISTRAR';

    public function __construct(
        private readonly RegistrarIngresoRegularizacionSocioService $ingresos,
        private readonly ComprobantePrivadoService $comprobantes,
        private readonly ComprobanteFinancieroVinculoService $vinculoComprobante,
    ) {
    }

    /**
     * @param array{
     *   movimiento_financiero_id?: int,
     *   cuenta_id?: int,
     *   medio?: string,
     *   fecha_efectiva?: string,
     *   monto_clp?: int,
     *   referencia?: string,
     *   documento_id: int,
     *   socio_id: int,
     *   motivo: string
     * } $entrada
     *
     * @return array{status: int, data: array<string, mixed>}
     */
    public function ejecutar(
        PeriodoAporte $periodo,
        User $actor,
        int $versionEsperada,
        array $entrada,
        string $idempotencyKey,
    ): array {
        $clave = trim($idempotencyKey);
        if ($clave === '' || strlen($clave) > 128) {
            throw new \DomainException('Idempotency-Key inválida.');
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

        $motivo = trim((string) ($entrada['motivo'] ?? ''));
        if ($motivo === '' || strlen($motivo) > 500) {
            throw new \DomainException('El motivo es obligatorio y debe tener hasta 500 caracteres.');
        }

        $socioId = (int) ($entrada['socio_id'] ?? 0);
        if ($socioId < 1) {
            throw new \DomainException('socio_id inválido.');
        }

        return DB::transaction(function () use ($periodo, $actor, $versionEsperada, $entrada, $clave, $motivo, $socioId) {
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
                    'El período no admite regularización en esta versión.',
                );
            }

            $conciliacionVigente = ConciliacionAporte::query()
                ->where('periodo_aporte_id', $periodo->id)
                ->where('version', $versionEsperada)
                ->first();
            if (! $conciliacionVigente || ! ConciliacionAporteMutacion::admiteRegistroFinanciero($conciliacionVigente)) {
                throw new AporteConflictoException(
                    'ESTADO_INVALIDO',
                    'El snapshot vigente no admite regularización.',
                );
            }

            $this->validarSocioEnPeriodo($conciliacionVigente, $socioId);

            $documentoId = (int) $entrada['documento_id'];
            $this->comprobantes->validarPresente($documentoId);
            $this->vinculoComprobante->validarParaOperacion(
                $documentoId,
                TipoComprobanteFinancieroM07::Regularizacion,
                $periodo,
                $actor,
            );

            $movimiento = $this->resolverMovimiento($actor, $entrada, $documentoId);

            if ($movimiento->categoria !== CategoriaMovimientoFinanciero::RegularizacionSocio
                || $movimiento->sentido !== SentidoMovimientoFinanciero::Ingreso
                || $movimiento->estado !== 'ACREDITADO'
            ) {
                throw new AporteConflictoException(
                    'ESTADO_INVALIDO',
                    'El movimiento no es un ingreso REGULARIZACION_SOCIO acreditado.',
                );
            }

            if ((int) ($movimiento->documento_id ?? 0) !== $documentoId) {
                throw new AporteConflictoException(
                    'EVIDENCIA_PENDIENTE',
                    'El comprobante no coincide con el movimiento financiero.',
                );
            }

            if ($movimiento->imputacion_estado === EstadoImputacionMovimiento::Imputado) {
                throw new AporteConflictoException(
                    'ESTADO_INVALIDO',
                    'El movimiento financiero ya está imputado.',
                );
            }

            if (CotejoFinancieroAporte::query()->whereKey($movimiento->id)->exists()) {
                throw new AporteConflictoException(
                    'ESTADO_INVALIDO',
                    'El movimiento ya está vinculado a un período de aporte.',
                );
            }

            $movimiento = $this->ingresos->reservarParaImputacion($movimiento);

            $regularizacion = RegularizacionAporte::query()->create([
                'periodo_aporte_id' => $periodo->id,
                'socio_id' => $socioId,
                'movimiento_financiero_id' => $movimiento->id,
                'documento_id' => $documentoId,
                'tipo' => TipoRegularizacionAporte::Pago,
                'monto_clp' => (int) $movimiento->monto_clp,
                'fecha_efectiva' => $movimiento->fecha_efectiva,
                'motivo' => $motivo,
                'actor_id' => $actor->id,
            ]);

            $this->vinculoComprobante->marcarConsumido($documentoId, 'regularizacion_aporte', (int) $regularizacion->id);

            CotejoFinancieroAporte::query()->create([
                'movimiento_financiero_id' => $movimiento->id,
                'periodo_aporte_id' => $periodo->id,
                'tipo' => TipoCotejoFinancieroAporte::Individual,
            ]);

            $nuevaVersion = $periodo->version_vigente + 1;
            $totalDirectos = (int) $conciliacionVigente->total_directos_clp + (int) $movimiento->monto_clp;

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

            $this->copiarEnlacesAbonos($conciliacionVigente, $nuevaConciliacion);
            $this->copiarEnlacesRegularizaciones($conciliacionVigente, $nuevaConciliacion);

            DB::table('conciliacion_regularizaciones')->insert([
                'conciliacion_aporte_id' => $nuevaConciliacion->id,
                'regularizacion_aporte_id' => $regularizacion->id,
            ]);

            $actualizado = PeriodoAporte::query()
                ->where('id', $periodo->id)
                ->where('version_vigente', $versionEsperada)
                ->update(['version_vigente' => $nuevaVersion]);

            if ($actualizado !== 1) {
                throw new AporteConflictoException(
                    'VERSION_OBSOLETA',
                    'Conflicto de versión del período durante la regularización.',
                );
            }

            app(M07EventoAuditoriaRegistro::class)->registrar(
                'REGULARIZACION_REGISTRADA',
                $actor->id,
                (int) $periodo->id,
                (int) $conciliacionVigente->importacion_descuento_id,
                [
                    'regularizacion_id' => $regularizacion->id,
                    'socio_id' => $socioId,
                    'movimiento_financiero_id' => $movimiento->id,
                    'monto_clp' => $movimiento->monto_clp,
                    'version_periodo' => $nuevaVersion,
                    'tipo' => TipoRegularizacionAporte::Pago->value,
                ],
                'periodo_aporte',
                (string) $periodo->id,
                M07OperacionBitacora::desdeIdempotencia(self::ACCION, $actor->id, 'periodo_aporte', $periodo->id, $clave),
                correlacionId: (string) $periodo->id,
            );

            $payload = $this->payloadRegistro($regularizacion->fresh(['movimiento']), $periodo->fresh(), $nuevaVersion, $totalDirectos);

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

    private function validarSocioEnPeriodo(ConciliacionAporte $conciliacion, int $socioId): void
    {
        $enNomina = DescuentoSocio::query()
            ->where('importacion_descuento_id', $conciliacion->importacion_descuento_id)
            ->where('socio_id', $socioId)
            ->exists();

        $enBase = false;
        if ($conciliacion->base_periodo_id) {
            $enBase = BaseAporteSocio::query()
                ->where('base_periodo_id', $conciliacion->base_periodo_id)
                ->where('socio_id', $socioId)
                ->exists();
        }

        if (! $enNomina && ! $enBase) {
            throw new AporteConflictoException(
                'ESTADO_INVALIDO',
                'El socio no pertenece al período contextual.',
            );
        }
    }

    private function copiarEnlacesAbonos(ConciliacionAporte $origen, ConciliacionAporte $destino): void
    {
        $abonosPrevios = DB::table('conciliacion_abonos')
            ->where('conciliacion_aporte_id', $origen->id)
            ->pluck('abono_aporte_id');

        foreach ($abonosPrevios as $previoId) {
            DB::table('conciliacion_abonos')->insert([
                'conciliacion_aporte_id' => $destino->id,
                'abono_aporte_id' => $previoId,
            ]);
        }
    }

    private function copiarEnlacesRegularizaciones(ConciliacionAporte $origen, ConciliacionAporte $destino): void
    {
        $previas = DB::table('conciliacion_regularizaciones')
            ->where('conciliacion_aporte_id', $origen->id)
            ->pluck('regularizacion_aporte_id');

        foreach ($previas as $previaId) {
            DB::table('conciliacion_regularizaciones')->insert([
                'conciliacion_aporte_id' => $destino->id,
                'regularizacion_aporte_id' => $previaId,
            ]);
        }
    }

    /**
     * @param array<string, mixed> $entrada
     */
    private function resolverMovimiento(User $actor, array $entrada, int $documentoId): MovimientoFinanciero
    {
        if (isset($entrada['movimiento_financiero_id'])) {
            return MovimientoFinanciero::query()
                ->whereKey((int) $entrada['movimiento_financiero_id'])
                ->firstOrFail();
        }

        foreach (['cuenta_id', 'medio', 'fecha_efectiva', 'monto_clp', 'referencia'] as $campo) {
            if (! isset($entrada[$campo])) {
                throw new \DomainException("Campo requerido ausente: {$campo}.");
            }
        }

        if ((int) $entrada['monto_clp'] < 1) {
            throw new \DomainException('monto_clp debe ser positivo.');
        }

        $resultado = $this->ingresos->acreditarNuevo(
            $actor,
            (int) $entrada['cuenta_id'],
            (string) $entrada['medio'],
            (string) $entrada['fecha_efectiva'],
            (int) $entrada['monto_clp'],
            (string) $entrada['referencia'],
            $documentoId,
        );

        return $resultado['movimiento'];
    }

    /**
     * @return array<string, mixed>
     */
    private function payloadRegistro(
        RegularizacionAporte $regularizacion,
        PeriodoAporte $periodo,
        int $versionPeriodo,
        int $totalDirectos,
    ): array {
        $regularizacion->loadMissing('movimiento');

        return [
            'periodo' => $periodo->periodo->format('Y-m'),
            'periodo_version_vigente' => $versionPeriodo,
            'regularizacion' => [
                'id' => $regularizacion->id,
                'socio_id' => $regularizacion->socio_id,
                'movimiento_financiero_id' => $regularizacion->movimiento_financiero_id,
                'monto_clp' => $regularizacion->monto_clp,
                'fecha_efectiva' => $regularizacion->fecha_efectiva->format('Y-m-d'),
                'documento_id' => $regularizacion->documento_id,
                'motivo' => $regularizacion->motivo,
                'cuenta_id' => $regularizacion->movimiento?->cuenta_id,
                'medio' => $regularizacion->movimiento?->medio,
                'referencia' => $regularizacion->movimiento?->referencia,
            ],
            'total_directos_clp' => $totalDirectos,
            'total_abono_clp' => (int) ConciliacionAporte::query()
                ->where('periodo_aporte_id', $periodo->id)
                ->where('version', $versionPeriodo)
                ->value('total_abono_clp'),
        ];
    }
}