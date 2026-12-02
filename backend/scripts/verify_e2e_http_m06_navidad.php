<?php

declare(strict_types=1);

$apiBase = $argv[1] ?? 'http://127.0.0.1:8001';
$metaPath = dirname(__DIR__).'/database/.e2e_m06_navidad_importacion_meta.json';
if (! is_readable($metaPath)) {
    fwrite(STDERR, "Meta E2E Navidad no encontrada: {$metaPath}\n");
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
    fwrite(STDERR, "Login E2E Navidad falló\n");
    exit(1);
}

$sqlite = realpath($meta['sqlite'] ?? '') ?: ($meta['sqlite'] ?? '?');
echo 'VERIFY_M06_NAVIDAD_HTTP_OK api='.$apiBase.' sqlite='.$sqlite."\n";