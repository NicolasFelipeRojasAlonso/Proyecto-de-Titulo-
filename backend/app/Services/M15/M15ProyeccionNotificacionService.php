<?php

namespace App\Services\M15;

use App\Models\M15EventoPendiente;
use App\Models\M15Notificacion;
use App\Services\M15\Correo\M15CorreoEntregaService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class M15ProyeccionNotificacionService
{
    public function __construct(
        private readonly M15CorreoEntregaService $correo,
    ) {}

    private const ESTADO_CONSUMIDO = 'CONSUMIDO';

    private const ESTADO_PROCESANDO = 'PROCESANDO';

    private const ESTADO_PENDIENTE = 'PENDIENTE';

    public function procesarEvento(string $eventoId): bool
    {
        return DB::transaction(function () use ($eventoId) {
            /** @var M15EventoPendiente|null $evento */
            $evento = M15EventoPendiente::query()->where('evento_id', $eventoId)->lockForUpdate()->first();
            if ($evento === null) {
                return false;
            }

            if ($evento->estado === self::ESTADO_CONSUMIDO) {
                return true;
            }

            $intentoId = (string) Str::uuid();
            $lease = now('UTC')->addMinutes(5);

            if ($evento->estado === self::ESTADO_PROCESANDO && $evento->lease_hasta !== null && $evento->lease_hasta->isFuture()) {
                return false;
            }

            $evento->update([
                'estado' => self::ESTADO_PROCESANDO,
                'intento_id' => $intentoId,
                'lease_hasta' => $lease,
            ]);

            $payload = $evento->payload ?? [];
            $destinatarioId = (int) ($payload['destinatario_user_id'] ?? 0);
            if ($destinatarioId <= 0) {
                throw new \RuntimeException('M15 destinatario ausente en '.$eventoId);
            }

            $plantilla = M15PlantillasCatalogo::portal($evento->tipo_evento);
            $destinoRef = $this->destinoRefDesdePayload($evento->tipo_evento, $payload);
            $publicId = 'aviso-'.substr(hash('sha256', $eventoId.'|'.$destinatarioId), 0, 16);

            try {
                $notif = M15Notificacion::query()->create([
                    'public_id' => $publicId,
                    'evento_id' => $eventoId,
                    'destinatario_id' => $destinatarioId,
                    'contexto' => (string) ($payload['contexto'] ?? 'socio'),
                    'codigo_evento' => $evento->tipo_evento,
                    'plantilla_version' => $plantilla['plantilla_version'],
                    'titulo' => $plantilla['titulo'],
                    'destino_ruta' => $plantilla['destino_ruta'],
                    'destino_ref' => $destinoRef,
                    'creada_at' => now('UTC'),
                ]);
                $this->correo->registrarPendiente($notif);
            } catch (QueryException) {
                // UQ(evento_id, destinatario_id): idempotencia de proyección.
            }

            $evento->update([
                'estado' => self::ESTADO_CONSUMIDO,
                'consumido_at' => now('UTC'),
                'lease_hasta' => null,
            ]);

            return true;
        });
    }

    /**
     * @return list<string>
     */
    public function listarEventosRecuperables(): array
    {
        $ahora = now('UTC');

        return M15EventoPendiente::query()
            ->whereIn('estado', [self::ESTADO_PENDIENTE, self::ESTADO_PROCESANDO])
            ->where(function ($q) use ($ahora) {
                $q->whereNull('lease_hasta')->orWhere('lease_hasta', '<', $ahora);
            })
            ->orderBy('id')
            ->pluck('evento_id')
            ->all();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function destinoRefDesdePayload(string $tipo, array $payload): string
    {
        return match ($tipo) {
            'BENEFICIO_RESUELTO' => (string) ($payload['solicitud_id'] ?? $payload['entidad_ref'] ?? ''),
            'PAGO_ACREDITADO' => (string) ($payload['cartola_movimiento_id'] ?? ''),
            'INCORPORACION_RECHAZADA' => (string) ($payload['folio'] ?? $payload['entidad_ref'] ?? ''),
            'CONCILIACION_DIFERENCIA_GLOBAL' => (string) ($payload['periodo'] ?? ''),
            'REPORTE_CARTOLA_LISTO' => (string) ($payload['reporte_public_id'] ?? $payload['entidad_ref'] ?? ''),
            default => '',
        };
    }
}