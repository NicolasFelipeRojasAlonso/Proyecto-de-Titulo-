<?php

namespace App\Services\M09;

use App\Models\BeneficioSolicitud;
use App\Models\M09EntregaBeneficio;
use App\Models\M09EntregaDestinatarioPrivado;

/**
 * Entrega financiera durable pendiente de confirmación M09 (traspaso no acreditado en esta entrega).
 */
final class RegistrarEntregaBeneficioPendienteService
{
    /**
     * @param  array<string, mixed>|null  $destinatarioPrivado  Datos del beneficiario de pago (no van a cartola ni listados).
     */
    public function registrarSiAusente(
        BeneficioSolicitud $solicitud,
        string $idempotencyKey,
        ?array $destinatarioPrivado = null,
    ): M09EntregaBeneficio {
        $existente = M09EntregaBeneficio::query()
            ->where('beneficio_solicitud_id', $solicitud->id)
            ->first();
        if ($existente !== null) {
            return $existente;
        }

        $entrega = M09EntregaBeneficio::query()->create([
            'beneficio_solicitud_id' => $solicitud->id,
            'socio_id' => $solicitud->socio_id,
            'origen_modulo' => 'M05',
            'origen_folio' => (string) $solicitud->folio,
            'importe_clp' => (int) $solicitud->importe_calculado_clp,
            'estado' => 'PENDIENTE_M09',
            'idempotency_key' => $idempotencyKey,
            'payload' => [
                'beneficio_codigo' => $solicitud->beneficio_codigo,
                'regla_version_id' => $solicitud->regla_version_id,
                'base_version_id' => $solicitud->base_version_id,
                'destinatario_socio_id' => $solicitud->socio_id,
                'destinatario_pago_registrado_privado' => $destinatarioPrivado !== null,
            ],
            'creada_at' => now('UTC'),
        ]);

        if ($destinatarioPrivado !== null && $destinatarioPrivado !== []) {
            M09EntregaDestinatarioPrivado::query()->create([
                'entrega_id' => $entrega->id,
                'datos_cifrados' => encrypt($destinatarioPrivado),
            ]);
        }

        return $entrega;
    }
}