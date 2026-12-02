<?php

declare(strict_types=1);

$api = $argv[1] ?? 'http://127.0.0.1:8001';
$metaPath = dirname(__DIR__).'/database/.e2e_m03_alta_concurrente_meta.json';
$meta = json_decode((string) file_get_contents($metaPath), true, 512, JSON_THROW_ON_ERROR);

$login = json_decode((string) file_get_contents($api.'/api/auth/login', false, stream_context_create([
    'http' => [
        'method' => 'POST',
        'header' => "Content-Type: application/json\r\nAccept: application/json",
        'content' => json_encode(['email' => $meta['directorio_email'], 'password' => $meta['directorio_password']]),
    ],
])), true);
$token = $login['token'] ?? '';
if ($token === '') {
    fwrite(STDERR, "Login falló\n");
    exit(1);
}

$tmpA = tempnam(sys_get_temp_dir(), 'm03a_');
$tmpB = tempnam(sys_get_temp_dir(), 'm03b_');
$url = "{$api}/api/directorio/socios/{$meta['socio_id']}/cargas";
$fecha = $meta['fecha_efectiva'];
$body = json_encode(['nombre' => 'Concurrente E2E', 'fecha_efectiva' => $fecha], JSON_THROW_ON_ERROR);

$mkCurl = static function (string $run, string $key, string $out) use ($url, $token, $body, $fecha): string {
    $payload = str_replace('"fecha_efectiva"', '"run":"'.addslashes($run).'","fecha_efectiva"', $body);
    $payload = str_replace('"Concurrente E2E"', '"Concurrente E2E"', $payload);
    $payload = json_encode([
        'nombre' => 'Concurrente E2E',
        'run' => $run,
        'fecha_efectiva' => $fecha,
    ], JSON_THROW_ON_ERROR);

    return sprintf(
        'curl -sS -o %s -w "%%{http_code}" -X POST %s -H %s -H %s -H %s -H %s -d %s',
        escapeshellarg($out),
        escapeshellarg($url),
        escapeshellarg('Authorization: Bearer '.$token),
        escapeshellarg('Accept: application/json'),
        escapeshellarg('Content-Type: application/json'),
        escapeshellarg('Idempotency-Key: '.$key),
        escapeshellarg($payload),
    );
};

$cmd = $mkCurl($meta['run_formato_a'], 'vig04-par-a', $tmpA).' & '.
    $mkCurl($meta['run_formato_b'], 'vig04-par-b', $tmpB).' & wait';
exec($cmd, $lines, $code);
if ($code !== 0) {
    fwrite(STDERR, "curl paralelo falló code={$code}\n");
    exit(1);
}

$a = json_decode((string) file_get_contents($tmpA), true);
$b = json_decode((string) file_get_contents($tmpB), true);
$idA = $a['data']['carga_id'] ?? null;
$idB = $b['data']['carga_id'] ?? null;
if ($idA === null || $idB === null || $idA !== $idB) {
    fwrite(STDERR, "VERIFY_M03_ALTA_CONCURRENTE_FAIL\n");
    fwrite(STDERR, 'A='.json_encode($a)."\n");
    fwrite(STDERR, 'B='.json_encode($b)."\n");
    exit(1);
}

echo "VERIFY_M03_ALTA_CONCURRENTE_OK carga={$idA} motor=curl+dual_background+sqlite\n";