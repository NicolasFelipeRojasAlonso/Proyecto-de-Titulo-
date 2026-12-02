<?php

namespace App\Services\Reembolso;

use App\Models\CupoMovimiento;
use App\Models\Socio;
use App\Services\M04\M04SaludCupoReservaService;
use Illuminate\Support\Facades\DB;

class CupoSaludService
{
    public function __construct(
        private readonly M04SaludCupoReservaService $reservas,
    ) {}

    public function utilizadoEnAnio(Socio $socio, int $anio): int
    {
        return (int) CupoMovimiento::query()
            ->where('socio_id', $socio->id)
            ->where('anio', $anio)
            ->sum('monto');
    }

    public function saldoDisponible(Socio $socio, ?int $anio = null, ?int $excluirSolicitudId = null): int
    {
        $anio ??= (int) now()->year;
        $utilizado = $this->utilizadoEnAnio($socio, $anio);
        $reservado = $this->reservas->reservadoActivoEnAnio($socio, $anio, $excluirSolicitudId);

        return max(0, ReglasReembolso::TOPE_ANUAL_CLP - $utilizado - $reservado);
    }

    public function saldoDisponibleParaSolicitud(Socio $socio, int $anio, int $solicitudId): int
    {
        return $this->saldoDisponible($socio, $anio, $solicitudId);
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
            $disponible = $this->saldoDisponible($socio, $anio, $solicitudId);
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