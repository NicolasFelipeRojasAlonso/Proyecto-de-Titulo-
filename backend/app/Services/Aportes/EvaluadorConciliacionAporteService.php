<?php

namespace App\Services\Aportes;

use App\Enums\CondicionBaseAporteSocio;
use App\Enums\EstadoConciliacionAporte;
use App\Enums\EstadoIndividualConciliacion;
use App\Models\BaseAporteSocio;
use App\Models\ConciliacionAporte;
use App\Models\DescuentoSocio;
use App\Enums\TipoRegularizacionAporte;
use App\Models\RegularizacionAporte;
use App\Models\Socio;
use Illuminate\Support\Facades\DB;

final class EvaluadorConciliacionAporteService
{
    /**
     * @return array{
     *   periodo: string,
     *   version_origen: int,
     *   importacion_id: int,
     *   base_periodo_id: int|null,
     *   total_nomina_clp: int,
     *   total_abono_clp: int,
     *   total_directos_clp: int,
     *   diferencia_global_clp: int|null,
     *   evidencia_abono: bool,
     *   abono_nomina_cuadrado: bool,
     *   resultado_propuesto: string,
     *   socios_con_brecha: int,
     *   socios: list<array<string, mixed>>,
     *   huella: string
     * }
     */
    public function evaluar(ConciliacionAporte $conciliacion, PeriodoAporteContexto $ctx): array
    {
        $n = (int) $conciliacion->total_nomina_clp;
        $a = (int) $conciliacion->total_abono_clp;
        $pDirectos = (int) $conciliacion->total_directos_clp;
        $evidenciaAbono = $ctx->tieneAbonosVinculados;
        $dGlobal = $evidenciaAbono ? $a - $n : null;
        $abonoCuadrado = $dGlobal !== null && $dGlobal === 0;

        $descuentos = DescuentoSocio::query()
            ->where('importacion_descuento_id', $conciliacion->importacion_descuento_id)
            ->get()
            ->keyBy('socio_id');

        $bases = collect();
        if ($conciliacion->base_periodo_id) {
            $bases = BaseAporteSocio::query()
                ->where('base_periodo_id', $conciliacion->base_periodo_id)
                ->get()
                ->keyBy('socio_id');
        }

        $regularizacionIds = DB::table('conciliacion_regularizaciones')
            ->where('conciliacion_aporte_id', $conciliacion->id)
            ->pluck('regularizacion_aporte_id');

        $pagosPorSocio = RegularizacionAporte::query()
            ->whereIn('id', $regularizacionIds)
            ->get()
            ->groupBy('socio_id')
            ->map(function ($grupo) {
                $neto = 0;
                foreach ($grupo as $reg) {
                    /** @var RegularizacionAporte $reg */
                    $monto = (int) $reg->monto_clp;
                    $neto += $reg->tipo === TipoRegularizacionAporte::Reverso ? -$monto : $monto;
                }

                return $neto;
            });

        $socioIds = $descuentos->keys()->merge($bases->keys())->merge($pagosPorSocio->keys())->unique()->values();

        $sociosPayload = [];
        $conBrecha = 0;

        foreach ($socioIds as $socioId) {
            /** @var BaseAporteSocio|null $base */
            $base = $bases->get($socioId);
            /** @var DescuentoSocio|null $desc */
            $desc = $descuentos->get($socioId);
            $r = $desc ? (int) $desc->monto_clp : 0;
            $p = (int) ($pagosPorSocio->get($socioId) ?? 0);
            $eval = $this->evaluarSocio($base, $r, $p, $abonoCuadrado);

            if (in_array($eval['estado'], [
                EstadoIndividualConciliacion::DiferenciaIndividual->value,
                EstadoIndividualConciliacion::SinDescuento->value,
            ], true)) {
                $conBrecha++;
            }

            $socio = Socio::query()->with('user')->find($socioId);
            $sociosPayload[] = [
                'socio_id' => (int) $socioId,
                'run' => $socio?->run,
                'nombre' => $socio?->user?->name,
                'esperado_clp' => $eval['esperado_clp'],
                'retenido_clp' => $r,
                'pago_directo_neto_clp' => $p,
                'brecha_clp' => $eval['brecha_clp'],
                'estado' => $eval['estado'],
                'etiqueta' => $eval['etiqueta'],
                'base_socio_id' => $base?->id,
                'descuento_id' => $desc?->id,
            ];
        }

        usort($sociosPayload, fn ($a, $b) => $a['socio_id'] <=> $b['socio_id']);

        $resultado = $this->resultadoPeriodo(
            $sociosPayload,
            $dGlobal,
            $evidenciaAbono,
            $abonoCuadrado,
            $pDirectos > 0,
        );

        $payload = [
            'periodo' => $ctx->periodoMes,
            'version_origen' => $conciliacion->version,
            'importacion_id' => $conciliacion->importacion_descuento_id,
            'base_periodo_id' => $conciliacion->base_periodo_id,
            'total_nomina_clp' => $n,
            'total_abono_clp' => $a,
            'total_directos_clp' => $pDirectos,
            'diferencia_global_clp' => $dGlobal,
            'evidencia_abono' => $evidenciaAbono,
            'abono_nomina_cuadrado' => $abonoCuadrado,
            'resultado_propuesto' => $resultado,
            'socios_con_brecha' => $conBrecha,
            'socios' => $sociosPayload,
        ];

        $payload['huella'] = $this->huella($payload);

        return $payload;
    }

