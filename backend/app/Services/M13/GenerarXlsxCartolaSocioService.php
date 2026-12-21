<?php

namespace App\Services\M13;

use App\Models\ReporteSocioSolicitud;
use App\Models\Socio;
use App\Services\M04\SaludCupoProyeccionService;
use App\Services\M07\AporteIndividualCartolaProyeccionService;
use App\Services\M10\CartolaSaludConsultaService;
use App\Services\M14\M14ResolucionVersionService;
use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

final class GenerarXlsxCartolaSocioService
{
    private const COLS_SALUD = 7;

    private const COLS_APORTES = 7;

    private const COLS_AYUDAS = 7;

    public function __construct(
        private readonly CartolaSaludConsultaService $cartolaM10,
        private readonly SaludCupoProyeccionService $cupoM04,
        private readonly AporteIndividualCartolaProyeccionService $aportesM07,
        private readonly CartolaSocioXlsxPresentacion $layout,
    ) {}

    public function generarYGuardar(ReporteSocioSolicitud $solicitud, Socio $socio, string $rutaAbsoluta): void
    {
        $secciones = $solicitud->secciones ?? [];
        $anio = (int) $solicitud->anio;
        $mes = isset($solicitud->parametros['mes']) ? (int) $solicitud->parametros['mes'] : null;
        $bonoOrdenId = isset($solicitud->parametros['bono_orden_id'])
            ? (int) $solicitud->parametros['bono_orden_id']
            : null;

        $libro = new Spreadsheet;
        $this->layout->prepararLibro($libro);

        $ctx = [
            'anio' => $anio,
            'mes' => $mes,
            'bono_orden_id' => $bonoOrdenId,
            'secciones' => $secciones,
            'periodo_etiqueta' => $this->etiquetaPeriodo($anio, $mes),
            'emision' => Carbon::now(M14ResolucionVersionService::TZ),
        ];

        $resumenSalud = in_array('salud', $secciones, true)
            ? $this->cupoM04->resumenCupo($socio, $anio)
            : null;
        $movimientosSalud = in_array('salud', $secciones, true)
            ? $this->cartolaM10->movimientosSaludParaExport($socio, $anio, $mes)
            : [];
        $movimientosAyudas = in_array('ayudas', $secciones, true)
            ? $this->cartolaM10->movimientosAyudasParaExport($socio, $anio, $mes, $bonoOrdenId)
            : [];
        $resumenAportes = in_array('aportes', $secciones, true)
            ? $this->aportesM07->resumenSeccion($socio, $anio)
            : null;
        $resumenAyudas = in_array('ayudas', $secciones, true)
            ? $this->cartolaM10->resumen($socio, $anio)['ayudas']
            : null;

        $idx = 0;
        $hojaResumen = $libro->getActiveSheet();
        $hojaResumen->setTitle('Resumen');
        $this->pintarResumen($hojaResumen, $ctx, $resumenSalud, $resumenAportes, $resumenAyudas, $secciones);
        $idx++;

        if (in_array('salud', $secciones, true)) {
            $hoja = $libro->createSheet($idx);
            $hoja->setTitle('Salud');
            $this->pintarSalud($hoja, $ctx, $movimientosSalud);
            $idx++;
        }

        if (in_array('ayudas', $secciones, true)) {
            $hoja = $libro->createSheet($idx);
            $hoja->setTitle('Ayudas y bonos');
            $this->pintarAyudas($hoja, $ctx, $movimientosAyudas);
            $idx++;
        }

        if (in_array('aportes', $secciones, true)) {
            $hoja = $idx === 1 ? $libro->createSheet($idx) : $libro->createSheet($idx);
            $hoja->setTitle('Aportes');
            $this->pintarAportes($hoja, $ctx, $socio);
        }

        $libro->setActiveSheetIndex(0);
        (new Xlsx($libro))->save($rutaAbsoluta);
    }

