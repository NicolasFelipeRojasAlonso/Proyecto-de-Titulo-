<?php

declare(strict_types=1);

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

$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\Config::set('database.connections.sqlite.database', $baseMeta['sqlite']);
Illuminate\Support\Facades\DB::purge('sqlite');
Illuminate\Support\Facades\DB::reconnect('sqlite');
Illuminate\Support\Facades\Storage::fake('local');

Tests\Support\M11EscenarioSynth::evidenciaActoPolitica(1041);

$elena = App\Models\User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
$admin = App\Models\User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();
$socio = App\Models\Socio::query()->where('user_id', $elena->id)->firstOrFail();
$carga = App\Models\CargaFamiliar::query()->where('socio_id', $socio->id)->where('run', '19.999.999-9')->firstOrFail();

$solicitudes = $app->make(App\Services\M05\M05BeneficiosSolicitudService::class);
$directorio = $app->make(App\Services\M05\M05DirectorioBeneficiosService::class);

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
], 'e2e-sub-pre-env');

Laravel\Sanctum\Sanctum::actingAs($admin);
$directorio->tomar($admin, $id, 1);
$directorio->resolver($admin, $id, [
    'decision' => 'observar',
    'revision_expediente_esperada' => 1,
    'causal' => 'Certificado ilegible E2E',
    'mensaje_socio' => 'Adjunte certificado de alumno regular legible.',
], 'e2e-sub-obs');

$solicitud = App\Models\BeneficioSolicitud::query()->findOrFail($id);

file_put_contents(
    $root.'/database/.e2e_m05_subsanacion_meta.json',
    json_encode([
        'sqlite' => $baseMeta['sqlite'],
        'socio_email' => $baseMeta['socio_email'],
        'socio_password' => $baseMeta['socio_password'],
        'directorio_email' => $baseMeta['directorio_email'],
        'solicitud_id' => $id,
        'folio' => $solicitud->folio,
        'revision_expediente' => (int) $solicitud->revision_expediente,
        'regla_version_id' => (int) $solicitud->regla_version_id,
        'importe_esperado_clp' => (int) $solicitud->importe_calculado_clp,
        'observacion' => $solicitud->mensaje_socio,
        'evidencia_declaracion_id' => (int) config('bienestar.m05.pv10_evidencia_declaracion_id'),
        'proposito_documento' => 'certificado_alumno_regular',
    ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT),
);

echo "E2E_M05_SUBSANACION_PREPARE_OK folio={$solicitud->folio} id={$id}\n";