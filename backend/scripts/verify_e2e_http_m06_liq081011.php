<?php

declare(strict_types=1);

/**
 * HTTP E2E: LIQ-08, LIQ-10, LIQ-11 (requiere API en $argv[1] y DB desde prepare_e2e_m06_liq081011.php).
 */

$apiBase = rtrim($argv[1] ?? 'http://127.0.0.1:8015', '/');
$metaPath = dirname(__DIR__).'/database/.e2e_m06_liq081011_meta.json';
if (! is_readable($metaPath)) {
    fwrite(STDERR, "Ejecute primero: php scripts/prepare_e2e_m06_liq081011.php\n");
    exit(1);
}
$meta = json_decode(file_get_contents($metaPath), true, 512, JSON_THROW_ON_ERROR);

/**
 * @return array{status: int, json: ?array<string, mixed>, raw: string, headers: list<string>}
 */
function e2e_http(string $method, string $url, ?array $body, array $extraHeaders = []): array
{
    $headers = array_merge([
        'Accept: application/json',
        'Content-Type: application/json',
    ], $extraHeaders);
    $opts = [
        'method' => $method,
        'header' => implode("\r\n", $headers)."\r\n",
        'ignore_errors' => true,
    ];
    if ($body !== null) {
        $opts['content'] = json_encode($body, JSON_THROW_ON_ERROR);
    }
    $raw = (string) file_get_contents($url, false, stream_context_create(['http' => $opts]));
    $status = 0;
    $respHeaders = $http_response_header ?? [];
    if ($respHeaders !== [] && preg_match('/\s(\d{3})\s/', $respHeaders[0], $m)) {
        $status = (int) $m[1];
    }
    $json = json_decode($raw, true);
    if (! is_array($json)) {
        $json = null;
    }

    return ['status' => $status, 'json' => $json, 'raw' => $raw, 'headers' => $respHeaders];
}

/**
 * @return array{status: int, raw: string, headers: list<string>}
 */
function e2e_http_get(string $url, array $extraHeaders = []): array
{
    $headers = array_merge(['Accept: */*'], $extraHeaders);
    $raw = (string) file_get_contents($url, false, stream_context_create([
        'http' => [
            'method' => 'GET',
            'header' => implode("\r\n", $headers)."\r\n",
            'ignore_errors' => true,
        ],
    ]));
    $status = 0;
    $respHeaders = $http_response_header ?? [];
    if ($respHeaders !== [] && preg_match('/\s(\d{3})\s/', $respHeaders[0], $m)) {
        $status = (int) $m[1];
    }

    return ['status' => $status, 'raw' => $raw, 'headers' => $respHeaders];
}

function e2e_header_value(array $headers, string $name): ?string
{
    $prefix = strtolower($name).':';
    foreach ($headers as $h) {
        if (str_starts_with(strtolower($h), $prefix)) {
            return trim(substr($h, strlen($name) + 1));
        }
    }

    return null;
}

function fail(string $msg): never
{
    fwrite(STDERR, "VERIFY_M06_LIQ081011_FAIL: {$msg}\n");
    exit(1);
}

$login = e2e_http('POST', $apiBase.'/api/auth/login', [
    'email' => $meta['directorio_email'],
    'password' => $meta['directorio_password'],
], []);
$token = $login['json']['token'] ?? '';
if ($token === '') {
    fail('login directorio');
}

$auth = [
    'Authorization: Bearer '.$token,
    'Accept: application/json',
    'Content-Type: application/json',
];

/**
 * @return array{liquidacion_id: int, revision_id: int, version: int, huella: string}
 */
