<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$target = $root.'/database/database.sqlite';
$snapshot = $root.'/database/m05_beneficios_e2e.sqlite';
if (file_exists($snapshot)) {
    unlink($snapshot);
}
touch($snapshot);

require $root.'/vendor/autoload.php';
$dotenv = Dotenv\Dotenv::createImmutable($root);
$dotenv->safeLoad();

$_ENV['DB_DATABASE'] = $snapshot;
$_SERVER['DB_DATABASE'] = $snapshot;
putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE='.$snapshot);

$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

Illuminate\Support\Facades\Config::set('database.connections.sqlite.database', $snapshot);
Illuminate\Support\Facades\DB::purge('sqlite');
Illuminate\Support\Facades\DB::reconnect('sqlite');

Illuminate\Support\Facades\Artisan::call('migrate:fresh', ['--force' => true]);

$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->call('db:seed', ['--class' => Database\Seeders\M11CatalogoSeeder::class]);
$kernel->call('db:seed', ['--class' => Database\Seeders\DemoBienestarSeeder::class]);

$politicaId = Tests\Support\M11EscenarioSynth::activarPoliticaVigente();
Tests\Support\M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
Tests\Support\M11EscenarioSynth::ocuparCupo(1, 'directorio@peralillo.demo', 'ADMIN_COMITE');
Tests\Support\M11EscenarioSynth::evidenciaActoPolitica(100);

$socioUser = App\Models\User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
$socio = App\Models\Socio::query()->where('user_id', $socioUser->id)->firstOrFail();
$socio->update(['fecha_habilitacion_beneficios' => '2025-01-01']);

App\Models\CargaFamiliar::query()->updateOrCreate(
    ['socio_id' => $socio->id, 'run' => '22.222.222-2'],
    ['nombre' => 'Hija E2E', 'estado' => 'vigente'],
);
App\Models\CargaFamiliar::query()->updateOrCreate(
    ['socio_id' => $socio->id, 'run' => '19.999.999-9'],
    ['nombre' => 'Hijo escolaridad', 'estado' => 'vigente', 'fecha_nacimiento' => '2002-03-15'],
);

$admin = App\Models\User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();
Laravel\Sanctum\Sanctum::actingAs($admin);

$baseId = Illuminate\Support\Facades\DB::table('reglas_configuracion')->insertGetId([
    'codigo' => 'BASE_NACIMIENTO',
    'clase' => 'BASE',
    'esquema_codigo' => 'BASE_GRADO',
    'revision_agenda' => 0,
    'creado_at' => now('UTC'),
]);
$vBase = Illuminate\Support\Facades\DB::table('configuracion_versiones')->insertGetId([
    'regla_id' => $baseId,
    'numero' => 1,
    'estado' => 'BORRADOR',
    'revision' => 1,
    'datos' => json_encode([
        'concepto' => 'Base nacimiento E2E',
        'base_clp' => 400_000,
        'moneda' => 'CLP',
        'periodo_inicio' => '2026-01-01',
        'periodo_fin_exclusivo' => '2027-01-01',
        'fuente_ref' => 'E2E',
    ], JSON_THROW_ON_ERROR),
    'created_at' => now(),
    'updated_at' => now(),
]);
Illuminate\Support\Facades\DB::table('configuracion_versiones')->where('id', $vBase)->update(['estado' => 'PUBLICADA', 'publicado_at' => now()]);
Illuminate\Support\Facades\DB::table('configuracion_programaciones')->insert([
    'regla_id' => $baseId,
    'version_id' => $vBase,
    'fecha_desde' => '2026-01-01',
    'tipo' => 'ACTIVAR',
    'creada_at' => now(),
]);

