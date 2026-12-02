<?php

namespace App\Services\M04;

use App\Enums\EstadoReservaCupoSalud;
use App\Models\CupoMovimiento;
use App\Models\M04SaludCupoReserva;
use App\Models\Socio;
use App\Models\Solicitud;
use App\Models\User;
use App\Services\Reembolso\ReglasReembolso;
use Illuminate\Support\Facades\DB;

final class M04SaludCupoReservaService
{
    public function __construct(
        private readonly ReembolsoReservaBitacoraRegistro $bitacoraReserva,
    ) {}

    public function reservadoActivoEnAnio(Socio $socio, int $anio, ?int $excluirSolicitudId = null): int
    {
        $query = M04SaludCupoReserva::query()
            ->where('socio_id', $socio->id)
            ->where('anio', $anio)
            ->where('estado', EstadoReservaCupoSalud::Activa);

        if ($excluirSolicitudId !== null) {
            $query->where('solicitud_id', '!=', $excluirSolicitudId);
        }

        return (int) $query->sum('monto_reservado_clp');
    }

    public function activaPorSolicitud(Solicitud $solicitud): ?M04SaludCupoReserva
    {
        return M04SaludCupoReserva::query()
            ->where('solicitud_id', $solicitud->id)
            ->where('estado', EstadoReservaCupoSalud::Activa)
            ->first();
    }

  /**
     * @return array{
     *     anio_cupo: int,
     *     gasto_admisible_clp: int,
     *     tope_clp: int,
     *     consumo_neto_clp: int,
     *     reservado_clp: int,
     *     disponible_clp: int,
     *     monto_reservable_clp: int,
     *     requiere_confirmacion_recorte: bool,
     *     recorte_rn07_clp: int,
     * }
     */
    public function previsualizar(Socio $socio, int $anio, int $gastoAdmisibleClp): array
    {
        $consumo = $this->consumoNetoEnAnio($socio, $anio);
        $reservado = $this->reservadoActivoEnAnio($socio, $anio);
        $disponible = max(0, ReglasReembolso::TOPE_ANUAL_CLP - $consumo - $reservado);
        $reservable = ReglasReembolso::montoReembolsable($gastoAdmisibleClp, $disponible);
        $recorte = max(0, $gastoAdmisibleClp - $reservable);

        return [
            'anio_cupo' => $anio,
            'gasto_admisible_clp' => $gastoAdmisibleClp,
            'tope_clp' => ReglasReembolso::TOPE_ANUAL_CLP,
            'consumo_neto_clp' => $consumo,
            'reservado_clp' => $reservado,
            'disponible_clp' => $disponible,
            'monto_reservable_clp' => $reservable,
            'requiere_confirmacion_recorte' => $recorte > 0,
            'recorte_rn07_clp' => $recorte,
        ];
    }

    public function bloquearSocioAnio(Socio $socio, int $anio): void
    {
        DB::table('m04_salud_cupo_candados')->updateOrInsert(
            ['socio_id' => $socio->id, 'anio' => $anio],
            ['updated_at' => now(), 'created_at' => now()],
        );
        DB::table('m04_salud_cupo_candados')
            ->where('socio_id', $socio->id)
            ->where('anio', $anio)
            ->lockForUpdate()
            ->first();
    }

    /**
     * @param  array<string, mixed>  $preview
     */
    public function crearReservaEnTransaccion(
        Socio $socio,
        Solicitud $solicitud,
        int $anio,
        array $preview,
        bool $confirmarRecorte,
        ?int $disponibleEsperadoClp,
        User $actor,
        string $operacionId,
    ): M04SaludCupoReserva {
        $this->bloquearSocioAnio($socio, $anio);

        $actual = $this->previsualizar($socio, $anio, (int) $preview['gasto_admisible_clp']);

        if ($disponibleEsperadoClp !== null && $disponibleEsperadoClp !== $actual['disponible_clp']) {
            throw new M04SaludCupoConflictoException(
                'SALDO_CUPO_CAMBIADO',
                'El saldo de cupo cambió desde la previsualización; revise y confirme de nuevo.',
                $actual,
            );
        }

        if ($actual['monto_reservable_clp'] <= 0) {
            throw new \DomainException('No dispone de cupo anual disponible para reservar.');
        }

        if ($actual['requiere_confirmacion_recorte'] && ! $confirmarRecorte) {
            throw new \DomainException(
                'El gasto supera el cupo disponible. Confirme el recorte RN-07 para continuar.',
            );
        }

        $reserva = M04SaludCupoReserva::query()->create([
            'socio_id' => $socio->id,
            'anio' => $anio,
            'solicitud_id' => $solicitud->id,
            'gasto_declarado_clp' => $actual['gasto_admisible_clp'],
            'monto_reservado_clp' => $actual['monto_reservable_clp'],
            'estado' => EstadoReservaCupoSalud::Activa,
            'recorte_rn07' => $actual['requiere_confirmacion_recorte'],
            'reservado_at' => now(),
        ]);

        $this->bitacoraReserva->registrarReservaCupo($solicitud, $reserva, $actor, $operacionId);

        return $reserva;
    }

