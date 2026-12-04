<?php

namespace App\Enums;

use App\Services\Aportes\TipoDocumentoAporteDescargable;

enum TipoComprobanteFinancieroM07: string
{
    case Abono = 'ABONO';
    case Regularizacion = 'REGULARIZACION';
    case Reverso = 'REVERSO';

    public function tipoDescarga(): string
    {
        return match ($this) {
            self::Abono => TipoDocumentoAporteDescargable::COMPROBANTE_ABONO,
            self::Regularizacion => TipoDocumentoAporteDescargable::COMPROBANTE_REGULARIZACION,
            self::Reverso => TipoDocumentoAporteDescargable::COMPROBANTE_REVERSO,
        };
    }

    public static function fromTipoDescarga(string $tipoDescarga): ?self
    {
        return match ($tipoDescarga) {
            TipoDocumentoAporteDescargable::COMPROBANTE_ABONO => self::Abono,
            TipoDocumentoAporteDescargable::COMPROBANTE_REGULARIZACION => self::Regularizacion,
            TipoDocumentoAporteDescargable::COMPROBANTE_REVERSO => self::Reverso,
            default => null,
        };
    }
}