$navId = Illuminate\Support\Facades\DB::table('reglas_configuracion')->insertGetId([
    'codigo' => 'NACIMIENTO',
    'clase' => 'BENEFICIO',
    'esquema_codigo' => 'BENEFICIO_NACIMIENTO',
    'revision_agenda' => 0,
    'creado_at' => now('UTC'),
]);
$vNav = Illuminate\Support\Facades\DB::table('configuracion_versiones')->insertGetId([
    'regla_id' => $navId,
    'numero' => 1,
    'estado' => 'PUBLICADA',
    'revision' => 1,
    'datos' => json_encode([
        'modalidad' => 'INDIVIDUAL',
        'etiqueta' => 'Nacimiento',
        'calculo' => [
            'metodo' => 'PORCENTAJE_BASE',
            'tasa_pct' => '20.0000',
            'base_codigo' => 'BASE_NACIMIENTO',
            'redondeo_codigo' => 'HALF_UP',
        ],
        'requisitos_documento' => ['certificado_nacimiento'],
        'requiere_carga' => true,
        'otorgamiento_unidad' => 'EVENTO',
    ], JSON_THROW_ON_ERROR),
    'publicado_at' => now(),
    'created_at' => now(),
    'updated_at' => now(),
]);
Illuminate\Support\Facades\DB::table('configuracion_programaciones')->insert([
    'regla_id' => $navId,
    'version_id' => $vNav,
    'fecha_desde' => '2026-01-01',
    'tipo' => 'ACTIVAR',
    'creada_at' => now(),
]);

$baseEscId = Illuminate\Support\Facades\DB::table('reglas_configuracion')->insertGetId([
    'codigo' => 'BASE_ESCOLARIDAD',
    'clase' => 'BASE',
    'esquema_codigo' => 'BASE_GRADO',
    'revision_agenda' => 0,
    'creado_at' => now('UTC'),
]);
$vBaseEsc = Illuminate\Support\Facades\DB::table('configuracion_versiones')->insertGetId([
    'regla_id' => $baseEscId,
    'numero' => 1,
    'estado' => 'PUBLICADA',
    'revision' => 1,
    'datos' => json_encode([
        'concepto' => 'Base escolaridad E2E',
        'base_clp' => 400_000,
        'moneda' => 'CLP',
        'periodo_inicio' => '2026-01-01',
        'periodo_fin_exclusivo' => '2027-01-01',
        'fuente_ref' => 'E2E',
    ], JSON_THROW_ON_ERROR),
    'publicado_at' => now(),
    'created_at' => now(),
    'updated_at' => now(),
]);
Illuminate\Support\Facades\DB::table('configuracion_programaciones')->insert([
    'regla_id' => $baseEscId,
    'version_id' => $vBaseEsc,
    'fecha_desde' => '2026-01-01',
    'tipo' => 'ACTIVAR',
    'creada_at' => now(),
]);

$escId = Illuminate\Support\Facades\DB::table('reglas_configuracion')->insertGetId([
    'codigo' => 'ESCOLARIDAD',
    'clase' => 'BENEFICIO',
    'esquema_codigo' => 'BENEFICIO_NACIMIENTO',
    'revision_agenda' => 0,
    'creado_at' => now('UTC'),
]);
$vEsc = Illuminate\Support\Facades\DB::table('configuracion_versiones')->insertGetId([
    'regla_id' => $escId,
    'numero' => 1,
    'estado' => 'PUBLICADA',
    'revision' => 1,
    'datos' => json_encode([
        'modalidad' => 'INDIVIDUAL',
        'etiqueta' => 'Escolaridad',
        'referencia_devengo' => 'PRIMERA_QUINCENA_ABRIL',
        'calculo' => [
            'metodo' => 'PORCENTAJE_BASE',
            'tasa_pct' => '8.0000',
            'base_codigo' => 'BASE_ESCOLARIDAD',
            'redondeo_codigo' => 'HALF_UP',
        ],
        'elegibilidad' => [
            'edad_max_inclusive_anos' => 24,
            'fecha_evaluacion_edad' => '2026-03-15',
        ],
        'requisitos_documento' => ['certificado_alumno_regular'],
        'requiere_carga' => true,
        'otorgamiento_unidad' => 'PERIODO_ESCOLAR',
    ], JSON_THROW_ON_ERROR),
    'publicado_at' => now(),
    'created_at' => now(),
    'updated_at' => now(),
]);
Illuminate\Support\Facades\DB::table('configuracion_programaciones')->insert([
    'regla_id' => $escId,
    'version_id' => $vEsc,
    'fecha_desde' => '2026-01-01',
    'tipo' => 'ACTIVAR',
    'creada_at' => now(),
]);

