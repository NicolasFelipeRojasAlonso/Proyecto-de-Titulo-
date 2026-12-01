<?php

namespace App\Enums;

enum CondicionBaseAporteSocio: string
{
    case Obligado = 'OBLIGADO';
    case Exento = 'EXENTO';
    case Pendiente = 'PENDIENTE';
}