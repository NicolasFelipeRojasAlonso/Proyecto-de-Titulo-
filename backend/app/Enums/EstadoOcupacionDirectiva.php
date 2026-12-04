<?php

namespace App\Enums;

enum EstadoOcupacionDirectiva: string
{
    case Reservado = 'RESERVADO';
    case Habilitado = 'HABILITADO';
    case Suspendido = 'SUSPENDIDO';
    case Cerrado = 'CERRADO';
}