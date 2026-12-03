<?php

declare(strict_types=1);

$root = dirname(__DIR__);
passthru('php '.escapeshellarg($root.'/scripts/prepare_e2e_m03_alta_concurrente.php'), $code);
if ($code !== 0) {
    exit($code);
}

$meta = json_decode((string) file_get_contents($root.'/database/.e2e_m03_alta_concurrente_meta.json'), true, 512, JSON_THROW_ON_ERROR);
require $root.'/vendor/autoload.php';
putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE='.$meta['sqlite']);

$app = require $root.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();
Illuminate\Support\Facades\DB::table('m03_concurrencia_traza')->truncate();

$barrierDir = sys_get_temp_dir().'/m03_barrier_'.bin2hex(random_bytes(4));
mkdir($barrierDir);
$workerScript = $root.'/scripts/m03_alta_concurrente_worker.php';
$socio = (string) $meta['socio_id'];

$procs = [];
$actorEmail = $meta['directorio_email'];
$nombreIdempotente = 'Concurrente E2E VIG04';
foreach ([
    ['w1', 'vig04-dual-key', $meta['run_formato_a'], $nombreIdempotente],
    ['w2', 'vig04-dual-key', $meta['run_formato_b'], $nombreIdempotente],
] as [$wid, $key, $run, $nom]) {
    $cmd = sprintf(
        'M03_WORKER_ACTOR_EMAIL=%s php %s %s %s %s %s %s %s %s',
        escapeshellarg($actorEmail),
        escapeshellarg($workerScript),
        escapeshellarg($wid),
        escapeshellarg($barrierDir),
        escapeshellarg($meta['sqlite']),
        escapeshellarg($socio),
        escapeshellarg($key),
        escapeshellarg($run),
        escapeshellarg($nom),
    );
    $procs[$wid] = [
        'proc' => proc_open($cmd, [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, $root),
        'pipes' => $pipes,
    ];
}
$deadline = microtime(true) + 30;
while (! is_file($barrierDir.'/ready_w1') || ! is_file($barrierDir.'/ready_w2')) {
    if (microtime(true) > $deadline) {
        fwrite(STDERR, "barrier workers no listos\n");
        exit(1);
    }
    usleep(5000);
}
touch($barrierDir.'/go');
foreach ($procs as $wid => $entry) {
    $err = stream_get_contents($entry['pipes'][2]);
    $out = stream_get_contents($entry['pipes'][1]);
    $exit = proc_close($entry['proc']);
    fwrite(STDERR, "worker_{$wid} exit={$exit} stdout=".trim((string) $out)." stderr=".trim((string) $err)."\n");
}

$r1 = json_decode((string) file_get_contents($barrierDir.'/result_w1.json'), true, 512, JSON_THROW_ON_ERROR);
$r2 = json_decode((string) file_get_contents($barrierDir.'/result_w2.json'), true, 512, JSON_THROW_ON_ERROR);
$id1 = $r1['body']['data']['carga_id'] ?? null;
$id2 = $r2['body']['data']['carga_id'] ?? null;
if ($id1 === null || $id2 === null || $id1 !== $id2) {
    fwrite(STDERR, "VERIFY_M03_ALTA_CONCURRENTE_DUAL_FAIL ids id1={$id1} id2={$id2}\n");
    fwrite(STDERR, 'worker_w1_json='.json_encode($r1, JSON_UNESCAPED_UNICODE)."\n");
    fwrite(STDERR, 'worker_w2_json='.json_encode($r2, JSON_UNESCAPED_UNICODE)."\n");
    exit(1);
}

$trazas = Illuminate\Support\Facades\DB::table('m03_concurrencia_traza')->orderBy('microtime_us')->get();
$ventanas = [];
foreach ($trazas->groupBy('worker') as $w => $rows) {
    $ini = null;
    $fin = null;
    foreach ($rows as $row) {
        $fase = (string) $row->fase;
        $t = (int) $row->microtime_us;
        if (in_array($fase, ['pre_recurso_sincronizado', 'antes_lock_recurso', 'inicio_transaccion', 'post_barrera_sincronizada'], true)) {
            $ini = $ini === null ? $t : min($ini, $t);
        }
        if (
            str_starts_with($fase, 'commit_carga_')
            || str_starts_with($fase, 'replay_idempotencia_')
        ) {
            $fin = $fin === null ? $t : max($fin, $t);
        }
    }
    if ($ini !== null && $fin !== null) {
        $ventanas[(string) $w] = [$ini, $fin];
    }
}
$solapamiento = false;
if (isset($ventanas['w1'], $ventanas['w2'])) {
    [$a0, $a1] = $ventanas['w1'];
    [$b0, $b1] = $ventanas['w2'];
    $solapamiento = $a0 <= $b1 && $b0 <= $a1;
}
$postBarrera = $trazas->where('fase', 'post_barrera_sincronizada');
if ($postBarrera->count() >= 2 && $solapamiento) {
    $spreadUs = $postBarrera->max('microtime_us') - $postBarrera->min('microtime_us');
    fwrite(STDERR, "traza_post_barrera_spread_us={$spreadUs}\n");
} elseif ($postBarrera->count() < 2) {
    fwrite(STDERR, "traza_post_barrera_insuficiente count={$postBarrera->count()}\n");
}

$cargas = Illuminate\Support\Facades\DB::table('cargas_familiares')
    ->where('socio_id', $meta['socio_id'])
    ->whereIn('run', ['158765403', '15.876.540-3', $meta['run_formato_a'], $meta['run_formato_b']])
    ->count();
$intervalos = Illuminate\Support\Facades\DB::table('carga_familiar_vigencias')
    ->where('carga_id', $id1)
    ->count();

$overlapTag = ($solapamiento && $postBarrera->count() >= 2) ? 'overlap_demostrado' : 'overlap_pendiente';
echo "VERIFY_M03_ALTA_CONCURRENTE_DUAL_OK carga={$id1} intervalos={$intervalos} cargas_run={$cargas} {$overlapTag}\n";

// Conflicto: mismas condiciones RUN, claves distintas, nombres distintos
Illuminate\Support\Facades\DB::table('m03_concurrencia_traza')->truncate();
Illuminate\Support\Facades\DB::table('cargas_familiares')->where('id', $id1)->delete();
Illuminate\Support\Facades\DB::table('carga_familiar_vigencias')->where('carga_id', $id1)->delete();
Illuminate\Support\Facades\DB::table('m03_alta_carga_idempotencia')->truncate();
@unlink($barrierDir.'/result_w1.json');
@unlink($barrierDir.'/result_w2.json');
@unlink($barrierDir.'/go');
@unlink($barrierDir.'/ready_w1');
@unlink($barrierDir.'/ready_w2');
@unlink($barrierDir.'/entered_w1');
@unlink($barrierDir.'/entered_w2');
@unlink($barrierDir.'/at_recurso_w1');
@unlink($barrierDir.'/at_recurso_w2');

foreach ([
    ['w1', 'vig04-conf-a', $meta['run_formato_a'], 'Nombre conflicto A'],
    ['w2', 'vig04-conf-b', $meta['run_formato_b'], 'Nombre conflicto B'],
] as [$wid, $key, $run, $nom]) {
    $cmd = sprintf(
        'M03_WORKER_ACTOR_EMAIL=%s php %s %s %s %s %s %s %s %s',
        escapeshellarg($actorEmail),
        escapeshellarg($workerScript),
        escapeshellarg($wid),
        escapeshellarg($barrierDir),
        escapeshellarg($meta['sqlite']),
        escapeshellarg($socio),
        escapeshellarg($key),
        escapeshellarg($run),
        escapeshellarg($nom),
    );
    $procs[$wid] = [
        'proc' => proc_open($cmd, [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, $root),
        'pipes' => $pipes,
    ];
}
$deadline = microtime(true) + 30;
while (! is_file($barrierDir.'/ready_w1') || ! is_file($barrierDir.'/ready_w2')) {
    if (microtime(true) > $deadline) {
        fwrite(STDERR, "barrier conflicto no listo\n");
        exit(1);
    }
    usleep(5000);
}
touch($barrierDir.'/go');
$rConf1 = null;
$rConf2 = null;
foreach ($procs as $wid => $entry) {
    $err = stream_get_contents($entry['pipes'][2]);
    $out = stream_get_contents($entry['pipes'][1]);
    $exit = proc_close($entry['proc']);
    fwrite(STDERR, "worker_{$wid}_conflicto exit={$exit} stdout=".trim((string) $out)." stderr=".trim((string) $err)."\n");
}
$rConf1 = json_decode((string) file_get_contents($barrierDir.'/result_w1.json'), true);
$rConf2 = json_decode((string) file_get_contents($barrierDir.'/result_w2.json'), true);
$status = [(int) ($rConf1['status'] ?? 0), (int) ($rConf2['status'] ?? 0)];
sort($status);
if ($status !== [200, 409]) {
    fwrite(STDERR, 'VERIFY_M03_ALTA_CONCURRENTE_DUAL_FAIL conflicto_status='.json_encode($status)."\n");
    fwrite(STDERR, 'w1='.json_encode($rConf1)."\nw2=".json_encode($rConf2)."\n");
    exit(1);
}
$final = Illuminate\Support\Facades\DB::table('cargas_familiares')
    ->where('socio_id', $meta['socio_id'])
    ->where(function ($q) use ($meta) {
        $q->where('run', '158765403')->orWhere('run', $meta['run_formato_a']);
    })
    ->count();
if ($final !== 1) {
    fwrite(STDERR, "VERIFY_M03_ALTA_CONCURRENTE_DUAL_FAIL conflicto_final={$final}\n");
    exit(1);
}
echo "VERIFY_M03_ALTA_CONCURRENTE_DUAL_CONFLICTO_OK una_carga_canonica={$final}\n";