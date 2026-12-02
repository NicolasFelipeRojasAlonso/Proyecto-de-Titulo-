<?php

declare(strict_types=1);

/**
 * Worker de concurrencia ACC-02/ACC-03 (SQLite archivo, conexión independiente).
 *
 * argv: dbPath escenario adminEmail adminPassword cupo usuarioId versionControl idempotencyKey outputFile
 */
if ($argc < 9) {
    fwrite(STDERR, "Uso: m11_concurrencia_worker.php <db> <escenario> <email> <pass> <cupo> <usuario_id> <version> <idem> <out>\n");
    exit(2);
}

[$script, $dbPath, $escenario, $email, $password, $cupo, $usuarioId, $version, $idem, $outFile] = $argv;

$root = dirname(__DIR__);
require $root.'/vendor/autoload.php';
$dotenv = Dotenv\Dotenv::createImmutable($root);
$dotenv->safeLoad();

putenv('DB_DATABASE='.$dbPath);
$_ENV['DB_DATABASE'] = $dbPath;
$_SERVER['DB_DATABASE'] = $dbPath;

$app = require $root.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

Illuminate\Support\Facades\Config::set('database.connections.sqlite.database', $dbPath);
Illuminate\Support\Facades\Config::set('database.connections.sqlite.busy_timeout', 30_000);
Illuminate\Support\Facades\DB::purge('sqlite');
Illuminate\Support\Facades\DB::reconnect('sqlite');

$login = Illuminate\Http\Request::create('/api/auth/login', 'POST', [], [], [], [], json_encode([
    'email' => $email,
    'password' => $password,
], JSON_THROW_ON_ERROR));
$login->headers->set('Accept', 'application/json');
$login->headers->set('Content-Type', 'application/json');
$loginResp = $app->handle($login);
$loginBody = json_decode($loginResp->getContent(), true, 512, JSON_THROW_ON_ERROR);
$token = $loginBody['token'] ?? null;
if (! $token) {
    file_put_contents($outFile, '0\nLOGIN_FAIL');
    exit(1);
}

$payload = [
    'version_control' => (int) $version,
    'usuario_id' => (int) $usuarioId,
    'desde_at' => now('UTC')->subMinute()->toIso8601String(),
    'motivo' => 'ACC concurrencia '.$escenario,
    'evidencia_id' => 91001,
];

$req = Illuminate\Http\Request::create(
    '/api/directorio/seguridad/cupos/'.(int) $cupo.'/asignar',
    'POST',
    [],
    [],
    [],
    [],
    json_encode($payload, JSON_THROW_ON_ERROR),
);
$req->headers->set('Accept', 'application/json');
$req->headers->set('Content-Type', 'application/json');
$req->headers->set('Authorization', 'Bearer '.$token);
$req->headers->set('Idempotency-Key', $idem);

$response = $app->handle($req);
$filePut = $response->getStatusCode()."\n".$response->getContent();
file_put_contents($outFile, $filePut);