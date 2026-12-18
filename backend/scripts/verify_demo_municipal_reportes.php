<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$metaPath = $root.'/database/.demo_municipal_peralillo_meta.json';
if (! is_readable($metaPath)) {
    fwrite(STDERR, "Ejecute primero php scripts/prepare_demo_municipal_sqlite.php\n");
    exit(2);
}
$meta = json_decode(file_get_contents($metaPath), true, 512, JSON_THROW_ON_ERROR);

$apiBase = getenv('VERIFY_API_BASE') ?: 'http://127.0.0.1:8010';

function req(string $method, string $url, ?array $json = null, ?string $token = null): array
{
    $ch = curl_init($url);
    $headers = ['Accept: application/json'];
    if ($token) {
        $headers[] = 'Authorization: Bearer '.$token;
    }
    if ($json !== null) {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($json, JSON_THROW_ON_ERROR));
    }
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 120,
    ]);
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($body === false) {
        throw new RuntimeException(curl_error($ch));
    }

    return ['code' => $code, 'body' => json_decode($body, true) ?? $body];
}

function login(string $apiBase, string $email, string $password): string
{
    $r = req('POST', $apiBase.'/api/auth/login', [
        'email' => $email,
        'password' => $password,
        'perfil' => 'directorio',
    ]);
    if ($r['code'] !== 200 || empty($r['body']['token'])) {
        throw new RuntimeException("login {$email} HTTP {$r['code']}");
    }

    return $r['body']['token'];
}

function permisos(string $apiBase, string $token): array
{
    $r = req('GET', $apiBase.'/api/auth/me', null, $token);
    if ($r['code'] !== 200) {
        throw new RuntimeException('auth/me '.$r['code']);
    }
    $out = [];
    foreach ($r['body']['capacidades_m11']['permisos'] ?? [] as $p) {
        $out[] = $p['codigo'];
    }

    return $out;
}

function esperarReporte(string $apiBase, string $token, string $reporteId): void
{
    for ($i = 0; $i < 60; $i++) {
        $r = req('GET', $apiBase.'/api/directorio/reportes/'.$reporteId, null, $token);
        if ($r['code'] === 200 && ($r['body']['data']['estado'] ?? '') === 'LISTO') {
            return;
        }
        usleep(250_000);
    }
    throw new RuntimeException('reporte no LISTO');
}

$adminToken = login($apiBase, $meta['admin'], $meta['clave']);
$adminPerms = permisos($apiBase, $adminToken);
foreach (['socios.ficha.consultar', 'cartola.cartola.consultar', 'cartola.movimiento.consultar', 'reportes.reporte.exportar'] as $need) {
    if (! in_array($need, $adminPerms, true)) {
        throw new RuntimeException("admin sin {$need}");
    }
}

$tesoToken = login($apiBase, $meta['tesoreria'], $meta['clave']);
$tesoPerms = permisos($apiBase, $tesoToken);
foreach (['cartola.cartola.consultar', 'cartola.movimiento.consultar', 'finanzas.pago.consultar'] as $need) {
    if (! in_array($need, $tesoPerms, true)) {
        throw new RuntimeException("tesorería sin {$need}");
    }
}
if (in_array('reportes.reporte.exportar', $tesoPerms, true)) {
    throw new RuntimeException('tesorería no debe tener reportes.reporte.exportar');
}

$socioId = (int) $meta['socio_id'];
$anio = (int) $meta['anio'];

$resumen = req('GET', $apiBase."/api/directorio/socios/{$socioId}/cartola/resumen?anio={$anio}", null, $adminToken);
if ($resumen['code'] !== 200) {
    throw new RuntimeException('resumen '.$resumen['code']);
}
$revision = $resumen['body']['data']['revision_cartola'];
$consumo = (int) ($resumen['body']['data']['salud']['consumo_neto_clp'] ?? 0);
$esperado = (int) $meta['consumo_esperado_clp'];
if ($consumo !== $esperado) {
    throw new RuntimeException("consumo {$consumo} != esperado {$esperado}");
}

