<?php

namespace App\Services\Aportes;

final class CalcularEsperadoAporte
{
    public const TASA = '0.0400';

    /**
     * 4% con aritmética exacta en CLP. Devuelve null si queda fracción de peso.
     */
    public static function desdeSueldoBase(?int $sueldoBaseClp): ?int
    {
        if ($sueldoBaseClp === null || $sueldoBaseClp < 0) {
            return null;
        }

        $producto = $sueldoBaseClp * 4;
        if ($producto % 100 !== 0) {
            return null;
        }

        return intdiv($producto, 100);
    }
}