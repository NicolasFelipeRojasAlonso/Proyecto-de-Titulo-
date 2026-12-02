<?php

namespace App\Services\M04;

use App\Models\CupoMovimiento;
use App\Models\Socio;
use App\Services\Reembolso\CupoSaludService;
use App\Services\Reembolso\ReglasReembolso;

final class SaludCupoProyeccionService
{
    public function __construct(
        private readonly CupoSaludService $cupo,
        private readonly M04SaludCupoReservaService $reservas,
    ) {}

    /**
     * @return array{
     *     anio_cupo: int,
     *     tope_clp: int,
     *     reservado_clp: int,
     *     consumo_neto_clp: int,
     *     disponible_clp: int,
     *     version_cupo: string,
     *     fuente: string,
     * }
     */
    public function resumenCupo(Socio $socio, int $anioCupo): array
    {
        $consumo = $this->cupo->utilizadoEnAnio($socio, $anioCupo);
        $reservado = $this->reservas->reservadoActivoEnAnio($socio, $anioCupo);

        return [
            'anio_cupo' => $anioCupo,
            'tope_clp' => ReglasReembolso::TOPE_ANUAL_CLP,
            'reservado_clp' => $reservado,
            'consumo_neto_clp' => $consumo,
            'disponible_clp' => max(0, ReglasReembolso::TOPE_ANUAL_CLP - $reservado - $consumo),
            'version_cupo' => 'M04-v2-reservas',
            'fuente' => 'M04',
        ];
    }

    public function cupoMovimientoPorPago(int $pagoId): ?CupoMovimiento
    {
        return CupoMovimiento::query()->where('pago_id', $pagoId)->first();
    }

    /**
     * @return array{saldo_resultante_clp: int|null, saldo_historico_etiqueta: string|null}
     */
    public function saldoHistorico(?CupoMovimiento $cupo): array
    {
        if ($cupo === null || $cupo->saldo_resultante === null) {
            return [
                'saldo_resultante_clp' => null,
                'saldo_historico_etiqueta' => 'Saldo histórico no disponible',
            ];
        }

        return [
            'saldo_resultante_clp' => (int) $cupo->saldo_resultante,
            'saldo_historico_etiqueta' => null,
        ];
    }
}