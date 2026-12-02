<?php

declare(strict_types=1);

$metaPath = dirname(__DIR__).'/database/.e2e_m15_antiguedad_meta.json';
if (! is_readable($metaPath)) {
    fwrite(STDERR, "Meta no encontrada: {$metaPath}\n");
    exit(2);
}
$meta = json_decode(file_get_contents($metaPath), true, 512, JSON_THROW_ON_ERROR);
$apiBase = $argv[1] ?? 'http://127.0.0.1:8001';

$login = file_get_contents("{$apiBase}/api/auth/login", false, stream_context_create([
    'http' => [
        'method' => 'POST',
        'header' => "Content-Type: application/json\r\nAccept: application/json\r\n",
        'content' => json_encode([
            'email' => $meta['directorio_email'],
            'password' => $meta['directorio_password'],
        ], JSON_THROW_ON_ERROR),
    ],
]));
if ($login === false) {
    fwrite(STDERR, "Login HTTP falló\n");
    exit(1);
}
$token = json_decode($login, true, 512, JSON_THROW_ON_ERROR)['token'] ?? null;
if ($token === null) {
    fwrite(STDERR, "Token ausente\n");
    exit(1);
}

$bandeja = file_get_contents("{$apiBase}/api/directorio/alertas/antiguedad", false, stream_context_create([
    'http' => [
        'method' => 'GET',
        'header' => "Authorization: Bearer {$token}\r\nAccept: application/json\r\n",
    ],
]));
if ($bandeja === false) {
    fwrite(STDERR, "GET bandeja falló\n");
    exit(1);
}
$body = json_decode($bandeja, true, 512, JSON_THROW_ON_ERROR);
$fila = null;
foreach ($body['data'] ?? [] as $row) {
    if (($row['folio'] ?? '') === $meta['folio_salud']) {
        $fila = $row;
        break;
    }
}
if ($fila === null) {
    fwrite(STDERR, "Folio fixture no en bandeja\n");
    exit(1);
}
$dias = (int) ($fila['dias_pendientes'] ?? 0);
if ($dias < (int) $meta['dias_esperados_min']) {
    fwrite(STDERR, "Días insuficientes: {$dias}\n");
    exit(1);
}
if (($fila['nivel'] ?? null) !== $meta['nivel_esperado']) {
    fwrite(STDERR, "Nivel inesperado: ".json_encode($fila['nivel'])."\n");
    exit(1);
}

echo "VERIFY_M15_ANTIGUEDAD_HTTP_OK folio={$meta['folio_salud']} dias={$dias} nivel={$fila['nivel']}\n";