    /**
     * Tras liberar por observación, reutiliza la fila única por solicitud.
     *
     * @param  array<string, mixed>  $preview
     */
    public function reabrirReservaEnTransaccion(
        Socio $socio,
        Solicitud $solicitud,
        int $anio,
        array $preview,
        bool $confirmarRecorte,
        ?int $disponibleEsperadoClp,
        User $actor,
        string $operacionId,
    ): M04SaludCupoReserva {
        $this->bloquearSocioAnio($socio, $anio);

        $actual = $this->previsualizar($socio, $anio, (int) $preview['gasto_admisible_clp']);

        if ($disponibleEsperadoClp !== null && $disponibleEsperadoClp !== $actual['disponible_clp']) {
            throw new M04SaludCupoConflictoException(
                'SALDO_CUPO_CAMBIADO',
                'El saldo de cupo cambió desde la previsualización; revise y confirme de nuevo.',
                $actual,
            );
        }

        if ($actual['monto_reservable_clp'] <= 0) {
            throw new \DomainException('No dispone de cupo anual disponible para reservar.');
        }

        if ($actual['requiere_confirmacion_recorte'] && ! $confirmarRecorte) {
            throw new \DomainException(
                'El gasto supera el cupo disponible. Confirme el recorte RN-07 para continuar.',
            );
        }

        $reserva = M04SaludCupoReserva::query()->where('solicitud_id', $solicitud->id)->first();
        if ($reserva === null) {
            return $this->crearReservaEnTransaccion(
                $socio,
                $solicitud,
                $anio,
                $preview,
                $confirmarRecorte,
                $disponibleEsperadoClp,
                $actor,
                $operacionId,
            );
        }

        if ($reserva->estado === EstadoReservaCupoSalud::Activa) {
            throw new \DomainException('La solicitud ya tiene una reserva activa de cupo.');
        }

        $reserva->anio = $anio;
        $reserva->gasto_declarado_clp = $actual['gasto_admisible_clp'];
        $reserva->monto_reservado_clp = $actual['monto_reservable_clp'];
        $reserva->estado = EstadoReservaCupoSalud::Activa;
        $reserva->recorte_rn07 = $actual['requiere_confirmacion_recorte'];
        $reserva->reservado_at = now();
        $reserva->cerrado_at = null;
        $reserva->save();

        $this->bitacoraReserva->registrarReservaCupo($solicitud, $reserva, $actor, $operacionId);

        return $reserva;
    }

    public function liberarPorSolicitud(Solicitud $solicitud, User $actor, string $motivo): void
    {
        $reserva = $this->activaPorSolicitud($solicitud);
        if ($reserva === null) {
            return;
        }

        $montoLiberado = (int) $reserva->monto_reservado_clp;
        $reserva->estado = EstadoReservaCupoSalud::Liberada;
        $reserva->monto_reservado_clp = 0;
        $reserva->cerrado_at = now();
        $reserva->save();

        $operacionId = hash('sha256', 'M04|LIBERAR|'.$solicitud->id.'|'.now()->timestamp);
        $this->bitacoraReserva->registrarLiberacionCupo($solicitud, $reserva, $montoLiberado, $actor, $motivo, $operacionId);
    }

    public function ajustarPorAprobacion(M04SaludCupoReserva $reserva, int $montoAprobado): void
    {
        if ($montoAprobado >= (int) $reserva->monto_reservado_clp) {
            return;
        }

        $reserva->monto_reservado_clp = $montoAprobado;
        $reserva->save();
    }

    public function consumirPorPago(Solicitud $solicitud, int $montoPago): void
    {
        $reserva = $this->activaPorSolicitud($solicitud);
        if ($reserva === null) {
            return;
        }

        if ($montoPago > (int) $reserva->monto_reservado_clp) {
            throw new \DomainException('El pago supera el monto reservado de cupo para esta solicitud.');
        }

        $reserva->estado = EstadoReservaCupoSalud::Consumida;
        $reserva->monto_reservado_clp = 0;
        $reserva->cerrado_at = now();
        $reserva->save();
    }

    private function consumoNetoEnAnio(Socio $socio, int $anio): int
    {
        return (int) CupoMovimiento::query()
            ->where('socio_id', $socio->id)
            ->where('anio', $anio)
            ->sum('monto');
    }
}