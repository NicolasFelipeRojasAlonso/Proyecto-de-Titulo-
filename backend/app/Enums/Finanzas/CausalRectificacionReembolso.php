<?php

namespace App\Enums\Finanzas;

enum CausalRectificacionReembolso: string
{
    case ErrorAcreditacion = 'ERROR_ACREDITACION';
    case ErrorSinRestitucion = 'ERROR_SIN_RESTITUCION';

    public function autorizaRestitucionCupo(): bool
    {
        return $this === self::ErrorAcreditacion;
    }
}