$cargaFall = App\Models\CargaFamiliar::query()->updateOrCreate(
    ['socio_id' => $socio->id, 'run' => '17.777.777-7'],
    ['nombre' => 'Carga fallecimiento E2E', 'estado' => 'baja'],
);
Illuminate\Support\Facades\DB::table('carga_familiar_vigencias')->insert([
    'carga_id' => $cargaFall->id,
    'desde' => '2020-01-01',
    'hasta_exclusivo' => '2026-12-01',
    'fuente' => 'M03_SYNTH',
    'resolucion_ref' => 'RES-E2E-FALL',
    'identidad_version_id' => 1,
    'created_at' => now(),
    'updated_at' => now(),
]);

$baseFallId = Illuminate\Support\Facades\DB::table('reglas_configuracion')->insertGetId([
    'codigo' => 'BASE_FALLECIMIENTO_FAMILIAR',
    'clase' => 'BASE',
    'esquema_codigo' => 'BASE_GRADO',
    'revision_agenda' => 0,
    'creado_at' => now('UTC'),
]);
$vBaseFall = Illuminate\Support\Facades\DB::table('configuracion_versiones')->insertGetId([
    'regla_id' => $baseFallId,
    'numero' => 1,
    'estado' => 'PUBLICADA',
    'revision' => 1,
    'datos' => json_encode([
        'concepto' => 'Base fallecimiento E2E',
        'base_clp' => 400_000,
        'moneda' => 'CLP',
        'periodo_inicio' => '2026-01-01',
        'periodo_fin_exclusivo' => '2027-01-01',
        'fuente_ref' => 'E2E',
    ], JSON_THROW_ON_ERROR),
    'publicado_at' => now(),
    'created_at' => now(),
    'updated_at' => now(),
]);
Illuminate\Support\Facades\DB::table('configuracion_programaciones')->insert([
    'regla_id' => $baseFallId,
    'version_id' => $vBaseFall,
    'fecha_desde' => '2026-01-01',
    'tipo' => 'ACTIVAR',
    'creada_at' => now(),
]);

$fallId = Illuminate\Support\Facades\DB::table('reglas_configuracion')->insertGetId([
    'codigo' => 'FALLECIMIENTO_FAMILIAR',
    'clase' => 'BENEFICIO',
    'esquema_codigo' => 'BENEFICIO_NACIMIENTO',
    'revision_agenda' => 0,
    'creado_at' => now('UTC'),
]);
$vFall = Illuminate\Support\Facades\DB::table('configuracion_versiones')->insertGetId([
    'regla_id' => $fallId,
    'numero' => 1,
    'estado' => 'PUBLICADA',
    'revision' => 1,
    'datos' => json_encode([
        'modalidad' => 'INDIVIDUAL',
        'etiqueta' => 'Fallecimiento familiar',
        'calculo' => [
            'metodo' => 'PORCENTAJE_BASE',
            'tasa_pct' => '25.0000',
            'base_codigo' => 'BASE_FALLECIMIENTO_FAMILIAR',
            'redondeo_codigo' => 'HALF_UP',
        ],
        'requisitos_documento' => ['certificado_defuncion'],
        'requiere_carga' => true,
        'otorgamiento_unidad' => 'EVENTO',
    ], JSON_THROW_ON_ERROR),
    'publicado_at' => now(),
    'created_at' => now(),
    'updated_at' => now(),
]);
Illuminate\Support\Facades\DB::table('configuracion_programaciones')->insert([
    'regla_id' => $fallId,
    'version_id' => $vFall,
    'fecha_desde' => '2026-01-01',
    'tipo' => 'ACTIVAR',
    'creada_at' => now(),
]);

