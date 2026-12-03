<?php

namespace App\Services\M09;

use App\Exceptions\M11ConflictoException;
use App\Models\M09OrdenPago;
use App\Models\M11MutacionIdempotencia;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Invalida órdenes M09 vinculadas a partidas M06 para permitir cierre sin pago (LIQ-08).
 */
final class M09OrdenPagoInvalidacionM06Service
{
    private const ACCION = 'M09_INVALIDAR_ORDEN_M06';

    public function __construct(
        private readonly M09FinanzasAccesoM11 $acceso,
        private readonly M09FinanzasAuditoriaRegistro $auditoria,
    ) {}

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function invalidar(User $actor, int $ordenId, int $revisionEsperada, string $motivo, string $idempotencyKey): array
    {
        $this->acceso->puedeVisar($actor);
        $clave = trim($idempotencyKey);
        if ($clave === '') {
            throw new HttpException(422, 'Idempotency-Key es obligatoria.');
        }
        $motivoLimpio = trim($motivo);
        if (strlen($motivoLimpio) < 8 || strlen($motivoLimpio) > 500) {
            throw new HttpException(422, 'El motivo debe tener entre 8 y 500 caracteres.');
        }

        $previo = M11MutacionIdempotencia::query()
            ->where('actor_id', $actor->id)
            ->where('accion', self::ACCION)
            ->where('recurso_tipo', M09OrdenPagoBeneficioService::RECURSO_ORDEN)
            ->where('recurso_id', $ordenId)
            ->where('clave', $clave)
            ->first();
        if ($previo !== null) {
            return ['status' => (int) $previo->http_status, 'body' => $previo->resultado];
        }

        $orden = M09OrdenPago::query()->find($ordenId);
        if ($orden === null) {
            throw new HttpException(404);
        }
        if ($orden->liquidacion_partida_id === null) {
            throw new M11ConflictoException('ORIGEN_INVALIDO', 'La orden no está vinculada a una partida de bonos masivos.');
        }
        if ((int) $orden->revision !== $revisionEsperada) {
            throw new M11ConflictoException('VERSION_OBSOLETA', 'La revisión de la orden no coincide.');
        }
        if ($orden->estado === 'ANULADA') {
            $body = ['data' => $this->proyectar($orden)];

            return ['status' => 200, 'body' => $body];
        }
        if ($orden->estado === 'PAGADO_ACREDITADO' || $orden->movimiento_financiero_id !== null) {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'No se puede invalidar una orden ya acreditada.');
        }
        if (! in_array($orden->estado, ['PENDIENTE_VISACION', 'LISTA_PAGO'], true)) {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'La orden no admite invalidación para cierre M06.');
        }

        return DB::transaction(function () use ($actor, $orden, $ordenId, $clave, $motivoLimpio) {
            $orden = M09OrdenPago::query()->lockForUpdate()->findOrFail($orden->id);
            $orden->estado = 'ANULADA';
            $orden->revision = (int) $orden->revision + 1;
            $orden->save();

            $operacionId = hash('sha256', 'M09|INVALIDAR_M06|'.$orden->id);
            $this->auditoria->registrar('ORDEN_INVALIDADA_M06', $actor->id, [
                'orden_id' => $orden->id,
                'liquidacion_partida_id' => $orden->liquidacion_partida_id,
                'motivo' => $motivoLimpio,
            ], (string) $orden->id, $operacionId);

            $body = ['data' => $this->proyectar($orden->fresh('socio.user'))];
            M11MutacionIdempotencia::query()->create([
                'clave' => $clave,
                'actor_id' => $actor->id,
                'accion' => self::ACCION,
                'recurso_tipo' => M09OrdenPagoBeneficioService::RECURSO_ORDEN,
                'recurso_id' => $ordenId,
                'http_status' => 200,
                'resultado' => $body,
            ]);

            return ['status' => 200, 'body' => $body];
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function proyectar(M09OrdenPago $orden): array
    {
        return [
            'orden_id' => (int) $orden->id,
            'estado' => $orden->estado,
            'revision' => (int) $orden->revision,
            'liquidacion_partida_id' => $orden->liquidacion_partida_id,
            'importe_clp' => (int) $orden->importe_clp,
        ];
    }
}