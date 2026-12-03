<?php

declare(strict_types=1);

if ($argc < 5) {
    fwrite(STDERR, "Uso: php m01_limites_worker.php <sqlite> <email> <ip> <intentos>\n");
    exit(2);
}

[, $sqlite, $email, $ip, $intentos] = $argv;
$root = dirname(__DIR__, 3);
putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE='.$sqlite);
putenv('APP_ENV=testing');

chdir($root);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$bloqueados = 0;
$fallos = 0;

for ($i = 0; $i < (int) $intentos; $i++) {
    $request = Illuminate\Http\Request::create('/api/auth/login', 'POST', [], [], [], [
        'REMOTE_ADDR' => $ip,
        'HTTP_ACCEPT' => 'application/json',
        'CONTENT_TYPE' => 'application/json',
    ], json_encode([
        'email' => $email,
        'password' => 'clave-incorrecta',
        'sesion_web' => false,
    ], JSON_THROW_ON_ERROR));
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);
    if ($response->getStatusCode() === 422) {
        $fallos++;
    } elseif ($response->getStatusCode() === 503) {
        exit(10);
    } else {
        $bloqueados++;
    }
}

echo json_encode(['fallos' => $fallos, 'bloqueados' => $bloqueados], JSON_THROW_ON_ERROR).PHP_EOL;