<?php

namespace App\Services\Aportes;

final class PeriodoAporteContexto
{
    public function __construct(
        public readonly string $periodoMes,
        public readonly bool $tieneAbonosVinculados,
    ) {
    }
}