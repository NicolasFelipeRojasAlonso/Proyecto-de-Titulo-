<?php

namespace App\Enums;

enum EstadoSolicitud: string
{
    case Pendiente = 'pendiente';
    case EnRevision = 'en_revision';
    case Observada = 'observada';
    case Aprobada = 'aprobada';
    case PagoPendiente = 'pago_pendiente';
    case Pagada = 'pagada';
    case PagoRevertido = 'pago_revertido';
    case Rechazada = 'rechazada';
}