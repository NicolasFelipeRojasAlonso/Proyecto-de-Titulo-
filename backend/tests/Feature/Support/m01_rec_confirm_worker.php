<?php

declare(strict_types=1);

[$script, $dbPath, $token, $password, $outFile] = array_pad($argv, 5, null);
putenv('DB_CONNECTION=sqlite');
putenv("DB_DATABASE={$dbPath}");
chdir(dirname(__DIR__, 3));
require dirname(__DIR__, 3).'/vendor/autoload.php';
$app = require dirname(__DIR__, 3).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$request = Illuminate\Http\Request::create('/api/auth/recuperaciones/confirmar', 'POST', [], [], [], [
    'HTTP_ACCEPT' => 'application/json',
    'CONTENT_TYPE' => 'application/json',
], json_encode([
    'token' => $token,
    'password' => $password,
    'password_confirmation' => $password,
], JSON_THROW_ON_ERROR));
$response = $kernel->handle($request);
file_put_contents($outFile, (string) $response->getStatusCode());
$kernel->terminate($request, $response);