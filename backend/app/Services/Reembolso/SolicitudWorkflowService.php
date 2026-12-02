<?php

namespace App\Services\Reembolso;

use App\Enums\EstadoRecepcionPago;
use App\Enums\EstadoSolicitud;
use App\Services\Finanzas\RegistrarEgresoReembolsoSaludService;
use App\Services\M04\M04SaludCupoReservaService;
use Illuminate\Support\Str;
use App\Models\Solicitud;
use App\Models\SolicitudHistorial;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SolicitudWorkflowService
{
    public function __construct(
        private readonly CupoSaludService $cupo,
        private readonly M04SaludCupoReservaService $reservas,
        private readonly ReembolsoPagoBitacoraRegistro $bitacora,
        private readonly RegistrarEgresoReembolsoSaludService $egresoM09,
    ) {}

    public function observar(Solicitud $solicitud, User $actor, string $observacion): Solicitud
    {
        if (strlen(trim($observacion)) < 8) {
            throw new \DomainException('La observación debe tener al menos 8 caracteres.');
        }
        if (! in_array($solicitud->estado, [EstadoSolicitud::Pendiente, EstadoSolicitud::EnRevision, EstadoSolicitud::Observada], true)) {
            throw new \DomainException('La solicitud no admite observaciones en su estado actual.');
        }

        return DB::transaction(function () use ($solicitud, $actor, $observacion) {
            $this->reservas->liberarPorSolicitud($solicitud, $actor, 'observada');
            $solicitud->estado = EstadoSolicitud::Observada;
            $solicitud->ultima_observacion = trim($observacion);
            $solicitud->save();
            $this->registrar($solicitud, $actor, 'observada', trim($observacion));

            return $solicitud->fresh(['documentos', 'historial', 'socio.user']);
        });
    }

    public function rechazar(Solicitud $solicitud, User $actor, string $motivo): Solicitud
    {
        if (strlen(trim($motivo)) < 8) {
            throw new \DomainException('El motivo de rechazo debe tener al menos 8 caracteres.');
        }

        return DB::transaction(function () use ($solicitud, $actor, $motivo) {
            $this->reservas->liberarPorSolicitud($solicitud, $actor, 'rechazada');
            $solicitud->estado = EstadoSolicitud::Rechazada;
            $solicitud->ultima_observacion = trim($motivo);
            $solicitud->save();
            $this->registrar($solicitud, $actor, 'rechazada', trim($motivo));

            return $solicitud->fresh(['documentos', 'historial', 'socio.user']);
        });
    }

    public function aprobar(Solicitud $solicitud, User $actor, ?int $montoAprobadoSolicitado = null): Solicitud
    {
        if (! in_array($solicitud->estado, [EstadoSolicitud::Pendiente, EstadoSolicitud::EnRevision, EstadoSolicitud::Observada], true)) {
            throw new \DomainException('La solicitud no puede aprobarse en su estado actual.');
        }

        $anio = (int) $solicitud->fecha_prestacion->year;
        $disponible = $this->cupo->saldoDisponibleParaSolicitud($solicitud->socio, $anio, $solicitud->id);

        if ($montoAprobadoSolicitado !== null) {
            if ($montoAprobadoSolicitado <= 0 || $montoAprobadoSolicitado > $solicitud->monto_solicitado) {
                throw new \DomainException('El monto aprobado no es válido.');
            }
            $montoAprobado = min($montoAprobadoSolicitado, $disponible);
        } else {
            $montoAprobado = ReglasReembolso::montoReembolsable($solicitud->monto_solicitado, $disponible);
        }

        if ($montoAprobado <= 0) {
            throw new \DomainException('No hay cupo disponible para aprobar esta solicitud.');
        }

        return DB::transaction(function () use ($solicitud, $actor, $montoAprobado) {
            $reserva = $this->reservas->activaPorSolicitud($solicitud);
            if ($reserva !== null) {
                $this->reservas->ajustarPorAprobacion($reserva, $montoAprobado);
            }

            $solicitud->monto_aprobado = $montoAprobado;
            $solicitud->estado = EstadoSolicitud::PagoPendiente;
            $solicitud->save();
            $this->registrar($solicitud, $actor, 'aprobada', "Monto aprobado: {$montoAprobado}");

            return $solicitud->fresh(['documentos', 'historial', 'socio.user', 'pago']);
        });
    }

    public function registrarPago(
        Solicitud $solicitud,
        User $actor,
        string $medio,
        string $referencia,
        string $fechaPago,
        int $monto,
    ): Solicitud {
        if ($solicitud->estado !== EstadoSolicitud::PagoPendiente) {
            throw new \DomainException('Solo se pueden registrar pagos en solicitudes con pago pendiente.');
        }
        if ($solicitud->pago()->exists()) {
            throw new \DomainException('Esta solicitud ya tiene un pago registrado.');
        }
        if ($monto <= 0) {
            throw new \DomainException('El monto del pago debe ser mayor a cero.');
        }
        $montoAprobado = $solicitud->monto_aprobado ?? $solicitud->monto_solicitado;
        if ($monto > $montoAprobado) {
            throw new \DomainException('El monto del pago no puede superar el monto aprobado.');
        }

        return DB::transaction(function () use ($solicitud, $actor, $medio, $referencia, $fechaPago, $monto, $montoAprobado) {
            $this->reservas->consumirPorPago($solicitud, $monto);

            $pago = $solicitud->pago()->create([
                'registrado_por' => $actor->id,
                'medio' => $medio,
                'referencia' => $referencia,
                'fecha_pago' => $fechaPago,
                'monto' => $monto,
                'cartola_movimiento_id' => (string) Str::uuid(),
                'estado_recepcion' => EstadoRecepcionPago::Pendiente->value,
            ]);

            $this->egresoM09->acreditar($pago->fresh(), $actor, (int) $pago->id);

            $anio = (int) $solicitud->fecha_prestacion->year;
            $cupoMovimiento = $this->cupo->registrarCargoPorPago(
                $solicitud->socio,
                $anio,
                $monto,
                "Reembolso salud solicitud {$solicitud->folio}",
                $medio,
                $referencia,
                $solicitud->id,
                $pago->id,
            );

            $solicitud->estado = EstadoSolicitud::Pagada;
            $solicitud->save();
            $this->registrar($solicitud, $actor, 'pagada', "{$medio} {$referencia}");

            $pago = $pago->fresh();
            $this->bitacora->registrarPagoAcreditadoYCupo($solicitud, $pago, $cupoMovimiento, $actor);

            return $solicitud->fresh(['documentos', 'historial', 'socio.user', 'pago']);
        });
    }

    private function registrar(Solicitud $solicitud, User $actor, string $accion, ?string $detalle = null): void
    {
        SolicitudHistorial::query()->create([
            'solicitud_id' => $solicitud->id,
            'user_id' => $actor->id,
            'accion' => $accion,
            'detalle' => $detalle,
            'created_at' => now(),
        ]);
    }
}