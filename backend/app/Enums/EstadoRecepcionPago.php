<?php

namespace App\Enums;

enum EstadoRecepcionPago: string
{
    case NoAplica = 'NO_APLICA';
    case Pendiente = 'PENDIENTE';
    case Confirmada = 'CONFIRMADA';
    case Invalidada = 'INVALIDADA';
    case Revertida = 'REVERTIDA';
}