    /**
     * @param  list<string>  $secciones
     * @param  array<string, mixed>|null  $resumenSalud
     * @param  array<string, mixed>|null  $resumenAportes
     * @param  array<string, mixed>|null  $resumenAyudas
     */
    private function pintarResumen(
        Worksheet $hoja,
        array $ctx,
        ?array $resumenSalud,
        ?array $resumenAportes,
        ?array $resumenAyudas,
        array $secciones,
    ): void {
        $this->layout->pintarBandaTitulo($hoja, 'Cartola individual del socio', 6);
        $f = 3;
        $hoja->setCellValue('A'.$f, CartolaSocioXlsxPresentacion::INSTITUCION);
        $hoja->getStyle('A'.$f)->getFont()->setItalic(true);
        $f++;
        $this->layout->etiquetaValor($hoja, $f++, 'Período consultado', $ctx['periodo_etiqueta']);
        $this->layout->etiquetaValor(
            $hoja,
            $f++,
            'Fecha de emisión (Chile)',
            $ctx['emision']->format('d/m/Y H:i'),
        );
        $nombres = array_map(fn (string $s) => match ($s) {
            'salud' => 'Salud (reembolsos y cupo)',
            'ayudas' => 'Ayudas y bonos acreditados',
            'aportes' => 'Aportes municipales',
            default => ucfirst($s),
        }, $secciones);
        $this->layout->etiquetaValor($hoja, $f++, 'Secciones incluidas', implode(' · ', $nombres));
        $filtro = $ctx['mes'] !== null
            ? sprintf('Mes %02d de %d', $ctx['mes'], $ctx['anio'])
            : 'Año completo';
        if (! empty($ctx['bono_orden_id'])) {
            $filtro .= sprintf(' · Bono orden #%d', (int) $ctx['bono_orden_id']);
        }
        $this->layout->etiquetaValor($hoja, $f++, 'Filtros aplicados', $filtro);

        $f++;
        $hoja->setCellValue('A'.$f, 'Estado de fuentes');
        $hoja->getStyle('A'.$f)->getFont()->setBold(true)->setSize(12);
        $f++;
        if (in_array('salud', $secciones, true)) {
            $this->layout->etiquetaValor($hoja, $f++, 'Fuente salud (M10/M04)', 'Disponible');
        }
        if (in_array('ayudas', $secciones, true)) {
            $this->layout->etiquetaValor($hoja, $f++, 'Fuente ayudas/bonos (M09/M10)', 'Disponible');
        }
        if (in_array('aportes', $secciones, true) && $resumenAportes !== null) {
            $estado = match ($resumenAportes['estado'] ?? '') {
                'DISPONIBLE' => 'Disponible',
                'INTEGRACION_DESHABILITADA' => 'Integración deshabilitada',
                default => (string) ($resumenAportes['estado'] ?? '—'),
            };
            $this->layout->etiquetaValor($hoja, $f++, 'Fuente aportes (M07)', $estado);
        }

        if ($resumenSalud !== null) {
            $f++;
            $hoja->setCellValue('A'.$f, 'Cupo anual de salud');
            $hoja->getStyle('A'.$f)->getFont()->setBold(true)->setSize(12);
            $hoja->getStyle('A'.$f)->getFont()->getColor()->setRGB('276693');
            $f++;
            $this->layout->etiquetaValor($hoja, $f, 'Disponible anual CLP', (int) $resumenSalud['disponible_clp'], true);
            $this->layout->formatoClp($hoja, 'B'.$f);
            $f++;
            $this->layout->etiquetaValor($hoja, $f++, 'Tope anual CLP', (int) $resumenSalud['tope_clp']);
            $this->layout->formatoClp($hoja, 'B'.($f - 1));
            $this->layout->etiquetaValor($hoja, $f++, 'Reservado CLP', (int) $resumenSalud['reservado_clp']);
            $this->layout->formatoClp($hoja, 'B'.($f - 1));
            $this->layout->etiquetaValor($hoja, $f++, 'Consumo neto anual CLP', (int) $resumenSalud['consumo_neto_clp']);
            $this->layout->formatoClp($hoja, 'B'.($f - 1));
        }

        if ($resumenAyudas !== null && in_array('ayudas', $secciones, true)) {
            $f++;
            $hoja->setCellValue('A'.$f, 'Ayudas y bonos acreditados (año)');
            $hoja->getStyle('A'.$f)->getFont()->setBold(true)->setSize(12);
            $f++;
            $this->layout->etiquetaValor($hoja, $f++, 'Total acreditado CLP', (int) ($resumenAyudas['total_acreditado_clp'] ?? 0));
            $this->layout->formatoClp($hoja, 'B'.($f - 1));
        }

        $this->layout->anchoColumnasLegible($hoja, ['A' => 32, 'B' => 22, 'C' => 14]);
    }

