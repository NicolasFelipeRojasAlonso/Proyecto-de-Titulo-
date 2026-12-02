<?php

namespace App\Services\M13;

use App\Models\ReporteSocioSolicitud;
use App\Models\Socio;
use App\Services\M04\SaludCupoProyeccionService;
use App\Services\M07\AporteIndividualCartolaProyeccionService;
use App\Services\M10\CartolaSaludConsultaService;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

final class GenerarXlsxCartolaSocioService
{
    public function __construct(
        private readonly CartolaSaludConsultaService $cartolaM10,
        private readonly SaludCupoProyeccionService $cupoM04,
        private readonly AporteIndividualCartolaProyeccionService $aportesM07,
    ) {}

    public function generarYGuardar(ReporteSocioSolicitud $solicitud, Socio $socio, string $rutaAbsoluta): void
    {
        $secciones = $solicitud->secciones ?? [];
        $anio = (int) $solicitud->anio;
        $mes = isset($solicitud->parametros['mes']) ? (int) $solicitud->parametros['mes'] : null;

        $libro = new Spreadsheet;
        $hojaIdx = 0;

        if (in_array('salud', $secciones, true)) {
            $hoja = $hojaIdx === 0 ? $libro->getActiveSheet() : $libro->createSheet($hojaIdx);
            $hoja->setTitle('Salud');
            $this->pintarSalud($hoja, $socio, $anio, $mes);
            $hojaIdx++;
        }

        if (in_array('aportes', $secciones, true)) {
            $hoja = $hojaIdx === 0 ? $libro->getActiveSheet() : $libro->createSheet($hojaIdx);
            $hoja->setTitle('Aportes');
            $this->pintarAportes($hoja, $socio, $anio, $mes);
        }

        $writer = new Xlsx($libro);
        $writer->save($rutaAbsoluta);
    }

    private function pintarSalud(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $hoja, Socio $socio, int $anio, ?int $mes): void
    {
        $resumen = $this->cupoM04->resumenCupo($socio, $anio);
        $hoja->setCellValue('A1', 'Cartola salud');
        $hoja->setCellValue('A2', 'Año cupo');
        $hoja->setCellValue('B2', $anio);
        $hoja->setCellValue('A3', 'Tope anual CLP');
        $hoja->setCellValue('B3', (int) $resumen['tope_clp']);
        $hoja->setCellValue('A4', 'Reservado CLP');
        $hoja->setCellValue('B4', (int) $resumen['reservado_clp']);
        $hoja->setCellValue('A5', 'Consumo neto anual CLP');
        $hoja->setCellValue('B5', (int) $resumen['consumo_neto_clp']);
        $hoja->setCellValue('A6', 'Disponible anual CLP');
        $hoja->setCellValue('B6', (int) $resumen['disponible_clp']);

        $movimientos = $this->cartolaM10->movimientosSaludParaExport($socio, $anio, $mes);
        $subtotalHistorial = array_sum(array_column($movimientos, 'importe_clp'));

        $hoja->setCellValue('A8', 'Consumo neto anual CLP (M04)');
        $hoja->setCellValue('B8', (int) $resumen['consumo_neto_clp']);
        $hoja->setCellValue('A9', $mes !== null ? 'Suma visible movimientos filtrados CLP' : 'Suma visible movimientos del año CLP');
        $hoja->setCellValue('B9', $subtotalHistorial);

        $hoja->fromArray([
            ['Fecha', 'Concepto', 'Medio', 'Referencia', 'Monto CLP', 'Saldo tras pago CLP', 'Recepción'],
        ], null, 'A11');

        $fila = 12;
        foreach ($movimientos as $mov) {
            $hoja->setCellValue('A'.$fila, $mov['fecha_efectiva'] ?? '');
            $hoja->setCellValue('B'.$fila, $mov['concepto'] ?? '');
            $hoja->setCellValue('C'.$fila, $mov['medio'] ?? '');
            $ref = (string) ($mov['referencia'] ?? '');
            $hoja->setCellValueExplicit('D'.$fila, $ref, DataType::TYPE_STRING);
            $hoja->setCellValue('E'.$fila, (int) ($mov['importe_clp'] ?? 0));
            if ($mov['saldo_resultante_clp'] !== null) {
                $hoja->setCellValue('F'.$fila, (int) $mov['saldo_resultante_clp']);
            }
            $hoja->setCellValue('G'.$fila, $mov['recepcion_etiqueta'] ?? '');
            $fila++;
        }
    }

    private function pintarAportes(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $hoja, Socio $socio, int $anio, ?int $mes): void
    {
        $hoja->setCellValue('A1', 'Cartola aportes');
        $hoja->setCellValue('A2', 'Año');
        $hoja->setCellValue('B2', $anio);
        $hoja->fromArray([
            ['Período', 'Monto propio CLP', 'Último publicado CLP', 'Estado', 'Estado individual', 'Versión', 'Publicado'],
        ], null, 'A4');

        $page = 1;
        $fila = 5;
        do {
            $lote = $this->aportesM07->listar($socio, $anio, $mes, null, $page, 100, null);
            foreach ($lote['data'] as $row) {
                $hoja->setCellValue('A'.$fila, $row['periodo']);
                if ($row['monto_propio_clp'] !== null) {
                    $hoja->setCellValue('B'.$fila, (int) $row['monto_propio_clp']);
                }
                if ($row['monto_ultimo_publicado_clp'] !== null) {
                    $hoja->setCellValue('C'.$fila, (int) $row['monto_ultimo_publicado_clp']);
                }
                $hoja->setCellValue('D'.$fila, $row['estado_etiqueta']);
                $hoja->setCellValue('E'.$fila, $row['estado_individual'] ?? '');
                if ($row['version_publicada'] !== null) {
                    $hoja->setCellValue('F'.$fila, (int) $row['version_publicada']);
                }
                $hoja->setCellValue('G'.$fila, $row['publicado_at'] ?? '');
                $fila++;
            }
            $page++;
            $total = (int) ($lote['meta']['total'] ?? 0);
        } while (($page - 1) * 100 < $total);
    }
}