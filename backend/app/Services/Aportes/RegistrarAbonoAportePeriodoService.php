<?php

namespace App\Services\Aportes;

use App\Enums\Finanzas\CategoriaMovimientoFinanciero;
use App\Enums\Finanzas\EstadoImputacionMovimiento;
use App\Enums\Finanzas\OrigenMovimientoFinanciero;
use App\Enums\Finanzas\SentidoMovimientoFinanciero;
use App\Enums\EstadoConciliacionAporte;
use App\Enums\TipoAbonoAporte;
use App\Enums\TipoComprobanteFinancieroM07;
use App\Enums\TipoCotejoFinancieroAporte;
use App\Exceptions\AporteConflictoException;
use App\Models\AbonoAporte;
use App\Services\M07\M07EventoAuditoriaRegistro;
use App\Services\M07\M07OperacionBitacora;
use App\Models\AporteIdempotencia;
use App\Models\ConciliacionAporte;
use App\Models\CotejoFinancieroAporte;
use App\Models\MovimientoFinanciero;
use App\Models\PeriodoAporte;
use App\Models\User;
use App\Services\Finanzas\ComprobanteFinancieroVinculoService;
use App\Services\Finanzas\ComprobantePrivadoService;
use App\Services\Finanzas\RegistrarIngresoPlanillaService;
use App\Support\ConciliacionAporteMutacion;
use Illuminate\Support\Facades\DB;

class RegistrarAbonoAportePeriodoService
{
    public const ACCION = 'ABONO_REGISTRAR';