$e2eBeneficios = [
    ['BASE_ENFERMEDAD_CATASTROFICA', 'ENFERMEDAD_CATASTROFICA', '100.0000', [
        'requisitos_documento' => ['certificado_especialista', 'informe_especialista'],
        'requisitos_documento_uno_de' => true,
        'requiere_carga' => false,
        'clasificacion_operativa_defecto' => 'CATASTROFICA_POR_VALIDAR',
    ]],
    ['BASE_CATASTROFE_SINIESTRO', 'CATASTROFE_SINIESTRO', '50.0000', [
        'fuentes_informe_admitidas' => ['FIBE', 'BOMBEROS', 'DIDECO'],
        'requisitos_documento' => ['certificado_fibe', 'informe_tecnico_institucion'],
        'requisitos_documento_uno_de' => true,
        'requiere_carga' => false,
    ]],
    ['BASE_FALLECIMIENTO_AFILIADO', 'FALLECIMIENTO_AFILIADO', '50.0000', [
        'requisitos_documento' => ['certificado_defuncion_afiliado'],
        'requiere_carga' => false,
        'elegibilidad' => ['fecha_referencia_m02' => '2026-06-01'],
    ]],
];
foreach ($e2eBeneficios as [$baseCodigo, $benCodigo, $tasa, $extra]) {
    $bId = Illuminate\Support\Facades\DB::table('reglas_configuracion')->insertGetId([
        'codigo' => $baseCodigo,
        'clase' => 'BASE',
        'esquema_codigo' => 'BASE_GRADO',
        'revision_agenda' => 0,
        'creado_at' => now('UTC'),
    ]);
    $vB = Illuminate\Support\Facades\DB::table('configuracion_versiones')->insertGetId([
        'regla_id' => $bId,
        'numero' => 1,
        'estado' => 'PUBLICADA',
        'revision' => 1,
        'datos' => json_encode([
            'concepto' => "Base {$benCodigo} E2E",
            'base_clp' => 400_000,
            'moneda' => 'CLP',
            'periodo_inicio' => '2026-01-01',
            'periodo_fin_exclusivo' => '2027-01-01',
            'fuente_ref' => 'E2E',
        ], JSON_THROW_ON_ERROR),
        'publicado_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    Illuminate\Support\Facades\DB::table('configuracion_programaciones')->insert([
        'regla_id' => $bId,
        'version_id' => $vB,
        'fecha_desde' => '2026-01-01',
        'tipo' => 'ACTIVAR',
        'creada_at' => now(),
    ]);
    $benId = Illuminate\Support\Facades\DB::table('reglas_configuracion')->insertGetId([
        'codigo' => $benCodigo,
        'clase' => 'BENEFICIO',
        'esquema_codigo' => 'BENEFICIO_NACIMIENTO',
        'revision_agenda' => 0,
        'creado_at' => now('UTC'),
    ]);
    $vBen = Illuminate\Support\Facades\DB::table('configuracion_versiones')->insertGetId([
        'regla_id' => $benId,
        'numero' => 1,
        'estado' => 'PUBLICADA',
        'revision' => 1,
        'datos' => json_encode(array_merge([
            'modalidad' => 'INDIVIDUAL',
            'etiqueta' => $benCodigo,
            'calculo' => [
                'metodo' => 'PORCENTAJE_BASE',
                'tasa_pct' => $tasa,
                'base_codigo' => $baseCodigo,
                'redondeo_codigo' => 'HALF_UP',
            ],
            'otorgamiento_unidad' => 'EVENTO',
        ], $extra), JSON_THROW_ON_ERROR),
        'publicado_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    Illuminate\Support\Facades\DB::table('configuracion_programaciones')->insert([
        'regla_id' => $benId,
        'version_id' => $vBen,
        'fecha_desde' => '2026-01-01',
        'tipo' => 'ACTIVAR',
        'creada_at' => now(),
    ]);
}

copy($snapshot, $target);

$metaPath = $root.'/database/.e2e_m05_beneficios_meta.json';
file_put_contents(
    $metaPath,
    json_encode([
        'sqlite' => $target,
        'snapshot' => $snapshot,
        'socio_email' => 'elena.vargas@ejemplo.cl',
        'socio_password' => 'socio123',
        'otro_socio_email' => 'nuevo.socio@ejemplo.cl',
        'directorio_email' => 'directorio@peralillo.demo',
        'directorio_password' => 'directorio123',
    ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT),
);

echo "E2E_M05_BENEFICIOS_PREPARE_OK\n";
echo "database.sqlite={$target}\n";