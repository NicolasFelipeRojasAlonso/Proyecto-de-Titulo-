<?php

namespace Tests\Feature;

use App\Models\CargaFamiliar;
use App\Models\Socio;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\DemoBienestarSeeder;
use Database\Seeders\M11CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use App\Support\RunChileno;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M03AltaCargaDirectorioTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Socio $socioA;

    private Socio $socioB;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-06-01');
        Config::set('bienestar.m03.pv02_run_cruce_sintetico', true);
        Config::set('bienestar.m03.pv01_vigencia_sintetica', true);
        Config::set('bienestar.m03.pv02_politica_run_validada', false);
        $this->seed(M11CatalogoSeeder::class);
        $this->seed(DemoBienestarSeeder::class);
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
        $this->admin = M11EscenarioSynth::ocuparCupo(1, 'directorio@peralillo.demo', 'ADMIN_COMITE')['user'];
        $this->socioA = Socio::query()->whereHas('user', fn ($q) => $q->where('email', 'elena.vargas@ejemplo.cl'))->firstOrFail();
        $this->socioB = Socio::query()->whereHas('user', fn ($q) => $q->where('email', 'nuevo.socio@ejemplo.cl'))->firstOrFail();
        Sanctum::actingAs($this->admin);
        CargaFamiliar::query()->create([
            'socio_id' => $this->socioA->id,
            'nombre' => 'Cruce remoto',
            'run' => RunChileno::normalizar('16.012.345-1'),
            'estado' => 'vigente',
            'revision_identidad' => 1,
        ]);
    }

    private const RUN_CRUCE = '16.012.345-1';

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function alta(int $socioId, string $run, string $clave, string $nombre = 'Alta posterior'): array
    {
        Sanctum::actingAs($this->admin);

        return $this->postJson("/api/directorio/socios/{$socioId}/cargas", [
            'nombre' => $nombre,
            'run' => $run,
            'fecha_efectiva' => '2026-07-01',
        ], ['Idempotency-Key' => $clave])->json();
    }

    #[Test]
    public function vig04_dos_formatos_run_mismo_vinculo_e_idempotencia(): void
    {
        $r1 = $this->postJson("/api/directorio/socios/{$this->socioB->id}/cargas", [
            'nombre' => 'Hija Post',
            'run' => '18.765.432-7',
            'fecha_efectiva' => '2026-07-01',
        ], ['Idempotency-Key' => 'vig04-a'])->assertOk()->json('data');

        $r2 = $this->postJson("/api/directorio/socios/{$this->socioB->id}/cargas", [
            'nombre' => 'Hija Post',
            'run' => '18.765.4327',
            'fecha_efectiva' => '2026-07-01',
        ], ['Idempotency-Key' => 'vig04-b'])->assertOk()->json('data');

        $this->assertSame($r1['carga_id'], $r2['carga_id']);
        $this->assertTrue($r2['reutilizada']);
        $this->assertSame(1, DB::table('carga_familiar_vigencias')->where('carga_id', $r1['carga_id'])->count());

        $idem = $this->postJson("/api/directorio/socios/{$this->socioB->id}/cargas", [
            'nombre' => 'Hija Post',
            'run' => '18.765.432-7',
            'fecha_efectiva' => '2026-07-01',
        ], ['Idempotency-Key' => 'vig04-a'])->assertOk()->json('data');
        $this->assertSame($r1['carga_id'], $idem['carga_id']);
    }

    #[Test]
    public function vig04_conflicto_nombre_distinto_mismo_run(): void
    {
        $this->postJson("/api/directorio/socios/{$this->socioB->id}/cargas", [
            'nombre' => 'Primera',
            'run' => '12.345.678-5',
            'fecha_efectiva' => '2026-07-01',
        ], ['Idempotency-Key' => 'vig04-c1'])->assertOk();

        $this->postJson("/api/directorio/socios/{$this->socioB->id}/cargas", [
            'nombre' => 'Segunda distinta',
            'run' => '12.345.678-5',
            'fecha_efectiva' => '2026-07-01',
        ], ['Idempotency-Key' => 'vig04-c2'])->assertStatus(409)->assertJsonPath('code', 'CARGA_RUN_YA_VINCULADA');
    }

    #[Test]
    public function vig05_run_otro_socio_revision_sin_filtrar_datos(): void
    {
        $res = $this->postJson("/api/directorio/socios/{$this->socioB->id}/cargas", [
            'nombre' => 'Intento cruce',
            'run' => self::RUN_CRUCE,
            'fecha_efectiva' => '2026-08-01',
        ], ['Idempotency-Key' => 'vig05-a'])->assertStatus(202)->json('data');

        $this->assertSame('REVISION_AUTORIZADA', $res['codigo']);
        $this->assertArrayNotHasKey('socio_id', $res);
        $this->assertArrayNotHasKey('nombre', $res);
        $this->assertArrayNotHasKey('carga_id', $res);
        $this->assertStringNotContainsString('Cruce remoto', $res['mensaje']);
    }

    #[Test]
    public function vig05_politica_validada_bloquea_sin_revelar_ficha(): void
    {
        Config::set('bienestar.m03.pv02_politica_run_validada', true);
        $this->postJson("/api/directorio/socios/{$this->socioB->id}/cargas", [
            'nombre' => 'Intento bloqueado',
            'run' => self::RUN_CRUCE,
            'fecha_efectiva' => '2026-08-01',
        ], ['Idempotency-Key' => 'vig05-b'])->assertStatus(409)->assertJsonPath('code', 'RUN_CRUCE_BLOQUEADO');
    }
}