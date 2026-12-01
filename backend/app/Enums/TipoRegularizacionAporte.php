<?php

namespace App\Enums;

enum TipoRegularizacionAporte: string
{
    case Pago = 'PAGO';
    case Reverso = 'REVERSO';
}