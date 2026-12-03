<?php

namespace App\Services\Aportes;

use App\Enums\EstadoConciliacionAporte;
use App\Exceptions\AporteConflictoException;
use App\Services\M07\M07EventoAuditoriaRegistro;
use App\Services\M07\M07OperacionBitacora;
use App\Services\M15\M15ConciliacionDiferenciaAvisoService;
use App\Models\AporteIdempotencia;
use App\Models\ConciliacionAporte;
use App\Models\ConciliacionDetalleSocio;
use App\Models\PeriodoAporte;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ConfirmarConciliacionAporteService
{
    public const ACCION = 'CONCILIACION_CONFIRMAR';

    public function __construct(
        private readonly EvaluadorConciliacionAporteService $evaluador,
        private readonly M15ConciliacionDiferenciaAvisoService $m15ConciliacionAviso,
    ) {
    }

    /**
     * @return array{status: int, data: array<string, mixed>}
     */
    public function ejecutar(
        PeriodoAporte $periodo,
        User $actor,
        int $versionEsperada,
        string $huellaEsperada,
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

        return DB::transaction(function () use ($periodo, $actor, $versionEsperada, $huellaEsperada, $clave) {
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

            $conciliacion = ConciliacionAporte::query()
                ->where('periodo_aporte_id', $periodo->id)
                ->where('version', $versionEsperada)
                ->first();

            if (! $conciliacion || $conciliacion->estado !== EstadoConciliacionAporte::Pendiente) {
                throw new AporteConflictoException('ESTADO_INVALIDO', 'No hay conciliación pendiente para confirmar.');
            }

            $evidenciaAbono = (int) $conciliacion->total_abono_clp > 0;

            $ctx = new PeriodoAporteContexto($periodo->periodo->format('Y-m'), $evidenciaAbono);
            $evaluacion = $this->evaluador->evaluar($conciliacion, $ctx);

            if (! hash_equals($evaluacion['huella'], trim($huellaEsperada))) {
                throw new AporteConflictoException(
                    'VERSION_OBSOLETA',
                    'La huella de conciliación no coincide. Previsualice nuevamente antes de confirmar.',
                );
            }

            $nuevaVersion = $periodo->version_vigente + 1;
            $estadoFinal = EstadoConciliacionAporte::from($evaluacion['resultado_propuesto']);

            $nueva = ConciliacionAporte::query()->create([
                'periodo_aporte_id' => $periodo->id,
                'version' => $nuevaVersion,
                'version_anterior' => $periodo->version_vigente,
                'importacion_descuento_id' => $conciliacion->importacion_descuento_id,
                'base_periodo_id' => $conciliacion->base_periodo_id,
                'estado' => $estadoFinal,
                'total_nomina_clp' => $conciliacion->total_nomina_clp,
                'total_abono_clp' => $conciliacion->total_abono_clp,
                'total_directos_clp' => $conciliacion->total_directos_clp,
                'diferencia_global_clp' => $evaluacion['diferencia_global_clp'],
                'huella' => $evaluacion['huella'],
                'creado_por' => $actor->id,
                'revisado_at' => now(),
            ]);

            $abonosPrevios = DB::table('conciliacion_abonos')
                ->where('conciliacion_aporte_id', $conciliacion->id)
                ->pluck('abono_aporte_id');
            foreach ($abonosPrevios as $abonoId) {
                DB::table('conciliacion_abonos')->insert([
                    'conciliacion_aporte_id' => $nueva->id,
                    'abono_aporte_id' => $abonoId,
                ]);
            }

            $regularizacionesPrevias = DB::table('conciliacion_regularizaciones')
                ->where('conciliacion_aporte_id', $conciliacion->id)
                ->pluck('regularizacion_aporte_id');
            foreach ($regularizacionesPrevias as $regId) {
                DB::table('conciliacion_regularizaciones')->insert([
                    'conciliacion_aporte_id' => $nueva->id,
                    'regularizacion_aporte_id' => $regId,
                ]);
            }

            foreach ($evaluacion['socios'] as $fila) {
                ConciliacionDetalleSocio::query()->create([
                    'conciliacion_aporte_id' => $nueva->id,
                    'socio_id' => $fila['socio_id'],
                    'base_socio_id' => $fila['base_socio_id'],
                    'descuento_id' => $fila['descuento_id'],
                    'esperado_clp' => $fila['esperado_clp'],
                    'retenido_clp' => $fila['retenido_clp'],
                    'pago_directo_neto_clp' => $fila['pago_directo_neto_clp'],
                    'brecha_clp' => $fila['brecha_clp'],
                    'estado' => $fila['estado'],
                    'causas' => [$fila['estado']],
                ]);
            }

            $actualizado = PeriodoAporte::query()
                ->where('id', $periodo->id)
                ->where('version_vigente', $versionEsperada)
                ->update(['version_vigente' => $nuevaVersion]);

            if ($actualizado !== 1) {
                throw new AporteConflictoException(
                    'VERSION_OBSOLETA',
                    'Conflicto de versión durante la confirmación de conciliación.',
                );
            }

            app(M07EventoAuditoriaRegistro::class)->registrar(
                'CONCILIACION_CONFIRMADA',
                $actor->id,
                (int) $periodo->id,
                (int) $conciliacion->importacion_descuento_id,
                [
                    'version' => $nuevaVersion,
                    'version_periodo' => $nuevaVersion,
                    'estado' => $estadoFinal->value,
                    'huella' => $evaluacion['huella'],
                    'diferencia_global_clp' => $evaluacion['diferencia_global_clp'],
                ],
                'periodo_aporte',
                (string) $periodo->id,
                M07OperacionBitacora::desdeIdempotencia(self::ACCION, $actor->id, 'periodo_aporte', $periodo->id, $clave),
                correlacionId: (string) $periodo->id,
            );

            $payload = [
                'periodo' => $periodo->periodo->format('Y-m'),
                'version' => $nuevaVersion,
                'version_origen' => $versionEsperada,
                'estado' => $estadoFinal->value,
                'total_nomina_clp' => $evaluacion['total_nomina_clp'],
                'total_abono_clp' => $evaluacion['total_abono_clp'],
                'diferencia_global_clp' => $evaluacion['diferencia_global_clp'],
                'socios_con_brecha' => $evaluacion['socios_con_brecha'],
                'huella' => $evaluacion['huella'],
                'socios' => array_map(fn ($s) => [
                    'socio_id' => $s['socio_id'],
                    'run' => $s['run'],
                    'estado' => $s['estado'],
                    'etiqueta' => $s['etiqueta'],
                    'esperado_clp' => $s['esperado_clp'],
                    'retenido_clp' => $s['retenido_clp'],
                    'brecha_clp' => $s['brecha_clp'],
                ], $evaluacion['socios']),
            ];

            AporteIdempotencia::query()->create([
                'clave' => $clave,
                'actor_id' => $actor->id,
                'accion' => self::ACCION,
                'recurso_tipo' => 'periodo_aporte',
                'recurso_id' => $periodo->id,
                'http_status' => 201,
                'resultado' => $payload,
            ]);

            $this->m15ConciliacionAviso->confirmarSiCorresponde(
                $periodo,
                $nuevaVersion,
                $evaluacion['diferencia_global_clp'],
            );

            return [
                'status' => 201,
                'data' => $payload,
            ];
        });
    }
}