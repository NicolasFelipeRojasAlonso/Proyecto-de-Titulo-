<?php

declare(strict_types=1);

$api = $argv[1] ?? 'http://127.0.0.1:8001';
$metaPath = dirname(__DIR__).'/database/.e2e_m02_incorporacion_concurrente_meta.json';
$meta = json_decode((string) file_get_contents($metaPath), true, 512, JSON_THROW_ON_ERROR);

$login = static function (string $email, string $password) use ($api): string {
    $ctx = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/json\r\nAccept: application/json",
            'content' => json_encode(['email' => $email, 'password' => $password], JSON_THROW_ON_ERROR),
        ],
    ]);
    $res = json_decode((string) file_get_contents($api.'/api/auth/login', false, $ctx), true);

    return (string) ($res['token'] ?? '');
};

$tokenA = $login($meta['directorio_a_email'], $meta['directorio_password']);
$tokenB = $login($meta['directorio_b_email'], $meta['directorio2_password']);
if ($tokenA === '' || $tokenB === '') {
    fwrite(STDERR, "Login directorio falló\n");
    exit(1);
}

$folio = $meta['folio'];
$urlApr = "{$api}/api/directorio/incorporaciones/{$folio}/aprobar";
$urlRech = "{$api}/api/directorio/incorporaciones/{$folio}/rechazar";
$tmpApr = tempnam(sys_get_temp_dir(), 'inc_apr_');
$tmpRech = tempnam(sys_get_temp_dir(), 'inc_rech_');
$codeApr = tempnam(sys_get_temp_dir(), 'inc_capr_');
$codeRech = tempnam(sys_get_temp_dir(), 'inc_crech_');

$bodyApr = json_encode(['observacion' => 'Concurrente A'], JSON_THROW_ON_ERROR);
$bodyRech = json_encode(['causal' => 'Concurrente B rechazo sintético'], JSON_THROW_ON_ERROR);

$cmdApr = sprintf(
    'curl -sS -o %s -w "%%{http_code}" -X POST %s -H %s -H %s -H %s -H %s -d %s > %s',
    escapeshellarg($tmpApr),
    escapeshellarg($urlApr),
    escapeshellarg('Authorization: Bearer '.$tokenA),
    escapeshellarg('Accept: application/json'),
    escapeshellarg('Content-Type: application/json'),
    escapeshellarg('Idempotency-Key: inc10-apr-a'),
    escapeshellarg($bodyApr),
    escapeshellarg($codeApr),
);
$cmdRech = sprintf(
    'curl -sS -o %s -w "%%{http_code}" -X POST %s -H %s -H %s -H %s -H %s -d %s > %s',
    escapeshellarg($tmpRech),
    escapeshellarg($urlRech),
    escapeshellarg('Authorization: Bearer '.$tokenB),
    escapeshellarg('Accept: application/json'),
    escapeshellarg('Content-Type: application/json'),
    escapeshellarg('Idempotency-Key: inc10-rech-b'),
    escapeshellarg($bodyRech),
    escapeshellarg($codeRech),
);

exec($cmdApr.' & '.$cmdRech.' & wait', $_, $exit);
if ($exit !== 0) {
    fwrite(STDERR, "curl paralelo falló\n");
    exit(1);
}

$codeAprVal = (int) trim((string) file_get_contents($codeApr));
$codeRechVal = (int) trim((string) file_get_contents($codeRech));
$bodyA = json_decode((string) file_get_contents($tmpApr), true);
$bodyB = json_decode((string) file_get_contents($tmpRech), true);
$ok = array_filter([$codeAprVal, $codeRechVal], static fn (int $c) => $c >= 200 && $c < 300);
$conflict = array_filter([$codeAprVal, $codeRechVal], static fn (int $c) => $c === 422);
if (count($ok) !== 1 || count($conflict) !== 1) {
    fwrite(STDERR, "VERIFY_M02_INC10_FAIL codes apr={$codeAprVal} rech={$codeRechVal}\n");
    fwrite(STDERR, 'A='.json_encode($bodyA)."\nB=".json_encode($bodyB)."\n");
    exit(1);
}

echo "VERIFY_M02_INC10_OK folio={$folio} apr={$codeAprVal} rech={$codeRechVal} solapamiento=dual_curl+sqlite\n";