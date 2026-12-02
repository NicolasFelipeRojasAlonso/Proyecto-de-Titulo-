<?php

namespace App\Services\M15;

use App\Jobs\ProyectarM15NotificacionJob;
use App\Models\M15EventoPendiente;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Registro durable del evento confirmado (M15 pp. 9, 17) en la misma transacción del origen.
 */
final class M15EventoConfirmacionService
{
  private const ESTADO_PENDIENTE = 'PENDIENTE';

    /**
     * @param  array<string, mixed>  $payload
     */
    public function confirmarEnTransaccion(
        string $productor,
        string $tipoEvento,
        string $eventoId,
        string $entidadTipo,
        string $entidadRef,
        array $payload,
        ?string $correlacionId = null,
    ): void {
        $ahora = now('UTC');
        try {
            M15EventoPendiente::query()->create([
                'evento_id' => $eventoId,
                'productor' => $productor,
                'tipo_evento' => $tipoEvento,
                'version_esquema' => 1,
                'entidad_tipo' => $entidadTipo,
                'entidad_ref' => $entidadRef,
                'correlacion_id' => $correlacionId,
                'ocurrido_at' => $ahora,
                'payload' => $payload,
                'estado' => self::ESTADO_PENDIENTE,
            ]);
        } catch (QueryException $e) {
            $previo = M15EventoPendiente::query()->where('evento_id', $eventoId)->first();
            if ($previo === null) {
                throw $e;
            }
            $hashPrevio = hash('sha256', json_encode($previo->payload, JSON_THROW_ON_ERROR));
            $hashNuevo = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
            if ($hashPrevio !== $hashNuevo) {
                throw new \RuntimeException('M15_EVENTO_INTEGRIDAD: payload incompatible para '.$eventoId);
            }
        }

        if (config('bienestar.m15.despachar_tras_commit', true)) {
            DB::afterCommit(static fn () => ProyectarM15NotificacionJob::dispatch($eventoId));
        }
    }
}