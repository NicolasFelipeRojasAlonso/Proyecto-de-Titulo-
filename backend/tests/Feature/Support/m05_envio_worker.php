<?php

declare(strict_types=1);

if ($argc < 10) {
    fwrite(STDERR, "Uso: php m05_envio_worker.php <dbPath> <outFile> <solicitudId> <version_esperada> <regla_version_id> <base_version_id> <email> <password> <idempotencyKey>\n");
    exit(2);
}

[, $dbPath, $outFile, $solicitudId, $versionEsperada, $reglaVersionId, $baseVersionId, $email, $password, $idempotencyKey] = $argv;
$root = dirname(__DIR__, 3);
putenv('DB_CONNECTION=sqlite');
putenv("DB_DATABASE={$dbPath}");
chdir($root);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();
Illuminate\Support\Facades\Config::set('database.connections.sqlite.database', $dbPath);
Illuminate\Support\Facades\DB::purge('sqlite');
Illuminate\Support\Facades\DB::reconnect('sqlite');
Illuminate\Support\Facades\DB::connection('sqlite')->statement('PRAGMA journal_mode=WAL');
Illuminate\Support\Facades\DB::connection('sqlite')->statement('PRAGMA busy_timeout=30000');

$barrierDir = getenv('M05_ENVIO_BARRIER_DIR');
$worker = getenv('M05_ENVIO_WORKER') ?: 'w1';
if ($barrierDir !== false && $barrierDir !== '' && is_dir($barrierDir)) {
    touch($barrierDir.'/bootstrap_'.$worker);
    $deadline = microtime(true) + (float) (getenv('M05_ENVIO_BARRIER_SEG') ?: 45);
    while (! is_file($barrierDir.'/bootstrap_w1') || ! is_file($barrierDir.'/bootstrap_w2')) {
        if (microtime(true) > $deadline) {
            file_put_contents($outFile, json_encode([
                'status' => 503,
                'error' => 'm05_envio_bootstrap_barrier_timeout',
                'worker' => $worker,
            ], JSON_THROW_ON_ERROR));
            exit(1);
        }
        usleep(200);
    }
    touch($barrierDir.'/traza_'.$worker.'_confirm_prehttp');
}

$http = $app->make(Illuminate\Contracts\Http\Kernel::class);
$loginReq = Illuminate\Http\Request::create('/api/auth/login', 'POST', [], [], [], [
    'HTTP_ACCEPT' => 'application/json',
    'CONTENT_TYPE' => 'application/json',
], json_encode([
    'email' => $email,
    'password' => $password,
    'emitir_bearer' => true,
], JSON_THROW_ON_ERROR));
$loginRes = $http->handle($loginReq);
$loginBody = json_decode((string) $loginRes->getContent(), true);
$token = (string) ($loginBody['token'] ?? '');
if ($token === '') {
    file_put_contents($outFile, json_encode([
        'status' => $loginRes->getStatusCode(),
        'error' => 'login_failed',
        'worker' => $worker,
        'body' => $loginBody,
    ], JSON_THROW_ON_ERROR));
    exit(1);
}

$path = '/api/socio/beneficios/solicitudes/'.$solicitudId.'/enviar';
$payload = [
    'version_esperada' => (int) $versionEsperada,
    'regla_version_esperada_id' => (int) $reglaVersionId,
    'base_version_esperada_id' => (int) $baseVersionId,
];
$req = Illuminate\Http\Request::create($path, 'POST', [], [], [], [
    'HTTP_ACCEPT' => 'application/json',
    'CONTENT_TYPE' => 'application/json',
    'HTTP_AUTHORIZATION' => 'Bearer '.$token,
    'HTTP_IDEMPOTENCY_KEY' => $idempotencyKey,
], json_encode($payload, JSON_THROW_ON_ERROR));
$res = $http->handle($req);
$result = [
    'status' => $res->getStatusCode(),
    'worker' => $worker,
    'body' => json_decode((string) $res->getContent(), true),
];
file_put_contents($outFile, json_encode($result, JSON_THROW_ON_ERROR));
$http->terminate($req, $res);