    /**
     * @param  list<array<string, mixed>>  $movimientos
     */
    private function pintarSalud(Worksheet $hoja, array $ctx, array $movimientos): void
    {
        $this->layout->pintarBandaTitulo($hoja, 'Detalle · Salud', self::COLS_SALUD);
        $f = 3;
        $this->layout->etiquetaValor($hoja, $f++, 'Período consultado', $ctx['periodo_etiqueta']);

        $subtotal = array_sum(array_map(fn (array $m) => (int) ($m['importe_clp'] ?? 0), $movimientos));
        $f++;
        $this->layout->etiquetaValor(
            $hoja,
            $f++,
            $ctx['mes'] !== null ? 'Suma de movimientos listados (filtro mes) CLP' : 'Suma de movimientos listados en el año CLP',
            $subtotal,
        );
        $this->layout->formatoClp($hoja, 'B'.($f - 1));

        $filaEncabezado = $f + 1;
        $encabezados = ['Fecha', 'Concepto', 'Medio', 'Referencia / folio', 'Monto CLP', 'Saldo tras pago CLP', 'Recepción'];
        $filaDatos = $this->layout->encabezadoTabla($hoja, $filaEncabezado, $encabezados);
        $this->layout->anchoColumnasLegible($hoja, [
            'A' => 12, 'B' => 28, 'C' => 14, 'D' => 16, 'E' => 14, 'F' => 18, 'G' => 18,
        ]);

        if ($movimientos === []) {
            $this->layout->mensajeVacio(
                $hoja,
                $filaDatos,
                'No hay movimientos de salud para el período seleccionado.',
                self::COLS_SALUD,
            );

            return;
        }

        $fila = $filaDatos;
        foreach ($movimientos as $mov) {
            $this->layout->escribirFecha($hoja, 'A'.$fila, (string) ($mov['fecha_efectiva'] ?? ''));
            $hoja->setCellValue('B'.$fila, $mov['concepto'] ?? '');
            $hoja->setCellValue('C'.$fila, $mov['medio'] ?? '');
            $this->layout->escribirTexto($hoja, 'D'.$fila, (string) ($mov['referencia'] ?? ''));
            $this->layout->escribirClp($hoja, 'E'.$fila, (int) ($mov['importe_clp'] ?? 0));
            if ($mov['saldo_resultante_clp'] !== null) {
                $this->layout->escribirClp($hoja, 'F'.$fila, (int) $mov['saldo_resultante_clp']);
            }
            $hoja->setCellValue('G'.$fila, $mov['recepcion_etiqueta'] ?? '');
            $fila++;
        }

        $ultima = $fila - 1;
        $this->layout->filasAlternadas($hoja, $filaDatos, $ultima, self::COLS_SALUD);
        $this->layout->autofiltroSiHayDatos($hoja, $filaEncabezado, $ultima, self::COLS_SALUD);
    }

    /**
     * @param  list<array<string, mixed>>  $movimientos
     */
    private function pintarAyudas(Worksheet $hoja, array $ctx, array $movimientos): void
    {
        $this->layout->pintarBandaTitulo($hoja, 'Detalle · Ayudas y bonos', self::COLS_AYUDAS);
        $f = 3;
        $this->layout->etiquetaValor($hoja, $f++, 'Período consultado', $ctx['periodo_etiqueta']);
        if (! empty($ctx['bono_orden_id'])) {
            $this->layout->etiquetaValor($hoja, $f++, 'Bono seleccionado (orden)', (int) $ctx['bono_orden_id']);
        }

        $subtotal = array_sum(array_map(fn (array $m) => (int) ($m['importe_clp'] ?? 0), $movimientos));
        $f++;
        $etiquetaSuma = ! empty($ctx['bono_orden_id'])
            ? 'Suma del bono seleccionado CLP'
            : ($ctx['mes'] !== null ? 'Suma de ayudas listadas (filtro mes) CLP' : 'Suma de ayudas listadas en el año CLP');
        $this->layout->etiquetaValor(
            $hoja,
            $f++,
            $etiquetaSuma,
            $subtotal,
        );
        $this->layout->formatoClp($hoja, 'B'.($f - 1));

        $filaEncabezado = $f + 1;
        $encabezados = ['Fecha', 'Concepto', 'Medio', 'Folio origen', 'Monto CLP', 'Estado', 'Referencia pago'];
        $filaDatos = $this->layout->encabezadoTabla($hoja, $filaEncabezado, $encabezados);
        $this->layout->anchoColumnasLegible($hoja, [
            'A' => 12, 'B' => 28, 'C' => 14, 'D' => 16, 'E' => 14, 'F' => 14, 'G' => 18,
        ]);

        if ($movimientos === []) {
            $this->layout->mensajeVacio(
                $hoja,
                $filaDatos,
                'No hay ayudas o bonos acreditados para el período seleccionado.',
                self::COLS_AYUDAS,
            );

            return;
        }

        $fila = $filaDatos;
        foreach ($movimientos as $mov) {
            $this->layout->escribirFecha($hoja, 'A'.$fila, (string) ($mov['fecha_efectiva'] ?? ''));
            $hoja->setCellValue('B'.$fila, $mov['concepto'] ?? '');
            $hoja->setCellValue('C'.$fila, $mov['medio'] ?? 'transferencia');
            $this->layout->escribirTexto($hoja, 'D'.$fila, (string) ($mov['folio'] ?? $mov['folio_origen'] ?? ''));
            $this->layout->escribirClp($hoja, 'E'.$fila, (int) ($mov['importe_clp'] ?? 0));
            $hoja->setCellValue('F'.$fila, $mov['estado_etiqueta'] ?? 'Acreditado');
            $this->layout->escribirTexto($hoja, 'G'.$fila, (string) ($mov['referencia'] ?? ''));
            $fila++;
        }

        $ultima = $fila - 1;
        $this->layout->filasAlternadas($hoja, $filaDatos, $ultima, self::COLS_AYUDAS);
        $this->layout->autofiltroSiHayDatos($hoja, $filaEncabezado, $ultima, self::COLS_AYUDAS);
    }

