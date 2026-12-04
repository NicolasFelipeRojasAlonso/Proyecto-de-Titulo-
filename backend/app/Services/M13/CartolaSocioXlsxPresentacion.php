<?php

namespace App\Services\M13;

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Estilos y utilidades de maquetación para exportación CARTOLA_SOCIO (PhpSpreadsheet).
 */
final class CartolaSocioXlsxPresentacion
{
    public const INSTITUCION = 'Comité de Bienestar · Municipalidad de Peralillo';

    private const AZUL = '276693';

    private const DORADO = 'DD9F48';

    private const FONDO_FILA = 'F4F8FB';

    private const CLP_FORMAT = '#,##0';

    private const FECHA_FORMAT = 'dd/mm/yyyy';

    private const FECHA_HORA_FORMAT = 'dd/mm/yyyy hh:mm';

    public function prepararLibro(Spreadsheet $libro): void
    {
        $libro->getDefaultStyle()->getFont()->setName('Calibri')->setSize(11);
    }

    public function pintarBandaTitulo(Worksheet $hoja, string $titulo, int $colHasta = 7): void
    {
        $hoja->setShowGridlines(false);
        $ultima = chr(ord('A') + $colHasta - 1);
        $hoja->mergeCells("A1:{$ultima}1");
        $hoja->setCellValue('A1', $titulo);
        $hoja->getRowDimension(1)->setRowHeight(28);
        $hoja->getStyle("A1:{$ultima}1")->applyFromArray([
            'font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::AZUL]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER, 'indent' => 1],
        ]);

        $hoja->mergeCells("A2:{$ultima}2");
        $hoja->setCellValue('A2', '');
        $hoja->getRowDimension(2)->setRowHeight(4);
        $hoja->getStyle("A2:{$ultima}2")->applyFromArray([
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::DORADO]],
        ]);
    }

    public function etiquetaValor(Worksheet $hoja, int $fila, string $etiqueta, mixed $valor, bool $destacarValor = false): void
    {
        $hoja->setCellValue('A'.$fila, $etiqueta);
        $hoja->setCellValue('B'.$fila, $valor);
        $hoja->getStyle('A'.$fila)->getFont()->setBold(true);
        if ($destacarValor) {
            $hoja->getStyle('B'.$fila)->getFont()->setBold(true)->setSize(12);
            $hoja->getStyle('B'.$fila)->getFont()->getColor()->setRGB(self::AZUL);
        }
    }

    public function formatoClp(Worksheet $hoja, string $celdas): void
    {
        $hoja->getStyle($celdas)->getNumberFormat()->setFormatCode(self::CLP_FORMAT);
    }

    public function escribirClp(Worksheet $hoja, string $celda, int $monto): void
    {
        $hoja->setCellValue($celda, $monto);
        $this->formatoClp($hoja, $celda);
    }

    public function escribirFecha(Worksheet $hoja, string $celda, string $fechaYmd): void
    {
        if ($fechaYmd === '') {
            return;
        }
        $dt = \DateTimeImmutable::createFromFormat('Y-m-d', $fechaYmd) ?: \DateTimeImmutable::createFromFormat('Y-m-d\TH:i:sP', $fechaYmd);
        if ($dt === false) {
            $hoja->setCellValue($celda, $fechaYmd);

            return;
        }
        $hoja->setCellValue($celda, Date::PHPToExcel($dt));
        $hoja->getStyle($celda)->getNumberFormat()->setFormatCode(self::FECHA_FORMAT);
    }

    public function escribirFechaHoraIso(Worksheet $hoja, string $celda, ?string $iso): void
    {
        if ($iso === null || $iso === '') {
            return;
        }
        try {
            $dt = new \DateTimeImmutable($iso);
            $hoja->setCellValue($celda, Date::PHPToExcel($dt));
            $hoja->getStyle($celda)->getNumberFormat()->setFormatCode(self::FECHA_HORA_FORMAT);
        } catch (\Exception) {
            $hoja->setCellValue($celda, $iso);
        }
    }

    public function escribirTexto(Worksheet $hoja, string $celda, string $texto): void
    {
        $hoja->setCellValueExplicit($celda, $texto, DataType::TYPE_STRING);
    }

    /**
     * @param  list<string>  $encabezados
     * @return int fila de inicio de datos (debajo del encabezado)
     */
    public function encabezadoTabla(Worksheet $hoja, int $fila, array $encabezados, string $colInicio = 'A'): int
    {
        $col = $colInicio;
        foreach ($encabezados as $titulo) {
            $hoja->setCellValue($col.$fila, $titulo);
            $col++;
        }
        $colFin = chr(ord($colInicio) + count($encabezados) - 1);
        $rango = "{$colInicio}{$fila}:{$colFin}{$fila}";
        $hoja->getStyle($rango)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::AZUL]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders' => ['bottom' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['rgb' => self::DORADO]]],
        ]);
        $hoja->freezePane($colInicio.($fila + 1));

        return $fila + 1;
    }

    public function filasAlternadas(Worksheet $hoja, int $filaInicio, int $filaFin, int $numCols): void
    {
        $colFin = chr(ord('A') + $numCols - 1);
        for ($f = $filaInicio; $f <= $filaFin; $f++) {
            if (($f - $filaInicio) % 2 === 1) {
                $hoja->getStyle("A{$f}:{$colFin}{$f}")->applyFromArray([
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::FONDO_FILA]],
                ]);
            }
        }
    }

    public function autofiltroSiHayDatos(Worksheet $hoja, int $filaEncabezado, int $filaUltima, int $numCols): void
    {
        if ($filaUltima < $filaEncabezado + 1) {
            return;
        }
        $colFin = chr(ord('A') + $numCols - 1);
        $hoja->setAutoFilter("A{$filaEncabezado}:{$colFin}{$filaUltima}");
    }

    public function anchoColumnasLegible(Worksheet $hoja, array $anchosPorColumna): void
    {
        foreach ($anchosPorColumna as $col => $ancho) {
            $hoja->getColumnDimension($col)->setWidth($ancho);
        }
    }

    public function mensajeVacio(Worksheet $hoja, int $fila, string $mensaje, int $numCols = 7): void
    {
        $colFin = chr(ord('A') + $numCols - 1);
        $hoja->mergeCells("A{$fila}:{$colFin}{$fila}");
        $hoja->setCellValue('A'.$fila, $mensaje);
        $hoja->getStyle("A{$fila}")->applyFromArray([
            'font' => ['italic' => true, 'color' => ['rgb' => '555555']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'wrapText' => true],
        ]);
        $hoja->getRowDimension($fila)->setRowHeight(36);
    }
}