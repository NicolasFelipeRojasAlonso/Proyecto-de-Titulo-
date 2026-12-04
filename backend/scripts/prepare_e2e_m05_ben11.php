<?php

declare(strict_types=1);

putenv('M05_PV03_COLEGIADA_SYNTH=1');
$_ENV['M05_PV03_COLEGIADA_SYNTH'] = '1';
$_SERVER['M05_PV03_COLEGIADA_SYNTH'] = '1';

$root = dirname(__DIR__);
passthru('php '.escapeshellarg($root.'/scripts/prepare_e2e_m05_beneficios.php'), $code);
if ($code !== 0) {
    exit($code);
}

require $root.'/vendor/autoload.php';
$metaBase = $root.'/database/.e2e_m05_beneficios_meta.json';
$baseMeta = json_decode((string) file_get_contents($metaBase), true, 512, JSON_THROW_ON_ERROR);

$_ENV['DB_DATABASE'] = $baseMeta['sqlite'];
putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE='.$baseMeta['sqlite']);
putenv('M05_PV03_COLEGIADA_SYNTH=1');

$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\Config::set('database.connections.sqlite.database', $baseMeta['sqlite']);
Illuminate\Support\Facades\Config::set('bienestar.m05.pv03_colegiada_sintetica', true);
Illuminate\Support\Facades\DB::purge('sqlite');
Illuminate\Support\Facades\DB::reconnect('sqlite');
Illuminate\Support\Facades\Storage::fake('local');

$politicaId = (int) Illuminate\Support\Facades\DB::table('politicas_acceso')->where('estado', 'VIGENTE')->value('id');
Tests\Support\M11EscenarioSynth::vincularRolCupo($politicaId, 7, 'FUNCIONAL_REF');
foreach (['beneficios.solicitud.revisar', 'beneficios.solicitud.resolver', 'beneficios.solicitud.votar'] as $perm) {
    Tests\Support\M11EscenarioSynth::concederRolPermiso($politicaId, 'FUNCIONAL_REF', $perm, 'COMITE');
}
Tests\Support\M11EscenarioSynth::evidenciaActoPolitica(100);
Tests\Support\M11EscenarioSynth::evidenciaActoPolitica(1041);

$admin = Tests\Support\M11EscenarioSynth::ocuparCupo(1, 'directorio@peralillo.demo', 'ADMIN_COMITE')['user'];
$comite2 = Tests\Support\M11EscenarioSynth::ocuparCupo(7, 'comite2@peralillo.demo', 'FUNCIONAL_REF')['user'];

$elena = App\Models\User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
$socio = App\Models\Socio::query()->where('user_id', $elena->id)->firstOrFail();
$carga = App\Models\CargaFamiliar::query()->where('socio_id', $socio->id)->where('run', '19.999.999-9')->firstOrFail();

$solicitudes = $app->make(App\Services\M05\M05BeneficiosSolicitudService::class);
$directorio = $app->make(App\Services\M05\M05DirectorioBeneficiosService::class);
$votacion = $app->make(App\Services\M05\M05BeneficioVotacionService::class);

Laravel\Sanctum\Sanctum::actingAs($elena);
$borrador = $solicitudes->crearBorrador($elena, 'ESCOLARIDAD')['body']['data'];
$id = (int) $borrador['id'];
$solicitudes->actualizarBorrador($elena, $id, 1, [
    'carga_id' => $carga->id,
    'periodo_escolar' => '2026',
    'categoria_estudio' => 'superior',
    'fecha_referencia_regla' => '2026-03-15',
]);
$solicitudes->adjuntarDocumento(
    $elena,
    $id,
    'certificado_alumno_regular',
    Illuminate\Http\UploadedFile::fake()->create('cert-v1.pdf', 8, 'application/pdf'),
);
$prev = $solicitudes->previsualizar($elena, $id)['body']['data'];
$solicitudes->enviar($elena, $id, [
    'version_esperada' => $prev['revision'],
    'regla_version_esperada_id' => $prev['regla_version_id'],
    'base_version_esperada_id' => $prev['base_version_id'],
    'documento_ids' => $prev['documento_ids'],
], 'e2e-ben11-env');

Laravel\Sanctum\Sanctum::actingAs($admin);
$directorio->tomar($admin, $id, 1);
$votacion->votar($admin, $id, 1, 'FAVOR', 100, 'e2e-r1-a');
Laravel\Sanctum\Sanctum::actingAs($comite2);
$votacion->votar($comite2, $id, 1, 'FAVOR', 100, 'e2e-r1-b');

Laravel\Sanctum\Sanctum::actingAs($admin);
$directorio->resolver($admin, $id, [
    'decision' => 'observar',
    'revision_expediente_esperada' => 1,
    'causal' => 'Observación BEN-11 E2E',
    'mensaje_socio' => 'Corrija certificado legible.',
], 'e2e-ben11-obs');

$solicitud = App\Models\BeneficioSolicitud::query()->findOrFail($id);

file_put_contents(
    $root.'/database/.e2e_m05_ben11_meta.json',
    json_encode([
        'sqlite' => $baseMeta['sqlite'],
        'socio_email' => $baseMeta['socio_email'],
        'socio_password' => $baseMeta['socio_password'],
        'directorio_email' => $baseMeta['directorio_email'],
        'directorio_password' => $baseMeta['directorio_password'],
        'comite2_email' => $comite2->email,
        'comite2_password' => 'synth-test',
        'solicitud_id' => $id,
        'folio' => $solicitud->folio,
        'revision_expediente' => (int) $solicitud->revision_expediente,
        'votos_revision_1' => 2,
        'quorum' => 2,
        'evidencia_acta_id' => 100,
        'evidencia_subsanacion_id' => 1041,
    ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT),
);

echo "E2E_M05_BEN11_PREPARE_OK folio={$solicitud->folio} id={$id}\n";