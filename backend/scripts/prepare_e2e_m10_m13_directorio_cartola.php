<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$sqlite = $root.'/database/m10_m13_directorio_cartola_e2e.sqlite';
@unlink($sqlite);

putenv('DB_CONNECTION=sqlite');
putenv("DB_DATABASE={$sqlite}");
putenv('APP_ENV=local');

chdir($root);
passthru('php artisan migrate:fresh --force', $code);
if ($code !== 0) {
    exit(1);
}

require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$kernel->call('db:seed', ['--class' => Database\Seeders\DemoBienestarSeeder::class]);
$kernel->call('db:seed', ['--class' => Database\Seeders\M11CatalogoSeeder::class]);

Illuminate\Support\Facades\Storage::fake('local');

$politicaId = Tests\Support\M11EscenarioSynth::activarPoliticaVigente();
Tests\Support\M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
Tests\Support\M11EscenarioSynth::evidenciaActoPolitica(91099);
Tests\Support\M11EscenarioSynth::vincularRolCupo($politicaId, 2, 'FUNCIONAL_REF');
foreach ([
    'socios.ficha.consultar',
    'cartola.cartola.consultar',
    'cartola.movimiento.consultar',
    'reportes.reporte.exportar',
] as $permiso) {
    Tests\Support\M11EscenarioSynth::concederRolPermiso($politicaId, 'FUNCIONAL_REF', $permiso, 'COMITE');
}

$elena = App\Models\User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
$directorio = App\Models\User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();
$socio = $elena->socio;
Tests\Support\M11EscenarioSynth::ocuparCupo(1, 'admin.pol@synth', 'ADMIN_COMITE');
Tests\Support\M11EscenarioSynth::ocuparCupo(2, $directorio->email, 'FUNCIONAL_REF');

$crear = $app->make(App\Services\Reembolso\CrearSolicitudReembolsoService::class);
$workflow = $app->make(App\Services\Reembolso\SolicitudWorkflowService::class);
$solicitud = $crear->ejecutar(
    $elena,
    'medicamentos',
    now()->subDays(3)->toDateString(),
    22_000,
    'fonasa',
    [
        ['tipo_requisito' => 'Receta médica', 'archivo' => Illuminate\Http\UploadedFile::fake()->create('r.pdf', 40)],
        ['tipo_requisito' => 'Boleta', 'archivo' => Illuminate\Http\UploadedFile::fake()->create('b.pdf', 40)],
    ],
);
$workflow->aprobar($solicitud, $directorio, 22_000);
$workflow->registrarPago($solicitud->fresh(['socio']), $directorio, 'transferencia', 'TR-E2E-M10', now()->toDateString(), 22_000);

$servicio = $app->make(App\Services\M10\CartolaSaludConsultaService::class);
$revision = $servicio->resumen($socio, (int) now()->year)['revision_cartola'];

file_put_contents(
    $root.'/database/.e2e_m10_m13_directorio_cartola_meta.json',
    json_encode([
        'sqlite' => $sqlite,
        'socio_id' => (int) $socio->id,
        'anio' => (int) now()->year,
        'revision_cartola' => $revision,
        'directorio_email' => $directorio->email,
        'directorio_password' => 'directorio123',
        'admin_email' => 'admin.pol@synth',
        'admin_password' => 'synth-test',
        'evidencia_publicacion' => 91099,
        'consumo_esperado' => 22_000,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
);

echo "E2E_M10_M13_DIRECTORIO_CARTOLA_PREPARE_OK socio={$socio->id}\n";