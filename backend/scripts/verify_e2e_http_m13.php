<?php

declare(strict_types=1);

$base = $argv[1] ?? 'http://127.0.0.1:8001';
$email = $argv[2] ?? 'maria.rechazo@ejemplo.cl';
$pass = $argv[3] ?? 'socio123';

$ctx = stream_context_create([
    'http' => [
        'method' => 'POST',
        'header' => "Content-Type: application/json\r\nAccept: application/json\r\n",
        'content' => json_encode(['email' => $email, 'password' => $pass], JSON_THROW_ON_ERROR),
    ],
]);
$login = json_decode((string) file_get_contents($base.'/api/auth/login', false, $ctx), true);
$token = $login['token'] ?? null;
if (! $token) {
    fwrite(STDERR, "Login falló\n");
    exit(1);
}

$me = json_decode((string) file_get_contents($base.'/api/auth/me', false, stream_context_create([
    'http' => ['header' => "Authorization: Bearer {$token}\r\nAccept: application/json\r\n"],
])), true);

if (empty($me['tiene_socio'])) {
    fwrite(STDERR, "HTTP no ve socio para {$email} (reiniciar artisan tras prepare).\n");
    exit(1);
}

$anio = (int) date('Y');
$resumen = file_get_contents($base."/api/socio/cartola/resumen?anio={$anio}", false, stream_context_create([
    'http' => ['header' => "Authorization: Bearer {$token}\r\nAccept: application/json\r\n"],
]));
if (! str_contains((string) $resumen, 'revision_cartola')) {
    fwrite(STDERR, "Cartola resumen no accesible\n");
    exit(1);
}

echo "VERIFY_E2E_HTTP_M13_OK\n";