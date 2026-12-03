<?php

declare(strict_types=1);

if ($argc < 4) {
    fwrite(STDERR, "Uso: php m01_fetch_sim_token.php <sqlite> <email> <ACTIVACION|RECUPERACION|REC_ASIST>\n");
    exit(1);
}

$root = dirname(__DIR__);
putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE='.$argv[1]);
chdir($root);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\Config::set('bienestar.m01.correo_sim_guardar_sello', true);

$token = app(App\Services\M01\M01CorreoSimService::class)->ultimoTokenParaDestinatario($argv[2], $argv[3]);
if ($token === null) {
    fwrite(STDERR, "M01_FETCH_SIM_TOKEN_MISS\n");
    exit(2);
}
echo $token.PHP_EOL;