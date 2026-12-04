<?php

namespace App\Enums;

enum EstadoReservaCupoSalud: string
{
    case Activa = 'ACTIVA';
    case Liberada = 'LIBERADA';
    case Consumida = 'CONSUMIDA';
}