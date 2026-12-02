<?php

namespace App\Services\M07;

final class M07OperacionBitacora
{
    public static function desdeIdempotencia(
        string $accion,
        int $actorId,
        string $recursoTipo,
        int $recursoId,
        string $clave,
    ): string {
        return hash('sha256', 'M07|'.$accion.'|'.$actorId.'|'.$recursoTipo.'|'.$recursoId.'|'.$clave);
    }

    public static function desdeReferencia(string $accion, string $sufijo): string
    {
        return hash('sha256', 'M07|'.$accion.'|'.$sufijo);
    }
}