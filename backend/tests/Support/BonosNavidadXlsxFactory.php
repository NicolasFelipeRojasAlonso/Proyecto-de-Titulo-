<?php

namespace Tests\Support;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

final class BonosNavidadXlsxFactory
{
    private const HOJA = 'Navidad';

    private const ENCABEZADOS = ['nombre', 'apellidos', 'run', 'importe_referencia'];

    /**
     * @param  list<array{nombre: string, apellidos: string, run: string, importe_referencia?: int|string|null}>  $filas
     */
    public static function crear(string $rutaDestino, array $filas, bool $formulaEnRun = false): void
    {
        $sheet = new Spreadsheet();
        $hoja = $sheet->getActiveSheet();
        $hoja->setTitle(self::HOJA);

        foreach (self::ENCABEZADOS as $i => $titulo) {
            $hoja->setCellValue([$i + 1, 1], $titulo);
        }

        $filaExcel = 2;
        foreach ($filas as $fila) {
            $hoja->setCellValue('A'.$filaExcel, $fila['nombre']);
            $hoja->setCellValue('B'.$filaExcel, $fila['apellidos']);
            if ($formulaEnRun) {
                $hoja->setCellValue('C'.$filaExcel, '=1+1');
            } else {
                $hoja->setCellValue('C'.$filaExcel, $fila['run']);
            }
            if (array_key_exists('importe_referencia', $fila) && $fila['importe_referencia'] !== null) {
                $hoja->setCellValue('D'.$filaExcel, $fila['importe_referencia']);
            }
            $filaExcel++;
        }

        (new Xlsx($sheet))->save($rutaDestino);
    }

    /**
     * @return list<array{nombre: string, apellidos: string, run: string, importe_referencia?: int}>
     */
    public static function filasValidasDosSocios(): array
    {
        return [
            ['nombre' => 'Elena', 'apellidos' => 'Vargas', 'run' => '12.345.678-5', 'importe_referencia' => 50_126],
            ['nombre' => 'Andrés', 'apellidos' => 'Vega', 'run' => '18.765.432-7', 'importe_referencia' => 50_126],
        ];
    }
}