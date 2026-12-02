<?php

namespace App\Services\Finanzas;

use App\Enums\EstadoRecepcionPago;
use App\Enums\EstadoSolicitud;
use App\Enums\Finanzas\CategoriaMovimientoFinanciero;
use App\Enums\Finanzas\CausalRectificacionReembolso;
use App\Enums\Finanzas\SentidoMovimientoFinanciero;
use App\Exceptions\FinanzasConflictoException;
use App\Models\CupoMovimiento;
use App\Models\FinanzasIdempotencia;
use App\Models\FinanzasRectificacionReembolso;
use App\Models\MovimientoFinanciero;
use App\Models\Pago;
use App\Models\Solicitud;
use App\Models\SolicitudDocumento;
use App\Models\SolicitudHistorial;
use App\Models\User;
use App\Services\M04\M04SaludCupoRestitucionService;
use App\Support\FinanzasReversoSolicitudHuella;
use Illuminate\Support\Facades\DB;

final class RectificarEgresoReembolsoSaludService
{
    public const ACCION = 'RECTIFICAR_EGRESO_REEMBOLSO';

    public function __construct(
        private readonly RegistrarContramovimientoEgresoService $contramovimientos,
        private readonly M04SaludCupoRestitucionService $restitucionCupo,
        private readonly FinanzasRectificacionReembolsoBitacoraRegistro $bitacora,
    ) {}

