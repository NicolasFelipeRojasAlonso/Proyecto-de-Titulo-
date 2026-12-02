<?php

namespace Tests\Support;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

final class BonosVacacionesXlsxFactory
{
    /**
     * @param  list<array{nombre: string, apellidos: string, run: string, decreto_ref: string, respaldo_documento_id: int|string}>  $filas
     */
    public static function crear(string $rutaDestino, array $filas): void
    {
        $sheet = new Spreadsheet();
        $hoja = $sheet->getActiveSheet();
        $hoja->setTitle('Vacaciones');
        foreach (['nombre', 'apellidos', 'run', 'decreto_ref', 'respaldo_documento_id'] as $i => $titulo) {
            $hoja->setCellValue([$i + 1, 1], $titulo);
        }
        $filaExcel = 2;
        foreach ($filas as $fila) {
            $hoja->setCellValue('A'.$filaExcel, $fila['nombre']);
            $hoja->setCellValue('B'.$filaExcel, $fila['apellidos']);
            $hoja->setCellValue('C'.$filaExcel, $fila['run']);
            $hoja->setCellValue('D'.$filaExcel, $fila['decreto_ref']);
            $hoja->setCellValue('E'.$filaExcel, $fila['respaldo_documento_id']);
            $filaExcel++;
        }
        (new Xlsx($sheet))->save($rutaDestino);
    }
}