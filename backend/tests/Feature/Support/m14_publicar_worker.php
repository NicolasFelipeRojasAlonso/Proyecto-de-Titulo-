<?php

declare(strict_types=1);

if ($argc < 10) {
    fwrite(STDERR, "Uso: php m14_publicar_worker.php <db> <out> <reglaId> <versionId> <fechaDesde> <idempotency> <email> <password> <workerId>\n");
    exit(2);
}

[, $dbPath, $outFile, $reglaId, $versionId, $fechaDesde, $idempotency, $email, $password, $workerId] = $argv;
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

$barrierDir = getenv('M14_CFG08_BARRIER_DIR');
$worker = $workerId ?: 'w1';
if ($barrierDir !== false && $barrierDir !== '' && is_dir($barrierDir)) {
    touch($barrierDir.'/bootstrap_'.$worker);
    $deadline = microtime(true) + (float) (getenv('M14_CFG08_BARRIER_SEG') ?: 45);
    while (! is_file($barrierDir.'/bootstrap_w1') || ! is_file($barrierDir.'/bootstrap_w2')) {
        if (microtime(true) > $deadline) {
            file_put_contents($outFile, json_encode([
                'status' => 503,
                'error' => 'cfg08_bootstrap_barrier_timeout',
                'worker' => $worker,
            ], JSON_THROW_ON_ERROR));
            exit(1);
        }
        usleep(200);
    }
    file_put_contents($barrierDir.'/traza_'.$worker.'_prehttp', (string) time(), LOCK_EX);
    $deadlineLock = microtime(true) + (float) (getenv('M14_CFG08_BARRIER_SEG') ?: 45);
    while (! is_file($barrierDir.'/traza_w1_prehttp') || ! is_file($barrierDir.'/traza_w2_prehttp')) {
        if (microtime(true) > $deadlineLock) {
            break;
        }
        usleep(200);
    }
    file_put_contents($barrierDir.'/traza_'.$worker.'_antes_lock', (string) microtime(true), LOCK_EX);
    while (! is_file($barrierDir.'/traza_w1_antes_lock') || ! is_file($barrierDir.'/traza_w2_antes_lock')) {
        if (microtime(true) > $deadlineLock) {
            break;
        }
        usleep(200);
    }
}

$agendaRev = (int) Illuminate\Support\Facades\DB::table('reglas_configuracion')->where('id', (int) $reglaId)->value('revision_agenda');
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
    ], JSON_THROW_ON_ERROR));
    exit(1);
}

$path = "/api/directorio/configuracion/reglas/{$reglaId}/versiones/{$versionId}/publicar";
$body = json_encode([
    'revision_esperada' => 1,
    'revision_agenda_esperada' => $agendaRev,
    'fecha_desde' => $fechaDesde,
    'fuente_ref' => 'DEMO-CFG-12',
    'motivo' => getenv('M14_CFG08_MOTIVO') ?: ('CFG-08 concurrente '.$worker),
    'evidencia_id' => 100,
], JSON_THROW_ON_ERROR);
$req = Illuminate\Http\Request::create($path, 'POST', [], [], [], [
    'HTTP_ACCEPT' => 'application/json',
    'CONTENT_TYPE' => 'application/json',
    'HTTP_AUTHORIZATION' => 'Bearer '.$token,
    'HTTP_IDEMPOTENCY_KEY' => $idempotency,
], $body);
$res = $http->handle($req);
$decoded = json_decode((string) $res->getContent(), true);

file_put_contents($outFile, json_encode([
    'status' => $res->getStatusCode(),
    'body' => $decoded,
    'worker' => $worker,
], JSON_THROW_ON_ERROR));
Illuminate\Support\Facades\DB::disconnect('sqlite');