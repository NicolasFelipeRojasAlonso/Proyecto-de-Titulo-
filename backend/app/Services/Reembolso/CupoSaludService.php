<?php

namespace App\Services\Reembolso;

use App\Models\CupoMovimiento;
use App\Models\Socio;
use Illuminate\Support\Facades\DB;

class CupoSaludService
{
    public function utilizadoEnAnio(Socio $socio, int $anio): int
    {
        return (int) CupoMovimiento::query()
            ->where('socio_id', $socio->id)
            ->where('anio', $anio)
            ->sum('monto');
    }

    public function saldoDisponible(Socio $socio, ?int $anio = null): int
    {
        $anio ??= (int) now()->year;
        $utilizado = $this->utilizadoEnAnio($socio, $anio);

        return max(0, ReglasReembolso::TOPE_ANUAL_CLP - $utilizado);
    }

    public function registrarCargoPorPago(
        Socio $socio,
        int $anio,
        int $monto,
        string $concepto,
        ?string $medio,
        ?string $referencia,
        int $solicitudId,
        int $pagoId,
    ): CupoMovimiento {
        return DB::transaction(function () use ($socio, $anio, $monto, $concepto, $medio, $referencia, $solicitudId, $pagoId) {
            $disponible = $this->saldoDisponible($socio, $anio);
            if ($monto > $disponible) {
                throw new \DomainException('El monto del pago supera el saldo disponible del cupo anual.');
            }

            $nuevoSaldo = $disponible - $monto;

            return CupoMovimiento::query()->create([
                'socio_id' => $socio->id,
                'anio' => $anio,
                'concepto' => $concepto,
                'medio' => $medio,
                'referencia' => $referencia,
                'monto' => $monto,
                'saldo_resultante' => $nuevoSaldo,
                'solicitud_id' => $solicitudId,
                'pago_id' => $pagoId,
            ]);
        });
    }
}