    public function __construct(
        private readonly RegistrarIngresoPlanillaService $ingresos,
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
     *   documento_id: int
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

        return DB::transaction(function () use ($periodo, $actor, $versionEsperada, $entrada, $clave) {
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
                    'El período no admite registro de abono en esta versión.',
                );
            }

            $conciliacionVigente = ConciliacionAporte::query()
                ->where('periodo_aporte_id', $periodo->id)
                ->where('version', $versionEsperada)
                ->first();
            if (! $conciliacionVigente || ! ConciliacionAporteMutacion::admiteRegistroFinanciero($conciliacionVigente)) {
                throw new AporteConflictoException(
                    'ESTADO_INVALIDO',
                    'El snapshot vigente no admite registro de abono.',
                );
            }

            $documentoId = (int) $entrada['documento_id'];
            $this->comprobantes->validarPresente($documentoId);
            $this->vinculoComprobante->validarParaOperacion(
                $documentoId,
                TipoComprobanteFinancieroM07::Abono,
                $periodo,
                $actor,
            );

            $movimiento = $this->resolverMovimiento($actor, $entrada, $documentoId);

            if ($movimiento->categoria !== CategoriaMovimientoFinanciero::AportePlanilla
                || $movimiento->sentido !== SentidoMovimientoFinanciero::Ingreso
                || $movimiento->estado !== 'ACREDITADO'
            ) {
                throw new AporteConflictoException(
                    'ESTADO_INVALIDO',
                    'El movimiento no es un ingreso APORTE_PLANILLA acreditado.',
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

            $abono = AbonoAporte::query()->create([
                'periodo_aporte_id' => $periodo->id,
                'movimiento_financiero_id' => $movimiento->id,
                'documento_id' => $documentoId,
                'tipo' => TipoAbonoAporte::Abono,
                'monto_clp' => (int) $movimiento->monto_clp,
                'fecha_efectiva' => $movimiento->fecha_efectiva,
                'actor_id' => $actor->id,
            ]);

            $this->vinculoComprobante->marcarConsumido($documentoId, 'abono_aporte', (int) $abono->id);

            CotejoFinancieroAporte::query()->create([
                'movimiento_financiero_id' => $movimiento->id,
                'periodo_aporte_id' => $periodo->id,
                'tipo' => TipoCotejoFinancieroAporte::Nomina,
            ]);

            $nuevaVersion = $periodo->version_vigente + 1;
            $totalAbono = (int) $conciliacionVigente->total_abono_clp + (int) $movimiento->monto_clp;

            $nuevaConciliacion = ConciliacionAporte::query()->create([
                'periodo_aporte_id' => $periodo->id,
                'version' => $nuevaVersion,
                'version_anterior' => $periodo->version_vigente,
                'importacion_descuento_id' => $conciliacionVigente->importacion_descuento_id,
                'base_periodo_id' => $conciliacionVigente->base_periodo_id,
                'estado' => EstadoConciliacionAporte::Pendiente,
                'total_nomina_clp' => $conciliacionVigente->total_nomina_clp,
                'total_abono_clp' => $totalAbono,
                'total_directos_clp' => $conciliacionVigente->total_directos_clp,
                'diferencia_global_clp' => $conciliacionVigente->diferencia_global_clp,
                'creado_por' => $actor->id,
            ]);

            $abonosPrevios = DB::table('conciliacion_abonos')
                ->where('conciliacion_aporte_id', $conciliacionVigente->id)
                ->pluck('abono_aporte_id');

            foreach ($abonosPrevios as $previoId) {
                DB::table('conciliacion_abonos')->insert([
                    'conciliacion_aporte_id' => $nuevaConciliacion->id,
                    'abono_aporte_id' => $previoId,
                ]);
            }

            DB::table('conciliacion_abonos')->insert([
                'conciliacion_aporte_id' => $nuevaConciliacion->id,
                'abono_aporte_id' => $abono->id,
            ]);

            $regularizacionesPrevias = DB::table('conciliacion_regularizaciones')
                ->where('conciliacion_aporte_id', $conciliacionVigente->id)
                ->pluck('regularizacion_aporte_id');
            foreach ($regularizacionesPrevias as $regId) {
                DB::table('conciliacion_regularizaciones')->insert([
                    'conciliacion_aporte_id' => $nuevaConciliacion->id,
                    'regularizacion_aporte_id' => $regId,
                ]);
            }

            $actualizado = PeriodoAporte::query()
                ->where('id', $periodo->id)
                ->where('version_vigente', $versionEsperada)
                ->update(['version_vigente' => $nuevaVersion]);

            if ($actualizado !== 1) {
                throw new AporteConflictoException(
                    'VERSION_OBSOLETA',
                    'Conflicto de versión del período durante el registro de abono.',
                );
            }

            app(M07EventoAuditoriaRegistro::class)->registrar(
                'ABONO_REGISTRADO',
                $actor->id,
                (int) $periodo->id,
                (int) $conciliacionVigente->importacion_descuento_id,
                [
                    'abono_id' => $abono->id,
                    'movimiento_financiero_id' => $movimiento->id,
                    'monto_clp' => $movimiento->monto_clp,
                    'version_periodo' => $nuevaVersion,
                ],
                'periodo_aporte',
                (string) $periodo->id,
                M07OperacionBitacora::desdeIdempotencia(self::ACCION, $actor->id, 'periodo_aporte', $periodo->id, $clave),
                correlacionId: (string) $periodo->id,
            );

            $payload = $this->payloadRegistro($abono->fresh(['movimiento']), $periodo->fresh(), $nuevaVersion, $totalAbono);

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
    private function payloadRegistro(AbonoAporte $abono, PeriodoAporte $periodo, int $versionPeriodo, int $totalAbono): array
    {
        $abono->loadMissing('movimiento');

        return [
            'periodo' => $periodo->periodo->format('Y-m'),
            'periodo_version_vigente' => $versionPeriodo,
            'abono' => [
                'id' => $abono->id,
                'movimiento_financiero_id' => $abono->movimiento_financiero_id,
                'monto_clp' => $abono->monto_clp,
                'fecha_efectiva' => $abono->fecha_efectiva->format('Y-m-d'),
                'documento_id' => $abono->documento_id,
                'cuenta_id' => $abono->movimiento?->cuenta_id,
                'medio' => $abono->movimiento?->medio,
                'referencia' => $abono->movimiento?->referencia,
            ],
            'total_abono_clp' => $totalAbono,
        ];
    }
}