    /**
     * @return array{estado: string, etiqueta: string, esperado_clp: ?int, brecha_clp: ?int}
     */
    private function evaluarSocio(?BaseAporteSocio $base, int $r, int $p, bool $abonoCuadrado): array
    {
        if ($base === null || $base->condicion === CondicionBaseAporteSocio::Pendiente) {
            return $this->estado(
                EstadoIndividualConciliacion::SinBaseVerificable,
                null,
                null,
            );
        }

        $e = $base->esperado_clp;

        if ($base->condicion === CondicionBaseAporteSocio::Obligado && $e === null) {
            return $this->estado(EstadoIndividualConciliacion::SinBaseVerificable, null, null);
        }

        if ($base->condicion === CondicionBaseAporteSocio::Exento) {
            $e = 0;
        }

        $eInt = $e ?? 0;

        if ($base->condicion === CondicionBaseAporteSocio::Exento && $eInt === 0 && $r + $p === 0) {
            return $this->estado(EstadoIndividualConciliacion::SinObligacion, 0, 0);
        }

        if ($eInt > 0 && $r === 0 && $p === 0) {
            return $this->estado(EstadoIndividualConciliacion::SinDescuento, $eInt, $r + $p - $eInt);
        }

        if ($e !== null && $r + $p !== $eInt) {
            return $this->estado(
                EstadoIndividualConciliacion::DiferenciaIndividual,
                $eInt,
                $r + $p - $eInt,
            );
        }

        if ($eInt > 0 && $r + $p === $eInt && $r > 0 && ! $abonoCuadrado) {
            return $this->estado(EstadoIndividualConciliacion::PendienteAbono, $eInt, 0);
        }

        if ($eInt > 0 && $r + $p === $eInt) {
            return $this->estado(EstadoIndividualConciliacion::AlDia, $eInt, 0);
        }

        return $this->estado(EstadoIndividualConciliacion::SinBaseVerificable, null, null);
    }

    /**
     * @return array{estado: string, etiqueta: string, esperado_clp: ?int, brecha_clp: ?int}
     */
    private function estado(EstadoIndividualConciliacion $estado, ?int $esperado, ?int $brecha): array
    {
        return [
            'estado' => $estado->value,
            'etiqueta' => match ($estado) {
                EstadoIndividualConciliacion::SinBaseVerificable => 'Sin base verificable',
                EstadoIndividualConciliacion::SinObligacion => 'Sin obligación',
                EstadoIndividualConciliacion::SinDescuento => 'Sin descuento',
                EstadoIndividualConciliacion::DiferenciaIndividual => 'Diferencia individual',
                EstadoIndividualConciliacion::PendienteAbono => 'Pendiente de abono',
                EstadoIndividualConciliacion::AlDia => 'Al día',
            },
            'esperado_clp' => $esperado,
            'brecha_clp' => $brecha,
        ];
    }

    /**
     * @param list<array<string, mixed>> $socios
     */
    private function resultadoPeriodo(array $socios, ?int $dGlobal, bool $evidenciaAbono, bool $abonoCuadrado, bool $tieneRegularizaciones): string
    {
        $tieneProblema = false;
        $sinBase = false;

        foreach ($socios as $fila) {
            $estado = $fila['estado'];
            if ($estado === EstadoIndividualConciliacion::SinBaseVerificable->value) {
                $sinBase = true;
            }
            if (in_array($estado, [
                EstadoIndividualConciliacion::DiferenciaIndividual->value,
                EstadoIndividualConciliacion::SinDescuento->value,
                EstadoIndividualConciliacion::PendienteAbono->value,
            ], true)) {
                $tieneProblema = true;
            }
        }

        if (! $evidenciaAbono && $tieneProblema === false && $sinBase) {
            return EstadoConciliacionAporte::Pendiente->value;
        }

        if ($tieneProblema) {
            return EstadoConciliacionAporte::ConDiferencias->value;
        }

        if ($abonoCuadrado && ! $sinBase) {
            foreach ($socios as $fila) {
                if (! in_array($fila['estado'], [
                    EstadoIndividualConciliacion::AlDia->value,
                    EstadoIndividualConciliacion::SinObligacion->value,
                ], true)) {
                    return EstadoConciliacionAporte::ConDiferencias->value;
                }
            }

            return $tieneRegularizaciones
                ? EstadoConciliacionAporte::Regularizada->value
                : EstadoConciliacionAporte::Conciliada->value;
        }

        if ($dGlobal !== null && $dGlobal !== 0) {
            return EstadoConciliacionAporte::ConDiferencias->value;
        }

        if (! $evidenciaAbono) {
            return EstadoConciliacionAporte::Pendiente->value;
        }

        return EstadoConciliacionAporte::ConDiferencias->value;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function huella(array $payload): string
    {
        $canon = [
            'version_origen' => $payload['version_origen'],
            'importacion_id' => $payload['importacion_id'],
            'base_periodo_id' => $payload['base_periodo_id'],
            'total_nomina_clp' => $payload['total_nomina_clp'],
            'total_abono_clp' => $payload['total_abono_clp'],
            'total_directos_clp' => $payload['total_directos_clp'],
            'socios' => array_map(fn ($s) => [
                'socio_id' => $s['socio_id'],
                'esperado_clp' => $s['esperado_clp'],
                'retenido_clp' => $s['retenido_clp'],
                'pago_directo_neto_clp' => $s['pago_directo_neto_clp'],
                'brecha_clp' => $s['brecha_clp'],
                'estado' => $s['estado'],
            ], $payload['socios']),
        ];

        return hash('sha256', json_encode($canon, JSON_THROW_ON_ERROR));
    }
}