    private function pintarAportes(Worksheet $hoja, array $ctx, Socio $socio): void
    {
        $this->layout->pintarBandaTitulo($hoja, 'Detalle · Aportes municipales', self::COLS_APORTES);
        $f = 3;
        $this->layout->etiquetaValor($hoja, $f++, 'Período consultado', $ctx['periodo_etiqueta']);

        $resumen = $this->aportesM07->resumenSeccion($socio, $ctx['anio']);
        if (($resumen['estado'] ?? '') === 'INTEGRACION_DESHABILITADA') {
            $this->layout->mensajeVacio(
                $hoja,
                $f + 2,
                'La integración de aportes no está disponible en este entorno.',
                self::COLS_APORTES,
            );

            return;
        }

        $filaEncabezado = $f + 1;
        $encabezados = [
            'Período',
            'Monto propio CLP',
            'Último publicado CLP',
            'Estado publicación',
            'Estado individual',
            'Versión',
            'Publicado',
        ];
        $filaDatos = $this->layout->encabezadoTabla($hoja, $filaEncabezado, $encabezados);
        $this->layout->anchoColumnasLegible($hoja, [
            'A' => 12, 'B' => 16, 'C' => 18, 'D' => 18, 'E' => 20, 'F' => 10, 'G' => 18,
        ]);

        $page = 1;
        $fila = $filaDatos;
        $totalFilas = 0;
        do {
            $lote = $this->aportesM07->listar($socio, $ctx['anio'], $ctx['mes'], null, $page, 100, null);
            foreach ($lote['data'] as $row) {
                $hoja->setCellValue('A'.$fila, $row['periodo']);
                if ($row['monto_propio_clp'] !== null) {
                    $this->layout->escribirClp($hoja, 'B'.$fila, (int) $row['monto_propio_clp']);
                }
                if ($row['monto_ultimo_publicado_clp'] !== null) {
                    $this->layout->escribirClp($hoja, 'C'.$fila, (int) $row['monto_ultimo_publicado_clp']);
                }
                $hoja->setCellValue('D'.$fila, $row['estado_etiqueta']);
                $hoja->setCellValue('E'.$fila, $row['estado_individual'] ?? '');
                if ($row['version_publicada'] !== null) {
                    $hoja->setCellValue('F'.$fila, (int) $row['version_publicada']);
                }
                $this->layout->escribirFechaHoraIso($hoja, 'G'.$fila, $row['publicado_at'] ?? null);
                $fila++;
                $totalFilas++;
            }
            $page++;
            $total = (int) ($lote['meta']['total'] ?? 0);
        } while (($page - 1) * 100 < $total);

        if ($totalFilas === 0) {
            $this->layout->mensajeVacio(
                $hoja,
                $filaDatos,
                'No hay períodos de aportes para el filtro seleccionado.',
                self::COLS_APORTES,
            );

            return;
        }

        $ultima = $fila - 1;
        $this->layout->filasAlternadas($hoja, $filaDatos, $ultima, self::COLS_APORTES);
        $this->layout->autofiltroSiHayDatos($hoja, $filaEncabezado, $ultima, self::COLS_APORTES);
    }

    private function etiquetaPeriodo(int $anio, ?int $mes): string
    {
        if ($mes !== null && $mes >= 1 && $mes <= 12) {
            return sprintf('%04d-%02d', $anio, $mes);
        }

        return (string) $anio;
    }
}