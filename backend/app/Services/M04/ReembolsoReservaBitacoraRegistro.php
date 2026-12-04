<?php

namespace App\Services\M04;

use App\Models\M04SaludCupoReserva;
use App\Models\Solicitud;
use App\Models\User;
use App\Services\M12\M12BitacoraEscritor;

final class ReembolsoReservaBitacoraRegistro
{
    public function __construct(
        private readonly M12BitacoraEscritor $m12,
        private readonly M04BitacoraCambioSanitizer $m04Sanitizer,
    ) {}

    public function registrarReservaCupo(
        Solicitud $solicitud,
        M04SaludCupoReserva $reserva,
        User $actor,
        string $operacionId,
    ): void {
        $cambio = $this->m04Sanitizer->paraBitacora('CUPO_RESERVADO', [
            'anio' => (int) $reserva->anio,
            'gasto_declarado_clp' => (int) $reserva->gasto_declarado_clp,
            'monto_reservado_clp' => (int) $reserva->monto_reservado_clp,
            'recorte_rn07' => (bool) $reserva->recorte_rn07,
            'solicitud_folio' => $solicitud->folio,
            'reserva_id' => $reserva->id,
        ]);

        $this->m12->agregarDesdeM04(
            'CUPO_RESERVADO',
            $actor->id,
            $cambio,
            'salud_cupo_reserva',
            (string) $reserva->id,
            $operacionId,
            1,
            $operacionId,
            'salud_cupo_reserva:'.$reserva->id,
        );
    }

    public function registrarLiberacionCupo(
        Solicitud $solicitud,
        M04SaludCupoReserva $reserva,
        int $montoLiberadoClp,
        User $actor,
        string $motivo,
        string $operacionId,
    ): void {
        $cambio = $this->m04Sanitizer->paraBitacora('CUPO_RESERVA_LIBERADA', [
            'anio' => (int) $reserva->anio,
            'monto_liberado_clp' => $montoLiberadoClp,
            'solicitud_folio' => $solicitud->folio,
            'reserva_id' => $reserva->id,
            'motivo' => $motivo,
        ]);

        $this->m12->agregarDesdeM04(
            'CUPO_RESERVA_LIBERADA',
            $actor->id,
            $cambio,
            'salud_cupo_reserva',
            (string) $reserva->id,
            $operacionId,
            1,
            $operacionId,
            'salud_cupo_reserva:'.$reserva->id,
        );
    }
}