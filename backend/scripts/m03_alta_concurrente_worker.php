<?php

declare(strict_types=1);

if ($argc < 7) {
    fwrite(STDERR, "Uso: php m03_alta_concurrente_worker.php <workerId> <barrierDir> <sqlite> <socioId> <clave> <run> <nombre>\n");
    exit(2);
}

[, $worker, $barrierDir, $sqlite, $socioId, $clave, $run, $nombre] = $argv;
$root = dirname(__DIR__);
require $root.'/vendor/autoload.php';

putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE='.$sqlite);
putenv('M03_CONCURRENCIA_TRACE=1');
putenv('M03_CONCURRENCIA_WORKER='.$worker);
putenv('M03_PV02_RUN_CRUCE_SYNTH=1');
putenv('M03_PV01_VIGENCIA_SYNTH=1');

$app = require $root.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();
Illuminate\Support\Facades\Config::set('database.connections.sqlite.database', $sqlite);
Illuminate\Support\Facades\Config::set('bienestar.m03.pv02_run_cruce_sintetico', true);
Illuminate\Support\Facades\Config::set('bienestar.m03.pv01_vigencia_sintetica', true);
Illuminate\Support\Facades\DB::purge('sqlite');
Illuminate\Support\Facades\DB::reconnect('sqlite');

$ready = $barrierDir.'/ready_'.$worker;
$go = $barrierDir.'/go';
touch($ready);
$deadline = microtime(true) + 30;
while (! is_file($go)) {
    if (microtime(true) > $deadline) {
        fwrite(STDERR, "worker {$worker}: barrier timeout\n");
        exit(1);
    }
    usleep(2000);
}

$email = getenv('M03_WORKER_ACTOR_EMAIL') ?: 'directorio@peralillo.demo';
$actor = App\Models\User::query()->where('email', $email)->firstOrFail();
$svc = $app->make(App\Services\M03\M03DirectorioAltaCargaService::class);
try {
    $res = $svc->materializar($actor, (int) $socioId, $nombre, $run, '2026-07-01', $clave);
} catch (App\Exceptions\M11ConflictoException $e) {
    $res = ['status' => 409, 'body' => ['code' => $e->codigo, 'message' => $e->getMessage()]];
} catch (Throwable $e) {
    $res = ['status' => 500, 'body' => ['error' => $e->getMessage(), 'class' => $e::class]];
}
$out = $barrierDir.'/result_'.$worker.'.json';
file_put_contents($out, json_encode($res, JSON_THROW_ON_ERROR));
echo "WORKER_{$worker}_OK status={$res['status']}\n";