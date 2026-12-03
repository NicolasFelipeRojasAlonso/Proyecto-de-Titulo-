<?php

declare(strict_types=1);

if ($argc < 7) {
    fwrite(STDERR, "Uso: php m02_inc10_worker.php <approve|reject> <dbPath> <outFile> <folio> <email> <password> <idempotencyKey>\n");
    exit(2);
}

[, $modo, $dbPath, $outFile, $folio, $email, $password, $idempotencyKey] = array_pad($argv, 8, null);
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

$barrierDir = getenv('M02_INC10_BARRIER_DIR');
$worker = getenv('M02_INC10_WORKER') ?: 'w1';
if ($barrierDir !== false && $barrierDir !== '' && is_dir($barrierDir)) {
    touch($barrierDir.'/bootstrap_'.$worker);
    $deadline = microtime(true) + (float) (getenv('M02_INC10_BARRIER_SEG') ?: 45);
    while (! is_file($barrierDir.'/bootstrap_w1') || ! is_file($barrierDir.'/bootstrap_w2')) {
        if (microtime(true) > $deadline) {
            file_put_contents($outFile, json_encode([
                'status' => 503,
                'error' => 'inc10_bootstrap_barrier_timeout',
                'worker' => $worker,
            ], JSON_THROW_ON_ERROR));
            exit(1);
        }
        usleep(200);
    }
    file_put_contents($barrierDir.'/traza_'.$worker.'_confirm_prehttp', (string) time(), LOCK_EX);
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

$path = $modo === 'approve'
    ? "/api/directorio/incorporaciones/{$folio}/aprobar"
    : "/api/directorio/incorporaciones/{$folio}/rechazar";
$payload = $modo === 'approve'
    ? ['observacion' => 'Dual worker '.$worker]
    : ['causal' => 'Rechazo concurrente worker '.$worker];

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
    'modo' => $modo,
];
$result['body'] = json_decode((string) $res->getContent(), true);
file_put_contents($outFile, json_encode($result, JSON_THROW_ON_ERROR));
$http->terminate($req, $res);