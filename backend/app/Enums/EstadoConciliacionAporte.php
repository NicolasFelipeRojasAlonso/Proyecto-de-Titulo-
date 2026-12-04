<?php

namespace App\Enums;

enum EstadoConciliacionAporte: string
{
    case Pendiente = 'PENDIENTE';
    case Conciliada = 'CONCILIADA';
    case ConDiferencias = 'CON_DIFERENCIAS';
    case Regularizada = 'REGULARIZADA';
}