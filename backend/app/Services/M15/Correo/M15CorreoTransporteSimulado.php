<?php

namespace App\Services\M15\Correo;

/**
 * Transporte de prueba local/testing (sin destinatarios reales).
 */
final class M15CorreoTransporteSimulado
{
    public function enviar(string $destinatarioEmail, string $asunto, string $cuerpo): M15CorreoResultado
    {
        $modo = (string) config('bienestar.m15.correo_simulacion_modo', 'aceptar');

        return match ($modo) {
            'fallo_transitorio' => new M15CorreoResultado(
                M15CorreoResultado::RECHAZO,
                null,
                'Proveedor no aceptó el mensaje (simulado).',
            ),
            'respuesta_perdida' => new M15CorreoResultado(
                M15CorreoResultado::INCIERTA,
                'sim-perdido-'.substr(hash('sha256', $destinatarioEmail.$asunto), 0, 12),
                'Respuesta del proveedor no disponible tras iniciar envío.',
            ),
            default => new M15CorreoResultado(
                M15CorreoResultado::ACEPTADA,
                'sim-ok-'.substr(hash('sha256', $destinatarioEmail), 0, 12),
            ),
        };
    }
}