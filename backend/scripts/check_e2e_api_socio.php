<?php

declare(strict_types=1);

$base = $argv[1] ?? 'http://127.0.0.1:8001';
$email = $argv[2] ?? 'elena.vargas@ejemplo.cl';
$pass = $argv[3] ?? 'socio123';

$login = file_get_contents($base.'/api/auth/login', false, stream_context_create([
    'http' => [
        'method' => 'POST',
        'header' => "Content-Type: application/json\r\nAccept: application/json\r\n",
        'content' => json_encode(['email' => $email, 'password' => $pass]),
    ],
]));
$token = json_decode($login, true)['token'] ?? null;
if (! $token) {
    fwrite(STDERR, "Login falló\n");
    exit(1);
}
$me = file_get_contents($base.'/api/auth/me', false, stream_context_create([
    'http' => ['header' => "Authorization: Bearer {$token}\r\nAccept: application/json\r\n"],
]));
echo $me, "\n";