function confirmar_liquidacion_invierno(
    string $apiBase,
    array $auth,
    int $respaldoId,
    string $periodo,
    string $idemConf,
): array {
    $liq = e2e_http('POST', $apiBase.'/api/directorio/bonos-masivos/liquidaciones', [
        'beneficio_codigo' => 'INVIERNO',
        'periodo_clave' => $periodo,
        'fecha_corte' => substr($periodo, 0, 7).'-28',
        'fecha_referencia_regla' => substr($periodo, 0, 7).'-01',
        'respaldo_documento_id' => $respaldoId,
    ], $auth);
    if ($liq['status'] !== 201) {
        fail('crear liquidación '.$periodo.' status='.$liq['status']);
    }
    $liquidacionId = (int) ($liq['json']['data']['liquidacion_id'] ?? 0);

    $f = e2e_http('POST', $apiBase.'/api/directorio/bonos-masivos/liquidaciones/'.$liquidacionId.'/fuentes', [], $auth);
    if ($f['status'] !== 200) {
        fail('fuentes '.$periodo);
    }

    $calc = e2e_http('POST', $apiBase.'/api/directorio/bonos-masivos/liquidaciones/'.$liquidacionId.'/calcular', [], $auth);
    if ($calc['status'] !== 201) {
        fail('calcular '.$periodo);
    }
    $revisionId = (int) ($calc['json']['data']['revision_id'] ?? 0);

    $val = e2e_http('POST', $apiBase.'/api/directorio/bonos-masivos/liquidaciones/'.$liquidacionId.'/validar', [
        'revision_id' => $revisionId,
        'version_esperada' => 1,
    ], $auth);
    if ($val['status'] !== 200) {
        fail('validar '.$periodo);
    }
    $huella = (string) ($val['json']['data']['huella'] ?? '');

    $conf = e2e_http('POST', $apiBase.'/api/directorio/bonos-masivos/liquidaciones/'.$liquidacionId.'/confirmar', [
        'revision_id' => $revisionId,
        'version_esperada' => 2,
        'huella' => $huella,
        'evidencia_acuerdo_id' => 100,
    ], array_merge($auth, ['Idempotency-Key: '.$idemConf]));
    if ($conf['status'] !== 200) {
        fail('confirmar '.$periodo.' body='.$conf['raw']);
    }

    return [
        'liquidacion_id' => $liquidacionId,
        'revision_id' => $revisionId,
        'version' => 3,
        'huella' => $huella,
    ];
}

// --- LIQ-08 ---
$ctx8 = confirmar_liquidacion_invierno($apiBase, $auth, (int) $meta['respaldo_documento_id'], '2026-08', 'e2e-liq08-conf');
$desp = e2e_http('POST', $apiBase.'/api/directorio/bonos-masivos/liquidaciones/'.$ctx8['liquidacion_id'].'/procesar', [], array_merge($auth, ['Idempotency-Key: e2e-liq08-desp']));
if ($desp['status'] !== 200) {
    fail('despacho LIQ-08');
}
$partidasDesp8 = $desp['json']['data']['partidas'] ?? [];
$entregaId = 0;
foreach ($partidasDesp8 as $p) {
    if (($p['decision'] ?? '') === 'INCLUIDO' && ! empty($p['entrega_id'])) {
        $entregaId = (int) $p['entrega_id'];
        break;
    }
}
if ($entregaId < 1) {
    fail('sin entrega_id en despacho LIQ-08');
}
$rec = e2e_http('POST', $apiBase.'/api/directorio/finanzas/entregas/'.$entregaId.'/recibir', [], array_merge($auth, ['Idempotency-Key: e2e-liq08-rec']));
if ($rec['status'] !== 201 && $rec['status'] !== 200) {
    fail('recibir entrega LIQ-08');
}
$ordenId = (int) ($rec['json']['data']['orden_id'] ?? 0);
if ($ordenId < 1) {
    fail('orden_id LIQ-08');
}

$vis = e2e_http('POST', $apiBase.'/api/directorio/finanzas/ordenes/'.$ordenId.'/visar', [
    'revision_esperada' => 1,
], array_merge($auth, ['Idempotency-Key: e2e-liq08-vis']));
if ($vis['status'] !== 200) {
    fail('visar LIQ-08');
}

$partidaId = (int) ($vis['json']['data']['liquidacion_partida_id'] ?? 0);
if ($partidaId < 1) {
    $ord = e2e_http('GET', $apiBase.'/api/directorio/finanzas/ordenes/'.$ordenId, null, $auth);
    $partidaId = (int) ($ord['json']['data']['liquidacion_partida_id'] ?? 0);
}
if ($partidaId < 1) {
    fail('partida_id LIQ-08');
}

