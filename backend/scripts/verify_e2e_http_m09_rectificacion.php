<?php

declare(strict_types=1);

$base = $argv[1] ?? 'http://127.0.0.1:8001';
$metaPath = dirname(__DIR__).'/database/.e2e_m09_rectificacion_reembolso_meta.json';
$meta = json_decode((string) file_get_contents($metaPath), true, 512, JSON_THROW_ON_ERROR);

$login = json_decode(
    (string) file_get_contents($base.'/api/auth/login', false, stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/json\r\nAccept: application/json\r\n",
            'content' => json_encode(['email' => $meta['elena_email'], 'password' => $meta['elena_password']]),
        ],
    ])),
    true,
    512,
    JSON_THROW_ON_ERROR,
);
$token = $login['token'];

$cartola = json_decode(
    (string) file_get_contents($base.'/api/socio/cartola?anio='.$meta['anio'], false, stream_context_create([
        'http' => [
            'method' => 'GET',
            'header' => "Accept: application/json\r\nAuthorization: Bearer {$token}\r\n",
        ],
    ])),
    true,
);

if ((int) ($cartola['utilizado'] ?? -1) !== (int) $meta['consumo_esperado']
    || (int) ($cartola['disponible'] ?? -1) !== (int) $meta['disponible_esperado']) {
    fwrite(STDERR, json_encode($cartola, JSON_PRETTY_PRINT)."\n");
    exit(1);
}

echo "VERIFY_M09_RECTIFICACION_HTTP_OK consumo={$cartola['utilizado']}\n";