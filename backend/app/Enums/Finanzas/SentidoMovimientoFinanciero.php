<?php

namespace App\Enums\Finanzas;

enum SentidoMovimientoFinanciero: string
{
    case Ingreso = 'INGRESO';
    case Egreso = 'EGRESO';
}