<?php

namespace App\Enums;

enum EstadoIndividualConciliacion: string
{
    case SinBaseVerificable = 'SIN_BASE_VERIFICABLE';
    case SinObligacion = 'SIN_OBLIGACION';
    case SinDescuento = 'SIN_DESCUENTO';
    case DiferenciaIndividual = 'DIFERENCIA_INDIVIDUAL';
    case PendienteAbono = 'PENDIENTE_ABONO';
    case AlDia = 'AL_DIA';
}