<?php

namespace Tests\Support;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

final class NominaXlsxFactory
{
    private const ENCABEZADOS = [
        'codigo_movimiento',
        'nombre',
        'apellido',
        'run',
        'monto_transferido',
        'fecha_pago',
    ];

  /**
   * @param  list<list<mixed>>  $filasDatos
   */
    public static function crear(string $rutaDestino, array $filasDatos, bool $conFormulaEnRun = false): void
    {
        $sheet = new Spreadsheet();
        $hoja = $sheet->getActiveSheet();
        $hoja->setTitle('Nomina');

        foreach (self::ENCABEZADOS as $i => $titulo) {
            $hoja->setCellValue([$i + 1, 1], $titulo);
        }

        $filaExcel = 2;
        foreach ($filasDatos as $fila) {
            foreach ($fila as $col => $valor) {
                $columna = $col + 1;
                if ($conFormulaEnRun && $col === 3) {
                    $hoja->setCellValue([$columna, $filaExcel], '=1+1');
                } else {
                    $hoja->setCellValue([$columna, $filaExcel], $valor);
                }
            }
            $filaExcel++;
        }

        $writer = new Xlsx($sheet);
        $writer->save($rutaDestino);
    }

    public static function filaValida(
        string $run = '12.345.678-5',
        int $monto = 15_000,
        string $fecha = '2025-11-15',
    ): array {
        return ['47', 'Pedro', 'Lagos', $run, $monto, $fecha];
    }
}