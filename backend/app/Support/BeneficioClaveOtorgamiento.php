<?php

namespace App\Support;

final class BeneficioClaveOtorgamiento
{
    public const BENEFICIO_VACACIONES = 'VACACIONES';

    public const MIN_DIAS_HABILES_VACACIONES = 10;

    public static function normalizarUnidad(string $unidad): string
    {
        $t = trim($unidad);

        return mb_strtolower(preg_replace('/\s+/u', ' ', $t) ?? $t);
    }

    public static function generarVacaciones(int $socioId, string $periodoClave, string $unidadAcreditada): string
    {
        return hash('sha256', implode('|', [
            self::BENEFICIO_VACACIONES,
            (string) $socioId,
            trim($periodoClave),
            self::normalizarUnidad($unidadAcreditada),
        ]));
    }

    public static function generarMasivo(string $beneficioCodigo, int $socioId, string $periodoClave): string
    {
        return hash('sha256', implode('|', [
            strtoupper(trim($beneficioCodigo)),
            (string) $socioId,
            trim($periodoClave),
        ]));
    }
}