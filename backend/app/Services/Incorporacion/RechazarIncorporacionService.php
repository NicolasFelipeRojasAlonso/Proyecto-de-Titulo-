<?php

namespace App\Services\Incorporacion;

use App\Enums\EstadoIncorporacion;
use App\Models\IncorporacionHistorial;
use App\Models\SolicitudIncorporacion;
use App\Models\User;
use App\Services\M02\M02IncorporacionRechazoAvisoService;
use App\Services\M02\M02IncorporacionResolucionBarrera;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class RechazarIncorporacionService
{
    public function __construct(
        private readonly M02IncorporacionRechazoAvisoService $avisoRechazo,
    ) {}

    public function ejecutar(SolicitudIncorporacion $solicitud, User $actor, string $causal): SolicitudIncorporacion
    {
        if (strlen(trim($causal)) < 8) {
            throw new \DomainException('La causal de rechazo debe tener al menos 8 caracteres.');
        }

        try {
            return DB::transaction(function () use ($solicitud, $actor, $causal) {
            M02IncorporacionResolucionBarrera::sincronizarAntesLock();
            /** @var SolicitudIncorporacion $bloqueada */
            $bloqueada = SolicitudIncorporacion::query()->whereKey($solicitud->id)->lockForUpdate()->firstOrFail();
            if ($bloqueada->estado !== EstadoIncorporacion::Pendiente) {
                throw new \DomainException('Solo se pueden rechazar solicitudes pendientes.');
            }

            $bloqueada->estado = EstadoIncorporacion::Rechazada;
            $bloqueada->observacion_resolucion = trim($causal);
            $bloqueada->resuelto_por = $actor->id;
            $bloqueada->resuelto_at = now();
            $bloqueada->save();

            IncorporacionHistorial::query()->create([
                'solicitud_incorporacion_id' => $bloqueada->id,
                'user_id' => $actor->id,
                'accion' => 'rechazada',
                'detalle' => trim($causal),
                'created_at' => now(),
            ]);

            $this->avisoRechazo->confirmarEnTransaccion($bloqueada, $causal);

            return $bloqueada->fresh(['cargas', 'historial', 'user']);
            });
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'database is locked')) {
                throw new \DomainException('Conflicto concurrente al resolver la solicitud.');
            }

            throw $e;
        }
    }
}