<?php

namespace App\Support;

final class ReferenciaBancariaNormalizador
{
    public static function normalizar(string $referencia, int $cuentaId, string $medio): string
    {
        $ref = strtoupper(trim(preg_replace('/\s+/', ' ', $referencia) ?? ''));

        return $cuentaId.'|'.strtoupper(trim($medio)).'|'.$ref;
    }
}