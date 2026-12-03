<?php

namespace App\Services\Incorporacion;

use App\Enums\EstadoIncorporacion;
use App\Models\IncorporacionHistorial;
use App\Models\SolicitudIncorporacion;
use App\Models\User;
use App\Services\M02\M02IncorporacionRechazoAvisoService;
use Illuminate\Support\Facades\DB;

class RechazarIncorporacionService
{
    public function __construct(
        private readonly M02IncorporacionRechazoAvisoService $avisoRechazo,
    ) {}

    public function ejecutar(SolicitudIncorporacion $solicitud, User $actor, string $causal): SolicitudIncorporacion
    {
        if ($solicitud->estado !== EstadoIncorporacion::Pendiente) {
            throw new \DomainException('Solo se pueden rechazar solicitudes pendientes.');
        }
        if (strlen(trim($causal)) < 8) {
            throw new \DomainException('La causal de rechazo debe tener al menos 8 caracteres.');
        }

        return DB::transaction(function () use ($solicitud, $actor, $causal) {
            $solicitud->estado = EstadoIncorporacion::Rechazada;
            $solicitud->observacion_resolucion = trim($causal);
            $solicitud->resuelto_por = $actor->id;
            $solicitud->resuelto_at = now();
            $solicitud->save();

            IncorporacionHistorial::query()->create([
                'solicitud_incorporacion_id' => $solicitud->id,
                'user_id' => $actor->id,
                'accion' => 'rechazada',
                'detalle' => trim($causal),
                'created_at' => now(),
            ]);

            $this->avisoRechazo->confirmarEnTransaccion($solicitud, $causal);

            return $solicitud->fresh(['cargas', 'historial', 'user']);
        });
    }
}