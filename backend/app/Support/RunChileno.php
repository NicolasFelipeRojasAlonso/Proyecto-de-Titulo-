<?php

namespace App\Support;

final class RunChileno
{
    public static function normalizar(string $run): string
    {
        return strtoupper(preg_replace('/[.\s\-]/', '', trim($run)) ?? '');
    }

    public static function valido(string $run): bool
    {
        $run = self::normalizar($run);
        if (! preg_match('/^\d{7,8}[\dkK]$/', $run)) {
            return false;
        }
        $cuerpo = substr($run, 0, -1);
        $dv = substr($run, -1);
        $suma = 0;
        $multiplo = 2;
        for ($i = strlen($cuerpo) - 1; $i >= 0; $i--) {
            $suma += (int) $cuerpo[$i] * $multiplo;
            $multiplo = $multiplo === 7 ? 2 : $multiplo + 1;
        }
        $resto = 11 - ($suma % 11);
        $esperado = match ($resto) {
            11 => '0',
            10 => 'K',
            default => (string) $resto,
        };

        return $dv === $esperado;
    }
}