$mov = req('GET', $apiBase."/api/directorio/socios/{$socioId}/cartola/movimientos?anio={$anio}&seccion=salud&per_page=50", null, $adminToken);
if ($mov['code'] !== 200) {
    throw new RuntimeException('movimientos '.$mov['code']);
}
$filasUi = count($mov['body']['data'] ?? []);

$exp = req('POST', $apiBase."/api/directorio/socios/{$socioId}/reportes/cartola", [
    'tipo' => 'CARTOLA_SOCIO',
    'anio' => $anio,
    'secciones' => ['salud'],
    'revision_cartola' => $revision,
], $adminToken);
if ($exp['code'] !== 201 && $exp['code'] !== 200) {
    throw new RuntimeException('export '.$exp['code'].' '.json_encode($exp['body']));
}
$reporteId = $exp['body']['data']['reporte_id'];
esperarReporte($apiBase, $adminToken, $reporteId);

$dl = curl_init($apiBase."/api/directorio/reportes/{$reporteId}/descarga");
curl_setopt_array($dl, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => ['Authorization: Bearer '.$adminToken, 'Accept: application/octet-stream'],
]);
$xlsx = curl_exec($dl);
if ($xlsx === false || strlen($xlsx) < 200) {
    throw new RuntimeException('descarga xlsx vacía');
}

$tmp = tempnam(sys_get_temp_dir(), 'muni');
file_put_contents($tmp, $xlsx);
require $root.'/vendor/autoload.php';
$book = PhpOffice\PhpSpreadsheet\IOFactory::load($tmp);
@unlink($tmp);
$hoja = $book->getSheetByName('Salud');
if ($hoja === null) {
    throw new RuntimeException('sin hoja Salud');
}
$sumaUi = 0;
foreach ($mov['body']['data'] ?? [] as $row) {
    $sumaUi += (int) ($row['importe_clp'] ?? 0);
}
$sumaXlsx = null;
for ($row = 1; $row <= 30; $row++) {
    $label = (string) $hoja->getCell("A{$row}")->getValue();
    if (str_contains($label, 'Suma de movimientos listados')) {
        $sumaXlsx = (int) round((float) $hoja->getCell("B{$row}")->getCalculatedValue());
        break;
    }
}
if ($sumaXlsx === null) {
    throw new RuntimeException('xlsx sin fila de suma salud');
}
if ($sumaUi > 0 && $sumaXlsx !== $sumaUi) {
    throw new RuntimeException("xlsx suma {$sumaXlsx} != ui {$sumaUi}");
}
$hojaResumen = $book->getSheetByName('Resumen');
$consumoXlsx = null;
if ($hojaResumen !== null) {
    for ($row = 1; $row <= 40; $row++) {
        if ((string) $hojaResumen->getCell("A{$row}")->getValue() === 'Consumo neto anual CLP') {
            $consumoXlsx = (int) round((float) $hojaResumen->getCell("B{$row}")->getCalculatedValue());
            break;
        }
    }
}
if ($consumoXlsx !== null && $consumoXlsx !== $consumo) {
    throw new RuntimeException("resumen xlsx consumo {$consumoXlsx} != api {$consumo}");
}

