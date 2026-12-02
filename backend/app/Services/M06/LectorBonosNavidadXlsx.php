<?php

namespace App\Services\M06;

use App\Services\Aportes\LectorNominaXlsx;

/**
 * Reutiliza el lector XLSX de M07 (estructura y validación de encabezados).
 */
final class LectorBonosNavidadXlsx
{
    public function __construct(
        private readonly LectorNominaXlsx $lector,
    ) {}

    /**
     * @param  array<string, mixed>  $perfil
     * @return list<array{hoja: string, numero_fila: int, valores: array<string, mixed>, formulas: array<string, bool>}>
     */
    public function filasDesdeRuta(string $rutaAbsoluta, array $perfil): array
    {
        return $this->lector->filasDesdeRuta($rutaAbsoluta, $perfil);
    }

    /**
     * @param  array<string, mixed>  $perfil
     */
    public static function columnaLetra(string $campo, array $perfil): ?string
    {
        return LectorNominaXlsx::columnaLetra($campo, $perfil);
    }
}