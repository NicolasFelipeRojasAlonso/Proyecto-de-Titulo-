<?php

namespace App\Enums;

enum EstadoIncorporacion: string
{
    case Pendiente = 'pendiente';
    case Aprobada = 'aprobada';
    case Rechazada = 'rechazada';
}