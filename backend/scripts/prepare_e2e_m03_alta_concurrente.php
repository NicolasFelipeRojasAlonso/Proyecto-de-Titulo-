<?php

declare(strict_types=1);

$root = dirname(__DIR__);
passthru('php '.escapeshellarg($root.'/scripts/prepare_e2e_m02_incorporacion.php'), $code);
if ($code !== 0) {
    exit($code);
}

require $root.'/vendor/autoload.php';
$incMeta = json_decode((string) file_get_contents($root.'/database/.e2e_m02_incorporacion_meta.json'), true, 512, JSON_THROW_ON_ERROR);
putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE='.$incMeta['sqlite']);

$app = require $root.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();
$kernel->call('db:seed', ['--class' => Database\Seeders\M11CatalogoSeeder::class]);
$politicaId = Tests\Support\M11EscenarioSynth::activarPoliticaVigente();
Tests\Support\M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
Tests\Support\M11EscenarioSynth::ocuparCupo(1, $incMeta['directorio_email'], 'ADMIN_COMITE');

$directorio = App\Models\User::query()->where('email', $incMeta['directorio_email'])->firstOrFail();
$solicitud = App\Models\SolicitudIncorporacion::query()->where('folio', $incMeta['folio'])->firstOrFail();
$app->make(App\Services\Incorporacion\AprobarIncorporacionService::class)->ejecutar($solicitud, $directorio, 'E2E alta concurrente');
$postulante = App\Models\User::query()->where('email', $incMeta['postulante_email'])->firstOrFail();
$socio = App\Models\Socio::query()->where('user_id', $postulante->id)->firstOrFail();

$metaPath = $root.'/database/.e2e_m03_alta_concurrente_meta.json';
file_put_contents($metaPath, json_encode([
    'sqlite' => $incMeta['sqlite'],
    'directorio_email' => $incMeta['directorio_email'],
    'directorio_password' => 'directorio123',
    'socio_id' => (int) $socio->id,
    'run_formato_a' => '15.876.540-3',
    'run_formato_b' => '158765403',
    'fecha_efectiva' => '2026-07-01',
], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));

copy($incMeta['sqlite'], $root.'/database/database.sqlite');
echo "E2E_M03_ALTA_CONCURRENTE_PREPARE_OK socio={$socio->id}\n";