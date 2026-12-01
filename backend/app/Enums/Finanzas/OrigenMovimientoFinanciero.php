<?php

namespace App\Enums\Finanzas;

enum OrigenMovimientoFinanciero: string
{
    case AbonoAporte = 'ABONO_APORTE';
    case FinanzasManual = 'FINANZAS_MANUAL';
}