    /**
     * @return array{status: int, data: array<string, mixed>}
     */
    public function ejecutar(
        MovimientoFinanciero $movimiento,
        User $actor,
        string $solicitudFolio,
        int $versionExpedienteEsperada,
        int $versionFinancieraEsperada,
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

        $causal = CausalRectificacionReembolso::tryFrom($causalCodigo);
        if ($causal === null) {
            throw new \DomainException('Causal de rectificación no válida.');
        }

        $solicitudHuella = FinanzasReversoSolicitudHuella::calcular(
            $versionExpedienteEsperada,
            $versionFinancieraEsperada,
            $causal->value,
            $motivoLimpio,
            $documentoId,
            $fechaEfectiva,
        );

        $existente = FinanzasIdempotencia::query()
            ->where('actor_id', $actor->id)
            ->where('accion', self::ACCION)
            ->where('recurso_tipo', 'movimiento_financiero')
            ->where('recurso_id', $movimiento->id)
            ->where('clave', $clave)
            ->first();
        if ($existente) {
            $guardada = $existente->resultado['solicitud_huella'] ?? null;
            if ($guardada !== null && $guardada !== $solicitudHuella) {
                throw new FinanzasConflictoException(
                    'IDEMPOTENCIA_CONFLICTO',
                    'La clave idempotente ya fue usada con otra solicitud.',
                );
            }

            return [
                'status' => $existente->http_status,
                'data' => $existente->resultado,
            ];
        }

        if ($movimiento->categoria !== CategoriaMovimientoFinanciero::ReembolsoSalud
            || $movimiento->sentido !== SentidoMovimientoFinanciero::Egreso) {
            throw new FinanzasConflictoException(
                'ORIGEN_INVALIDO',
                'El movimiento no es un egreso de reembolso de salud acreditable.',
            );
        }

        if ($movimiento->movimiento_original_id !== null) {
            throw new FinanzasConflictoException(
                'ESTADO_INVALIDO',
                'No se puede rectificar un contramovimiento.',
            );
        }

        $pago = Pago::query()->where('movimiento_financiero_id', $movimiento->id)->first();
        if ($pago === null) {
            throw new FinanzasConflictoException(
                'PAGO_NO_ENCONTRADO',
                'No existe un pago vinculado a este movimiento.',
            );
        }

        return DB::transaction(function () use (
            $movimiento,
            $pago,
            $actor,
            $solicitudFolio,
            $versionExpedienteEsperada,
            $versionFinancieraEsperada,
            $causal,
            $motivoLimpio,
            $documentoId,
            $fechaEfectiva,
            $clave,
            $solicitudHuella,
        ) {
            if (MovimientoFinanciero::query()->where('movimiento_original_id', $movimiento->id)->lockForUpdate()->exists()) {
                throw new FinanzasConflictoException(
                    'RECTIFICACION_YA_REGISTRADA',
                    'Este egreso ya tiene una rectificación registrada.',
                );
            }

            if (FinanzasRectificacionReembolso::query()->where('movimiento_financiero_id', $movimiento->id)->lockForUpdate()->exists()) {
                throw new FinanzasConflictoException(
                    'RECTIFICACION_YA_REGISTRADA',
                    'Este egreso ya fue rectificado.',
                );
            }

            $solicitud = Solicitud::query()->whereKey($pago->solicitud_id)->lockForUpdate()->firstOrFail();

            if ($solicitud->folio !== $solicitudFolio) {
                throw new FinanzasConflictoException(
                    'EXPEDIENTE_NO_AUTORIZADO',
                    'El folio del expediente no coincide con el pago.',
                );
            }

            if ($solicitud->estado !== EstadoSolicitud::Pagada) {
                throw new FinanzasConflictoException(
                    'ESTADO_INVALIDO',
                    'Solo se pueden rectificar solicitudes en estado pagada.',
                );
            }

            if ((int) $solicitud->revision_expediente !== $versionExpedienteEsperada) {
                throw new FinanzasConflictoException(
                    'VERSION_OBSOLETA',
                    'La versión del expediente cambió; actualice y confirme de nuevo.',
                );
            }

            $pago = Pago::query()->whereKey($pago->id)->lockForUpdate()->firstOrFail();
            if ((int) $pago->revision_financiera !== $versionFinancieraEsperada) {
                throw new FinanzasConflictoException(
                    'VERSION_OBSOLETA',
                    'La versión financiera del pago cambió; actualice y confirme de nuevo.',
                );
            }

            $documento = SolicitudDocumento::query()
                ->whereKey($documentoId)
                ->where('solicitud_id', $solicitud->id)
                ->first();
            if ($documento === null) {
                throw new \DomainException('La evidencia debe ser un documento del expediente de la solicitud.');
            }

            $movimiento = MovimientoFinanciero::query()->whereKey($movimiento->id)->lockForUpdate()->firstOrFail();

            $contramovimiento = $this->contramovimientos->revertirEgresoReembolsoSalud(
                $actor,
                $movimiento,
                $documentoId,
                $fechaEfectiva,
                'SAL',
            );

            $cupoOriginal = CupoMovimiento::query()->where('pago_id', $pago->id)->first();
            $anioCupoOriginal = $cupoOriginal
                ? (int) $cupoOriginal->anio
                : (int) $solicitud->fecha_prestacion->year;

            $cupoAjuste = null;
            if ($causal->autorizaRestitucionCupo()) {
                $cupoAjuste = $this->restitucionCupo->registrarAjusteCompensatorio(
                    $solicitud->socio,
                    $anioCupoOriginal,
                    (int) $pago->monto,
                    $solicitud,
                    (int) $pago->id,
                );
            }

            $pago->estado_recepcion = EstadoRecepcionPago::Revertida->value;
            $pago->revision_financiera = (int) $pago->revision_financiera + 1;
            $pago->save();

            $solicitud->estado = EstadoSolicitud::PagoRevertido;
            $solicitud->ultima_observacion = $motivoLimpio;
            $solicitud->revision_expediente = (int) $solicitud->revision_expediente + 1;
            $solicitud->save();

            $rectificacion = FinanzasRectificacionReembolso::query()->create([
                'movimiento_financiero_id' => $movimiento->id,
                'contramovimiento_id' => $contramovimiento->id,
                'pago_id' => $pago->id,
                'solicitud_id' => $solicitud->id,
                'causal' => $causal->value,
                'restituyo_cupo' => $causal->autorizaRestitucionCupo(),
                'cupo_ajuste_id' => $cupoAjuste?->id,
                'anio_cupo_restituido' => $causal->autorizaRestitucionCupo() ? $anioCupoOriginal : null,
                'documento_id' => $documentoId,
                'motivo' => $motivoLimpio,
                'fecha_efectiva' => $fechaEfectiva,
                'actor_id' => $actor->id,
            ]);

            SolicitudHistorial::query()->create([
                'solicitud_id' => $solicitud->id,
                'user_id' => $actor->id,
                'accion' => 'pago_revertido',
                'detalle' => $motivoLimpio,
                'created_at' => now(),
            ]);

            $operacionId = hash('sha256', 'M09|RECTIFICAR|'.$rectificacion->id.'|'.$movimiento->id);
            $rectificacion->load(['solicitud', 'pago']);
            $this->bitacora->registrarRectificacion($rectificacion, $actor, $operacionId);

            $payload = [
                'solicitud_huella' => $solicitudHuella,
                'rectificacion_id' => $rectificacion->id,
                'solicitud_folio' => $solicitud->folio,
                'estado_solicitud' => $solicitud->estado->value,
                'revision_expediente' => (int) $solicitud->revision_expediente,
                'revision_financiera' => (int) $pago->revision_financiera,
                'movimiento_original_id' => $movimiento->id,
                'contramovimiento_id' => $contramovimiento->id,
                'restituyo_cupo' => $causal->autorizaRestitucionCupo(),
                'anio_cupo_restituido' => $anioCupoOriginal,
                'cupo_ajuste_id' => $cupoAjuste?->id,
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