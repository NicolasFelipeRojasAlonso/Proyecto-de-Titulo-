<?php

declare(strict_types=1);

$base = $argv[1] ?? 'http://127.0.0.1:8001';
$metaPath = dirname(__DIR__).'/database/.e2e_m04_reserva_cupo_meta.json';
if (! is_file($metaPath)) {
    fwrite(STDERR, "Falta meta E2E; ejecute prepare_e2e_m04_reserva_cupo.php\n");
    exit(2);
}
$meta = json_decode((string) file_get_contents($metaPath), true, 512, JSON_THROW_ON_ERROR);

$login = json_decode(
    (string) file_get_contents($base.'/api/auth/login', false, stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/json\r\nAccept: application/json\r\n",
            'content' => json_encode([
                'email' => $meta['elena_email'],
                'password' => $meta['elena_password'],
            ], JSON_THROW_ON_ERROR),
        ],
    ])),
    true,
    512,
    JSON_THROW_ON_ERROR,
);

$token = $login['token'] ?? null;
if (! is_string($token) || $token === '') {
    fwrite(STDERR, "Login E2E falló\n");
    exit(1);
}

$resumen = json_decode(
    (string) file_get_contents($base.'/api/socio/cartola/resumen?anio='.$meta['anio'], false, stream_context_create([
        'http' => [
            'method' => 'GET',
            'header' => "Accept: application/json\r\nAuthorization: Bearer {$token}\r\n",
        ],
    ])),
    true,
);

if (! is_array($resumen) || ! isset($resumen['data']['salud'])) {
    fwrite(STDERR, "Resumen inválido: ".json_encode($resumen)."\n");
    exit(1);
}

$salud = $resumen['data']['salud'];
$ok =
    (int) $salud['reservado_clp'] === (int) $meta['reservado_esperado']
    && (int) $salud['consumo_neto_clp'] === (int) $meta['consumo_esperado']
    && (int) $salud['disponible_clp'] === (int) $meta['disponible_esperado'];

if (! $ok) {
    fwrite(STDERR, json_encode($salud, JSON_PRETTY_PRINT)."\n");
    exit(1);
}

echo "VERIFY_M04_RESERVA_HTTP_OK disponible={$salud['disponible_clp']}\n";