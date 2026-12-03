<?php

declare(strict_types=1);

if ($argc < 4) {
    fwrite(STDERR, "Uso: php m01_carrera_worker.php <modo> <dbPath> <outFile> [args...]\n");
    exit(2);
}

[, $modo, $dbPath, $outFile] = array_pad($argv, 4, null);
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
$http = $app->make(Illuminate\Contracts\Http\Kernel::class);

$result = ['status' => 0, 'body' => null];

if ($modo === 'login') {
    $barrierDir = getenv('M01_CONCURRENCIA_BARRIER_DIR');
    if ($barrierDir) {
        $worker = getenv('M01_CONCURRENCIA_WORKER') ?: 'w1';
        touch($barrierDir.'/at_recurso_'.$worker);
        $deadline = microtime(true) + 25;
        while (! is_file($barrierDir.'/at_recurso_w1') || ! is_file($barrierDir.'/at_recurso_w2')) {
            if (microtime(true) > $deadline) {
                file_put_contents($outFile, json_encode(['status' => 503, 'body' => null], JSON_THROW_ON_ERROR));
                exit(1);
            }
            usleep(400);
        }
        App\Services\M01\M01ConcurrenciaBarrera::traza($worker, 'login_sincronizado');
    }
    $email = $argv[4] ?? '';
    $password = $argv[5] ?? '';
    $request = Illuminate\Http\Request::create('/api/auth/login', 'POST', [], [], [], [
        'HTTP_ACCEPT' => 'application/json',
        'CONTENT_TYPE' => 'application/json',
    ], json_encode([
        'email' => $email,
        'password' => $password,
        'emitir_bearer' => true,
    ], JSON_THROW_ON_ERROR));
    $response = $http->handle($request);
    $result['status'] = $response->getStatusCode();
    $result['body'] = json_decode((string) $response->getContent(), true);
} elseif ($modo === 'confirm') {
    putenv('M01_CONCURRENCIA_TRACE=1');
    $barrierDir = getenv('M01_CONCURRENCIA_BARRIER_DIR');
    $worker = getenv('M01_CONCURRENCIA_WORKER') ?: 'w1';
    if (
        $barrierDir !== false && $barrierDir !== ''
        && strtolower((string) getenv('M01_CP12_DUAL_CONFIRM')) === '1'
    ) {
        touch($barrierDir.'/bootstrap_'.$worker);
        $segundos = (int) (getenv('M01_BARRIER_SEG') ?: 45);
        $deadline = microtime(true) + $segundos;
        while (! is_file($barrierDir.'/bootstrap_w1') || ! is_file($barrierDir.'/bootstrap_w2')) {
            if (microtime(true) > $deadline) {
                file_put_contents($outFile, json_encode([
                    'status' => 503,
                    'body' => null,
                    'worker' => $worker,
                    'error' => 'confirm_bootstrap_barrier_timeout',
                ], JSON_THROW_ON_ERROR));
                exit(1);
            }
            usleep(200);
        }
        App\Services\M01\M01ConcurrenciaBarrera::traza($worker, 'confirm_prehttp');
    }
    $token = $argv[4] ?? '';
    $password = $argv[5] ?? '';
    $ipPrueba = $worker === 'w2' ? '198.51.100.88' : '198.51.100.77';
    $request = Illuminate\Http\Request::create('/api/auth/recuperaciones/confirmar', 'POST', [], [], [], [
        'HTTP_ACCEPT' => 'application/json',
        'CONTENT_TYPE' => 'application/json',
        'REMOTE_ADDR' => $ipPrueba,
    ], json_encode([
        'token' => $token,
        'password' => $password,
        'password_confirmation' => $password,
    ], JSON_THROW_ON_ERROR));
    $response = $http->handle($request);
    $result['status'] = $response->getStatusCode();
    $result['worker'] = $worker;
    if ($response->getStatusCode() >= 400) {
        $decoded = json_decode((string) $response->getContent(), true);
        $result['body'] = is_array($decoded) ? $decoded : (string) $response->getContent();
    }
} elseif ($modo === 'me') {
    $bearer = $argv[4] ?? '';
    $request = Illuminate\Http\Request::create('/api/auth/me', 'GET', [], [], [], [
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_AUTHORIZATION' => 'Bearer '.$bearer,
    ]);
    $response = $http->handle($request);
    $result['status'] = $response->getStatusCode();
}

file_put_contents($outFile, json_encode($result, JSON_THROW_ON_ERROR));
$http->terminate($request, $response);