$revAyudas = $resumen['body']['data']['ayudas']['revision_cartola'] ?? ($meta['revision_cartola_ayudas'] ?? null);
if ($revAyudas === null || $revAyudas === '') {
    throw new RuntimeException('sin revision_cartola_ayudas');
}
$movAyudas = req('GET', $apiBase."/api/directorio/socios/{$socioId}/cartola/movimientos?anio={$anio}&seccion=ayudas&per_page=50", null, $adminToken);
if ($movAyudas['code'] !== 200) {
    throw new RuntimeException('movimientos ayudas '.$movAyudas['code']);
}
$sumaAyudasUi = 0;
foreach ($movAyudas['body']['data'] ?? [] as $row) {
    $sumaAyudasUi += (int) ($row['importe_clp'] ?? 0);
}
$esperadoAyuda = (int) ($meta['ayuda_esperada_clp'] ?? 0);
if ($esperadoAyuda > 0 && $sumaAyudasUi !== $esperadoAyuda) {
    throw new RuntimeException("ayudas ui suma {$sumaAyudasUi} != esperado {$esperadoAyuda}");
}
$expAyudas = req('POST', $apiBase."/api/directorio/socios/{$socioId}/reportes/cartola", [
    'tipo' => 'CARTOLA_SOCIO',
    'anio' => $anio,
    'secciones' => ['ayudas'],
    'revision_cartola_ayudas' => $revAyudas,
], $adminToken);
if ($expAyudas['code'] !== 201 && $expAyudas['code'] !== 200) {
    throw new RuntimeException('export ayudas '.$expAyudas['code'].' '.json_encode($expAyudas['body']));
}
$reporteAyudasId = $expAyudas['body']['data']['reporte_id'];
esperarReporte($apiBase, $adminToken, $reporteAyudasId);
$dlAy = curl_init($apiBase."/api/directorio/reportes/{$reporteAyudasId}/descarga");
curl_setopt_array($dlAy, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => ['Authorization: Bearer '.$adminToken, 'Accept: application/octet-stream'],
]);
$xlsxAy = curl_exec($dlAy);
if ($xlsxAy === false || strlen($xlsxAy) < 200) {
    throw new RuntimeException('descarga xlsx ayudas vacía');
}
$tmpAy = tempnam(sys_get_temp_dir(), 'muni_ay');
file_put_contents($tmpAy, $xlsxAy);
$bookAy = PhpOffice\PhpSpreadsheet\IOFactory::load($tmpAy);
@unlink($tmpAy);
$hojaAy = $bookAy->getSheetByName('Ayudas y bonos');
if ($hojaAy === null) {
    throw new RuntimeException('sin hoja Ayudas y bonos');
}
$sumaAyudasXlsx = null;
for ($row = 1; $row <= 40; $row++) {
    $label = (string) $hojaAy->getCell("A{$row}")->getValue();
    if (str_contains($label, 'Suma de ayudas listadas')) {
        $sumaAyudasXlsx = (int) round((float) $hojaAy->getCell("B{$row}")->getCalculatedValue());
        break;
    }
}
if ($sumaAyudasXlsx === null) {
    throw new RuntimeException('xlsx sin fila de suma ayudas');
}
if ($sumaAyudasUi > 0 && $sumaAyudasXlsx !== $sumaAyudasUi) {
    throw new RuntimeException("ayudas xlsx suma {$sumaAyudasXlsx} != ui {$sumaAyudasUi}");
}

