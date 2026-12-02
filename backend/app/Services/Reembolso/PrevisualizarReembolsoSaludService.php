<?php

namespace App\Services\Reembolso;

use App\Models\Socio;
use App\Services\M04\M04SaludCupoReservaService;
use Carbon\Carbon;

final class PrevisualizarReembolsoSaludService
{
    public function __construct(
        private readonly M04SaludCupoReservaService $reservas,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function ejecutar(Socio $socio, string $fechaPrestacion, int $montoSolicitado): array
    {
        if ($montoSolicitado <= 0) {
            throw new \DomainException('El monto solicitado debe ser mayor a cero.');
        }

        $fecha = Carbon::parse($fechaPrestacion)->startOfDay();
        if (! ReglasReembolso::dentroDePlazo($fecha)) {
            throw new \DomainException('La fecha de la prestación supera el plazo de 30 días corridos.');
        }

        return $this->reservas->previsualizar($socio, (int) $fecha->year, $montoSolicitado);
    }
}