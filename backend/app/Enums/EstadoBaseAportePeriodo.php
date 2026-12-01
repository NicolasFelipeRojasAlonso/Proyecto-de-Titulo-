<?php

namespace App\Enums;

enum EstadoBaseAportePeriodo: string
{
    case Verificada = 'VERIFICADA';
    case Incompleta = 'INCOMPLETA';
}