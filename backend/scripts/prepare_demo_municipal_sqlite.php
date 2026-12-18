<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$sqlite = $root.'/database/demo_municipal_peralillo.sqlite';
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

Illuminate\Support\Facades\Storage::fake('local');

$kernel->call('db:seed', ['--class' => Database\Seeders\DemoBienestarSeeder::class, '--force' => true]);
$kernel->call('db:seed', ['--class' => Database\Seeders\M11CatalogoSeeder::class, '--force' => true]);
$kernel->call('db:seed', ['--class' => Database\Seeders\DemoClientePeralilloSeeder::class, '--force' => true]);

$maria = App\Models\User::query()->where('email', 'maria.venegas@peralillo.demo')->firstOrFail();
$admin = App\Models\User::query()->where('email', Database\Seeders\DemoClientePeralilloSeeder::ADMIN_EMAIL)->firstOrFail();
$socio = $maria->socio;
if ($socio === null) {
    fwrite(STDERR, "maria.venegas sin socio\n");
    exit(1);
}

$crear = $app->make(App\Services\Reembolso\CrearSolicitudReembolsoService::class);
$workflow = $app->make(App\Services\Reembolso\SolicitudWorkflowService::class);
$solicitud = $crear->ejecutar(
    $maria,
    'medicamentos',
    now()->subDays(5)->toDateString(),
    18_500,
    'fonasa',
    [
        ['tipo_requisito' => 'Receta médica', 'archivo' => Illuminate\Http\UploadedFile::fake()->create('receta.pdf', 40)],
        ['tipo_requisito' => 'Boleta', 'archivo' => Illuminate\Http\UploadedFile::fake()->create('boleta.pdf', 40)],
    ],
);
$workflow->aprobar($solicitud, $admin, 18_500);
$workflow->registrarPago($solicitud->fresh(['socio']), $admin, 'transferencia', 'TR-DEMO-MUNI', now()->toDateString(), 18_500);

Tests\Support\M11EscenarioSynth::evidenciaActoPolitica(9101);
$fechaBonosMes = now()->startOfMonth()->addDays(8)->toDateString();
$mesBonosDemo = (int) now()->month;
$ordenNac = Tests\Support\DemoAyudaAcreditadaSynth::acreditarOrdenDemoApp($app, $admin, $maria, $socio, $fechaBonosMes, 'muni-nac');
$ordenEsc = Tests\Support\DemoAyudaAcreditadaSynth::acreditarEscolaridadOrdenDemoApp($app, $admin, $maria, $socio, $fechaBonosMes, 'muni-esc');
$ayudaImporte = (int) $ordenNac->importe_clp + (int) $ordenEsc->importe_clp;

$servicio = $app->make(App\Services\M10\CartolaSaludConsultaService::class);
$anio = (int) now()->year;
$resumen = $servicio->resumen($socio, $anio);
$revision = $resumen['revision_cartola'];
$revisionAyudas = $resumen['ayudas']['revision_cartola'] ?? '';
$consumo = (int) ($resumen['salud']['consumo_neto_clp'] ?? 0);

$meta = [
    'sqlite' => $sqlite,
    'git_ref' => getenv('DEMO_MUNICIPAL_GIT_REF') ?: trim((string) shell_exec('git -C '.escapeshellarg(dirname($root)).' rev-parse HEAD 2>/dev/null')),
    'admin' => Database\Seeders\DemoClientePeralilloSeeder::ADMIN_EMAIL,
    'tesoreria' => 'tesoreria@peralillo.demo',
    'clave' => Database\Seeders\DemoClientePeralilloSeeder::CLAVE_DEMO,
    'socio_id' => (int) $socio->id,
    'socio_email' => 'maria.venegas@peralillo.demo',
    'anio' => $anio,
    'revision_cartola' => $revision,
    'revision_cartola_ayudas' => $revisionAyudas,
    'consumo_esperado_clp' => $consumo,
    'ayuda_esperada_clp' => $ayudaImporte,
    'ayudas_mes_demo' => $mesBonosDemo,
    'bonos_demo_mes' => [
        [
            'orden_id' => (int) $ordenNac->id,
            'beneficio_codigo' => 'NACIMIENTO',
            'importe_clp' => (int) $ordenNac->importe_clp,
        ],
        [
            'orden_id' => (int) $ordenEsc->id,
            'beneficio_codigo' => 'ESCOLARIDAD',
            'importe_clp' => (int) $ordenEsc->importe_clp,
        ],
    ],
];
file_put_contents(
    $root.'/database/.demo_municipal_peralillo_meta.json',
    json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
);

echo "PREPARE_DEMO_MUNICIPAL_SQLITE_OK sqlite={$sqlite} socio={$socio->id} consumo={$consumo}\n";