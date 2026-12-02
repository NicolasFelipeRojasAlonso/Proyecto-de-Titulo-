<?php

declare(strict_types=1);

$apiBase = $argv[1] ?? 'http://127.0.0.1:8001';
$metaPath = dirname(__DIR__).'/database/.e2e_m08_aporte_municipal_meta.json';
if (! is_readable($metaPath)) {
    fwrite(STDERR, "Meta E2E M08 no encontrada.\n");
    exit(1);
}
$meta = json_decode(file_get_contents($metaPath), true, 512, JSON_THROW_ON_ERROR);

$login = file_get_contents($apiBase.'/api/auth/login', false, stream_context_create([
    'http' => [
        'method' => 'POST',
        'header' => "Content-Type: application/json\r\nAccept: application/json\r\n",
        'content' => json_encode([
            'email' => $meta['directorio_email'],
            'password' => $meta['directorio_password'],
        ], JSON_THROW_ON_ERROR),
        'ignore_errors' => true,
    ],
]));
$token = json_decode((string) $login, true)['token'] ?? '';
if ($token === '') {
    fwrite(STDERR, "Login E2E M08 falló\n");
    exit(1);
}

$data = json_decode(file_get_contents($apiBase.'/api/directorio/padrones-aporte/'.$meta['anio_presupuestario'], false, stream_context_create([
    'http' => [
        'method' => 'GET',
        'header' => "Accept: application/json\r\nAuthorization: Bearer {$token}\r\n",
        'ignore_errors' => true,
    ],
])), true);
if (! is_array($data) || ! array_key_exists('data', $data)) {
    fwrite(STDERR, "Consulta padrón E2E falló\n");
    exit(1);
}

echo 'VERIFY_M08_APORTE_MUNICIPAL_HTTP_OK api='.$apiBase.' socios_demo='.$meta['cantidad_socios']."\n";