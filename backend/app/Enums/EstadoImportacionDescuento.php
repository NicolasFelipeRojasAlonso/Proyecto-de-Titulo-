<?php

namespace App\Enums;

enum EstadoImportacionDescuento: string
{
    case Cargada = 'CARGADA';
    case Validada = 'VALIDADA';
    case Confirmada = 'CONFIRMADA';
    case Descartada = 'DESCARTADA';
}