$bonoFiltroOk = 0;
$mesAyudas = (int) ($meta['ayudas_mes_demo'] ?? 0);
$bonosMes = $meta['bonos_demo_mes'] ?? [];
if ($mesAyudas >= 1 && count($bonosMes) >= 2) {
    $bonoMeta = $bonosMes[0];
    $ordenFiltro = (int) $bonoMeta['orden_id'];
    $importeFiltro = (int) $bonoMeta['importe_clp'];
    $movFiltro = req('GET', $apiBase."/api/directorio/socios/{$socioId}/cartola/movimientos?anio={$anio}&seccion=ayudas&mes={$mesAyudas}&bono_orden_id={$ordenFiltro}&per_page=50", null, $adminToken);
    if ($movFiltro['code'] !== 200 || count($movFiltro['body']['data'] ?? []) !== 1) {
        throw new RuntimeException('filtro bono UI no devolvió 1 fila');
    }
    if ((int) ($movFiltro['body']['data'][0]['importe_clp'] ?? 0) !== $importeFiltro) {
        throw new RuntimeException('importe filtro bono distinto al esperado');
    }
    $expFiltro = req('POST', $apiBase."/api/directorio/socios/{$socioId}/reportes/cartola", [
        'tipo' => 'CARTOLA_SOCIO',
        'anio' => $anio,
        'secciones' => ['ayudas'],
        'revision_cartola_ayudas' => $revAyudas,
        'mes' => $mesAyudas,
        'bono_orden_id' => $ordenFiltro,
    ], $adminToken);
    if ($expFiltro['code'] !== 201 && $expFiltro['code'] !== 200) {
        throw new RuntimeException('export ayudas filtro '.$expFiltro['code']);
    }
    $idFiltro = $expFiltro['body']['data']['reporte_id'];
    esperarReporte($apiBase, $adminToken, $idFiltro);
    $dlF = curl_init($apiBase."/api/directorio/reportes/{$idFiltro}/descarga");
    curl_setopt_array($dlF, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer '.$adminToken, 'Accept: application/octet-stream'],
    ]);
    $xlsxF = curl_exec($dlF);
    if ($xlsxF === false || strlen($xlsxF) < 200) {
        throw new RuntimeException('descarga xlsx filtro vacía');
    }
    $tmpF = tempnam(sys_get_temp_dir(), 'muni_bf');
    file_put_contents($tmpF, $xlsxF);
    $hojaF = PhpOffice\PhpSpreadsheet\IOFactory::load($tmpF)->getSheetByName('Ayudas y bonos');
    @unlink($tmpF);
  if ($hojaF === null) {
        throw new RuntimeException('xlsx filtro sin hoja ayudas');
    }
    $sumaFiltroXlsx = null;
    for ($row = 1; $row <= 40; $row++) {
        $label = (string) $hojaF->getCell("A{$row}")->getValue();
        if (str_contains($label, 'Suma del bono seleccionado') || str_contains($label, 'Suma de ayudas listadas')) {
            $sumaFiltroXlsx = (int) round((float) $hojaF->getCell("B{$row}")->getCalculatedValue());
            break;
        }
    }
    if ($sumaFiltroXlsx === null || $sumaFiltroXlsx !== $importeFiltro) {
        throw new RuntimeException("xlsx filtro bono {$sumaFiltroXlsx} != {$importeFiltro}");
    }
    $bonoFiltroOk = 1;
}

$tesoResumen = req('GET', $apiBase."/api/directorio/socios/{$socioId}/cartola/resumen?anio={$anio}", null, $tesoToken);
if ($tesoResumen['code'] !== 200) {
    throw new RuntimeException('tesorería resumen '.$tesoResumen['code']);
}
$expTeso = req('POST', $apiBase."/api/directorio/socios/{$socioId}/reportes/cartola", [
    'tipo' => 'CARTOLA_SOCIO',
    'anio' => $anio,
    'secciones' => ['salud'],
    'revision_cartola' => $revision,
], $tesoToken);
if ($expTeso['code'] !== 403) {
    throw new RuntimeException('tesorería export esperaba 403, got '.$expTeso['code']);
}

$git = $meta['git_ref'] ?? 'unknown';
$expTesoAyudas = req('POST', $apiBase."/api/directorio/socios/{$socioId}/reportes/cartola", [
    'tipo' => 'CARTOLA_SOCIO',
    'anio' => $anio,
    'secciones' => ['ayudas'],
    'revision_cartola_ayudas' => $revAyudas,
], $tesoToken);
if ($expTesoAyudas['code'] !== 403) {
    throw new RuntimeException('tesorería export ayudas esperaba 403, got '.$expTesoAyudas['code']);
}

echo "VERIFY_DEMO_MUNICIPAL_REPORTES_OK git={$git} socio={$socioId} consumo={$consumo} suma_ui={$sumaUi} suma_xlsx={$sumaXlsx} ayudas_suma_ui={$sumaAyudasUi} ayudas_suma_xlsx={$sumaAyudasXlsx} bono_filtro_ok={$bonoFiltroOk} tesoreria_export=403\n";