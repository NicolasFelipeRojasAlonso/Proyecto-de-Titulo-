<?php

namespace App\Services\Aportes;

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

final class LectorNominaXlsx
{
    /**
     * @param  array<string, mixed>  $perfil
     * @return list<array{
     *   hoja: string,
     *   numero_fila: int,
     *   valores: array<string, mixed>,
     *   formulas: array<string, bool>
     * }>
     */
    public function filasDesdeRuta(string $rutaAbsoluta, array $perfil): array
    {
        $hojaNombre = (string) $perfil['hoja'];
        $filaEncabezado = (int) $perfil['fila_encabezado'];
        $encabezadosEsperados = $perfil['encabezados'];
        $columnas = $perfil['columnas'];

        try {
            $spreadsheet = IOFactory::load($rutaAbsoluta);
        } catch (\Throwable) {
            throw new \DomainException('El archivo no es un libro Excel válido.');
        }

        $hoja = $spreadsheet->getSheetByName($hojaNombre);
        if (! $hoja instanceof Worksheet) {
            throw new \DomainException("La hoja «{$hojaNombre}» no existe en el archivo.");
        }

        $this->validarEncabezados($hoja, $filaEncabezado, $encabezadosEsperados, $columnas);

        $maxFilas = (int) config('bienestar.aportes.max_filas', 10_000);
        $ultimaFila = min($hoja->getHighestDataRow(), $filaEncabezado + $maxFilas);
        $filas = [];

        for ($numero = $filaEncabezado + 1; $numero <= $ultimaFila; $numero++) {
            $valores = [];
            $formulas = [];
            $vacia = true;

            foreach ($columnas as $campo => $columnaLetra) {
                $coordenada = $columnaLetra.$numero;
                $celda = $hoja->getCell($coordenada);
                $raw = $celda->getValue();
                $formulas[$campo] = $celda->getDataType() === DataType::TYPE_FORMULA;
                if ($campo === 'fecha_pago' && $raw !== null && $raw !== '') {
                    $valores[$campo] = $this->valorFecha($celda);
                } else {
                    $valores[$campo] = is_string($raw) ? trim($raw) : $raw;
                }
                if ($valores[$campo] !== null && $valores[$campo] !== '') {
                    $vacia = false;
                }
            }

            if ($vacia) {
                continue;
            }

            $filas[] = [
                'hoja' => $hojaNombre,
                'numero_fila' => $numero,
                'valores' => $valores,
                'formulas' => $formulas,
            ];
        }

        return $filas;
    }

    /**
     * @param  array<string, string>  $encabezadosEsperados
     * @param  array<string, string>  $columnas
     */
    private function validarEncabezados(
        Worksheet $hoja,
        int $filaEncabezado,
        array $encabezadosEsperados,
        array $columnas,
    ): void {
        foreach ($encabezadosEsperados as $campo => $textoEsperado) {
            $columnaLetra = $columnas[$campo] ?? null;
            if ($columnaLetra === null) {
                continue;
            }
            $celda = $hoja->getCell($columnaLetra.$filaEncabezado);
            $valor = strtolower(trim((string) $celda->getValue()));
            if ($valor !== strtolower($textoEsperado)) {
                throw new \DomainException('El encabezado del archivo no coincide con el perfil de nómina configurado.');
            }
        }
    }

  /** @return string|null */
    private function valorFecha(\PhpOffice\PhpSpreadsheet\Cell\Cell $celda): mixed
    {
        if ($celda->getDataType() === DataType::TYPE_FORMULA) {
            return $celda->getCalculatedValue();
        }
        $valor = $celda->getValue();
        if (\PhpOffice\PhpSpreadsheet\Shared\Date::isDateTime($celda)) {
            return \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($valor)->format('Y-m-d');
        }

        return is_string($valor) ? trim($valor) : $valor;
    }

    public static function columnaLetra(string $campo, array $perfil): string
    {
        return (string) ($perfil['columnas'][$campo] ?? '?');
    }
}