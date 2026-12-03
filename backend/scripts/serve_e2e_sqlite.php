<?php

declare(strict_types=1);

if ($argc < 3) {
    fwrite(STDERR, "Uso: php serve_e2e_sqlite.php <ruta.sqlite> <puerto>\n");
    exit(2);
}

[, $sqlite, $port] = $argv;
$root = dirname(__DIR__);

putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE='.$sqlite);
putenv('APP_ENV=local');
putenv('QUEUE_CONNECTION=sync');

$_ENV['DB_CONNECTION'] = 'sqlite';
$_ENV['DB_DATABASE'] = $sqlite;
$_SERVER['DB_CONNECTION'] = 'sqlite';
$_SERVER['DB_DATABASE'] = $sqlite;

chdir($root);
passthru('php artisan config:clear', $_);
$m09Synth = getenv('M09_PAGO_TERCERO_SYNTH') ?: '0';
$m03Synth = getenv('M03_PV01_VIGENCIA_SYNTH');
if ($m03Synth === false || $m03Synth === '') {
    $m03Synth = '1';
}
$m03Pv02 = getenv('M03_PV02_RUN_CRUCE_SYNTH') ?: '0';
$m03Pv02Pol = getenv('M03_PV02_RUN_POLITICA_VALIDADA') ?: '0';
$m03Pv06 = getenv('M03_PV06_RECTIFICACION_RUN_SYNTH') ?: '0';
$m03Pv10 = getenv('M03_PV10_BACKFILL_SYNTH') ?: '0';
$m01Web = getenv('M01_SESION_WEB') ?: '0';
$sanctumStateful = getenv('SANCTUM_STATEFUL_DOMAINS') ?: '127.0.0.1:5173,127.0.0.1:5174,127.0.0.1:5175,127.0.0.1:5176,localhost:5173,localhost,127.0.0.1';
$env = 'DB_CONNECTION=sqlite'
    .' DB_DATABASE='.escapeshellarg($sqlite)
    .' APP_ENV=local'
    .' QUEUE_CONNECTION=sync'
    .' M09_PAGO_TERCERO_SYNTH='.escapeshellarg($m09Synth)
    .' M03_PV01_VIGENCIA_SYNTH='.escapeshellarg($m03Synth)
    .' M03_PV02_RUN_CRUCE_SYNTH='.escapeshellarg($m03Pv02)
    .' M03_PV02_RUN_POLITICA_VALIDADA='.escapeshellarg($m03Pv02Pol)
    .' M03_PV06_RECTIFICACION_RUN_SYNTH='.escapeshellarg($m03Pv06)
    .' M03_PV10_BACKFILL_SYNTH='.escapeshellarg($m03Pv10)
    .' M01_SESION_WEB='.escapeshellarg($m01Web)
    .' M01_CORREO_PURGA_SELLO='.(($m01Web === '1' || $m01Web === 'true') ? '0' : '1')
    .' SANCTUM_STATEFUL_DOMAINS='.escapeshellarg($sanctumStateful);
$cmd = $env.' php artisan serve --host=127.0.0.1 --port='.escapeshellarg($port);
passthru($cmd, $code);
exit($code);