$motivoCierre = 'Cierre sin pago demo E2E LIQ-08 con motivo suficiente.';
$bloqueo = e2e_http('POST', $apiBase.'/api/directorio/bonos-masivos/liquidaciones/'.$ctx8['liquidacion_id'].'/partidas/'.$partidaId.'/cerrar-sin-pago', [
    'version_liquidacion_esperada' => $ctx8['version'],
    'motivo' => $motivoCierre,
], array_merge($auth, ['Idempotency-Key: e2e-liq08-block']));
if ($bloqueo['status'] !== 409 || ($bloqueo['json']['code'] ?? '') !== 'ORDEN_M09_HABILITADA') {
    fail('LIQ-08 debe bloquear con 409 ORDEN_M09_HABILITADA, got '.$bloqueo['status'].' code='.($bloqueo['json']['code'] ?? ''));
}

$inv = e2e_http('POST', $apiBase.'/api/directorio/finanzas/ordenes/'.$ordenId.'/invalidar-m06', [
    'revision_esperada' => 1,
    'motivo' => 'Invalidación M06 para cierre sin pago en prueba E2E.',
], array_merge($auth, ['Idempotency-Key: e2e-liq08-inv']));
if ($inv['status'] !== 200 || ($inv['json']['data']['estado'] ?? '') !== 'ANULADA') {
    fail('invalidar-m06 LIQ-08');
}

$cierre = e2e_http('POST', $apiBase.'/api/directorio/bonos-masivos/liquidaciones/'.$ctx8['liquidacion_id'].'/partidas/'.$partidaId.'/cerrar-sin-pago', [
    'version_liquidacion_esperada' => $ctx8['version'],
    'motivo' => $motivoCierre,
], array_merge($auth, ['Idempotency-Key: e2e-liq08-close']));
if ($cierre['status'] !== 200) {
    fail('cierre sin pago LIQ-08 status='.$cierre['status']);
}
echo "E2E_M06_LIQ08_OK block=409_ORDEN_M09_HABILITADA invalidar=ANULADA close=200 partida_id={$partidaId}\n";

// --- LIQ-10 ---
$ctx10 = confirmar_liquidacion_invierno($apiBase, $auth, 9701, '2026-10', 'e2e-liq10-conf');
$desp10 = e2e_http('POST', $apiBase.'/api/directorio/bonos-masivos/liquidaciones/'.$ctx10['liquidacion_id'].'/procesar', [], array_merge($auth, ['Idempotency-Key: e2e-liq10-desp']));
$entrega10Id = 0;
foreach ($desp10['json']['data']['partidas'] ?? [] as $p) {
    if (($p['decision'] ?? '') === 'INCLUIDO' && ! empty($p['entrega_id'])) {
        $entrega10Id = (int) $p['entrega_id'];
        break;
    }
}
if ($entrega10Id < 1) {
    fail('entrega_id LIQ-10 tras despacho');
}
$rec10 = e2e_http('POST', $apiBase.'/api/directorio/finanzas/entregas/'.$entrega10Id.'/recibir', [], array_merge($auth, ['Idempotency-Key: e2e-liq10-rec']));
$orden10 = (int) ($rec10['json']['data']['orden_id'] ?? 0);
e2e_http('POST', $apiBase.'/api/directorio/finanzas/ordenes/'.$orden10.'/visar', ['revision_esperada' => 1], array_merge($auth, ['Idempotency-Key: e2e-liq10-vis']));

$reg10 = e2e_http('POST', $apiBase.'/api/directorio/finanzas/ordenes/'.$orden10.'/registrar', [
    'revision_esperada' => 1,
    'cuenta_id' => 1,
    'referencia_pago' => 'TR-LIQ10-A',
    'fecha_pago_efectiva' => '2026-10-15',
    'comprobante_documento_id' => (int) $meta['comprobante_pago_id'],
], array_merge($auth, ['Idempotency-Key: e2e-liq10-reg']));
if ($reg10['status'] !== 200) {
    fail('registrar LIQ-10 status='.$reg10['status'].' '.$reg10['raw']);
}

