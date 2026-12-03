<?php

namespace App\Services\Finanzas;

use App\Enums\Finanzas\CategoriaMovimientoFinanciero;
use App\Enums\Finanzas\SentidoMovimientoFinanciero;
use App\Exceptions\FinanzasConflictoException;
use App\Models\FinanzasIdempotencia;
use App\Models\FinanzasRectificacionBeneficioSocio;
use App\Models\M09OrdenPago;
use App\Models\M06LiquidacionPartida;
use App\Models\MovimientoFinanciero;
use App\Models\User;
use App\Services\M06\M06LiquidacionAvanceService;
use App\Services\M09\M09FinanzasAuditoriaRegistro;
use Illuminate\Support\Facades\DB;

final class RectificarEgresoBeneficioSocioService
{
    public const ACCION = 'RECTIFICAR_EGRESO_BENEFICIO_SOCIO';

    public function __construct(
        private readonly RegistrarContramovimientoEgresoService $contramovimientos,
        private readonly ComprobantePrivadoService $comprobantes,
        private readonly M06LiquidacionAvanceService $m06Avance,
        private readonly M09FinanzasAuditoriaRegistro $auditoria,
    ) {}

    /**
     * @return array{status: int, data: array<string, mixed>}
     */
    public function ejecutar(
        MovimientoFinanciero $movimiento,
        User $actor,
        int $ordenId,
        int $revisionOrdenEsperada,
        string $causalCodigo,
        string $motivo,
        int $documentoId,
        string $fechaEfectiva,
        string $idempotencyKey,
    ): array {
        $clave = trim($idempotencyKey);
        if ($clave === '' || strlen($clave) > 128) {
            throw new \DomainException('Idempotency-Key inválida.');
        }
        $motivoLimpio = trim($motivo);
        if (strlen($motivoLimpio) < 8 || strlen($motivoLimpio) > 500) {
            throw new \DomainException('La causal debe tener entre 8 y 500 caracteres.');
        }
        if ($causalCodigo !== 'ERROR_ACREDITACION') {
            throw new \DomainException('Causal de rectificación no válida.');
        }

        $existente = FinanzasIdempotencia::query()
            ->where('actor_id', $actor->id)
            ->where('accion', self::ACCION)
            ->where('recurso_tipo', 'movimiento_financiero')
            ->where('recurso_id', $movimiento->id)
            ->where('clave', $clave)
            ->first();
        if ($existente) {
            return [
                'status' => $existente->http_status,
                'data' => $existente->resultado,
            ];
        }

        if ($movimiento->categoria !== CategoriaMovimientoFinanciero::BeneficioSocio
            || $movimiento->sentido !== SentidoMovimientoFinanciero::Egreso) {
            throw new FinanzasConflictoException(
                'ORIGEN_INVALIDO',
                'El movimiento no es un egreso de beneficio socio acreditable.',
            );
        }
        if ($movimiento->movimiento_original_id !== null) {
            throw new FinanzasConflictoException('ESTADO_INVALIDO', 'No se puede rectificar un contramovimiento.');
        }

        $orden = M09OrdenPago::query()->find($ordenId);
        if ($orden === null || (int) $orden->movimiento_financiero_id !== (int) $movimiento->id) {
            throw new FinanzasConflictoException('ORDEN_NO_ENLACE', 'La orden no coincide con el movimiento.');
        }
        if ((int) $orden->revision !== $revisionOrdenEsperada) {
            throw new FinanzasConflictoException('VERSION_OBSOLETA', 'La revisión de la orden cambió.');
        }
        if ($orden->liquidacion_partida_id === null) {
            throw new FinanzasConflictoException('ORIGEN_INVALIDO', 'La orden no está vinculada a bonos masivos.');
        }

        try {
            $this->comprobantes->validarPresente($documentoId);
        } catch (\DomainException $e) {
            throw new \DomainException($e->getMessage());
        }

        return DB::transaction(function () use (
            $movimiento,
            $orden,
            $actor,
            $motivoLimpio,
            $documentoId,
            $fechaEfectiva,
            $clave,
        ) {
            if (FinanzasRectificacionBeneficioSocio::query()->where('movimiento_financiero_id', $movimiento->id)->lockForUpdate()->exists()) {
                throw new FinanzasConflictoException('RECTIFICACION_YA_REGISTRADA', 'Este egreso ya fue rectificado.');
            }

            $movimiento = MovimientoFinanciero::query()->whereKey($movimiento->id)->lockForUpdate()->firstOrFail();
            $orden = M09OrdenPago::query()->whereKey($orden->id)->lockForUpdate()->firstOrFail();
            $partida = M06LiquidacionPartida::query()->lockForUpdate()->findOrFail($orden->liquidacion_partida_id);

            $contramovimiento = $this->contramovimientos->revertirEgresoBeneficioSocio(
                $actor,
                $movimiento,
                $documentoId,
                $fechaEfectiva,
                'orden:'.$orden->id,
            );

            $orden->estado = 'RECTIFICADO';
            $orden->revision = (int) $orden->revision + 1;
            $orden->save();

            $rectificacion = FinanzasRectificacionBeneficioSocio::query()->create([
                'movimiento_financiero_id' => $movimiento->id,
                'contramovimiento_id' => $contramovimiento->id,
                'm09_orden_id' => $orden->id,
                'liquidacion_partida_id' => $partida->id,
                'causal' => 'ERROR_ACREDITACION',
                'documento_id' => $documentoId,
                'motivo' => $motivoLimpio,
                'fecha_efectiva' => $fechaEfectiva,
                'actor_id' => $actor->id,
            ]);

            $this->m06Avance->revertirAcreditacionPartida($partida, $orden);

            $operacionId = hash('sha256', 'M09|RECTIFICAR_BEN|'.$rectificacion->id);
            $this->auditoria->registrar('PAGO_BENEFICIO_RECTIFICADO', $actor->id, [
                'rectificacion_id' => $rectificacion->id,
                'orden_id' => $orden->id,
                'liquidacion_partida_id' => $partida->id,
                'contramovimiento_id' => $contramovimiento->id,
            ], (string) $orden->id, $operacionId);

            $payload = [
                'rectificacion_id' => $rectificacion->id,
                'orden_id' => $orden->id,
                'liquidacion_partida_id' => $partida->id,
                'movimiento_original_id' => $movimiento->id,
                'contramovimiento_id' => $contramovimiento->id,
                'revision_orden' => (int) $orden->revision,
            ];

            FinanzasIdempotencia::query()->create([
                'clave' => $clave,
                'actor_id' => $actor->id,
                'accion' => self::ACCION,
                'recurso_tipo' => 'movimiento_financiero',
                'recurso_id' => $movimiento->id,
                'http_status' => 201,
                'resultado' => $payload,
            ]);

            return ['status' => 201, 'data' => $payload];
        });
    }
}