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
    $token = $argv[4] ?? '';
    $password = $argv[5] ?? '';
    $request = Illuminate\Http\Request::create('/api/auth/recuperaciones/confirmar', 'POST', [], [], [], [
        'HTTP_ACCEPT' => 'application/json',
        'CONTENT_TYPE' => 'application/json',
    ], json_encode([
        'token' => $token,
        'password' => $password,
        'password_confirmation' => $password,
    ], JSON_THROW_ON_ERROR));
    $response = $http->handle($request);
    $result['status'] = $response->getStatusCode();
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