$avance1 = e2e_http('GET', $apiBase.'/api/directorio/bonos-masivos/liquidaciones/'.$ctx10['liquidacion_id'].'/avance', null, $auth);
if ($avance1['status'] !== 200) {
    fail('avance LIQ-10 tras pago status='.$avance1['status']);
}
$acred1 = (int) ($avance1['json']['data']['importe_acreditado_clp'] ?? -1);
if ($acred1 < 1) {
    fail('LIQ-10 esperaba acreditación > 0, got '.$acred1);
}

$dup = e2e_http('POST', $apiBase.'/api/directorio/finanzas/ordenes/'.$orden10.'/registrar', [
    'revision_esperada' => 1,
    'cuenta_id' => 1,
    'referencia_pago' => 'TR-LIQ10-DUP',
    'fecha_pago_efectiva' => '2026-10-15',
    'comprobante_documento_id' => (int) $meta['comprobante_pago_id'],
], array_merge($auth, ['Idempotency-Key: e2e-liq10-reg']));
if ($dup['status'] !== 200) {
    fail('reintento registrar LIQ-10');
}
$avance2 = e2e_http('GET', $apiBase.'/api/directorio/bonos-masivos/liquidaciones/'.$ctx10['liquidacion_id'].'/avance', null, $auth);
$acred2 = (int) ($avance2['json']['data']['importe_acreditado_clp'] ?? -1);
if ($acred2 !== $acred1) {
    fail("LIQ-10 acreditación duplicada: {$acred1} -> {$acred2}");
}

$ordenDet = e2e_http('GET', $apiBase.'/api/directorio/finanzas/ordenes/'.$orden10, null, $auth);
$movimientoId = (int) ($ordenDet['json']['data']['movimiento_financiero_id'] ?? 0);
if ($movimientoId < 1) {
    $movimientoId = (int) ($reg10['json']['data']['movimiento_financiero_id'] ?? 0);
}
if ($movimientoId < 1) {
    fail('movimiento_financiero_id LIQ-10');
}

$rect = e2e_http('POST', $apiBase.'/api/directorio/finanzas/movimientos/'.$movimientoId.'/rectificaciones', [
    'orden_id' => $orden10,
    'revision_orden_esperada' => 1,
    'causal' => 'ERROR_ACREDITACION',
    'motivo' => 'Rectificación E2E LIQ-10 tras evento duplicado.',
    'documento_id' => (int) $meta['comprobante_rect_id'],
    'fecha_efectiva' => '2026-10-16',
], array_merge($auth, ['Idempotency-Key: e2e-liq10-rect']));
if ($rect['status'] !== 201) {
    fail('rectificación LIQ-10 status='.$rect['status'].' '.$rect['raw']);
}
$rectPartida = (int) ($rect['json']['data']['liquidacion_partida_id'] ?? 0);
$avance3 = e2e_http('GET', $apiBase.'/api/directorio/bonos-masivos/liquidaciones/'.$ctx10['liquidacion_id'].'/avance', null, $auth);
$acred3 = (int) ($avance3['json']['data']['importe_acreditado_clp'] ?? -1);
if ($acred3 !== 0) {
    fail('LIQ-10 avance tras rectificación debe ser 0, got '.$acred3);
}
echo "E2E_M06_LIQ10_OK acreditado_clp={$acred2} dup_ok=1 rectificacion_id=".($rect['json']['data']['rectificacion_id'] ?? '?')." partida_id={$rectPartida} movimiento_id={$movimientoId}\n";

