<?php

namespace App\Services\Reembolso;

use App\Http\Resources\SolicitudResource;
use App\Models\M11MutacionIdempotencia;
use App\Models\Solicitud;
use App\Models\User;

class RegistrarPagoReembolsoSaludService
{
    private const ACCION_IDEMPOTENCIA = 'm04_salud_pago';

    public function __construct(
        private readonly SolicitudWorkflowService $workflow,
    ) {}

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function ejecutar(
        Solicitud $solicitud,
        User $actor,
        string $medio,
        string $referencia,
        string $fechaPago,
        int $monto,
        ?string $idempotencyKey = null,
    ): array {
        $clave = trim((string) $idempotencyKey);
        if ($clave === '') {
            $actualizada = $this->workflow->registrarPago($solicitud, $actor, $medio, $referencia, $fechaPago, $monto);

            return [
                'status' => 200,
                'body' => ['data' => (new SolicitudResource($actualizada))->resolve()],
            ];
        }

        $previo = $this->buscarIdempotencia($actor, (int) $solicitud->id, $clave);
        if ($previo !== null) {
            return ['status' => (int) $previo->http_status, 'body' => $previo->resultado];
        }

        $actualizada = $this->workflow->registrarPago($solicitud, $actor, $medio, $referencia, $fechaPago, $monto);
        $body = ['data' => (new SolicitudResource($actualizada))->resolve()];
        $this->persistirIdempotencia($actor, $clave, (int) $solicitud->id, 200, $body);

        return ['status' => 200, 'body' => $body];
    }

    private function buscarIdempotencia(User $actor, int $solicitudId, string $clave): ?M11MutacionIdempotencia
    {
        return M11MutacionIdempotencia::query()
            ->where('clave', $clave)
            ->where('actor_id', $actor->id)
            ->where('accion', self::ACCION_IDEMPOTENCIA)
            ->where('recurso_tipo', 'solicitud_salud')
            ->where('recurso_id', $solicitudId)
            ->first();
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function persistirIdempotencia(User $actor, string $clave, int $solicitudId, int $status, array $body): void
    {
        M11MutacionIdempotencia::query()->create([
            'clave' => $clave,
            'actor_id' => $actor->id,
            'accion' => self::ACCION_IDEMPOTENCIA,
            'recurso_tipo' => 'solicitud_salud',
            'recurso_id' => $solicitudId,
            'http_status' => $status,
            'resultado' => $body,
        ]);
    }
}