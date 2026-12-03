<?php

declare(strict_types=1);

$root = dirname(__DIR__);
passthru('php '.escapeshellarg($root.'/scripts/prepare_e2e_m02_incorporacion.php'), $code);
if ($code !== 0) {
    exit($code);
}

require $root.'/vendor/autoload.php';
$incMeta = json_decode((string) file_get_contents($root.'/database/.e2e_m02_incorporacion_meta.json'), true, 512, JSON_THROW_ON_ERROR);
$_ENV['DB_DATABASE'] = $incMeta['sqlite'];
$_SERVER['DB_DATABASE'] = $incMeta['sqlite'];
putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE='.$incMeta['sqlite']);

$app = require $root.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();
Illuminate\Support\Facades\Config::set('database.connections.sqlite.database', $incMeta['sqlite']);
Illuminate\Support\Facades\DB::purge('sqlite');
Illuminate\Support\Facades\DB::reconnect('sqlite');

$kernel->call('db:seed', ['--class' => Database\Seeders\M11CatalogoSeeder::class]);

$politicaId = Tests\Support\M11EscenarioSynth::activarPoliticaVigente();
Tests\Support\M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
Tests\Support\M11EscenarioSynth::ocuparCupo(1, $incMeta['directorio_email'], 'ADMIN_COMITE');
Tests\Support\M11EscenarioSynth::vincularRolCupo($politicaId, 7, 'FUNCIONAL_REF');
Tests\Support\M11EscenarioSynth::concederRolPermiso($politicaId, 'FUNCIONAL_REF', 'socios.ficha.consultar', 'COMITE');
Tests\Support\M11EscenarioSynth::concederRolPermiso($politicaId, 'FUNCIONAL_REF', 'cargas.vigencia.consultar', 'COMITE');
$consultor = Tests\Support\M11EscenarioSynth::ocuparCupo(7, 'm03.consulta@peralillo.demo', 'FUNCIONAL_REF')['user'];
$consultor->forceFill(['password' => Illuminate\Support\Facades\Hash::make('consulta123')])->save();

$directorio = App\Models\User::query()->where('email', $incMeta['directorio_email'])->firstOrFail();
$solicitud = App\Models\SolicitudIncorporacion::query()->where('folio', $incMeta['folio'])->firstOrFail();
$aprobar = $app->make(App\Services\Incorporacion\AprobarIncorporacionService::class);
$aprobar->ejecutar($solicitud, $directorio, 'Aprobación E2E M03 vigencia');

$postulante = App\Models\User::query()->where('email', $incMeta['postulante_email'])->firstOrFail();
$socio = App\Models\Socio::query()->where('user_id', $postulante->id)->firstOrFail();
$socio->update([
    'fecha_ingreso' => '2020-01-01',
    'fecha_habilitacion_beneficios' => '2020-01-01',
]);
Illuminate\Support\Facades\DB::table('carga_familiar_vigencias')
    ->whereIn('carga_id', App\Models\CargaFamiliar::query()->where('socio_id', $socio->id)->pluck('id'))
    ->update(['desde' => '2020-01-01', 'updated_at' => now()]);
$carga = App\Models\CargaFamiliar::query()->where('socio_id', $socio->id)->orderBy('id')->first();
if ($carga === null) {
    fwrite(STDERR, "E2E_M03_VIGENCIA: sin carga post-incorporacion\n");
    exit(1);
}

$propuestaPendienteId = DB::table('carga_familiar_resoluciones')->insertGetId([
    'carga_id' => $carga->id,
    'socio_id' => $socio->id,
    'tipo' => 'CAMBIO_PROPUESTO',
    'estado' => 'PENDIENTE',
    'fecha_efectiva' => '2026-12-15',
    'causal' => 'Propuesta de cambio pendiente de resolución E2E VIG-07',
    'evidencia_privada' => null,
    'revision_carga' => (int) $carga->revision_identidad,
    'resolucion_ref' => hash('sha256', 'M03|PENDIENTE|E2E|'.$carga->id),
    'actor_id' => $directorio->id,
    'created_at' => now(),
    'updated_at' => now(),
]);

$metaPath = $root.'/database/.e2e_m03_vigencia_meta.json';
file_put_contents(
    $metaPath,
    json_encode(array_merge($incMeta, [
        'socio_id' => (int) $socio->id,
        'carga_id' => (int) $carga->id,
        'carga_run' => $carga->run,
        'directorio_password' => 'directorio123',
        'consultor_email' => 'm03.consulta@peralillo.demo',
        'consultor_password' => 'consulta123',
        'propuesta_pendiente_id' => (int) $propuestaPendienteId,
        'causal_rechazo_vig07' => 'Rechazo administrativo sin aplicar cambio propuesto',
    ]), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT),
);

copy($incMeta['sqlite'], $root.'/database/database.sqlite');

echo "E2E_M03_VIGENCIA_PREPARE_OK socio={$socio->id} carga={$carga->id}\n";
echo "meta={$metaPath}\n";