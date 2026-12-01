<?php

namespace App\Services\Aportes;

/**
 * Tipos de respaldo con archivo descargable para directorio (M07).
 * Los JSON en private/finanzas/comprobantes son metadatos internos de validación, no adjuntos.
 */
final class TipoDocumentoAporteDescargable
{
    public const NOMINA_XLSX = 'NOMINA_XLSX';

  /** @return list<string> */
    public static function todos(): array
    {
        return [self::NOMINA_XLSX];
    }

    public static function valido(string $tipo): bool
    {
        return in_array($tipo, self::todos(), true);
    }
}