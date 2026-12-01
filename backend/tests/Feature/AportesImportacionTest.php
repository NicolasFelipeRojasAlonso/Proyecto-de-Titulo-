<?php

namespace Tests\Feature;

use App\Enums\EstadoImportacionDescuento;
use App\Enums\RolUsuario;
use App\Models\CupoMovimiento;
use App\Models\ImportacionDescuento;
use App\Models\Socio;
use App\Models\User;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\NominaXlsxFactory;
use Tests\TestCase;

class AportesImportacionTest extends TestCase
{
    use RefreshDatabase;

    private const PERFIL = 'PERALILLO_RRHH_SYNTH';

    protected function setUp(): void
    {
        parent::setUp();
        $this->app['env'] = 'testing';
        Config::set('bienestar.aportes.habilitado', null);
        $this->seed(DemoBienestarSeeder::class);
        Storage::fake('local');
        $this->asegurarSocioConRun('12.345.678-5', 'elena.vargas@ejemplo.cl');
    }

    private function directorio(): User
    {
        return User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();
    }

    private function otroDirectorio(): User
    {
        return User::query()->firstOrCreate(
            ['email' => 'segundo.directorio@peralillo.demo'],
            [
                'name' => 'Segundo Directorio',
                'password' => Hash::make('directorio123'),
                'rol' => RolUsuario::Directorio,
            ],
        );
    }

    private function forzarEntornoProduccion(): void
    {
        Config::set('bienestar.aportes.habilitado', true);
        $this->app['env'] = 'production';
    }

    private function socio(): User
    {
        return User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
    }

