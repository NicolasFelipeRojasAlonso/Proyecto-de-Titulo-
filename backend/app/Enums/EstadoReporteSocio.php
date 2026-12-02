<?php

namespace App\Enums;

enum EstadoReporteSocio: string
{
    case Solicitado = 'SOLICITADO';
    case EnCola = 'EN_COLA';
    case Generando = 'GENERANDO';
    case Listo = 'LISTO';
    case CambioDatos = 'CAMBIO_DATOS';
    case Error = 'ERROR';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Solicitado => 'Solicitado',
            self::EnCola => 'En cola',
            self::Generando => 'Generando',
            self::Listo => 'Disponible',
            self::CambioDatos => 'Datos actualizados',
            self::Error => 'Error',
        };
    }
}