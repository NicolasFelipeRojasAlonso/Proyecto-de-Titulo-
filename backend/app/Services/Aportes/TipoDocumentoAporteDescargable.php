<?php

namespace App\Services\Aportes;

/**
 * Tipos de respaldo con archivo descargable para directorio (M07).
 * Los JSON en private/finanzas/comprobantes son metadatos internos de validación, no adjuntos.
 */
final class TipoDocumentoAporteDescargable
{
    public const NOMINA_XLSX = 'NOMINA_XLSX';

    public const COMPROBANTE_ABONO = 'COMPROBANTE_ABONO';

    public const COMPROBANTE_REGULARIZACION = 'COMPROBANTE_REGULARIZACION';

    public const COMPROBANTE_REVERSO = 'COMPROBANTE_REVERSO';

    /** @return list<string> */
    public static function todos(): array
    {
        return [
            self::NOMINA_XLSX,
            self::COMPROBANTE_ABONO,
            self::COMPROBANTE_REGULARIZACION,
            self::COMPROBANTE_REVERSO,
        ];
    }

    public static function esComprobanteFinanciero(string $tipo): bool
    {
        return in_array($tipo, [
            self::COMPROBANTE_ABONO,
            self::COMPROBANTE_REGULARIZACION,
            self::COMPROBANTE_REVERSO,
        ], true);
    }

    public static function valido(string $tipo): bool
    {
        return in_array($tipo, self::todos(), true);
    }
}