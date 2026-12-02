<?php

declare(strict_types=1);

if ($argc < 6) {
    fwrite(STDERR, "Uso: php verify_e2e_m13_export_con09_xlsx.php <ruta.xlsx> <periodo> <ultimo_pub_clp> <salud_clp> <monto_tercero_clp>\n");
    exit(2);
}

[, $ruta, $periodo, $ultimoPub, $saludMonto, $montoTercero] = $argv;

$root = dirname(__DIR__);
require $root.'/vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\IOFactory;

if (! is_file($ruta)) {
    fwrite(STDERR, "Archivo no encontrado: {$ruta}\n");
    exit(1);
}

$libro = IOFactory::load($ruta);
$aportes = $libro->getSheetByName('Aportes');
$salud = $libro->getSheetByName('Salud');
if ($aportes === null || $salud === null) {
    fwrite(STDERR, "Faltan hojas Salud o Aportes\n");
    exit(1);
}

$ok = true;
$etiqueta = (string) $aportes->getCell('D5')->getValue();
$ultimo = (int) $aportes->getCell('C5')->getValue();
$per = (string) $aportes->getCell('A5')->getValue();
$propio = $aportes->getCell('B5')->getValue();

if ($per !== $periodo) {
    fwrite(STDERR, "Período inesperado: {$per}\n");
    $ok = false;
}
if ($ultimo !== (int) $ultimoPub) {
    fwrite(STDERR, "Último publicado inesperado: {$ultimo}\n");
    $ok = false;
}
if ($etiqueta !== 'En revisión') {
    fwrite(STDERR, "Etiqueta estado inesperada: {$etiqueta}\n");
    $ok = false;
}
if ($propio !== null && $propio !== '') {
    fwrite(STDERR, "Monto propio debería estar vacío en revisión\n");
    $ok = false;
}

$highest = $salud->getHighestRow();
$encontradoSalud = false;
for ($f = 11; $f <= $highest; $f++) {
    $monto = $salud->getCell('E'.$f)->getValue();
    if ($monto !== null && (int) $monto === (int) $saludMonto) {
        $encontradoSalud = true;
    }
}
if (! $encontradoSalud) {
    fwrite(STDERR, "No se encontró movimiento salud por {$saludMonto} CLP\n");
    $ok = false;
}

$highestA = $aportes->getHighestRow();
for ($f = 5; $f <= $highestA; $f++) {
    $c = (int) ($aportes->getCell('C'.$f)->getValue() ?: 0);
    $b = $aportes->getCell('B'.$f)->getValue();
    if ($c === (int) $montoTercero || ($b !== null && (int) $b === (int) $montoTercero)) {
        fwrite(STDERR, "Aparece monto de tercero en fila {$f}\n");
        $ok = false;
    }
}

if (! $ok) {
    exit(1);
}

echo "VERIFY_M13_EXPORT_CON09_OK\n";