    private function asegurarSocioConRun(string $run, string $email): Socio
    {
        $user = User::query()->where('email', $email)->firstOrFail();

        return Socio::query()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'run' => $run,
                'fecha_ingreso' => now()->subYear()->toDateString(),
                'unidad' => 'Administración Municipal',
                'prevision' => 'fonasa',
            ],
        );
    }

    private function archivoTemporal(array $filas, string $nombre = 'nomina.xlsx', bool $formulaRun = false): UploadedFile
    {
        $ruta = sys_get_temp_dir().'/'.uniqid('nomina_', true).'.xlsx';
        NominaXlsxFactory::crear($ruta, $filas, $formulaRun);

        return new UploadedFile($ruta, $nombre, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function cargar(array $filas, string $periodo = '2025-11', bool $formulaRun = false): int
    {
        Sanctum::actingAs($this->directorio());
        $archivo = $this->archivoTemporal($filas, 'nomina.xlsx', $formulaRun);

        $res = $this->post('/api/directorio/aportes/importaciones', [
            'periodo' => $periodo,
            'perfil_codigo' => self::PERFIL,
            'perfil_version' => 1,
            'archivo' => $archivo,
        ])->assertCreated();

        return (int) $res->json('data.id');
    }

    #[Test]
    public function socio_no_puede_cargar_nomina(): void
    {
        Sanctum::actingAs($this->socio());
        $archivo = $this->archivoTemporal([NominaXlsxFactory::filaValida()]);

        $this->post('/api/directorio/aportes/importaciones', [
            'periodo' => '2025-11',
            'perfil_codigo' => self::PERFIL,
            'perfil_version' => 1,
            'archivo' => $archivo,
        ])->assertForbidden();
    }

    #[Test]
    public function lote_valido_queda_validada(): void
    {
        $id = $this->cargar([NominaXlsxFactory::filaValida()]);
        Sanctum::actingAs($this->directorio());

        $this->postJson("/api/directorio/aportes/importaciones/{$id}/validar")
            ->assertOk()
            ->assertJsonPath('data.estado', EstadoImportacionDescuento::Validada->value)
            ->assertJsonPath('data.conteos.validas', 1);

        $this->assertDatabaseCount('cupo_movimientos', 0);
    }

    #[Test]
    public function run_invalido_genera_incidencia_bloqueante(): void
    {
        $id = $this->cargar([['47', 'Ana', 'Pérez', '12.345.678-0', 10_000, '2025-11-10']]);
        Sanctum::actingAs($this->directorio());
        $this->postJson("/api/directorio/aportes/importaciones/{$id}/validar")->assertOk();

        $detalle = $this->getJson("/api/directorio/aportes/importaciones/{$id}")->assertOk();
        $this->assertSame(EstadoImportacionDescuento::Cargada->value, $detalle->json('data.estado'));
        $incidencias = $detalle->json('data.filas.data.0.incidencias');
        $this->assertNotEmpty($incidencias);
        $codigos = array_column($incidencias, 'codigo');
        $this->assertContains('RUN_INVALIDO', $codigos);
        $runIncidencia = collect($incidencias)->firstWhere('codigo', 'RUN_INVALIDO');
        $this->assertSame('D', $runIncidencia['columna']);
    }

    #[Test]
    public function run_desconocido_no_resuelve_socio(): void
    {
        $id = $this->cargar([['47', 'Luis', 'Rojas', '16.012.345-1', 12_000, '2025-11-12']]);
        Sanctum::actingAs($this->directorio());
        $this->postJson("/api/directorio/aportes/importaciones/{$id}/validar")->assertOk();

        $detalle = $this->getJson("/api/directorio/aportes/importaciones/{$id}")->assertOk();
        $codigos = array_column($detalle->json('data.filas.data.0.incidencias'), 'codigo');
        $this->assertContains('RUN_NO_RESUELVE', $codigos);
    }

    #[Test]
    public function run_duplicado_con_formato_distinto(): void
    {
        $filas = [
            NominaXlsxFactory::filaValida('12.345.678-5'),
            NominaXlsxFactory::filaValida('123456785'),
        ];
        $id = $this->cargar($filas);
        Sanctum::actingAs($this->directorio());
        $this->postJson("/api/directorio/aportes/importaciones/{$id}/validar")->assertOk();

        $detalle = $this->getJson("/api/directorio/aportes/importaciones/{$id}")->assertOk();
        $this->assertSame(EstadoImportacionDescuento::Cargada->value, $detalle->json('data.estado'));
        $filasResp = $detalle->json('data.filas.data');
        $codigos = array_merge(...array_map(fn ($f) => array_column($f['incidencias'] ?? [], 'codigo'), $filasResp));
        $this->assertContains('RUN_DUPLICADO', $codigos);
    }

    #[Test]
    public function monto_y_fecha_invalidos(): void
    {
        $id = $this->cargar([['47', 'Pedro', 'Lagos', '12.345.678-5', -100, '31-10-2025']]);
        Sanctum::actingAs($this->directorio());
        $this->postJson("/api/directorio/aportes/importaciones/{$id}/validar")->assertOk();

        $detalle = $this->getJson("/api/directorio/aportes/importaciones/{$id}")->assertOk();
        $codigos = array_column($detalle->json('data.filas.data.0.incidencias'), 'codigo');
        $this->assertContains('MONTO_INVALIDO', $codigos);
        $this->assertContains('FECHA_INVALIDA', $codigos);
    }

    #[Test]
    public function formula_en_run_es_bloqueante(): void
    {
        $id = $this->cargar([NominaXlsxFactory::filaValida()], '2025-11', true);
        Sanctum::actingAs($this->directorio());
        $this->postJson("/api/directorio/aportes/importaciones/{$id}/validar")->assertOk();

        $detalle = $this->getJson("/api/directorio/aportes/importaciones/{$id}")->assertOk();
        $codigos = array_column($detalle->json('data.filas.data.0.incidencias'), 'codigo');
        $this->assertContains('FORMULA_EN_CAMPO', $codigos);
    }

    #[Test]
    public function archivo_repetido_mismo_periodo_rechazado(): void
    {
        $filas = [NominaXlsxFactory::filaValida()];
        $ruta = sys_get_temp_dir().'/'.uniqid('nomina_dup_', true).'.xlsx';
        NominaXlsxFactory::crear($ruta, $filas);

        Sanctum::actingAs($this->directorio());
        $payload = fn () => [
            'periodo' => '2025-11',
            'perfil_codigo' => self::PERFIL,
            'perfil_version' => 1,
            'archivo' => new UploadedFile(
                $ruta,
                'nomina.xlsx',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                null,
                true,
            ),
        ];

        $id1 = (int) $this->post('/api/directorio/aportes/importaciones', $payload())->assertCreated()->json('data.id');

        $this->post('/api/directorio/aportes/importaciones', $payload())->assertStatus(422);

        $this->assertSame(1, ImportacionDescuento::query()->where('id', $id1)->count());
    }

    #[Test]
    public function validar_no_crea_movimientos_financieros(): void
    {
        $antes = CupoMovimiento::query()->count();
        $id = $this->cargar([NominaXlsxFactory::filaValida()]);
        Sanctum::actingAs($this->directorio());
        $this->postJson("/api/directorio/aportes/importaciones/{$id}/validar")->assertOk();
        $this->assertSame($antes, CupoMovimiento::query()->count());
    }

    #[Test]
    public function modulo_aportes_desactivado_en_produccion_sin_flag(): void
    {
        Config::set('bienestar.aportes.habilitado', false);
        Sanctum::actingAs($this->directorio());
        $archivo = $this->archivoTemporal([NominaXlsxFactory::filaValida()]);

        $this->post('/api/directorio/aportes/importaciones', [
            'periodo' => '2025-11',
            'perfil_codigo' => self::PERFIL,
            'perfil_version' => 1,
            'archivo' => $archivo,
        ])->assertForbidden();
    }

    #[Test]
    public function perfil_sintetico_bloqueado_en_produccion_aun_con_api_habilitada(): void
    {
        $this->forzarEntornoProduccion();
        Sanctum::actingAs($this->directorio());
        $archivo = $this->archivoTemporal([NominaXlsxFactory::filaValida()]);

        $this->post('/api/directorio/aportes/importaciones', [
            'periodo' => '2025-11',
            'perfil_codigo' => self::PERFIL,
            'perfil_version' => 1,
            'archivo' => $archivo,
        ])->assertForbidden();
    }

    #[Test]
    public function directorio_sin_titularidad_no_consulta_ni_valida_lote_ajeno(): void
    {
        $id = $this->cargar([NominaXlsxFactory::filaValida()]);

        Sanctum::actingAs($this->otroDirectorio());

        $this->getJson("/api/directorio/aportes/importaciones/{$id}")->assertForbidden();
        $this->postJson("/api/directorio/aportes/importaciones/{$id}/validar")->assertForbidden();
    }
}