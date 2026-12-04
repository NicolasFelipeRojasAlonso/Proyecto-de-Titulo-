<?php

namespace App\Enums\Finanzas;

enum EstadoImputacionMovimiento: string
{
    case Disponible = 'DISPONIBLE';
    case Imputado = 'IMPUTADO';
}