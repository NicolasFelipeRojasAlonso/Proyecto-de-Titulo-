<?php

declare(strict_types=1);

$apiBase = $argv[1] ?? 'http://127.0.0.1:8001';
$metaPath = dirname(__DIR__).'/database/.e2e_m09_beneficio_pago_meta.json';
if (! is_file($metaPath)) {
    fwrite(STDERR, "Meta E2E no encontrada; ejecute prepare_e2e_m09_beneficio_pago.php\n");
    exit(1);
}
$meta = json_decode(file_get_contents($metaPath), true, 512, JSON_THROW_ON_ERROR);

$login = file_get_contents($apiBase.'/api/auth/login', false, stream_context_create([
    'http' => [
        'method' => 'POST',
        'header' => "Content-Type: application/json\r\nAccept: application/json\r\n",
        'content' => json_encode([
            'email' => $meta['socio_email'],
            'password' => $meta['socio_password'],
        ], JSON_THROW_ON_ERROR),
        'ignore_errors' => true,
    ],
]));
if ($login === false) {
    fwrite(STDERR, "No se pudo contactar API en {$apiBase}\n");
    exit(1);
}
$loginJson = json_decode($login, true);
$token = $loginJson['token'] ?? null;
if (! is_string($token) || $token === '') {
    fwrite(STDERR, "Login falló: {$login}\n");
    exit(1);
}

$me = file_get_contents($apiBase.'/api/auth/me', false, stream_context_create([
    'http' => [
        'method' => 'GET',
        'header' => "Authorization: Bearer {$token}\r\nAccept: application/json\r\n",
        'ignore_errors' => true,
    ],
]));
$meJson = json_decode((string) $me, true);
$tieneSocio = ! empty($meJson['tiene_socio']);

$sqlite = realpath((string) ($meta['sqlite'] ?? ''));
echo "VERIFY_M09_BENEFICIO_HTTP_OK api={$apiBase} sqlite={$sqlite} tiene_socio=".($tieneSocio ? '1' : '0')."\n";
exit($tieneSocio ? 0 : 1);