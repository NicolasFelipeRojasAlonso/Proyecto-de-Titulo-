<?php

namespace App\Services\M01\Correo;

final class M01CorreoTransporteSimulado
{
    public function enviar(string $destinatarioEmail, string $asunto, string $cuerpo): M01CorreoResultado
    {
        $modo = (string) config('bienestar.m01.correo_simulacion_modo', 'aceptar');
        $id = 'm01-sim-'.substr(hash('sha256', $destinatarioEmail.'|'.$asunto.'|'.microtime(true)), 0, 24);

        return match ($modo) {
            'fallo_transitorio' => new M01CorreoResultado(
                M01CorreoResultado::RECHAZO,
                null,
                'Proveedor simulado rechazó de forma transitoria.',
            ),
            'respuesta_perdida' => new M01CorreoResultado(
                M01CorreoResultado::INCIERTA,
                $id,
                'Sin confirmación del proveedor simulado.',
            ),
            default => new M01CorreoResultado(
                M01CorreoResultado::ACEPTADA,
                $id,
                null,
            ),
        };
    }
}