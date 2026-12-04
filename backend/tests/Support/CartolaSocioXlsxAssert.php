<?php

namespace Tests\Support;

use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

final class CartolaSocioXlsxAssert
{
    public static function valorEtiqueta(Worksheet $hoja, string $etiqueta): mixed
    {
        $max = min($hoja->getHighestRow(), 80);
        for ($f = 1; $f <= $max; $f++) {
            if (trim((string) $hoja->getCell('A'.$f)->getValue()) === $etiqueta) {
                return $hoja->getCell('B'.$f)->getValue();
            }
        }

        return null;
    }

    public static function filaDatosTrasEncabezado(Worksheet $hoja, string $textoEncabezado): int
    {
        $maxFila = min($hoja->getHighestRow(), 200);
        $maxCol = $hoja->getHighestColumn();
        for ($f = 1; $f <= $maxFila; $f++) {
            for ($col = 'A'; $col <= $maxCol; $col++) {
                if (trim((string) $hoja->getCell($col.$f)->getValue()) === $textoEncabezado) {
                    return $f + 1;
                }
            }
        }

        return 12;
    }

    public static function primeraFilaConMontoEnColumna(Worksheet $hoja, string $col, int $monto): int
    {
        $max = $hoja->getHighestRow();
        for ($f = 1; $f <= $max; $f++) {
            if ((int) $hoja->getCell($col.$f)->getValue() === $monto) {
                return $f;
            }
        }

        return 0;
    }

    public static function celdaReferenciaConValor(Worksheet $hoja, string $referencia): ?string
    {
        $max = $hoja->getHighestRow();
        for ($f = 1; $f <= $max; $f++) {
            if ((string) $hoja->getCell('D'.$f)->getValue() === $referencia) {
                return 'D'.$f;
            }
        }

        return null;
    }
}