// --- LIQ-11 ---
$liq11 = e2e_http('POST', $apiBase.'/api/directorio/bonos-masivos/liquidaciones', [
    'beneficio_codigo' => 'INVIERNO',
    'periodo_clave' => '2026-09',
    'fecha_corte' => '2026-09-28',
    'fecha_referencia_regla' => '2026-09-01',
    'respaldo_documento_id' => 9702,
], $auth);
$liq11Id = (int) ($liq11['json']['data']['liquidacion_id'] ?? 0);
e2e_http('POST', $apiBase.'/api/directorio/bonos-masivos/liquidaciones/'.$liq11Id.'/fuentes', [], $auth);
$calc11 = e2e_http('POST', $apiBase.'/api/directorio/bonos-masivos/liquidaciones/'.$liq11Id.'/calcular', [], $auth);
$rev11 = (int) ($calc11['json']['data']['revision_id'] ?? 0);
$val11 = e2e_http('POST', $apiBase.'/api/directorio/bonos-masivos/liquidaciones/'.$liq11Id.'/validar', [
    'revision_id' => $rev11,
    'version_esperada' => 1,
], $auth);
if ($val11['status'] !== 200) {
    fail('validar LIQ-11');
}

$det11 = e2e_http('GET', $apiBase.'/api/directorio/bonos-masivos/liquidaciones/'.$liq11Id, null, $auth);
$estado11 = (string) ($det11['json']['data']['estado'] ?? '');
$version11 = (int) ($det11['json']['data']['version'] ?? 0);
if ($estado11 !== 'EN_REVISION') {
    fail('LIQ-11 liquidación debe estar EN_REVISION antes de confirmar, got '.$estado11);
}

$pre = e2e_http_get($apiBase.'/api/directorio/bonos-masivos/liquidaciones/'.$liq11Id.'/exportacion-nomina?revision_id='.$rev11, $auth);
if ($pre['status'] !== 200) {
    fail('export preliminar LIQ-11');
}
$rotuloPre = e2e_header_value($pre['headers'], 'X-M06-Nomina-Rotulo');
if ($rotuloPre !== 'PRELIMINAR') {
    fail('rotulo PRELIMINAR esperado, got '.$rotuloPre);
}

$det11b = e2e_http('GET', $apiBase.'/api/directorio/bonos-masivos/liquidaciones/'.$liq11Id, null, $auth);
if ((int) ($det11b['json']['data']['version'] ?? 0) !== $version11 || ($det11b['json']['data']['estado'] ?? '') !== $estado11) {
    fail('export PRELIMINAR alteró estado o versión del lote');
}

$huella11 = (string) ($val11['json']['data']['huella'] ?? '');
$conf11 = e2e_http('POST', $apiBase.'/api/directorio/bonos-masivos/liquidaciones/'.$liq11Id.'/confirmar', [
    'revision_id' => $rev11,
    'version_esperada' => 2,
    'huella' => $huella11,
    'evidencia_acuerdo_id' => 100,
], array_merge($auth, ['Idempotency-Key: e2e-liq11-conf']));
if ($conf11['status'] !== 200) {
    fail('confirmar LIQ-11');
}

$def = e2e_http_get($apiBase.'/api/directorio/bonos-masivos/liquidaciones/'.$liq11Id.'/exportacion-nomina?revision_id='.$rev11, $auth);
if ($def['status'] !== 200) {
    fail('export definitiva LIQ-11');
}
$rotuloDef = e2e_header_value($def['headers'], 'X-M06-Nomina-Rotulo');
if ($rotuloDef !== 'DEFINITIVA') {
    fail('rotulo DEFINITIVA esperado, got '.$rotuloDef);
}
$avance11Post = e2e_http('GET', $apiBase.'/api/directorio/bonos-masivos/liquidaciones/'.$liq11Id.'/avance', null, $auth);
if ($avance11Post['status'] !== 200) {
    fail('avance LIQ-11 tras confirmar');
}
if ((int) ($avance11Post['json']['data']['importe_acreditado_clp'] ?? -1) !== 0) {
    fail('export DEFINITIVA no debe acreditar caja sin despacho');
}
echo "E2E_M06_LIQ11_OK rotulo_pre=PRELIMINAR rotulo_def=DEFINITIVA importe_acreditado_clp=0 version_estable={$version11}\n";

$sqlite = realpath($meta['sqlite'] ?? '') ?: ($meta['sqlite'] ?? '?');
echo "VERIFY_M06_LIQ081011_HTTP_OK api={$apiBase} sqlite={$sqlite}\n";